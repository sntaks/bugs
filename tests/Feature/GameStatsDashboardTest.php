<?php

use App\Filament\Widgets\MyGamesPlayedStatsWidget;
use App\Filament\Widgets\TesterGameActivityTableWidget;
use App\Models\TesterGameStat;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

function dashboardUser(string $role, ?int $linkedId = null): User
{
    $user = User::factory()->create(['status' => 'active']);
    $user->forceFill(['linked_id' => $linkedId])->save();
    $user->assignRole($role);
    Filament::setCurrentPanel('admin');

    return $user;
}

function slotsEntry(int $rounds): array
{
    return ['code' => 'slots', 'name' => 'Slots', 'status' => 'active', 'rounds' => $rounds, 'stake' => $rounds * 10, 'payout' => 0, 'products' => []];
}

test('a tester sees their own rounds for every game, not another tester\'s', function () {
    $empty = ['games' => ['total' => 0, '2_players' => 0, '3_players' => 0, '4_players' => 0], 'tournament' => ['total' => 0], 'jackpots' => ['total' => 0]];
    Http::fake(fn ($request) => Http::response(['data' => playedByGameResponse($empty, [slotsEntry($request['customer_id'] === 11 ? 3737 : 5252)])], 200));

    $this->actingAs(dashboardUser('Tester', 11));
    Livewire::test(MyGamesPlayedStatsWidget::class)->assertSee('Slots')->assertSee('3,737')->assertDontSee('5,252');

    $this->actingAs(dashboardUser('Tester', 22));
    Livewire::test(MyGamesPlayedStatsWidget::class)->assertSee('5,252')->assertDontSee('3,737');
});

test('a tester without a linked kadi account is told to ask an admin, and no api call is made', function () {
    $this->actingAs(dashboardUser('Tester'));

    Livewire::test(MyGamesPlayedStatsWidget::class)->assertSee('Not linked');
    Http::assertNothingSent();
});

test('admins see each tester\'s rounds per game for the chosen day', function () {
    $tester = dashboardUser('Tester', 11);
    $today = TesterGameStat::factory()->create(['user_id' => $tester->id, 'date' => now('Africa/Nairobi')->toDateString(), 'rounds' => 9]);
    $yesterday = TesterGameStat::factory()->create(['user_id' => $tester->id, 'date' => now('Africa/Nairobi')->subDay()->toDateString(), 'rounds' => 4]);
    $idle = TesterGameStat::factory()->create(['user_id' => $tester->id, 'game_code' => 'jet', 'game_name' => 'Jet Man', 'date' => now('Africa/Nairobi')->toDateString(), 'rounds' => 0]);

    $this->actingAs(dashboardUser('Admin'));

    Livewire::test(TesterGameActivityTableWidget::class)
        ->call('loadTable')
        ->assertCanSeeTableRecords([$today])
        ->assertCanNotSeeTableRecords([$yesterday, $idle]);
});

test('only admins can see the tester game activity table', function (string $role, bool $canView) {
    $this->actingAs(dashboardUser($role));

    expect(TesterGameActivityTableWidget::canView())->toBe($canView);
})->with([['Admin', true], ['Super Admin', true], ['Tester', false], ['Player', false]]);

test('the dashboard reuses the stats the hourly payout run fetched instead of calling kadi api again', function () {
    $empty = ['games' => ['total' => 0, '2_players' => 0, '3_players' => 0, '4_players' => 0], 'tournament' => ['total' => 0], 'jackpots' => ['total' => 0]];
    Http::fake(['*/stats/customers/played-by-game' => Http::response(['data' => playedByGameResponse($empty, [slotsEntry(4141)])], 200)]);
    $tester = dashboardUser('Tester', 11);
    $tester->wallet->update(['balance' => 0]);

    $this->artisan('payouts:process-daily')->assertSuccessful();
    Http::assertSentCount(1);

    $this->actingAs($tester);
    Livewire::test(MyGamesPlayedStatsWidget::class)->assertSee('4,141');
    Http::assertSentCount(1);
});

test('the dashboard does not call kadi api when the outbound budget has no spare capacity', function () {
    foreach (range(1, 12) as $ignored) {
        RateLimiter::hit('kadi-api-outbound', 60);
    }

    $this->actingAs(dashboardUser('Tester', 11));

    Livewire::test(MyGamesPlayedStatsWidget::class)->assertSee('Updating');
    Http::assertNothingSent();
});
