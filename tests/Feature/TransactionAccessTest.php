<?php

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;

function userWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user->fresh('wallet');
}

function ownWithdrawal(User $user): Transaction
{
    return Transaction::factory()->create([
        'wallet_id' => $user->wallet->id,
        'user_id' => $user->id,
        'type' => TransactionType::PAYOUT,
        'status' => TransactionStatus::COMPLETED,
        'amount' => 100,
    ]);
}

test('testers and players cannot create, update or delete transactions', function (string $role) {
    $user = userWithRole($role);
    $transaction = ownWithdrawal($user);

    expect($user->can('create', Transaction::class))->toBeFalse()
        ->and($user->can('update', $transaction))->toBeFalse()
        ->and($user->can('delete', $transaction))->toBeFalse()
        ->and($user->can('view', $transaction))->toBeTrue();
})->with(['Tester', 'Player']);

test('admins can create, update and delete transactions', function (string $role) {
    $admin = userWithRole($role);
    $transaction = ownWithdrawal(userWithRole('Tester'));

    expect($admin->can('create', Transaction::class))->toBeTrue()
        ->and($admin->can('update', $transaction))->toBeTrue()
        ->and($admin->can('delete', $transaction))->toBeTrue();
})->with(['Admin', 'Super Admin']);

test('a tester cannot open the edit page of their own transaction', function () {
    $tester = userWithRole('Tester');
    $transaction = ownWithdrawal($tester);

    $this->actingAs($tester)
        ->get("/console/transactions/{$transaction->id}/edit")
        ->assertForbidden();
});

test('a tester cannot open the create transaction page', function () {
    $this->actingAs(userWithRole('Tester'))
        ->get('/console/transactions/create')
        ->assertForbidden();
});
