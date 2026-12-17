<?php

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Filament\Widgets\AdminWalletStatsWidget;
use App\Filament\Widgets\MyActivityChartWidget;
use App\Filament\Widgets\PayoutHistoryChartWidget;
use App\Models\Bug;
use App\Models\TesterGameStat;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Withdraw;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SeveritySeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

function historyUser(string $role): User
{
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($role);
    Filament::setCurrentPanel('admin');

    return $user;
}

function creditOn(User $user, string $day, float $amount, ?int $bugId = null, TransactionStatus $status = TransactionStatus::COMPLETED): Transaction
{
    return Transaction::factory()->create([
        'wallet_id' => $user->wallet->id,
        'user_id' => $user->id,
        'type' => TransactionType::PAYOUT,
        'status' => $status,
        'amount' => $amount,
        'bug_id' => $bugId,
        'created_at' => "{$day} 10:00:00",
    ]);
}

/**
 * @return array{datasets: array<int, array{label: string, data: array<int, float|int>}>, labels: array<int, string>}
 */
function chartData(string $widget): array
{
    $instance = Livewire::test($widget)->instance();

    return (new ReflectionMethod($instance, 'getData'))->invoke($instance);
}

/**
 * @return array<int, float|int>
 */
function seriesOf(array $chart, string $label): array
{
    return collect($chart['datasets'])->firstWhere('label', $label)['data'];
}

test('my activity chart sums the user\'s own credits and rounds per day over the last 30 days', function () {
    $this->travelTo('2026-12-17 12:00:00');
    $me = historyUser('Tester');
    $other = historyUser('Tester');

    creditOn($me, '2026-12-17', 5);
    creditOn($me, '2026-12-17', 7.5);
    creditOn($me, '2026-11-18', 3);
    creditOn($me, '2026-11-17', 100);
    creditOn($me, '2026-12-16', 50, status: TransactionStatus::PENDING);
    creditOn($other, '2026-12-17', 999);

    TesterGameStat::factory()->create(['user_id' => $me->id, 'date' => '2026-12-17', 'game_code' => 'kadi', 'rounds' => 10]);
    TesterGameStat::factory()->create(['user_id' => $me->id, 'date' => '2026-12-17', 'game_code' => 'slots', 'rounds' => 4]);
    TesterGameStat::factory()->create(['user_id' => $me->id, 'date' => '2026-11-18', 'rounds' => 2]);
    TesterGameStat::factory()->create(['user_id' => $me->id, 'date' => '2026-11-17', 'rounds' => 77]);
    TesterGameStat::factory()->create(['user_id' => $other->id, 'date' => '2026-12-17', 'rounds' => 555]);

    $this->actingAs($me);
    $chart = chartData(MyActivityChartWidget::class);

    expect($chart['labels'])->toHaveCount(30)
        ->and($chart['labels'][0])->toBe('Nov 18')
        ->and($chart['labels'][29])->toBe('Dec 17')
        ->and(seriesOf($chart, 'Earned (KES)'))->toHaveCount(30)
        ->and(seriesOf($chart, 'Earned (KES)')[29])->toBe(12.5)
        ->and(seriesOf($chart, 'Earned (KES)')[0])->toBe(3.0)
        ->and(seriesOf($chart, 'Earned (KES)')[28])->toBe(0.0)
        ->and(array_sum(seriesOf($chart, 'Earned (KES)')))->toBe(15.5)
        ->and(seriesOf($chart, 'Rounds played')[29])->toBe(14)
        ->and(seriesOf($chart, 'Rounds played')[0])->toBe(2)
        ->and(array_sum(seriesOf($chart, 'Rounds played')))->toBe(16);
});

test('the credits chart splits game payouts from bug rewards for admins', function () {
    $this->travelTo('2026-12-17 12:00:00');
    $tester = historyUser('Tester');
    $this->seed([CategorySeeder::class, SeveritySeeder::class]);
    $bugId = Bug::factory()->create(['reporter_id' => $tester->id])->id;

    creditOn($tester, '2026-12-17', 4);
    creditOn($tester, '2026-12-17', 6);
    creditOn($tester, '2026-12-17', 20, $bugId);
    creditOn($tester, '2026-12-10', 8, $bugId);
    creditOn($tester, '2026-12-10', 9, status: TransactionStatus::FAILED);
    creditOn($tester, '2026-10-01', 1000);

    $this->actingAs(historyUser('Admin'));
    $chart = chartData(PayoutHistoryChartWidget::class);

    expect($chart['labels'])->toHaveCount(30)
        ->and(seriesOf($chart, 'Game payouts')[29])->toBe(10.0)
        ->and(seriesOf($chart, 'Bug rewards')[29])->toBe(20.0)
        ->and(seriesOf($chart, 'Game payouts')[22])->toBe(0.0)
        ->and(seriesOf($chart, 'Bug rewards')[22])->toBe(8.0)
        ->and(array_sum(seriesOf($chart, 'Game payouts')))->toBe(10.0);
});

test('only the intended roles can see each chart widget', function (string $role, bool $myActivity, bool $payoutHistory) {
    $this->actingAs(historyUser($role));

    expect(MyActivityChartWidget::canView())->toBe($myActivity)
        ->and(PayoutHistoryChartWidget::canView())->toBe($payoutHistory);
})->with([
    'Tester' => ['Tester', true, false],
    'Player' => ['Player', true, false],
    'Admin' => ['Admin', false, true],
    'Super Admin' => ['Super Admin', false, true],
]);

test('the admin wallet summary counts approval, queued and processing withdrawals as pending', function () {
    $tester = historyUser('Tester');
    $plan = [
        [TransactionStatus::PENDING_APPROVAL, 2],
        [TransactionStatus::PENDING, 3],
        [TransactionStatus::PROCESSING, 4],
        [TransactionStatus::COMPLETED, 5],
        [TransactionStatus::FAILED, 6],
    ];

    foreach ($plan as [$status, $count]) {
        for ($i = 0; $i < $count; $i++) {
            Withdraw::query()->create([
                'transaction_id' => creditOn($tester, '2026-12-17', 1)->id,
                'wallet_id' => $tester->wallet->id,
                'phone' => '254700000000',
                'amount' => 1,
                'balance' => 0,
                'status' => $status,
            ]);
        }
    }

    $this->actingAs(historyUser('Super Admin'));
    $instance = Livewire::test(AdminWalletStatsWidget::class)->instance();
    $stats = collect((new ReflectionMethod($instance, 'getStats'))->invoke($instance))
        ->mapWithKeys(fn ($stat) => [$stat->getLabel() => $stat->getValue()]);

    expect($stats['Pending Withdrawals'])->toBe('9')
        ->and($stats)->not->toHaveKey('Pending Payouts')
        ->and($stats)->not->toHaveKey('Total Payouts Issued');
});
