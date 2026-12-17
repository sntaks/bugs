<?php

namespace App\Filament\Actions;

use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Notifications\WithdrawalApprovedNotification;
use App\Notifications\WithdrawalRejectedNotification;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ApproveWithdrawalAction extends Action
{
    public static function make(?string $name = null): static
    {
        return parent::make($name);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Review Txn')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('warning')
            ->slideOver()
            ->modalWidth('md')
            ->visible(fn (Transaction $record): bool => auth()->user()->isAdmin() && $record->type->value === 'withdraw' && $record->status === TransactionStatus::PENDING_APPROVAL)
            ->fillForm(function (Transaction $record): array {
                $withdraw = $record->withdraw;

                return [
                    'transaction_id' => $record->id,
                    'withdraw_id' => $withdraw?->id,
                    'user_name' => $record->wallet->user->name ?? 'Unknown',
                    'amount' => $record->amount,
                    'phone' => $withdraw?->phone ?? '-',
                    'wallet_balance' => $record->wallet->balance ?? 0,
                    'daily_games_played' => $record->wallet->daily_games_played ?? 0,
                    'action' => null,
                    'rejection_reason' => null,
                ];
            })
            ->schema([
                Hidden::make('transaction_id'),
                Hidden::make('withdraw_id'),
                Section::make('Withdrawal Details')
                    ->schema([
                        TextInput::make('user_name')
                            ->label('Tester')
                            ->readonly()
                            ->prefixIcon(Heroicon::OutlinedUser)
                            ->prefixIconColor('primary'),
                        TextInput::make('amount')
                            ->label('Amount (KES)')
                            ->readonly()
                            ->numeric()
                            ->prefix('KES')
                            ->prefixIcon(Heroicon::OutlinedCurrencyDollar)
                            ->prefixIconColor('primary'),
                        TextInput::make('phone')
                            ->label('M-Pesa Phone')
                            ->readonly()
                            ->prefixIcon(Heroicon::OutlinedPhone)
                            ->prefixIconColor('primary'),
                        TextInput::make('wallet_balance')
                            ->label('Current Wallet Balance')
                            ->readonly()
                            ->numeric()
                            ->prefix('KES')
                            ->prefixIcon(Heroicon::OutlinedWallet)
                            ->prefixIconColor('primary'),
                        TextInput::make('daily_games_played')
                            ->label('Games Played Today')
                            ->readonly()
                            ->prefixIcon(Heroicon::OutlinedCalculator)
                            ->prefixIconColor('primary'),
                    ]),
                Section::make('Decision')
                    ->schema([
                        Select::make('action')
                            ->label('Action')
                            ->options([
                                'approve' => 'Approve',
                                'reject' => 'Reject',
                            ])
                            ->native(false)
                            ->required()
                            ->live(),
                        Textarea::make('rejection_reason')
                            ->label('Rejection Reason')
                            ->required()
                            ->visible(fn (Get $get): bool => $get('action') === 'reject')
                            ->placeholder('Enter reason for rejection'),
                    ]),
            ])
            ->action(function (array $data, Transaction $record, $livewire): void {
                $withdraw = $record->withdraw;

                if (! $withdraw) {
                    Notification::make()
                        ->title('Error')
                        ->body('Withdrawal record not found.')
                        ->danger()
                        ->send();

                    return;
                }

                $applied = $data['action'] === 'approve'
                    ? $withdraw->approve(auth()->id())
                    : $withdraw->reject(auth()->id(), $data['rejection_reason']);

                if (! $applied) {
                    Notification::make()
                        ->title('Already Decided')
                        ->body('This withdrawal was already approved or rejected.')
                        ->warning()
                        ->send();

                    $livewire->resetTable();

                    return;
                }

                $tester = $withdraw->wallet->user;

                if ($data['action'] === 'approve') {
                    $tester?->notify(new WithdrawalApprovedNotification($withdraw));

                    Notification::make()
                        ->title('Withdrawal Approved')
                        ->body("KES {$withdraw->amount} withdrawal for {$tester?->name} has been approved.")
                        ->success()
                        ->send();
                } else {
                    $tester?->notify(new WithdrawalRejectedNotification($withdraw, $data['rejection_reason']));

                    Notification::make()
                        ->title('Withdrawal Rejected')
                        ->body("KES {$withdraw->amount} withdrawal for {$tester?->name} has been rejected.")
                        ->danger()
                        ->send();
                }

                $livewire->resetTable();
            });
    }
}
