<?php

namespace App\Filament\Widgets;

use App\Services\PayoutBudgetService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PayoutBudgetStatsWidget extends BaseWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 0;

    protected ?string $heading = 'Payout Budget';

    public static function canView(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    protected function getStats(): array
    {
        $budget = app(PayoutBudgetService::class)->current();
        $usedPercent = (float) $budget->cap > 0 ? round((float) $budget->spent / (float) $budget->cap * 100, 1) : 100.0;

        return [
            Stat::make('Budget Cap', 'KES '.number_format((float) $budget->cap, 2))
                ->description('Total for game payouts and bug rewards')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary'),

            Stat::make('Credited', 'KES '.number_format((float) $budget->spent, 2))
                ->description("{$usedPercent}% of the cap used")
                ->descriptionIcon('heroicon-m-chart-pie')
                ->color($budget->warned_at ? 'warning' : 'success'),

            Stat::make('Remaining', 'KES '.number_format($budget->remaining(), 2))
                ->description($budget->isExhausted() ? 'Credits stopped' : 'Available for new credits')
                ->descriptionIcon($budget->isExhausted() ? 'heroicon-m-pause-circle' : 'heroicon-m-play-circle')
                ->color($budget->isExhausted() ? 'danger' : 'success'),
        ];
    }
}
