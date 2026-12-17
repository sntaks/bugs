<?php

namespace App\Filament\Widgets;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\TesterGameStat;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Collection;

class MyActivityChartWidget extends ChartWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 5;

    protected ?string $heading = 'My Last 30 Days';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['Tester', 'Player']) ?? false;
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $userId = auth()->id();
        $days = $this->days();
        $from = $days->first()->startOfDay();

        /** @var Collection<string, float|int|string> $earned */
        $earned = Transaction::query()
            ->selectRaw('DATE(created_at) as day, SUM(amount) as total')
            ->where('user_id', $userId)
            ->where('type', TransactionType::PAYOUT)
            ->where('status', TransactionStatus::COMPLETED)
            ->where('created_at', '>=', $from)
            ->groupBy('day')
            ->pluck('total', 'day');

        /** @var Collection<string, float|int|string> $rounds */
        $rounds = TesterGameStat::query()
            ->selectRaw('DATE(date) as day, SUM(rounds) as total')
            ->where('user_id', $userId)
            ->whereDate('date', '>=', $from->toDateString())
            ->groupBy('day')
            ->pluck('total', 'day');

        return [
            'datasets' => [
                [
                    'label' => 'Earned (KES)',
                    'data' => $days->map(fn (CarbonImmutable $day): float => round((float) ($earned[$day->toDateString()] ?? 0), 2))->all(),
                ],
                [
                    'label' => 'Rounds played',
                    'data' => $days->map(fn (CarbonImmutable $day): int => (int) ($rounds[$day->toDateString()] ?? 0))->all(),
                ],
            ],
            'labels' => $days->map(fn (CarbonImmutable $day): string => $day->format('M j'))->all(),
        ];
    }

    /**
     * @return Collection<int, CarbonImmutable>
     */
    private function days(): Collection
    {
        $today = CarbonImmutable::today('Africa/Nairobi');

        return collect(range(29, 0))->map(fn (int $ago): CarbonImmutable => $today->subDays($ago));
    }
}
