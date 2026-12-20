<?php

namespace App\Filament\Resources\Wallets\Actions;

use App\Models\PayoutBudget;
use App\Models\Wallet;
use App\Services\PayoutBudgetService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/**
 * Credits an ad-hoc reward to a wallet through the payout budget, all or nothing.
 */
class CreditRewardAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'credit_reward';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Credit Reward')
            ->icon('hugeicons-money-receive-square')
            ->color('success')
            ->modalHeading(fn (Wallet $record): string => "Credit a reward to {$record->user->name}")
            ->modalDescription('The amount is added to the wallet balance and charged to the payout budget.')
            ->modalSubmitActionLabel('Credit Reward')
            ->visible(fn (): bool => (bool) auth()->user()?->isAdmin())
            ->schema([
                TextInput::make('amount')
                    ->label('Amount')
                    ->prefix('Ksh.')
                    ->numeric()
                    ->minValue(1)
                    ->required(),
                TextInput::make('reason')
                    ->label('Reason')
                    ->maxLength(255)
                    ->required(),
            ])
            ->action(function (Wallet $record, array $data, PayoutBudgetService $budget): void {
                $amount = round((float) $data['amount'], 2);

                $credited = DB::transaction(function () use ($record, $amount, $data, $budget): float {
                    $wallet = Wallet::query()->lockForUpdate()->findOrFail($record->id);
                    $remaining = PayoutBudget::query()->lockForUpdate()->firstOrFail()->remaining();

                    if ($remaining < $amount) {
                        Notification::make()
                            ->title('Reward Not Credited')
                            ->body('Not enough payout budget left: KES '.number_format($remaining, 2).' remaining, KES '.number_format($amount, 2).' needed.')
                            ->danger()
                            ->send();

                        return 0.0;
                    }

                    return $budget->credit($wallet, $amount, description: $data['reason']);
                });

                if ($credited <= 0) {
                    return;
                }

                Notification::make()
                    ->title('Reward Credited')
                    ->body('KES '.number_format($credited, 2)." credited to {$record->user->name}.")
                    ->success()
                    ->send();
            });
    }
}
