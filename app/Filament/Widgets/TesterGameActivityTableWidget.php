<?php

namespace App\Filament\Widgets;

use App\Models\TesterGameStat;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class TesterGameActivityTableWidget extends BaseWidget
{
    protected static ?string $heading = 'Tester Game Activity';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 7;

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(TesterGameStat::query()->with('user')->where('rounds', '>', 0))
            ->description('Rounds per tester and game, refreshed by the hourly payout run. Only Kadi is paid.')
            ->defaultSort('rounds', 'desc')
            ->columns([
                TextColumn::make('user.name')
                    ->label('Tester')
                    ->searchable()
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('game_name')
                    ->label('Game')
                    ->badge()
                    ->color(fn (TesterGameStat $record): string => $record->game_code === 'kadi' ? 'success' : 'gray'),
                TextColumn::make('rounds')
                    ->numeric()
                    ->sortable()
                    ->alignEnd()
                    ->summarize(Sum::make()->label('Total')),
                TextColumn::make('stake')
                    ->money('KES')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('payout')
                    ->money('KES')
                    ->placeholder('—')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('date')
                    ->date()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->since()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('date')
                    ->schema([
                        DatePicker::make('date')
                            ->default(fn (): string => now('Africa/Nairobi')->toDateString())
                            ->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['date'] ?? null,
                        fn (Builder $query, string $date): Builder => $query->whereDate('date', Carbon::parse($date)->toDateString()),
                    ))
                    ->indicateUsing(fn (array $data): ?string => filled($data['date'] ?? null) ? 'Date: '.Carbon::parse($data['date'])->toFormattedDateString() : null),
                SelectFilter::make('game_code')
                    ->label('Game')
                    ->options(fn (): array => TesterGameStat::query()->distinct()->orderBy('game_name')->pluck('game_name', 'game_code')->all()),
            ]);
    }
}
