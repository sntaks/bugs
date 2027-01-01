<?php

use App\Filament\Pages\AccountsList;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Models\Account;
use App\Models\User;
use App\Services\GameApiService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

/**
 * @param  list<int>  $ids
 * @return list<array<string, mixed>>
 */
function customerRows(array $ids, int $status = Account::STATUS_ACTIVE): array
{
    return array_map(fn (int $id): array => [
        'id' => $id,
        'name' => "Customer {$id}",
        'account_no' => "A{$id}",
        'phone_no' => '254700000000',
        'wallet_id' => $id + 100,
        'balance' => 10,
        'status' => $status,
    ], $ids);
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin);
});

test('a wallet edit reaches the customer it was opened for after the list changes', function () {
    $api = $this->mock(GameApiService::class);
    $api->shouldReceive('listCustomers')->andReturn(customerRows([1, 2, 3, 4]));
    $api->shouldReceive('updateCustomerWallet')->once()->with(3, 777.0)->andReturn([]);
    Cache::put('customers_list', customerRows([1, 2, 3]), 300);

    $page = Livewire::test(ListAccounts::class);
    $rowKey = $page->instance()->getTableRecords()->firstWhere('id', 3)['__key'];
    $page->mountAction(TestAction::make('editWallet')->table($rowKey));
    Cache::forget('customers_list');

    $page->fillForm(['balance' => 777])->callMountedAction()->assertNotified('Wallet updated');
});

test('hiding and unhiding reach the customer they were opened for after the list changes', function (string $action, int $from, int $to) {
    $api = $this->mock(GameApiService::class);
    $api->shouldReceive('listCustomers')->andReturn(customerRows([1, 2, 3, 4], $from));
    $api->shouldReceive('updateCustomer')->once()->with(3, ['status' => $to])->andReturn([]);
    Cache::put('customers_list', customerRows([1, 2, 3], $from), 300);

    $page = Livewire::test(ListAccounts::class);
    $rowKey = $page->instance()->getTableRecords()->firstWhere('id', 3)['__key'];
    $page->mountAction(TestAction::make($action)->table($rowKey));
    Cache::forget('customers_list');

    $page->callMountedAction();
})->with([
    ['hide', Account::STATUS_ACTIVE, Account::STATUS_HIDDEN],
    ['unhide', Account::STATUS_HIDDEN, Account::STATUS_ACTIVE],
]);

test('nothing is sent when the customer is no longer in the list', function () {
    $api = $this->mock(GameApiService::class);
    $api->shouldReceive('listCustomers')->andReturn(customerRows([1, 2, 4]));
    $api->shouldNotReceive('updateCustomerWallet');
    Cache::put('customers_list', customerRows([1, 2, 3]), 300);

    $page = Livewire::test(ListAccounts::class);
    $rowKey = $page->instance()->getTableRecords()->firstWhere('id', 3)['__key'];
    $page->mountAction(TestAction::make('editWallet')->table($rowKey));
    Cache::forget('customers_list');

    $page->call('callMountedAction');
});

test('a row on the accounts list keeps meaning the same customer after the list changes', function () {
    Cache::put('kadi_accounts', collect(customerRows([2, 3])), 300);
    $rowKey = Livewire::test(AccountsList::class)->instance()->getTableRecords()->firstWhere('id', 3)['__key'];

    Cache::put('kadi_accounts', collect(customerRows([1, 2, 3])), 300);

    expect(Livewire::test(AccountsList::class)->instance()->getTableRecord($rowKey)['id'])->toBe(3);
});
