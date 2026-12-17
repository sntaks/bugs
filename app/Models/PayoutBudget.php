<?php

namespace App\Models;

use App\Traits\Auditable;
use Database\Factories\PayoutBudgetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The single program-wide budget for tester credits (game payouts and bug rewards).
 */
class PayoutBudget extends Model
{
    /** @use HasFactory<PayoutBudgetFactory> */
    use Auditable, HasFactory;

    public const WARNING_RATIO = 0.8;

    protected $fillable = [
        'cap',
        'spent',
        'warned_at',
        'reached_at',
    ];

    protected function casts(): array
    {
        return [
            'cap' => 'decimal:2',
            'spent' => 'decimal:2',
            'warned_at' => 'datetime',
            'reached_at' => 'datetime',
        ];
    }

    public function remaining(): float
    {
        return max(0.0, round((float) $this->cap - (float) $this->spent, 2));
    }

    public function isExhausted(): bool
    {
        return $this->remaining() <= 0;
    }
}
