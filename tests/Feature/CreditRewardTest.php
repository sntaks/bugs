<?php

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Filament\Resources\Wallets\Pages\EditWallet;
use App\Models\PayoutBudget;
use App\Models\User;
use App\Models\Wallet;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function rewardWallet(): Wallet
{
    Notification::fake();
    $tester = User::factory()->create(['status' => 'active']);
    $tester->assignRole('Tester');
    $tester->wallet->update(['balance' => 0, 'available_balance' => 0, 'total_earned' => 0, 'daily_earned' => 0]);

    return $tester->wallet->fresh();
}

function editWalletAsAdmin(Wallet $wallet)
{
    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole('Admin');
    Filament::setCurrentPanel('admin');
    test()->actingAs($admin);

    return Livewire::test(EditWallet::class, ['record' => $wallet->getRouteKey()]);
}

test('an admin credits a reward to the wallet and the payout budget pays for it', function () {
    $wallet = rewardWallet();
    PayoutBudget::query()->firstOrFail()->update(['cap' => 1000, 'spent' => 0]);

    editWalletAsAdmin($wallet)
        ->callAction('credit_reward', ['amount' => 150, 'reason' => 'Top tester of the week'])
        ->assertHasNoFormErrors();

    $wallet->refresh();
    expect((float) $wallet->balance)->toBe(150.0)
        ->and((float) $wallet->available_balance)->toBe(150.0)
        ->and((float) $wallet->total_earned)->toBe(150.0)
        ->and((float) $wallet->daily_earned)->toBe(0.0)
        ->and((float) PayoutBudget::query()->value('spent'))->toBe(150.0);

    $this->assertDatabaseHas('transactions', [
        'wallet_id' => $wallet->id,
        'type' => TransactionType::PAYOUT->value,
        'status' => TransactionStatus::COMPLETED->value,
        'amount' => 150,
        'description' => 'Top tester of the week',
    ]);
});

test('a reward the remaining budget cannot fully cover is refused and nothing moves', function () {
    $wallet = rewardWallet();
    PayoutBudget::query()->firstOrFail()->update(['cap' => 100, 'spent' => 60]);

    editWalletAsAdmin($wallet)
        ->callAction('credit_reward', ['amount' => 50, 'reason' => 'Bonus']);

    expect((float) $wallet->fresh()->balance)->toBe(0.0)
        ->and((float) PayoutBudget::query()->value('spent'))->toBe(60.0);
    $this->assertDatabaseMissing('transactions', ['wallet_id' => $wallet->id]);
});
