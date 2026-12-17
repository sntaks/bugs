<?php

namespace App\Console\Commands;

use App\Facades\KadiApi;
use App\Models\TesterGameStat;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\DailyPayoutsSummaryNotification;
use App\Notifications\DailyTargetReachedNotification;
use App\Services\AdminNotificationRouter;
use App\Services\PayoutBudgetService;
use App\Support\PlayerGameStats;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessDailyPayouts extends Command
{
    protected $signature = 'payouts:process-daily';

    protected $description = 'Hourly payout processing — records per-game stats, credits testers for Kadi games played and manages daily target resets';

    private const TARGET_LABELS = [
        'daily_2p_games_target_reached' => '2 Player Games',
        'daily_3p_games_target_reached' => '3 Player Games',
        'daily_4p_games_target_reached' => '4 Player Games',
        'daily_tournament_target_reached' => 'Tournaments',
        'daily_jackpot_target_reached' => 'Jackpots',
    ];

    private int $paid = 0;

    private float $totalAmount = 0;

    /** @var list<array{name: string, email: string, amount: float, games: int, total_games: int}> */
    private array $paidDetails = [];

    /** @var list<array{name: string, email: string, targets: list<string>}> */
    private array $targetsReached = [];

    /**
     * @throws \Throwable
     */
    public function handle(PayoutBudgetService $budget): int
    {
        $today = now()->timezone('Africa/Nairobi')->toDateString();
        $this->info("Processing hourly payouts for {$today}...");

        $testers = User::query()
            ->role('Tester')
            ->whereNotNull('linked_id')
            ->with('wallet')
            ->get();

        $skipped = 0;
        $errors = 0;
        $reset = 0;

        foreach ($testers as $tester) {
            if (! $tester->wallet) {
                $this->warn("Tester {$tester->id} ({$tester->name}) has no wallet — skipping.");
                $skipped++;

                continue;
            }

            try {
                $wallet = $tester->wallet;
                $lastResetDate = $wallet->last_daily_reset_at?->copy()->timezone('Africa/Nairobi')->toDateString();

                if ($lastResetDate !== $today) {
                    // Pay what was played after the last run of the previous day before its snapshot is cleared.
                    if ($lastResetDate !== null && $wallet->daily_stats_snapshot !== null) {
                        $this->settle($tester, $wallet, $lastResetDate, $budget, checkTargets: false);
                        $wallet->refresh();
                    }

                    $this->applyZeroBalanceReset($tester, $wallet);
                    $wallet->resetDailyStats();
                    $reset++;
                }

                $this->settle($tester, $wallet, $today, $budget, checkTargets: true);
            } catch (RequestException|ConnectionException $e) {
                $this->error("Failed to fetch stats for tester {$tester->id} ({$tester->name}): {$e->getMessage()}");
                Log::error("Hourly payout: failed to fetch stats for tester {$tester->id} on {$today} — {$e->getMessage()}");
                $errors++;
            }
        }

        $this->info("Done. Paid: {$this->paid}, Skipped: {$skipped}, Resets: {$reset}, Errors: {$errors}, Targets reached: ".count($this->targetsReached).'.');

        if (count($this->targetsReached) > 0) {
            AdminNotificationRouter::notifyAdmins(new DailyPayoutsSummaryNotification(
                date: $today,
                totalTesters: $testers->count(),
                paidCount: $this->paid,
                skippedCount: $skipped,
                errorCount: $errors,
                totalAmount: $this->totalAmount,
                paidDetails: $this->paidDetails,
                targetsReached: $this->targetsReached,
            ));
        }

        return self::SUCCESS;
    }

    /**
     * Fetch one day's per-game stats, record them, and credit the Kadi activity played since the wallet's snapshot.
     *
     * @throws RequestException|ConnectionException
     */
    private function settle(User $tester, Wallet $wallet, string $date, PayoutBudgetService $budget, bool $checkTargets): void
    {
        $stats = KadiApi::getPlayerGameStats($tester->linked_id, $date);
        $games = $stats['games'] ?? [];
        TesterGameStat::record($tester, $date, $games);
        PlayerGameStats::remember($tester->linked_id, $date, $games);

        $current = collect($games)->firstWhere('code', 'kadi')['breakdown'] ?? $this->emptyStats();
        $previous = $wallet->daily_stats_snapshot ?? $this->emptyStats();

        $rates = config('payouts.rates');
        $features = config('payouts.features');

        $gamesDelta = $this->calculateDelta($previous['games'] ?? [], $current['games'] ?? [], $rates, $features['game_earnings']);
        $tournamentDelta = max(0, ($current['tournament']['total'] ?? 0) - ($previous['tournament']['total'] ?? 0));
        $jackpotDelta = max(0, ($current['jackpots']['total'] ?? 0) - ($previous['jackpots']['total'] ?? 0));
        $totalNewGames = $gamesDelta['total'] + $tournamentDelta + $jackpotDelta;

        if ($totalNewGames <= 0) {
            $wallet->update(['daily_stats_snapshot' => $current]);
        } else {
            $gamesEarnings = $gamesDelta['earnings'];
            $tournamentEarnings = $features['tournament_earnings_enabled'] ? $tournamentDelta * $rates['tournament'] : 0.0;
            $jackpotEarnings = $features['jackpot_earnings_enabled'] ? $jackpotDelta * $rates['jackpot'] : 0.0;
            $totalEarnings = $gamesEarnings + $tournamentEarnings + $jackpotEarnings;
            $breakdown = "games: {$gamesDelta['total']} (KES {$gamesEarnings}), tournaments: {$tournamentDelta} (KES {$tournamentEarnings}), jackpots: {$jackpotDelta} (KES {$jackpotEarnings})";

            DB::transaction(function () use ($budget, $wallet, $tester, $totalEarnings, $totalNewGames, $current, $date, $breakdown): void {
                $locked = Wallet::query()->where('id', $wallet->id)->lockForUpdate()->first();

                $credited = $budget->credit($locked, $totalEarnings, countsTowardDailyEarned: true);

                $locked->increment('daily_games_played', $totalNewGames);
                $locked->update(['daily_stats_snapshot' => $current]);

                if ($credited <= 0) {
                    $this->line("Tester {$tester->id} ({$tester->name}): {$totalNewGames} new activities on {$date}, nothing credited (earned KES {$totalEarnings}; earnings off or budget used up).");

                    return;
                }

                $this->line("Paid tester {$tester->id} ({$tester->name}): KES {$credited} of KES {$totalEarnings} earned for {$totalNewGames} new activities on {$date} ({$breakdown}). Total that day: {$locked->daily_games_played} games.");
                Log::info("Hourly payout: tester {$tester->id} credited KES {$credited} of KES {$totalEarnings} on {$date} — {$breakdown}. Total that day: {$locked->daily_games_played}.");

                $this->paidDetails[] = [
                    'name' => $tester->name,
                    'email' => $tester->email,
                    'amount' => $credited,
                    'games' => $totalNewGames,
                    'total_games' => $locked->daily_games_played,
                ];
                $this->totalAmount += $credited;
                $this->paid++;
            });
        }

        if ($checkTargets) {
            $this->updateTargets($tester, $wallet->refresh(), $current);
        }
    }

    /**
     * Flip each daily target flag the first time today's Kadi totals reach it, and tell the tester.
     *
     * @param  array<string, mixed>  $current
     */
    private function updateTargets(User $tester, Wallet $wallet, array $current): void
    {
        $targets = config('payouts.targets');
        $tracking = config('payouts.features.target_tracking');

        $met = [
            'daily_2p_games_target_reached' => $tracking['2_players'] && ($current['games']['2_players'] ?? 0) >= $targets['2_players'],
            'daily_3p_games_target_reached' => $tracking['3_players'] && ($current['games']['3_players'] ?? 0) >= $targets['3_players'],
            'daily_4p_games_target_reached' => $tracking['4_players'] && ($current['games']['4_players'] ?? 0) >= $targets['4_players'],
            'daily_tournament_target_reached' => $tracking['tournament'] && ($current['tournament']['total'] ?? 0) >= $targets['tournament'],
            'daily_jackpot_target_reached' => $tracking['jackpot'] && ($current['jackpots']['total'] ?? 0) >= $targets['jackpot'],
        ];

        $updates = [];
        foreach ($met as $flag => $isMet) {
            if ($isMet && ! $wallet->{$flag}) {
                $updates[$flag] = true;
            }
        }

        if ($updates === []) {
            return;
        }

        if (! $wallet->daily_target_reached) {
            $updates['daily_target_reached'] = true;
        }

        $wallet->update($updates);
        $this->line("Tester {$tester->id} ({$tester->name}) reached daily target! Withdrawals unlocked.");
        Log::info("Daily target reached: tester {$tester->id} — ".implode(', ', array_keys($updates)).'.');

        $this->targetsReached[] = [
            'name' => $tester->name,
            'email' => $tester->email,
            'targets' => array_values(array_intersect_key(self::TARGET_LABELS, $updates)),
        ];

        $tester->notify(new DailyTargetReachedNotification($wallet, array_keys($updates)));
    }

    private function applyZeroBalanceReset(User $tester, Wallet $wallet): void
    {
        if (! config('payouts.features.zero_balance_reset_enabled')) {
            return;
        }

        $anyTargetMet = $wallet->daily_target_reached
            || $wallet->daily_2p_games_target_reached
            || $wallet->daily_3p_games_target_reached
            || $wallet->daily_4p_games_target_reached
            || $wallet->daily_tournament_target_reached
            || $wallet->daily_jackpot_target_reached;

        if (! $anyTargetMet && $wallet->daily_games_played > 0) {
            $wallet->resetDailyBalance();
            $this->line("Reset balance for tester {$tester->id} ({$tester->name}) — no targets met yesterday.");
            Log::info("Daily reset: tester {$tester->id} balance zeroed — no daily targets reached.");
        }
    }

    /**
     * @param  array<string, float>  $rates
     * @param  array<string, bool>  $earningsEnabled  Whether each game type's played delta is paid out.
     * @return array{total: int, earnings: float}
     */
    private function calculateDelta(array $previous, array $current, array $rates, array $earningsEnabled): array
    {
        $total = 0;
        $earnings = 0.0;

        foreach (['2_players', '3_players', '4_players'] as $key) {
            $delta = max(0, ($current[$key] ?? 0) - ($previous[$key] ?? 0));
            $total += $delta;

            if ($earningsEnabled[$key] ?? true) {
                $earnings += $delta * $rates[$key];
            }
        }

        return [
            'total' => $total,
            'earnings' => $earnings,
        ];
    }

    private function emptyStats(): array
    {
        return [
            'total' => 0,
            'games' => ['total' => 0, '2_players' => 0, '3_players' => 0, '4_players' => 0],
            'tournament' => ['total' => 0, '3_rounds' => 0, '4_rounds' => 0, '5_rounds' => 0],
            'jackpots' => ['total' => 0, '13_rounds' => 0, '17_rounds' => 0, '21_rounds' => 0],
        ];
    }
}
