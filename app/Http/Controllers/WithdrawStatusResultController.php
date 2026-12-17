<?php

namespace App\Http\Controllers;

use App\Models\Withdraw;
use App\Notifications\WithdrawalFailedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WithdrawStatusResultController extends Controller
{
    /**
     * Settle a stuck withdrawal from M-Pesa's Transaction Status result. Only an explicit
     * "Completed" or "Failed" settles it; any other answer leaves it for the next check or an admin.
     */
    public function __invoke(Request $request): JsonResponse
    {
        Log::channel('mpesa')->info('B2C Status Result: ', $request->all());

        $queryConversationId = $request->input('Result.ConversationID');
        $withdraw = is_string($queryConversationId) && $queryConversationId !== ''
            ? Withdraw::query()->where('status_query_conversation_id', $queryConversationId)->first()
            : null;

        if (! $withdraw) {
            Log::channel('mpesa')->warning('B2C Status Result: no withdrawal for this status query.');

            return $this->accepted();
        }

        $parameters = $this->parameters($request->input('Result.ResultParameters.ResultParameter', []));
        $transactionStatus = $parameters['TransactionStatus'] ?? null;

        if ((string) $request->input('Result.ResultCode') !== '0' || $transactionStatus === null) {
            Log::channel('mpesa')->info("Withdrawal {$withdraw->id}: status query inconclusive (".$request->input('Result.ResultDesc').').');

            return $this->accepted();
        }

        if ($transactionStatus === 'Completed') {
            $receipt = $parameters['ReceiptNo'] ?? $request->input('Result.TransactionID');
            $withdraw->markCompleted(is_string($receipt) && $receipt !== '' ? $receipt : null);
            Log::channel('mpesa')->info("Withdrawal {$withdraw->id} completed from status query. Receipt: {$receipt}");
        } elseif ($transactionStatus === 'Failed') {
            if ($withdraw->markFailedAndRefund('M-Pesa reports the payment failed.')) {
                $withdraw->wallet->user?->notify(new WithdrawalFailedNotification($withdraw));
            }
            Log::channel('mpesa')->warning("Withdrawal {$withdraw->id} failed per status query; refunded.");
        } else {
            Log::channel('mpesa')->info("Withdrawal {$withdraw->id}: status '{$transactionStatus}' left for review.");
        }

        return $this->accepted();
    }

    /**
     * M-Pesa sends ResultParameter as a list of {Key, Value}, or a single object when there is one.
     *
     * @return array<string, mixed>
     */
    private function parameters(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $list = array_is_list($raw) ? $raw : [$raw];

        return collect($list)
            ->filter(fn ($item): bool => is_array($item) && isset($item['Key']))
            ->mapWithKeys(fn (array $item): array => [$item['Key'] => $item['Value'] ?? null])
            ->all();
    }

    private function accepted(): JsonResponse
    {
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
