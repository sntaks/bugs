<?php

namespace App\Support;

use App\Facades\KadiApi;
use Illuminate\Support\Facades\Cache;

/**
 * Today's per-game activity for one Kadi player, as KadiApi's played-by-game stats report it,
 * with the labels the dashboards show.
 */
class PlayerGameStats
{
    /**
     * KadiApi slots kept free for the hourly payout run when a dashboard wants live stats.
     */
    private const DASHBOARD_RESERVE = 5;

    /**
     * Today's games for a linked player. Served from what the hourly payout run last fetched when
     * available; otherwise fetched live (cached briefly) only if KadiApi capacity is to spare.
     *
     * @return list<array<string, mixed>>|null Null when no stats are cached and KadiApi is busy.
     */
    public static function today(int $linkedId): ?array
    {
        $key = self::cacheKey($linkedId, now('Africa/Nairobi')->toDateString());
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        if (! KadiApi::hasCapacity(self::DASHBOARD_RESERVE)) {
            return null;
        }

        $games = KadiApi::getPlayerGameStats($linkedId, now('Africa/Nairobi')->toDateString())['games'] ?? [];
        Cache::put($key, $games, 120);

        return $games;
    }

    /**
     * Keep what the payout run fetched so dashboards can show it without calling KadiApi again.
     *
     * @param  list<array<string, mixed>>  $games
     */
    public static function remember(int $linkedId, string $date, array $games): void
    {
        Cache::put(self::cacheKey($linkedId, $date), $games, now()->addHour());
    }

    private static function cacheKey(int $linkedId, string $date): string
    {
        return "player_game_stats_{$linkedId}_{$date}";
    }

    /**
     * The line under a game's round count: Kadi's 2P/3P/4P, tournament and jackpot split, or the stake for other games.
     *
     * @param  array<string, mixed>  $game
     */
    public static function detail(array $game): string
    {
        if (isset($game['breakdown'])) {
            $kadi = $game['breakdown'];

            return sprintf(
                '2P %d · 3P %d · 4P %d · Tournaments %d · Jackpots %d',
                $kadi['games']['2_players'] ?? 0,
                $kadi['games']['3_players'] ?? 0,
                $kadi['games']['4_players'] ?? 0,
                $kadi['tournament']['total'] ?? 0,
                $kadi['jackpots']['total'] ?? 0,
            );
        }

        return 'Staked KES '.number_format((float) ($game['stake'] ?? 0), 2);
    }
}
