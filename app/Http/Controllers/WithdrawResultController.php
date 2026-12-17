<?php

namespace App\Http\Controllers;

use App\Models\Withdraw;
use App\Notifications\WithdrawalFailedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WithdrawResultController extends Controller
{
    /**
     * Settle a withdrawal from M-Pesa's B2C result callback. Only the first final result for a
     * withdrawal being processed is applied; repeats are acknowledged and ignored.
     */
    public function __invoke(Request $request): JsonResponse
    {
        Log::channel('mpesa')->info('B2C Result: ', $request->all());

        $conversationId = $request->input('Result.ConversationID');
        $resultCode = $request->input('Result.ResultCode');

        if (! is_string($conversationId) || $conversationId === '' || $resultCode === null) {
            Log::channel('mpesa')->error('B2C Result: unexpected payload structure.', $request->all());

            return $this->accepted();
        }

        $withdraw = Withdraw::query()->where('conversation_id', $conversationId)->first();

        if (! $withdraw) {
            Log::channel('mpesa')->warning("B2C Result: no withdrawal for ConversationID {$conversationId}.");

            return $this->accepted();
        }

        if ((string) $resultCode === '0') {
            $applied = $withdraw->markCompleted($request->input('Result.TransactionID'));
            Log::channel('mpesa')->info($applied
                ? "Withdrawal {$withdraw->id} completed. Ref: {$withdraw->transaction_ref}"
                : "Withdrawal {$withdraw->id}: success result ignored, status is already {$withdraw->status->value}.");

            return $this->accepted();
        }

        $reason = (string) ($request->input('Result.ResultDesc') ?? 'Unknown error');

        if ($withdraw->markFailedAndRefund($reason)) {
            Log::channel('mpesa')->warning("Withdrawal {$withdraw->id} failed: {$reason}. Wallet refunded KES {$withdraw->amount}.");
            $withdraw->wallet->user?->notify(new WithdrawalFailedNotification($withdraw));
        } else {
            Log::channel('mpesa')->info("Withdrawal {$withdraw->id}: failure result ignored, status is already {$withdraw->status->value}.");
        }

        return $this->accepted();
    }

    private function accepted(): JsonResponse
    {
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
