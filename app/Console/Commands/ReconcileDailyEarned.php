<?php

namespace App\Console\Commands;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Usage:
// - php artisan payouts:reconcile-daily --dry-run — lists wallets whose daily_earned is lower than what today's daily_stats_snapshot should have paid, with the difference
// - php artisan payouts:reconcile-daily — credits each shortfall (balance, available_balance, total_earned, daily_earned) and records a PAYOUT transaction
// - Expected earnings use the current payouts.features toggles and the ProcessDailyPayouts rates
// - Wallets that were overpaid (daily_earned above expected) are reported but never debited
class ReconcileDailyEarned extends Command
{
    protected $signature = 'payouts:reconcile-daily
        {--dry-run : Show the differences without modifying any wallet}';

    protected $description = "Verify today's daily_earned against the daily_stats_snapshot and credit any shortfall";

    public function handle(): int
    {
        $today = now()->timezone('Africa/Nairobi')->toDateString();
        $dryRun = (bool) $this->option('dry-run');

        $wallets = Wallet::query()
            ->whereNotNull('daily_stats_snapshot')
            ->whereHas('user', fn ($query) => $query->role('Tester'))
            ->with('user')
            ->get()
            ->filter(fn (Wallet $wallet): bool => $wallet->last_daily_reset_at !== null
                && $wallet->last_daily_reset_at->toDateString() === $today);

        $rows = [];
        $overpaid = [];
        $totalDifference = 0.0;

        foreach ($wallets as $wallet) {
            $expected = $this->expectedEarnings($wallet->daily_stats_snapshot);
            $actual = (float) $wallet->daily_earned;
            $difference = round($expected - $actual, 2);

            if ($difference < 0) {
                $overpaid[] = [$this->label($wallet->user), $actual, $expected, $difference];

                continue;
            }

            if ($difference == 0) {
                continue;
            }

            $rows[] = [$this->label($wallet->user), $actual, $expected, $difference];
            $totalDifference += $difference;

            if (! $dryRun) {
                $this->credit($wallet, $difference, $today);
            }
        }

        if ($overpaid !== []) {
            $this->warn('Overpaid wallets (not modified):');
            $this->table(['Tester', 'Daily earned', 'Expected', 'Difference'], $overpaid);
        }

        if ($rows === []) {
            $this->info("All {$wallets->count()} wallet(s) match their snapshot for {$today}.");

            return self::SUCCESS;
        }

        $this->table(['Tester', 'Daily earned', 'Expected', 'Difference'], $rows);

        $this->info(sprintf(
            '%s %d wallet(s), total KES %.2f.',
            $dryRun ? 'Dry run — would credit' : 'Credited',
            count($rows),
            $totalDifference,
        ));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function expectedEarnings(array $snapshot): float
    {
        $earnings = 0.0;

        foreach (ProcessDailyPayouts::GAME_RATES as $key => $rate) {
            if (config("payouts.features.game_earnings.{$key}", true)) {
                $earnings += ($snapshot['games'][$key] ?? 0) * $rate;
            }
        }

        if (config('payouts.features.tournament_earnings_enabled')) {
            $earnings += ($snapshot['tournament']['total'] ?? 0) * ProcessDailyPayouts::TOURNAMENT_RATE;
        }

        if (config('payouts.features.jackpot_earnings_enabled')) {
            $earnings += ($snapshot['jackpots']['total'] ?? 0) * ProcessDailyPayouts::JACKPOT_RATE;
        }

        return $earnings;
    }

    private function credit(Wallet $wallet, float $difference, string $today): void
    {
        DB::transaction(function () use ($wallet, $difference): void {
            $locked = Wallet::query()->where('id', $wallet->id)->lockForUpdate()->firstOrFail();

            Transaction::query()->create([
                'wallet_id' => $locked->id,
                'user_id' => $locked->user_id,
                'type' => TransactionType::PAYOUT,
                'amount' => $difference,
                'net_amount' => $difference,
                'status' => TransactionStatus::COMPLETED,
                'completed_at' => now(),
            ]);

            $locked->increment('balance', $difference);
            $locked->increment('available_balance', $difference);
            $locked->increment('total_earned', $difference);
            $locked->increment('daily_earned', $difference);
        });

        Log::info("Daily earned reconciliation: wallet {$wallet->id} credited KES {$difference} on {$today}.");
    }

    private function label(User $user): string
    {
        return "{$user->id} ({$user->name})";
    }
}
