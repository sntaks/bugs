<?php

namespace App\Filament\Resources\Transactions\Pages;

use App\Filament\Resources\Transactions\Actions\WithdrawAction;
use App\Filament\Resources\Transactions\TransactionResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListTransactions extends ListRecords
{
    protected static string $resource = TransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            WithdrawAction::make('withdraw_action'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return TransactionResource::getWidgets();
    }

    public function getTabs(): array
    {
        return [
            'withdrawals' => Tab::make('Withdrawals')->query(fn ($query) => $query->where('type', 'withdraw')),
            'payouts' => Tab::make('Payouts')->query(fn ($query) => $query->where('type', 'payout')),
            null => Tab::make('All'),
        ];
    }
}
