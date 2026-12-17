<?php

namespace App\Filament\Widgets;

use App\Support\PlayerGameStats;
use Filament\Notifications\Notification;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Log;
use Throwable;

class MyGamesPlayedStatsWidget extends BaseWidget
{
    protected ?string $pollingInterval = '300s';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    protected ?string $heading = 'Games Played Today';

    protected ?string $description = 'Every Kadi Kings game you played today. Only Kadi games earn tester payouts.';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['Tester', 'Player']) ?? false;
    }

    protected function getStats(): array
    {
        $linkedId = auth()->user()?->linked_id;

        if ($linkedId === null) {
            return [
                Stat::make('Kadi Account', 'Not linked')
                    ->description('Ask an admin to link your Kadi Kings account to see your games.')
                    ->descriptionIcon('heroicon-m-link')
                    ->color('gray'),
            ];
        }

        try {
            $games = PlayerGameStats::today($linkedId);
        } catch (Throwable $e) {
            Log::error("Kadi API player {$linkedId} game stats failed", ['error' => $e->getMessage()]);
            Notification::make()
                ->title('Game stats unavailable')
                ->body('Could not reach the games server. Try again in a few minutes.')
                ->warning()
                ->send();

            return [];
        }

        if ($games === null) {
            return [
                Stat::make('Games Played', 'Updating')
                    ->description('The games server is busy. Your stats will show in a few minutes.')
                    ->descriptionIcon('heroicon-m-clock')
                    ->color('gray'),
            ];
        }

        $stats = [
            Stat::make('All Games', number_format(array_sum(array_column($games, 'rounds'))))
                ->description('Rounds played today')
                ->descriptionIcon('heroicon-m-trophy')
                ->color('primary'),
        ];

        foreach ($games as $game) {
            $stats[] = Stat::make($game['name'], number_format((int) $game['rounds']))
                ->description(PlayerGameStats::detail($game))
                ->descriptionIcon($game['code'] === 'kadi' ? 'heroicon-m-banknotes' : 'heroicon-m-play-circle')
                ->color($game['rounds'] > 0 ? 'success' : 'gray');
        }

        return $stats;
    }
}
