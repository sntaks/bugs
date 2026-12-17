<?php

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        Http::preventStrayRequests();
        $this->seed(RoleSeeder::class);
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * A KadiApi played-by-game response: Kadi's breakdown plus any other games' entries.
 *
 * @param  array<string, mixed>  $kadiBreakdown
 * @param  list<array<string, mixed>>  $otherGames
 * @return array<string, mixed>
 */
function playedByGameResponse(array $kadiBreakdown, array $otherGames = []): array
{
    $kadi = [
        'code' => 'kadi', 'name' => 'Kadi', 'status' => 'active',
        'rounds' => $kadiBreakdown['total'] ?? (($kadiBreakdown['games']['total'] ?? 0) + ($kadiBreakdown['tournament']['total'] ?? 0) + ($kadiBreakdown['jackpots']['total'] ?? 0)),
        'stake' => 0, 'payout' => null, 'products' => [], 'breakdown' => $kadiBreakdown,
    ];
    $games = [$kadi, ...$otherGames];

    return ['total_rounds' => array_sum(array_column($games, 'rounds')), 'games' => $games];
}
