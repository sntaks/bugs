<?php

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\MpesaApiException;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Withdraw;
use App\Services\MpesaService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\mock;

/**
 * A tester with KES 500, of which 200 is reserved by a withdrawal request awaiting approval,
 * mirroring what WithdrawAction leaves behind.
 */
function requestedWithdrawal(float $amount = 200): Withdraw
{
    $tester = User::factory()->create();
    $tester->assignRole('Tester');
    $tester->wallet->update([
        'balance' => 500,
        'available_balance' => 500 - $amount,
        'pending_balance' => $amount,
    ]);

    Transaction::query()->create([
        'wallet_id' => $tester->wallet->id,
        'user_id' => $tester->id,
        'type' => TransactionType::WITHDRAW,
        'amount' => $amount,
    ]);

    return Withdraw::query()->where('wallet_id', $tester->wallet->id)->sole();
}

function approvedWithdrawal(): Withdraw
{
    $withdraw = requestedWithdrawal();
    $withdraw->approve(adminId());

    return $withdraw;
}

function processingWithdrawal(string $conversationId = 'AG_123'): Withdraw
{
    $withdraw = approvedWithdrawal();
    $withdraw->markProcessing();
    $withdraw->update(['conversation_id' => $conversationId]);

    return $withdraw;
}

function adminId(): int
{
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    return $admin->id;
}

function walletAmounts(Withdraw $withdraw): array
{
    $wallet = $withdraw->wallet->fresh();

    return [(float) $wallet->balance, (float) $wallet->available_balance, (float) $wallet->pending_balance];
}

function b2cResult(string $conversationId, int $resultCode, string $transactionId = 'TX1'): array
{
    return ['Result' => [
        'ConversationID' => $conversationId,
        'ResultCode' => $resultCode,
        'ResultDesc' => $resultCode === 0 ? 'Success' : 'Insufficient funds',
        'TransactionID' => $transactionId,
    ]];
}

beforeEach(function () {
    Http::preventStrayRequests();
    config(['mpesa.callback_token' => 'cb-secret']);
});

test('approving moves the reserved amount out of the wallet once, even if approved twice', function () {
    $withdraw = requestedWithdrawal();

    expect($withdraw->approve(adminId()))->toBeTrue()
        ->and($withdraw->approve(adminId()))->toBeFalse()
        ->and(walletAmounts($withdraw))->toBe([300.0, 300.0, 0.0])
        ->and($withdraw->status)->toBe(TransactionStatus::PENDING)
        ->and($withdraw->transaction->fresh()->status)->toBe(TransactionStatus::PENDING);
});

test('rejecting returns the reserved amount to the available balance', function () {
    $withdraw = requestedWithdrawal();

    expect($withdraw->reject(adminId(), 'Suspicious'))->toBeTrue()
        ->and(walletAmounts($withdraw))->toBe([500.0, 500.0, 0.0])
        ->and($withdraw->status)->toBe(TransactionStatus::FAILED)
        ->and($withdraw->approve(adminId()))->toBeFalse();
});

test('a callback without the secret token is not found and changes nothing', function (string $url) {
    $withdraw = processingWithdrawal();

    $this->postJson($url, b2cResult('AG_123', 1))->assertNotFound();

    expect($withdraw->fresh()->status)->toBe(TransactionStatus::PROCESSING)
        ->and(walletAmounts($withdraw))->toBe([300.0, 300.0, 0.0]);
})->with(['/result', '/result/wrong-token']);

test('a success callback completes the withdrawal and its transaction', function () {
    $withdraw = processingWithdrawal();

    $this->postJson('/result/cb-secret', b2cResult('AG_123', 0, 'QK1'))
        ->assertOk()
        ->assertJson(['ResultCode' => 0]);

    $withdraw->refresh();
    expect($withdraw->status)->toBe(TransactionStatus::COMPLETED)
        ->and($withdraw->transaction_ref)->toBe('QK1')
        ->and($withdraw->transaction->status)->toBe(TransactionStatus::COMPLETED)
        ->and(walletAmounts($withdraw))->toBe([300.0, 300.0, 0.0]);
});

