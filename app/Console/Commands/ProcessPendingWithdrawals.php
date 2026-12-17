<?php

namespace App\Console\Commands;

use App\Enums\TransactionStatus;
use App\Exceptions\MpesaApiException;
use App\Models\Withdraw;
use App\Notifications\WithdrawalFailedNotification;
use App\Notifications\WithdrawalsSummaryNotification;
use App\Services\AdminNotificationRouter;
use App\Services\MpesaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessPendingWithdrawals extends Command
{
    protected $signature = 'withdrawals:process-pending';

    protected $description = 'Process one pending withdrawal per minute via M-Pesa B2C';

    public function handle(MpesaService $mpesa): int
    {
        $withdraw = Withdraw::query()
            ->where('status', TransactionStatus::PENDING)
            ->where('amount', '>=', 10)
            ->whereNotNull('phone')
            ->whereNotNull('wallet_id')
            ->whereNotNull('transaction_id')
            ->whereNull('conversation_id')
            ->orderBy('created_at')
            ->first();

        if (! $withdraw || ! $withdraw->markProcessing()) {
            $this->info('No pending withdrawals to process.');

            return self::SUCCESS;
        }

        $this->info("Processing withdrawal ID {$withdraw->id} — KES {$withdraw->amount} to {$withdraw->phone}.");

        $detail = $this->send($withdraw, $mpesa);

        AdminNotificationRouter::notifyAdmins(new WithdrawalsSummaryNotification(
            processedCount: 1,
            successCount: $detail['status'] === 'submitted' ? 1 : 0,
            failedCount: $detail['status'] === 'failed' ? 1 : 0,
            totalAmount: (float) $withdraw->amount,
            details: [$detail],
        ));

        return self::SUCCESS;
    }

    /**
     * Send one claimed withdrawal to M-Pesa. The request runs outside any database transaction;
     * every outcome other than an accepted request fails the withdrawal and refunds the wallet.
     *
     * @return array{user: ?string, phone: string, amount: mixed, status: string, conversation_id?: ?string, reason?: string}
     */
    private function send(Withdraw $withdraw, MpesaService $mpesa): array
    {
        $detail = [
            'user' => $withdraw->wallet->user?->name,
            'phone' => $withdraw->phone,
            'amount' => $withdraw->amount,
        ];

        if (floor((float) $withdraw->amount) !== (float) $withdraw->amount) {
            return $this->failWithRefund($withdraw, $detail, 'M-Pesa B2C only sends whole shillings.');
        }

        try {
            $response = $mpesa->b2c([
                'Amount' => (int) $withdraw->amount,
                'PartyB' => $withdraw->phone,
                'Remarks' => 'Withdrawal '.$withdraw->transaction->transaction_no,
                'Occasion' => 'Withdrawal',
            ]);
        } catch (MpesaApiException $e) {
            return $this->failWithRefund($withdraw, $detail, $e->getMessage());
        }

        $withdraw->update([
            'response_code' => $response['ResponseCode'] ?? null,
            'response_message' => $response['ResponseDescription'] ?? null,
        ]);

        if (($response['ResponseCode'] ?? null) != '0' || empty($response['ConversationID'])) {
            return $this->failWithRefund($withdraw, $detail, $withdraw->response_message ?? 'M-Pesa rejected the request.');
        }

        $withdraw->update([
            'conversation_id' => $response['ConversationID'],
            'originator_conversation_id' => $response['OriginatorConversationID'] ?? null,
        ]);
        Log::channel('mpesa')->info("B2C submitted for withdrawal {$withdraw->id}. ConversationID: {$withdraw->conversation_id}");

        return $detail + ['status' => 'submitted', 'conversation_id' => $withdraw->conversation_id];
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    private function failWithRefund(Withdraw $withdraw, array $detail, string $reason): array
    {
        Log::channel('mpesa')->error("B2C failed for withdrawal {$withdraw->id}: {$reason}");

        if ($withdraw->markFailedAndRefund($reason)) {
            $withdraw->wallet->user?->notify(new WithdrawalFailedNotification($withdraw));
        }

        return $detail + ['status' => 'failed', 'reason' => $reason];
    }
}
