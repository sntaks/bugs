<?php

namespace App\Models;

use App\Enums\BugStatus;
use App\Exceptions\BugPaymentException;
use App\Services\PayoutBudgetService;
use App\Traits\Auditable;
use Carbon\Carbon;
use Database\Factories\BugFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Kirschbaum\Commentions\Contracts\Commentable;
use Kirschbaum\Commentions\HasComments;
use Kirschbaum\Commentions\RenderableComment;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Bug extends Model implements Commentable, HasMedia
{
    /** @use HasFactory<BugFactory> */
    use Auditable, HasComments, HasFactory, InteractsWithMedia, SoftDeletes;

    protected $table = 'bugs';

    protected function casts(): array
    {
        return [
            'status' => BugStatus::class,
            'paid_at' => 'datetime',
            'ai_last_used_at' => 'datetime',
            'base_amount' => 'decimal:2',
            'final_amount' => 'decimal:2',
            'is_paid' => 'boolean',
            'reward_confirmed_at' => 'datetime',
        ];
    }

    public function hasAiUsesRemaining(): bool
    {
        return $this->ai_uses < 2;
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function severity(): BelongsTo
    {
        return $this->belongsTo(Severity::class);
    }

    /**
     * Get the labels associated with the bug.
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'bug_labels')
            ->withPivot('added_by', 'created_at')
            ->withTimestamps();
    }

    /**
     * Get the users who added labels associated with the bug.
     */
    public function labelAdditions(): HasMany
    {
        return $this->hasMany(BugLabel::class);
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Bug::class, 'duplicate_of_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    /** Attachments live on the private disk and are only served through temporary signed links. */
    public const ATTACHMENT_DISK = 'local';

    public const ATTACHMENT_MAX_FILES = 5;

    public const ATTACHMENT_MAX_SIZE_KB = 20480;

    /**
     * @var list<string>
     */
    public const ATTACHMENT_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'video/mp4', 'video/quicktime', 'video/x-msvideo', 'video/x-ms-wmv',
    ];

    /**
     * Statuses in which a bug has been accepted and its reward may be paid.
     *
     * @var array<int, BugStatus>
     */
    public const PAYABLE_STATUSES = [BugStatus::VALIDATED, BugStatus::FIXED, BugStatus::CLOSED];

    public function isPayable(): bool
    {
        return ! $this->is_paid
            && $this->reward_confirmed_at !== null
            && in_array($this->status, self::PAYABLE_STATUSES, true);
    }

    /**
     * Pay the reward in full to the reporter's wallet, once, from the payout budget.
     *
     * @throws BugPaymentException
     */
    public function markPaid(PayoutBudgetService $budget): float
    {
        return DB::transaction(function () use ($budget): float {
            $bug = self::query()->lockForUpdate()->findOrFail($this->id);

            if (! $bug->isPayable()) {
                throw new BugPaymentException("Bug #{$bug->bug_no} is already paid, or has not been accepted with a confirmed reward yet.");
            }

            $wallet = Wallet::query()->where('user_id', $bug->reporter_id)->lockForUpdate()->first();

            if (! $wallet) {
                throw new BugPaymentException("The reporter of bug #{$bug->bug_no} has no wallet.");
            }

            $amount = (float) $bug->final_amount;
            $remaining = PayoutBudget::query()->lockForUpdate()->firstOrFail()->remaining();

            if ($amount <= 0 || $remaining < $amount) {
                throw new BugPaymentException('Not enough payout budget left: KES '.number_format($remaining, 2).' remaining, KES '.number_format($amount, 2).' needed.');
            }

            $budget->credit($wallet, $amount, bugId: $bug->id);

            $bug->update([
                'status' => BugStatus::PAID,
                'is_paid' => true,
                'paid_at' => now(),
                'duplicate_of_id' => null,
            ]);

            $this->refresh();

            return $amount;
        });
    }

    /**
     * The reward the category and severity suggest, kept within the category's range.
     */
    public function suggestedReward(): float
    {
        return $this->category->suggestedReward($this->severity);
    }

    public function getBaseAmount(): float
    {
        $category = $this->category;

        return $category->base_min_amount;
    }

    public function getFinalAmount(): float
    {
        $category = $this->category;
        $severity = $this->severity;

        return $category->base_min_amount + ($severity->multiplier * $category->base_min_amount);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments')
            ->useDisk(self::ATTACHMENT_DISK)
            ->acceptsMimeTypes(self::ATTACHMENT_TYPES);
    }

    public function getComments(?int $limit = null): Collection
    {
        $statusHistory = $this->auditLogs()
            ->where('event', 'updated')
            ->whereNotNull('new_values->status')
            ->with('user')
            ->get()
            ->map(function (AuditLog $log) {
                $oldStatus = BugStatus::tryFrom($log->old_values['status'] ?? '')?->getLabel() ?? ($log->old_values['status'] ?? 'Unknown');
                $newStatus = BugStatus::tryFrom($log->new_values['status'] ?? '')?->getLabel() ?? ($log->new_values['status'] ?? 'Unknown');

                return new RenderableComment(
                    id: $log->id,
                    authorName: $log->user?->name ?? 'System',
                    body: sprintf('Status changed from <strong>%s</strong> to <strong>%s</strong>', $oldStatus, $newStatus),
                    createdAt: Carbon::parse($log->created_at),
                );
            });

        $comments = $this->comments()->latest()->with('author')->get();

        $mergedCollection = $statusHistory->merge($comments)
            ->sortByDesc(fn ($item) => $item->getCreatedAt())
            ->values();

        if ($limit) {
            return $mergedCollection->take($limit);
        }

        return $mergedCollection;
    }
}