test('a failure callback refunds the withdrawable balance once, however often it is sent', function () {
    Notification::fake();
    $withdraw = processingWithdrawal();

    $this->postJson('/result/cb-secret', b2cResult('AG_123', 1))->assertOk();
    $this->postJson('/result/cb-secret', b2cResult('AG_123', 1))->assertOk();

    expect($withdraw->fresh()->status)->toBe(TransactionStatus::FAILED)
        ->and($withdraw->transaction->fresh()->status)->toBe(TransactionStatus::FAILED)
        ->and(walletAmounts($withdraw))->toBe([500.0, 500.0, 0.0]);
});

test('a failure callback after a completed withdrawal does not refund it', function () {
    $withdraw = processingWithdrawal();

    $this->postJson('/result/cb-secret', b2cResult('AG_123', 0))->assertOk();
    $this->postJson('/result/cb-secret', b2cResult('AG_123', 1))->assertOk();

    expect($withdraw->fresh()->status)->toBe(TransactionStatus::COMPLETED)
        ->and(walletAmounts($withdraw))->toBe([300.0, 300.0, 0.0]);
});

test('the sender submits an approved withdrawal and records the conversation id', function () {
    Notification::fake();
    $withdraw = approvedWithdrawal();

    mock(MpesaService::class)->shouldReceive('b2c')->once()
        ->andReturn(['ResponseCode' => '0', 'ResponseDescription' => 'Accepted', 'ConversationID' => 'AG_999']);

    $this->artisan('withdrawals:process-pending')->assertSuccessful();

    $withdraw->refresh();
    expect($withdraw->status)->toBe(TransactionStatus::PROCESSING)
        ->and($withdraw->conversation_id)->toBe('AG_999')
        ->and(walletAmounts($withdraw))->toBe([300.0, 300.0, 0.0]);
});

test('the sender fails and refunds a withdrawal when the m-pesa request errors', function () {
    Notification::fake();
    $withdraw = approvedWithdrawal();

    mock(MpesaService::class)->shouldReceive('b2c')->once()
        ->andThrow(new MpesaApiException('Gateway timeout', 504));

    $this->artisan('withdrawals:process-pending')->assertSuccessful();

    $withdraw->refresh();
    expect($withdraw->status)->toBe(TransactionStatus::FAILED)
        ->and($withdraw->failure_reason)->toBe('Gateway timeout')
        ->and(walletAmounts($withdraw))->toBe([500.0, 500.0, 0.0]);
});

test('the sender fails and refunds a withdrawal that m-pesa does not accept', function () {
    Notification::fake();
    $withdraw = approvedWithdrawal();

    mock(MpesaService::class)->shouldReceive('b2c')->once()
        ->andReturn(['ResponseCode' => '2001', 'ResponseDescription' => 'Invalid initiator']);

    $this->artisan('withdrawals:process-pending')->assertSuccessful();

    expect($withdraw->fresh()->status)->toBe(TransactionStatus::FAILED)
        ->and(walletAmounts($withdraw))->toBe([500.0, 500.0, 0.0]);
});

test('the sender refunds a withdrawal with cents instead of truncating it', function () {
    Notification::fake();
    $withdraw = requestedWithdrawal(150.50);
    $withdraw->approve(adminId());

    mock(MpesaService::class)->shouldNotReceive('b2c');

    $this->artisan('withdrawals:process-pending')->assertSuccessful();

    expect($withdraw->fresh()->status)->toBe(TransactionStatus::FAILED)
        ->and(walletAmounts($withdraw))->toBe([500.0, 500.0, 0.0]);
});

test('requests awaiting approval or payment count toward the daily withdrawal limit', function () {
    $withdraw = requestedWithdrawal();
    $wallet = $withdraw->wallet->fresh();
    $wallet->update(['daily_withdrawal_limit' => 300]);

    $eligibility = app(WalletService::class)->canWithdraw($wallet, 150);

    expect($eligibility['can_withdraw'])->toBeFalse()
        ->and($eligibility['reasons'])->toBe(['Daily withdrawal limit exceeded']);
});

test('rejected requests do not count toward the daily withdrawal limit', function () {
    $withdraw = requestedWithdrawal();
    $withdraw->reject(adminId(), 'No');
    $wallet = $withdraw->wallet->fresh();
    $wallet->update(['daily_withdrawal_limit' => 300]);

    expect(app(WalletService::class)->canWithdraw($wallet, 150)['can_withdraw'])->toBeTrue();
});
