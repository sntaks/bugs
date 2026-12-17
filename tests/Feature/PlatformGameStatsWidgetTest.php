<?php

use App\Filament\Widgets\GameStatsWidget;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

function platformAdmin(): User
{
    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole('Admin');
    Filament::setCurrentPanel('admin');

    return $admin;
}

function fakePlatformStats(): void
{
    $catalogue = collect(['kadi' => 'Kadi', 'slots' => 'Slots', 'scratch' => 'Scratch Cards', 'roulette' => 'Roulette', 'jet' => 'Jet Man'])
        ->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name, 'status' => 'active', 'sort_order' => crc32($code) % 50, 'products' => []])
        ->values()->all();

    Http::fake([
        '*stats/games*' => Http::response(['success' => true, 'data' => ['by_product' => [
            ['product' => 'slots_honey', 'game' => 'slots', 'revenue_model' => 'house_banked', 'bets' => 1200, 'players' => 3, 'turnover' => 6000, 'payouts' => 5100],
            ['product' => 'slots_tiki', 'game' => 'slots', 'revenue_model' => 'house_banked', 'bets' => 345, 'players' => 2, 'turnover' => 1450, 'payouts' => 1200],
            ['product' => 'jet_classic', 'game' => 'jet', 'revenue_model' => 'house_banked', 'bets' => 27, 'players' => 3, 'turnover' => 270, 'payouts' => 193.98],
            ['product' => 'kadi_single', 'game' => 'kadi', 'revenue_model' => 'rake', 'bets' => 40, 'players' => 8, 'turnover' => 800, 'payouts' => null],
        ]]]),
        '*stats/played' => Http::response(['data' => [
            'total' => 23,
            'games' => ['total' => 20, '2_players' => 11, '3_players' => 6, '4_players' => 3],
            'tournament' => ['total' => 2, '3_rounds' => 2, '4_rounds' => 0, '5_rounds' => 0],
            'jackpots' => ['total' => 1, '13_rounds' => 1, '17_rounds' => 0, '21_rounds' => 0],
        ]]),
        '*stats/customers' => Http::response(['data' => []]),
        '*stats/income' => Http::response(['data' => []]),
        '*stats/purchases' => Http::response(['data' => []]),
        '*/games' => Http::response(['success' => true, 'data' => $catalogue]),
    ]);
}

test('the admin summary shows every game in the catalogue with its rounds and money for today', function () {
    fakePlatformStats();
    $this->actingAs(platformAdmin());

    Livewire::test(GameStatsWidget::class)
        ->assertSee('Slots')->assertSee('1,545 rounds')->assertSee('Staked KES 7,450.00 · Paid KES 6,300.00')
        ->assertSee('Jet Man')->assertSee('27 rounds')
        ->assertSee('Scratch Cards')->assertSee('Roulette')
        ->assertSee('Kadi')->assertSee('2P 11 · 3P 6 · 4P 3 · Tournaments 2 · Jackpots 1')
        ->assertSee('1,595 rounds');
});

test('the admin summary waits instead of calling kadi api when it has no spare capacity', function () {
    Http::fake();
    foreach (range(1, 12) as $ignored) {
        RateLimiter::hit('kadi-api-outbound', 60);
    }
    $this->actingAs(platformAdmin());

    Livewire::test(GameStatsWidget::class)->assertSee('Updating');
    Http::assertNothingSent();
});
