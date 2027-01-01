<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use App\Models\Account;
use App\Services\GameApiService;
use App\Support\ApiTablePaginator;
use App\Support\Format;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

class ListAccounts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = AccountResource::class;

    protected string $view = 'filament.resources.accounts.pages.list-accounts';

    public bool $apiError = false;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => ApiTablePaginator::make(
                response: $this->fetchRecords(),
                page: $page,
                perPage: $recordsPerPage,
                search: $search,
                searchKeys: ['name', 'email', 'phone_no'],
                sortColumn: $sortColumn ?? 'id',
                sortDirection: $sortDirection ?? 'desc',
            ))
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone_no')
                    ->label('Phone')
                    ->searchable()
                    ->formatStateUsing(fn ($state): string => Format::maskedPhone($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('balance')
                    ->label('Wallet Balance')
                    ->sortable()
                    ->formatStateUsing(fn ($state): string => Format::money($state)),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => (int) $state === Account::STATUS_ACTIVE ? 'Active' : 'Hidden')
                    ->color(fn ($state): string => (int) $state === Account::STATUS_ACTIVE ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('view')
                    ->tooltip('View Details')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (array $record): ?string => isset($record['id']) ? AccountResource::getUrl('view', ['record' => $record['id']]) : null),

                Action::make('editWallet')
                    ->authorize(fn (): bool => auth()->user()?->isAdmin() ?? false)
                    ->tooltip('Edit Wallet')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedWallet)
                    ->color('warning')
                    ->fillForm(fn (array $record): array => ['balance' => $record['balance'] ?? 0])
                    ->schema([
                        TextInput::make('balance')
                            ->label('Wallet Balance')
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->prefix('KES')
                            ->prefixIcon(Heroicon::OutlinedBanknotes)
                            ->prefixIconColor('warning'),
                    ])
                    ->action(function (array $data, array $record): void {
                        try {
                            app(GameApiService::class)->updateCustomerWallet($record['id'], (float) $data['balance']);
                            Cache::forget('customers_list');
                            Notification::make()->title('Wallet updated')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Failed to update wallet')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('hide')
                    ->authorize(fn (): bool => auth()->user()?->isAdmin() ?? false)
                    ->tooltip('Hide Profile')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (array $record): bool => ((int) ($record['status'] ?? Account::STATUS_ACTIVE)) === Account::STATUS_ACTIVE)
                    ->action(function (array $record): void {
                        try {
                            app(GameApiService::class)->updateCustomer($record['id'], ['status' => Account::STATUS_HIDDEN]);
                            Cache::forget('customers_list');
                            Notification::make()->title('Profile hidden')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Failed to hide profile')->body($e->getMessage())->danger()->send();
                        }
                    }),

                Action::make('unhide')
                    ->authorize(fn (): bool => auth()->user()?->isAdmin() ?? false)
                    ->tooltip('Unhide Profile')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedEye)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (array $record): bool => ((int) ($record['status'] ?? Account::STATUS_ACTIVE)) === Account::STATUS_HIDDEN)
                    ->action(function (array $record): void {
                        try {
                            app(GameApiService::class)->updateCustomer($record['id'], ['status' => Account::STATUS_ACTIVE]);
                            Cache::forget('customers_list');
                            Notification::make()->title('Profile unhidden')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Failed to unhide profile')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->emptyStateIcon('heroicon-o-user-group')
            ->emptyStateHeading(fn (): string => $this->apiError ? 'Customers unavailable' : 'No customers found')
            ->emptyStateDescription(fn (): string => $this->apiError
                ? 'The wallet API could not be reached. Refresh the page to try again.'
                : 'No customers have registered yet.')
            ->striped();
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function fetchRecords(): array
    {
        try {
            $records = Cache::remember('customers_list', 300, fn (): array => app(GameApiService::class)->listCustomers());
            $this->apiError = false;

            return collect($records)
                ->filter(fn ($item): bool => is_array($item) && isset($item['id']))
                ->map(fn (array $item): array => [...$item, '__key' => (string) $item['id']])
                ->values()
                ->all();
        } catch (\Throwable) {
            $this->apiError = true;

            return [];
        }
    }
}
