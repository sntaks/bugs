<?php

namespace App\Filament\Resources\Bugs\Actions;

use App\Enums\BugStatus;
use App\Models\Bug;
use App\Models\Category;
use App\Models\Severity;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Triage: an admin confirms the category and severity and sets the reward within the category's range.
 */
class AcceptBugAction extends Action
{
    public const ACCEPTABLE_STATUSES = [BugStatus::SUBMITTED, BugStatus::TRIAGED, BugStatus::UNDER_REVIEW];

    public static function make(?string $name = 'accept_bug'): static
    {
        return parent::make($name);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Accept & Set Reward')
            ->color('success')
            ->modalHeading('Accept bug and set reward')
            ->modalDescription('The tester\'s category and severity are a suggestion. Confirm them, then set the reward within the category\'s range.')
            ->visible(fn (?Bug $bug): bool => $bug !== null
                && (auth()->user()?->isAdmin() ?? false)
                && ! $bug->is_paid
                && in_array($bug->status, self::ACCEPTABLE_STATUSES, true))
            ->fillForm(fn (Bug $record): array => [
                'category_id' => $record->category_id,
                'severity_id' => $record->severity_id,
                'final_amount' => $record->suggestedReward(),
            ])
            ->schema([
                Select::make('category_id')
                    ->label('Category')
                    ->options(fn (): array => Category::query()->where('is_active', true)->pluck('name', 'id')->all())
                    ->native(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $set('final_amount', self::suggest($get('category_id'), $get('severity_id')))),
                Select::make('severity_id')
                    ->label('Severity')
                    ->options(fn (): array => Severity::query()->where('is_active', true)->pluck('name', 'id')->all())
                    ->native(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $set('final_amount', self::suggest($get('category_id'), $get('severity_id')))),
                TextInput::make('final_amount')
                    ->label('Reward (KES)')
                    ->numeric()
                    ->required()
                    ->prefix('KES')
                    ->helperText(function (Get $get): string {
                        $category = Category::query()->find($get('category_id'));

                        return $category
                            ? 'Allowed for '.$category->name.': KES '.number_format((float) $category->base_min_amount, 2).' to '.number_format((float) $category->base_max_amount, 2).'.'
                            : 'Choose a category first.';
                    })
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $category = Category::query()->find($get('category_id'));

                        if ($category && ((float) $value < (float) $category->base_min_amount || (float) $value > (float) $category->base_max_amount)) {
                            $fail('The reward must be between KES '.number_format((float) $category->base_min_amount, 2).' and '.number_format((float) $category->base_max_amount, 2).'.');
                        }
                    }),
            ])
            ->action(function (array $data, Bug $record): void {
                $category = Category::query()->findOrFail($data['category_id']);

                $record->update([
                    'category_id' => $category->id,
                    'severity_id' => $data['severity_id'],
                    'base_amount' => $category->base_min_amount,
                    'final_amount' => round((float) $data['final_amount'], 2),
                    'reward_confirmed_at' => now(),
                    'reward_confirmed_by' => auth()->id(),
                    'status' => BugStatus::VALIDATED,
                ]);

                Notification::make()
                    ->title('Bug accepted')
                    ->body("Bug #{$record->bug_no} is accepted with a reward of KES ".number_format((float) $record->final_amount, 2).'. Mark it paid when ready.')
                    ->success()
                    ->send();
            });
    }

    private static function suggest(mixed $categoryId, mixed $severityId): ?float
    {
        $category = Category::query()->find($categoryId);
        $severity = Severity::query()->find($severityId);

        if (! $category || ! $severity) {
            return null;
        }

        return $category->suggestedReward($severity);
    }
}
