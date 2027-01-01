<?php

use App\Filament\Pages\AccountsList;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Resources\Bugs\Pages\ListBugs;
use App\Livewire\JackpotGamesTable;
use App\Livewire\SingleGamesTable;
use App\Livewire\TournamentGamesTable;
use App\Models\Bug;
use App\Models\FraudFlag;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SeveritySeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function consoleUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function fakeKadiCustomers(): void
{
    Http::fake(['*' => Http::response(['data' => [[
        'id' => 5,
        'name' => 'Customer',
        'account_no' => 'A1',
        'phone_no' => '254700000000',
        'wallet_id' => 77,
        'balance' => 10,
        'status' => 1,
    ]]])]);
}

dataset('admin-only pages', [
    '/console/accounts-list',
    '/console/accounts',
    '/console/accounts/5',
    '/console/fraud-flags',
    '/console/fraud-flags/create',
]);

test('testers and players are refused before any customer data is fetched', function (string $role, string $url) {
    fakeKadiCustomers();

    $this->actingAs(consoleUser($role))->get($url)->assertForbidden();

    Http::assertNothingSent();
})->with(['Tester', 'Player'])->with('admin-only pages');

test('admins can open customer and fraud pages', function (string $role, string $url) {
    fakeKadiCustomers();

    $this->actingAs(consoleUser($role))->get($url)->assertOk();
})->with(['Admin', 'Super Admin'])->with('admin-only pages');

test('testers and players cannot edit a fraud flag', function (string $role) {
    $this->seed([CategorySeeder::class, SeveritySeeder::class]);
    $user = consoleUser($role);
    $flag = FraudFlag::factory()->create();

    $this->actingAs($user)->get("/console/fraud-flags/{$flag->getRouteKey()}/edit")->assertForbidden();
})->with(['Tester', 'Player']);

test('a demoted admin cannot change a customer from a page that is still open', function (string $page, string $action) {
    fakeKadiCustomers();
    $user = consoleUser('Admin');
    $this->actingAs($user);

    $component = Livewire::test($page);
    $recordKey = $component->instance()->getTableRecordKey($component->instance()->getTableRecords()->first());
    $user->syncRoles(['Tester']);

    $component->call('mountAction', $action, [], ['table' => true, 'recordKey' => $recordKey])->assertForbidden();

    Http::assertNotSent(fn ($request): bool => $request->method() !== 'GET');
})->with([
    [AccountsList::class, 'kadi_wallet'],
    [ListAccounts::class, 'editWallet'],
    [ListAccounts::class, 'hide'],
]);

test('a demoted admin cannot keep reading customer games', function (string $table) {
    fakeKadiCustomers();
    $user = consoleUser('Admin');
    $this->actingAs($user);

    $component = Livewire::test($table, ['customerId' => 5]);
    $user->syncRoles(['Tester']);

    $component->call('nextPage')->assertForbidden();
})->with([SingleGamesTable::class, JackpotGamesTable::class, TournamentGamesTable::class]);

test('only admins can bulk delete bugs', function () {
    $this->seed([CategorySeeder::class, SeveritySeeder::class]);
    $tester = consoleUser('Tester');
    $bug = Bug::factory()->create(['reporter_id' => $tester->id]);
    $bulkDelete = TestAction::make('delete')->table()->bulk();

    $this->actingAs($tester);
    Livewire::test(ListBugs::class)
        ->assertCanSeeTableRecords([$bug])
        ->selectTableRecords([$bug->getKey()])
        ->assertActionHidden($bulkDelete);

    $this->actingAs(consoleUser('Admin'));
    Livewire::test(ListBugs::class)
        ->selectTableRecords([$bug->getKey()])
        ->assertActionVisible($bulkDelete);
});

test('only admins can bulk restore bugs', function (string $role, bool $allowed) {
    expect(consoleUser($role)->can('restoreAny', Bug::class))->toBe($allowed);
})->with([['Tester', false], ['Player', false], ['Admin', true], ['Super Admin', true]]);

test('the public cannot register', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Stranger',
        'email' => 'stranger@example.com',
        'phone' => '254712345678',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertNotFound();

    $this->assertDatabaseMissing('users', ['email' => 'stranger@example.com']);
});
