<?php

namespace App\Console\Commands;

use App\Enums\TransactionStatus;
use App\Exceptions\MpesaApiException;
use App\Models\Withdraw;
use App\Notifications\StuckWithdrawalsNotification;
use App\Services\AdminNotificationRouter;
use App\Services\MpesaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckStuckWithdrawals extends Command
{
    protected $signature = 'withdrawals:check-stuck';

    protected $description = 'Ask M-Pesa about withdrawals still processing after 30 minutes, and flag the ones it cannot settle to admins';

    /** Minutes a withdrawal may stay processing before M-Pesa is asked about it, and between two checks. */
    public const STUCK_AFTER_MINUTES = 30;

    /** Status checks before a withdrawal is handed to admins. */
    public const MAX_STATUS_CHECKS = 3;

    public function handle(MpesaService $mpesa): int
    {
        $cutoff = now()->subMinutes(self::STUCK_AFTER_MINUTES);

        $stuck = Withdraw::query()
            ->where('status', TransactionStatus::PROCESSING)
            ->whereNull('flagged_at')
            ->where(fn ($query) => $query->where('sent_at', '<=', $cutoff)
                ->orWhere(fn ($query) => $query->whereNull('sent_at')->where('updated_at', '<=', $cutoff)))
            ->get();

        $flagged = [];

        foreach ($stuck as $withdraw) {
            $reference = $withdraw->originator_conversation_id ?? $withdraw->conversation_id;

            if ($reference === null) {
                $flagged[] = $this->flag($withdraw, 'No M-Pesa reference: the send may not have reached M-Pesa.');

                continue;
            }

            if ($withdraw->status_check_count >= self::MAX_STATUS_CHECKS) {
                $flagged[] = $this->flag($withdraw, 'M-Pesa status checks gave no final answer.');

                continue;
            }

            if ($withdraw->status_checked_at?->greaterThan($cutoff)) {
                continue;
            }

            $this->askMpesa($withdraw, $reference, $mpesa);
        }

        if ($flagged !== []) {
            AdminNotificationRouter::notifyAdmins(new StuckWithdrawalsNotification($flagged));
        }

        $this->info("Checked {$stuck->count()} stuck withdrawal(s); flagged ".count($flagged).' to admins.');

        return self::SUCCESS;
    }

    private function askMpesa(Withdraw $withdraw, string $reference, MpesaService $mpesa): void
    {
        $withdraw->status_checked_at = now();
        $withdraw->status_check_count++;

        try {
            $response = $mpesa->b2cTransactionStatus([
                'TransactionID' => '',
                'OriginalConversationID' => $reference,
                'Occasion' => "Withdrawal {$withdraw->id}",
            ]);

            $withdraw->status_query_conversation_id = $response['ConversationID'] ?? null;
            Log::channel('mpesa')->info("Status query sent for withdrawal {$withdraw->id}. Query ConversationID: {$withdraw->status_query_conversation_id}");
        } catch (MpesaApiException $e) {
            Log::channel('mpesa')->warning("Status query failed for withdrawal {$withdraw->id}: {$e->getMessage()}");
        }

        $withdraw->save();
    }

    /**
     * @return array{id: int, amount: string, sent_at: ?string, reason: string}
     */
    private function flag(Withdraw $withdraw, string $reason): array
    {
        $withdraw->update(['flagged_at' => now()]);
        Log::channel('mpesa')->warning("Withdrawal {$withdraw->id} flagged to admins: {$reason}");

        return [
            'id' => $withdraw->id,
            'amount' => (string) $withdraw->amount,
            'sent_at' => $withdraw->sent_at?->toDateTimeString(),
            'reason' => $reason,
        ];
    }
}
