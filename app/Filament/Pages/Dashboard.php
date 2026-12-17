<?php

namespace App\Filament\Pages;

use App\Services\PayoutBudgetService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label('Time Period')
                ->options([
                    'all_time' => 'All Time',
                    'today' => 'Today',
                    'this_week' => 'This Week',
                    'this_month' => 'This Month',
                ])
                ->visible(fn () => auth()->user()?->isSuperAdmin())
                ->default('all_time')
                ->selectablePlaceholder(false),
        ]);
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('payoutBudgetCap')
                ->label('Payout Budget')
                ->icon(Heroicon::OutlinedBanknotes)
                ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false)
                ->fillForm(fn (): array => ['cap' => (float) app(PayoutBudgetService::class)->current()->cap])
                ->schema([
                    TextInput::make('cap')
                        ->label('Budget cap (KES)')
                        ->helperText(fn (): string => 'Credited so far: KES '.number_format((float) app(PayoutBudgetService::class)->current()->spent, 2).'. The cap cannot go below this.')
                        ->numeric()
                        ->required()
                        ->minValue(fn (): float => (float) app(PayoutBudgetService::class)->current()->spent)
                        ->prefix('KES'),
                ])
                ->action(function (array $data): void {
                    app(PayoutBudgetService::class)->setCap((float) $data['cap']);

                    Notification::make()
                        ->title('Payout budget updated')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getColumns(): int|array
    {
        return [
            'md' => 2,
            'xl' => 3,
        ];
    }
}
