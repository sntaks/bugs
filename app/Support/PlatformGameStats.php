<?php

namespace App\Support;

use App\Facades\KadiApi;
use App\Services\GameApiService;
use Illuminate\Support\Facades\Cache;

/**
 * Today's activity across the whole platform, one entry per game in the KadiApi catalogue.
 * Non-Kadi games come from KadiApi's per-product stats; Kadi keeps its 2/3/4-player,
 * tournament and jackpot split from the played stats.
 */
class PlatformGameStats
{
    /** KadiApi slots kept free for background jobs when the admin dashboard needs fresh figures. */
    private const DASHBOARD_RESERVE = 5;

    /**
     * @return array{total_rounds: int, total_stake: float, games: list<array{code: string, name: string, rounds: int, stake: float, payout: float|null, breakdown?: array<string, mixed>}>}|null
     *                                                                                                                                                                                            Null when nothing is cached and KadiApi has no spare capacity.
     */
    public static function today(): ?array
    {
        $key = 'platform_game_stats_'.now('Africa/Nairobi')->toDateString();
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        if (! KadiApi::hasCapacity(self::DASHBOARD_RESERVE)) {
            return null;
        }

        $stats = self::build(
            Cache::remember('kadiapi_game_catalogue', now()->addHour(), fn (): array => KadiApi::get('games')),
            KadiApi::get('stats/games', ['period' => 'today'])['by_product'] ?? [],
            Cache::remember('gms_dashboard_stats', 120, fn (): array => app(GameApiService::class)->getDashboardStats())['played'] ?? [],
        );

        Cache::put($key, $stats, 120);

        return $stats;
    }

    /**
     * @param  list<array<string, mixed>>  $catalogue  KadiApi games (code, name, sort_order).
     * @param  list<array<string, mixed>>  $products  KadiApi per-product rows (game, bets, turnover, payouts).
     * @param  array<string, mixed>  $kadiPlayed  KadiApi played stats (games, tournament, jackpots).
     * @return array{total_rounds: int, total_stake: float, games: list<array<string, mixed>>}
     */
    public static function build(array $catalogue, array $products, array $kadiPlayed): array
    {
        $byGame = collect($products)->groupBy('game');

        $games = collect($catalogue)
            ->sortBy('sort_order')
            ->map(function (array $game) use ($byGame, $kadiPlayed): array {
                $rows = $byGame->get($game['code'], collect());
                $entry = [
                    'code' => $game['code'],
                    'name' => $game['name'],
                    'rounds' => (int) $rows->sum('bets'),
                    'stake' => round((float) $rows->sum('turnover'), 2),
                    'payout' => $rows->every(fn (array $row): bool => $row['payouts'] === null) ? null : round((float) $rows->sum('payouts'), 2),
                ];

                if ($game['code'] === 'kadi') {
                    $entry['breakdown'] = $kadiPlayed;
                    $entry['rounds'] = (int) (($kadiPlayed['games']['total'] ?? 0) + ($kadiPlayed['tournament']['total'] ?? 0) + ($kadiPlayed['jackpots']['total'] ?? 0));
                }

                return $entry;
            })
            ->values()
            ->all();

        return [
            'total_rounds' => array_sum(array_column($games, 'rounds')),
            'total_stake' => round(array_sum(array_column($games, 'stake')), 2),
            'games' => $games,
        ];
    }
}
