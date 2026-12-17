<?php

namespace App\Filament\Widgets;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\FraudFlag;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\Withdraw;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AdminWalletStatsWidget extends BaseWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    protected ?string $heading = 'Bugs Wallet & Transactions Summary';

    public static function canView(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    protected function getStats(): array
    {
        $totalBalance = (float) Wallet::sum('balance');
        $totalAvailable = (float) Wallet::sum('available_balance');
        $totalPending = (float) Wallet::sum('pending_balance');
        $totalWallets = Wallet::count();

        $completedPayouts = Transaction::where('type', TransactionType::PAYOUT)
            ->where('status', TransactionStatus::COMPLETED);

        $gamePayouts = (float) (clone $completedPayouts)->whereNull('bug_id')->sum('amount');
        $bugRewards = (float) (clone $completedPayouts)->whereNotNull('bug_id')->sum('amount');

        $completedWithdrawals = Withdraw::where('status', TransactionStatus::COMPLETED)
            ->sum('amount');

        $pendingWithdrawals = Withdraw::whereIn('status', [
            TransactionStatus::PENDING_APPROVAL,
            TransactionStatus::PENDING,
            TransactionStatus::PROCESSING,
        ])->count();

        $totalTransactions = Transaction::count();

        $openFraudFlags = FraudFlag::where('status', 'open')
            ->count();

        return [
            Stat::make('Total Wallet Balance', number_format($totalBalance, 2))
                ->description("{$totalWallets} active wallets")
                ->descriptionIcon('heroicon-m-wallet')
                ->color('primary'),

            Stat::make('Available Balance', number_format($totalAvailable, 2))
                ->description('Ready for withdrawal')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make('Pending Balance', number_format($totalPending, 2))
                ->description('Reserved by withdrawal requests awaiting approval')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Game Payouts', number_format($gamePayouts, 2))
                ->description('Credited for Kadi games played')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Bug Rewards', number_format($bugRewards, 2))
                ->description('Credited for paid bugs')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Total Withdrawals', number_format((float) $completedWithdrawals, 2))
                ->description('Completed tester withdrawals')
                ->descriptionIcon('heroicon-m-arrow-trending-down')
                ->color('info'),

            Stat::make('Pending Withdrawals', number_format($pendingWithdrawals))
                ->description('Awaiting approval or M-Pesa')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Open Fraud Flags', number_format($openFraudFlags))
                ->description('Requires investigation')
                ->descriptionIcon('heroicon-m-shield-exclamation')
                ->color($openFraudFlags > 0 ? 'danger' : 'success'),

            Stat::make('Total Transactions', number_format($totalTransactions))
                ->description('All-time transaction count')
                ->descriptionIcon('heroicon-m-arrows-right-left')
                ->color('gray'),
        ];
    }
}
