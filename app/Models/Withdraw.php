<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Traits\Auditable;
use Closure;
use Database\Factories\WithdrawFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Withdraw extends Model
{
    /** @use HasFactory<WithdrawFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'withdraws';

    protected $fillable = [
        'wallet_id',
        'transaction_id',
        'phone',
        'amount',
        'balance',
        'status',
        'response_code',
        'response_message',
        'conversation_id',
        'transaction_ref',
        'failure_reason',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'originator_conversation_id',
        'sent_at',
        'status_query_conversation_id',
        'status_checked_at',
        'status_check_count',
        'flagged_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance' => 'decimal:2',
        'status' => TransactionStatus::class,
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'status_checked_at' => 'datetime',
        'flagged_at' => 'datetime',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Approve a request awaiting approval: move the reserved amount out of the wallet and queue it for M-Pesa.
     * Returns false when the request was already decided, so a second approval never debits twice.
     */
    public function approve(int $adminId): bool
    {
        return $this->transitionLocked([TransactionStatus::PENDING_APPROVAL], function (self $withdraw, Wallet $wallet) use ($adminId): void {
            $wallet->decrement('balance', (float) $withdraw->amount);
            $wallet->decrement('pending_balance', (float) $withdraw->amount);

            $withdraw->update([
                'approved_by' => $adminId,
                'approved_at' => now(),
                'status' => TransactionStatus::PENDING,
            ]);
            $withdraw->transaction->update(['status' => TransactionStatus::PENDING]);
        });
    }

    /**
     * Reject a request awaiting approval and release the reserved amount back to the available balance.
     */
    public function reject(int $adminId, string $reason): bool
    {
        return $this->transitionLocked([TransactionStatus::PENDING_APPROVAL], function (self $withdraw, Wallet $wallet) use ($adminId, $reason): void {
            $wallet->increment('available_balance', (float) $withdraw->amount);
            $wallet->decrement('pending_balance', (float) $withdraw->amount);

            $withdraw->update([
                'approved_by' => $adminId,
                'rejection_reason' => $reason,
                'status' => TransactionStatus::FAILED,
            ]);
            $withdraw->transaction->update(['status' => TransactionStatus::FAILED]);
        });
    }

    /**
     * Claim an approved withdrawal for sending, so no other run sends it again.
     */
    public function markProcessing(): bool
    {
        return $this->transitionLocked([TransactionStatus::PENDING], function (self $withdraw): void {
            $withdraw->update(['status' => TransactionStatus::PROCESSING, 'sent_at' => now()]);
        });
    }

    /**
     * Record M-Pesa's confirmation. Only a withdrawal still being processed can complete.
     */
    public function markCompleted(?string $transactionRef): bool
    {
        return $this->transitionLocked([TransactionStatus::PROCESSING], function (self $withdraw) use ($transactionRef): void {
            $withdraw->update([
                'status' => TransactionStatus::COMPLETED,
                'transaction_ref' => $transactionRef,
            ]);
            $withdraw->transaction->update(['status' => TransactionStatus::COMPLETED]);
        });
    }

    /**
     * Fail an approved withdrawal that M-Pesa did not pay, and return the money to the withdrawable balance.
     * Only one failure is ever applied, so a repeated callback cannot refund twice.
     */
    public function markFailedAndRefund(string $reason): bool
    {
        return $this->transitionLocked([TransactionStatus::PENDING, TransactionStatus::PROCESSING], function (self $withdraw, Wallet $wallet) use ($reason): void {
            $wallet->increment('balance', (float) $withdraw->amount);
            $wallet->increment('available_balance', (float) $withdraw->amount);

            $withdraw->update([
                'status' => TransactionStatus::FAILED,
                'failure_reason' => Str::limit($reason, 250),
            ]);
            $withdraw->transaction->update(['status' => TransactionStatus::FAILED]);
        });
    }

    /**
     * Run a status change with the withdrawal and its wallet locked, only when the current status is allowed.
     *
     * @param  array<int, TransactionStatus>  $allowedStatuses
     * @param  Closure(self, Wallet): void  $change
     */
    private function transitionLocked(array $allowedStatuses, Closure $change): bool
    {
        $applied = DB::transaction(function () use ($allowedStatuses, $change): bool {
            $withdraw = self::query()->lockForUpdate()->find($this->id);

            if (! $withdraw || ! in_array($withdraw->status, $allowedStatuses, true)) {
                return false;
            }

            $wallet = Wallet::query()->lockForUpdate()->findOrFail($withdraw->wallet_id);
            $change($withdraw, $wallet);

            return true;
        });

        $this->refresh();

        return $applied;
    }
}
