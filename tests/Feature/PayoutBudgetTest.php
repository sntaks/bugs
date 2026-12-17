<?php

use App\Enums\BugStatus;
use App\Exceptions\BugPaymentException;
use App\Models\Bug;
use App\Models\Category;
use App\Models\PayoutBudget;
use App\Models\Severity;
use App\Models\User;
use App\Notifications\PayoutBudgetThresholdNotification;
use App\Services\PayoutBudgetService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SeveritySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

function budgetTester(): User
{
    $tester = User::factory()->create();
    $tester->forceFill(['linked_id' => 1])->save();
    $tester->assignRole('Tester');
    $tester->wallet->update(['balance' => 0, 'available_balance' => 0, 'total_earned' => 0, 'daily_earned' => 0]);

    return $tester->fresh('wallet');
}

function setBudget(float $cap, float $spent = 0): void
{
    PayoutBudget::query()->firstOrFail()->update(['cap' => $cap, 'spent' => $spent, 'warned_at' => null, 'reached_at' => null]);
}

function fakeThreePlayerGames(int $count): void
{
    Http::preventStrayRequests();
    Http::fake([
        '*/stats/customers/played-by-game' => Http::response(['data' => playedByGameResponse([
            'games' => ['total' => $count, '2_players' => 0, '3_players' => $count, '4_players' => 0],
            'tournament' => ['total' => 0],
            'jackpots' => ['total' => 0],
        ])], 200),
    ]);
}

/**
 * A UI/UX P2 bug: reward 10 + 1 × 10 = KES 20.
 */
function acceptedBug(User $reporter, BugStatus $status = BugStatus::FIXED): Bug
{
    test()->seed([CategorySeeder::class, SeveritySeeder::class]);

    return Bug::factory()->create([
        'reporter_id' => $reporter->id,
        'category_id' => Category::query()->where('name', 'UI/UX')->value('id'),
        'severity_id' => Severity::query()->where('name', 'P2 - Medium')->value('id'),
        'status' => $status,
        'is_paid' => false,
        'duplicate_of_id' => null,
        'reward_confirmed_at' => now(),
    ]);
}

test('the program budget starts at KES 20,000 with nothing spent', function () {
    $budget = app(PayoutBudgetService::class)->current();

    expect((float) $budget->cap)->toBe(20000.0)
        ->and((float) $budget->spent)->toBe(0.0);
});

test('hourly payouts are credited only up to the remaining budget', function () {
    Notification::fake();
    setBudget(cap: 10);
    $tester = budgetTester();
    fakeThreePlayerGames(10); // 10 games × KES 2.00 = KES 20 earned

    $this->artisan('payouts:process-daily')->assertSuccessful();

    $wallet = $tester->wallet->fresh();
    expect((float) $wallet->balance)->toBe(10.0)
        ->and((float) $wallet->daily_earned)->toBe(10.0)
        ->and($wallet->daily_games_played)->toBe(10)
        ->and((float) app(PayoutBudgetService::class)->current()->spent)->toBe(10.0);
});

test('once the budget is used up, new games are counted but never credited later', function () {
    Notification::fake();
    setBudget(cap: 100, spent: 100);
    $tester = budgetTester();
    fakeThreePlayerGames(5);

    $this->artisan('payouts:process-daily')->assertSuccessful();
    setBudget(cap: 1000, spent: 100);
    $this->artisan('payouts:process-daily')->assertSuccessful();

    $wallet = $tester->wallet->fresh();
    expect((float) $wallet->balance)->toBe(0.0)
        ->and($wallet->daily_games_played)->toBe(5)
        ->and($wallet->transactions()->count())->toBe(0);
});

test('admins are alerted once at 80% and once when the budget is reached', function () {
    Notification::fake();
    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole('Super Admin');
    setBudget(cap: 100);
    $wallet = budgetTester()->wallet;
    $service = app(PayoutBudgetService::class);

    foreach ([50, 35, 5, 20] as $amount) {
        DB::transaction(fn () => $service->credit($wallet, $amount));
    }

    Notification::assertSentToTimes($admin, PayoutBudgetThresholdNotification::class, 2);
    Notification::assertSentTo($admin, PayoutBudgetThresholdNotification::class, fn ($n) => $n->threshold === PayoutBudgetThresholdNotification::WARNING && $n->spent === 85.0);
    Notification::assertSentTo($admin, PayoutBudgetThresholdNotification::class, fn ($n) => $n->threshold === PayoutBudgetThresholdNotification::REACHED && $n->spent === 100.0);
    expect((float) $wallet->fresh()->balance)->toBe(100.0);
});

test('raising the cap clears the thresholds so credits and alerts resume', function () {
    setBudget(cap: 100, spent: 100);
    PayoutBudget::query()->update(['warned_at' => now(), 'reached_at' => now()]);

    $budget = app(PayoutBudgetService::class)->setCap(1000);

    expect($budget->warned_at)->toBeNull()
        ->and($budget->reached_at)->toBeNull()
        ->and($budget->remaining())->toBe(900.0);
});

test('paying an accepted bug credits the reporter in full and uses the budget', function () {
    Notification::fake();
    $tester = budgetTester();
    $bug = acceptedBug($tester);

    expect($bug->markPaid(app(PayoutBudgetService::class)))->toBe(20.0);

    $bug->refresh();
    expect($bug->status)->toBe(BugStatus::PAID)
        ->and($bug->is_paid)->toBeTrue()
        ->and((float) $tester->wallet->fresh()->available_balance)->toBe(20.0)
        ->and($bug->transactions()->sole()->amount)->toBe('20.00')
        ->and((float) app(PayoutBudgetService::class)->current()->spent)->toBe(20.0);
});

test('a bug cannot be paid twice', function () {
    Notification::fake();
    $tester = budgetTester();
    $bug = acceptedBug($tester);
    $bug->markPaid(app(PayoutBudgetService::class));

    expect(fn () => $bug->markPaid(app(PayoutBudgetService::class)))->toThrow(BugPaymentException::class);
    expect((float) $tester->wallet->fresh()->available_balance)->toBe(20.0);
});

test('a bug that is not accepted cannot be paid', function (BugStatus $status) {
    Notification::fake();
    $bug = acceptedBug(budgetTester(), $status);

    expect(fn () => $bug->markPaid(app(PayoutBudgetService::class)))->toThrow(BugPaymentException::class);
})->with([BugStatus::SUBMITTED, BugStatus::REJECTED, BugStatus::DUPLICATE, BugStatus::UNDER_REVIEW]);

test('a fixed bug whose reward no admin confirmed cannot be paid', function () {
    Notification::fake();
    $bug = acceptedBug(budgetTester());
    $bug->update(['reward_confirmed_at' => null]);

    expect(fn () => $bug->markPaid(app(PayoutBudgetService::class)))->toThrow(BugPaymentException::class);
    expect($bug->fresh()->is_paid)->toBeFalse();
});

test('a bug reward is not paid partially when the budget cannot cover it', function () {
    Notification::fake();
    setBudget(cap: 100, spent: 90);
    $tester = budgetTester();
    $bug = acceptedBug($tester);

    expect(fn () => $bug->markPaid(app(PayoutBudgetService::class)))
        ->toThrow(BugPaymentException::class, 'Not enough payout budget left: KES 10.00 remaining, KES 20.00 needed.');

    expect($bug->fresh()->is_paid)->toBeFalse()
        ->and((float) $tester->wallet->fresh()->balance)->toBe(0.0);
});
