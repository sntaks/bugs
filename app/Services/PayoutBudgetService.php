<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\PayoutBudget;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Notifications\PayoutBudgetThresholdNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Credits tester wallets against the program-wide payout budget. Every credit (game payouts,
 * bug rewards, reconciliations) goes through here, so the cap can never be exceeded.
 */
class PayoutBudgetService
{
    public function current(): PayoutBudget
    {
        return PayoutBudget::query()->firstOrFail();
    }

    /**
     * Credit up to $amount to an already locked wallet, limited by what is left of the budget.
     * Must run inside the caller's database transaction so the credit and the budget move together.
     *
     * @return float The amount actually credited (0 when the budget is used up).
     */
    public function credit(Wallet $lockedWallet, float $amount, ?int $bugId = null, bool $countsTowardDailyEarned = false, ?string $description = null): float
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Payout credits must run inside a database transaction.');
        }

        $amount = round($amount, 2);

        if ($amount <= 0) {
            return 0.0;
        }

        $budget = PayoutBudget::query()->lockForUpdate()->firstOrFail();
        $credited = min($amount, $budget->remaining());

        if ($credited <= 0) {
            Log::warning("Payout budget exhausted: wallet {$lockedWallet->id} not credited KES {$amount}.");

            return 0.0;
        }

        if ($credited < $amount) {
            Log::warning("Payout budget nearly exhausted: wallet {$lockedWallet->id} credited KES {$credited} of KES {$amount}.");
        }

        Transaction::query()->create([
            'wallet_id' => $lockedWallet->id,
            'user_id' => $lockedWallet->user_id,
            'bug_id' => $bugId,
            'type' => TransactionType::PAYOUT,
            'amount' => $credited,
            'fee_amount' => 0,
            'net_amount' => $credited,
            'status' => TransactionStatus::COMPLETED,
            'completed_at' => now(),
            'description' => $description,
        ]);

        $lockedWallet->increment('balance', $credited);
        $lockedWallet->increment('available_balance', $credited);
        $lockedWallet->increment('total_earned', $credited);

        if ($countsTowardDailyEarned) {
            $lockedWallet->increment('daily_earned', $credited);
        }

        $budget->spent = round((float) $budget->spent + $credited, 2);
        $this->recordThresholds($budget);
        $budget->save();

        return $credited;
    }

    /**
     * Change the cap. Thresholds that no longer hold are cleared so their alerts can fire again.
     */
    public function setCap(float $cap): PayoutBudget
    {
        return DB::transaction(function () use ($cap): PayoutBudget {
            $budget = PayoutBudget::query()->lockForUpdate()->firstOrFail();
            $budget->cap = round($cap, 2);

            if ((float) $budget->spent < (float) $budget->cap * PayoutBudget::WARNING_RATIO) {
                $budget->warned_at = null;
            }

            if (! $budget->isExhausted()) {
                $budget->reached_at = null;
            }

            $this->recordThresholds($budget);
            $budget->save();

            return $budget;
        });
    }

    /**
     * Stamp the 80% and 100% thresholds the first time they are crossed and alert admins once the transaction commits.
     */
    private function recordThresholds(PayoutBudget $budget): void
    {
        $crossed = null;

        if ($budget->reached_at === null && $budget->isExhausted()) {
            $budget->reached_at = now();
            $budget->warned_at ??= now();
            $crossed = PayoutBudgetThresholdNotification::REACHED;
        } elseif ($budget->warned_at === null && (float) $budget->spent >= (float) $budget->cap * PayoutBudget::WARNING_RATIO) {
            $budget->warned_at = now();
            $crossed = PayoutBudgetThresholdNotification::WARNING;
        }

        if ($crossed === null) {
            return;
        }

        $notification = new PayoutBudgetThresholdNotification($crossed, (float) $budget->cap, (float) $budget->spent);
        DB::afterCommit(fn () => AdminNotificationRouter::notifyAdmins($notification));
    }
}
