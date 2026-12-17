<?php

namespace App\Filament\Actions;

use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Notifications\WithdrawalFailedNotification;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Lets a Super Admin settle a withdrawal M-Pesa never confirmed, after checking the M-Pesa portal.
 */
class ResolveStuckWithdrawalAction extends Action
{
    public static function make(?string $name = 'resolve_stuck_withdrawal'): static
    {
        return parent::make($name);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Resolve Withdrawal')
            ->icon(Heroicon::OutlinedExclamationTriangle)
            ->color('danger')
            ->slideOver()
            ->modalWidth('md')
            ->modalDescription('Check this payment in the M-Pesa portal first. Mark it completed only if M-Pesa paid it; failing it refunds the tester.')
            ->visible(fn (Transaction $record): bool => (auth()->user()?->isSuperAdmin() ?? false)
                && $record->withdraw?->status === TransactionStatus::PROCESSING)
            ->schema([
                Select::make('outcome')
                    ->label('What did M-Pesa do?')
                    ->options([
                        'completed' => 'Paid the tester',
                        'failed' => 'Did not pay (fail and refund)',
                    ])
                    ->native(false)
                    ->required()
                    ->live(),
                TextInput::make('receipt')
                    ->label('M-Pesa receipt number')
                    ->required(fn (Get $get): bool => $get('outcome') === 'completed')
                    ->visible(fn (Get $get): bool => $get('outcome') === 'completed')
                    ->maxLength(50),
                Textarea::make('reason')
                    ->label('Why it failed')
                    ->required(fn (Get $get): bool => $get('outcome') === 'failed')
                    ->visible(fn (Get $get): bool => $get('outcome') === 'failed')
                    ->maxLength(250),
            ])
            ->action(function (array $data, Transaction $record): void {
                $withdraw = $record->withdraw;

                $applied = $data['outcome'] === 'completed'
                    ? $withdraw->markCompleted($data['receipt'])
                    : $withdraw->markFailedAndRefund($data['reason']);

                if (! $applied) {
                    Notification::make()->title('Already settled')->body('This withdrawal is no longer processing.')->warning()->send();

                    return;
                }

                if ($data['outcome'] === 'failed') {
                    $withdraw->wallet->user?->notify(new WithdrawalFailedNotification($withdraw));
                }

                Notification::make()
                    ->title($data['outcome'] === 'completed' ? 'Withdrawal marked completed' : 'Withdrawal failed and refunded')
                    ->success()
                    ->send();
            });
    }
}
