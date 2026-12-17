<?php

namespace App\Filament\Widgets;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Collection;

class PayoutHistoryChartWidget extends ChartWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 8;

    protected ?string $heading = 'Credits Last 30 Days';

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $today = CarbonImmutable::today('Africa/Nairobi');
        $days = collect(range(29, 0))->map(fn (int $ago): CarbonImmutable => $today->subDays($ago));

        $totals = Transaction::query()
            ->selectRaw('DATE(created_at) as day, bug_id is not null as is_bug, SUM(amount) as total')
            ->where('type', TransactionType::PAYOUT)
            ->where('status', TransactionStatus::COMPLETED)
            ->where('created_at', '>=', $days->first()->startOfDay())
            ->groupBy('day', 'is_bug')
            ->get();

        $series = fn (bool $isBug): array => $days->map(
            fn (CarbonImmutable $day): float => round((float) $this->sumFor($totals, $day, $isBug), 2)
        )->all();

        return [
            'datasets' => [
                ['label' => 'Game payouts', 'data' => $series(false)],
                ['label' => 'Bug rewards', 'data' => $series(true)],
            ],
            'labels' => $days->map(fn (CarbonImmutable $day): string => $day->format('M j'))->all(),
        ];
    }

    /**
     * @param  Collection<int, Transaction>  $totals
     */
    private function sumFor(Collection $totals, CarbonImmutable $day, bool $isBug): float|int|string
    {
        return $totals->first(
            fn (Transaction $row): bool => $row->getAttribute('day') === $day->toDateString() && (bool) $row->getAttribute('is_bug') === $isBug
        )?->getAttribute('total') ?? 0;
    }
}
