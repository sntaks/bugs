<?php

namespace App\Filament\Widgets;

use App\Support\PlatformGameStats;
use App\Support\PlayerGameStats;
use Filament\Notifications\Notification;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Log;
use Throwable;

class GameStatsWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected ?string $pollingInterval = '300s';

    protected ?string $heading = 'Games Played Today Summary';

    protected ?string $description = 'Every Kadi Kings game across all players today (test accounts excluded).';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function getStats(): array
    {
        try {
            $stats = PlatformGameStats::today();
        } catch (Throwable $e) {
            Log::error('Platform game stats failed', ['error' => $e->getMessage()]);
            Notification::make()
                ->title('Game stats unavailable')
                ->body('Could not reach the games server. Try again in a few minutes.')
                ->warning()
                ->send();

            return [];
        }

        if ($stats === null) {
            return [
                Stat::make('Games Played', 'Updating')
                    ->description('The games server is busy. Figures will show in a few minutes.')
                    ->descriptionIcon('heroicon-m-clock')
                    ->color('gray'),
            ];
        }

        $cards = [
            Stat::make('All Games', number_format($stats['total_rounds']).' rounds')
                ->description('Staked KES '.number_format($stats['total_stake'], 2).' today')
                ->descriptionIcon('heroicon-m-trophy')
                ->color('primary'),
        ];

        foreach ($stats['games'] as $game) {
            $cards[] = Stat::make($game['name'], number_format($game['rounds']).' rounds')
                ->description(isset($game['breakdown']) ? PlayerGameStats::detail($game) : $this->moneyLine($game))
                ->descriptionIcon($game['code'] === 'kadi' ? 'heroicon-m-banknotes' : 'heroicon-m-play-circle')
                ->color($game['rounds'] > 0 ? 'success' : 'gray');
        }

        return $cards;
    }

    /**
     * @param  array{stake: float, payout: float|null}  $game
     */
    private function moneyLine(array $game): string
    {
        $line = 'Staked KES '.number_format($game['stake'], 2);

        return $game['payout'] === null ? $line : $line.' · Paid KES '.number_format($game['payout'], 2);
    }
}
