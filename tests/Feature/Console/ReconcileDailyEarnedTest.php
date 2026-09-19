<?php

use App\Console\Commands\ProcessDailyPayouts;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;

function testerWithSnapshot(array $snapshot, float $dailyEarned, array $walletAttributes = []): User
{
    $user = User::factory()->create();
    $user->assignRole('Tester');
    $user->wallet->update(array_merge([
        'balance' => 100,
        'available_balance' => 100,
        'total_earned' => 100,
        'daily_earned' => $dailyEarned,
        'last_daily_reset_at' => now(),
        'daily_stats_snapshot' => $snapshot,
    ], $walletAttributes));

    return $user->fresh('wallet');
}

function snapshotOf(int $twoPlayers, int $tournaments): array
{
    return [
        'games' => ['total' => $twoPlayers, '2_players' => $twoPlayers, '3_players' => 0, '4_players' => 0],
        'tournament' => ['total' => $tournaments],
        'jackpots' => ['total' => 0],
    ];
}

test('dry run reports the shortfall without changing the wallet', function () {
    $tester = testerWithSnapshot(snapshotOf(twoPlayers: 10, tournaments: 2), dailyEarned: 4.00);

    $this->artisan('payouts:reconcile-daily', ['--dry-run' => true])
        ->expectsOutputToContain('would credit')
        ->assertSuccessful();

    $wallet = $tester->wallet->fresh();

    expect((float) $wallet->daily_earned)->toBe(4.00)
        ->and((float) $wallet->balance)->toBe(100.00)
        ->and(Transaction::query()->count())->toBe(0);
});

test('running credits the shortfall to the wallet and records a payout transaction', function () {
    // 10 two-player games and 2 tournaments expected; only the tournaments (4.00) were paid.
    $tester = testerWithSnapshot(snapshotOf(twoPlayers: 10, tournaments: 2), dailyEarned: 4.00);
    $shortfall = 10 * ProcessDailyPayouts::GAME_RATES['2_players'];

    $this->artisan('payouts:reconcile-daily')->assertSuccessful();

    $wallet = $tester->wallet->fresh();
    $transaction = Transaction::query()->where('wallet_id', $wallet->id)->sole();

    expect((float) $wallet->daily_earned)->toBe(4.00 + $shortfall)
        ->and((float) $wallet->balance)->toBe(100.00 + $shortfall)
        ->and((float) $wallet->available_balance)->toBe(100.00 + $shortfall)
        ->and((float) $wallet->total_earned)->toBe(100.00 + $shortfall)
        ->and($transaction->type)->toBe(TransactionType::PAYOUT)
        ->and((float) $transaction->amount)->toBe($shortfall);
});

test('a wallet that already matches its snapshot is left alone', function () {
    $tester = testerWithSnapshot(snapshotOf(twoPlayers: 0, tournaments: 2), dailyEarned: 4.00);

    $this->artisan('payouts:reconcile-daily')->assertSuccessful();

    expect((float) $tester->wallet->fresh()->daily_earned)->toBe(4.00)
        ->and(Transaction::query()->count())->toBe(0);
});

test('an overpaid wallet is reported but never debited', function () {
    $tester = testerWithSnapshot(snapshotOf(twoPlayers: 0, tournaments: 1), dailyEarned: 10.00);

    $this->artisan('payouts:reconcile-daily')
        ->expectsOutputToContain('Overpaid wallets')
        ->assertSuccessful();

    $wallet = $tester->wallet->fresh();

    expect((float) $wallet->daily_earned)->toBe(10.00)
        ->and((float) $wallet->balance)->toBe(100.00);
});

test('a disabled game earnings toggle is not counted as owed', function () {
    config(['payouts.features.game_earnings.2_players' => false]);

    $tester = testerWithSnapshot(snapshotOf(twoPlayers: 10, tournaments: 2), dailyEarned: 4.00);

    $this->artisan('payouts:reconcile-daily')->assertSuccessful();

    expect((float) $tester->wallet->fresh()->daily_earned)->toBe(4.00);
});

test('a wallet whose snapshot is from a previous day is ignored', function () {
    $tester = testerWithSnapshot(snapshotOf(twoPlayers: 10, tournaments: 2), dailyEarned: 0.00, walletAttributes: [
        'last_daily_reset_at' => now()->subDay(),
    ]);

    $this->artisan('payouts:reconcile-daily')->assertSuccessful();

    expect((float) $tester->wallet->fresh()->daily_earned)->toBe(0.0)
        ->and(Transaction::query()->count())->toBe(0);
});
