<?php

namespace App\Models\ShareManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Database\Factories\ShareManagement\ShareOutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['group_id', 'financial_cycle_id', 'share_out_number', 'calculation_date', 'settings', 'cutoff_date', 'payout_date', 'computed_surplus', 'reserve_amount', 'undistributed_profit', 'total_capital_carried', 'blockers', 'fingerprint', 'total_savings', 'total_other_entitlements', 'total_shared_income', 'undistributed_income', 'total_share_value', 'total_interest_income', 'total_other_income', 'total_fine_income', 'total_expenses', 'distributable_profit', 'total_distributable', 'total_payout', 'rounding_difference', 'status', 'calculated_by', 'approved_by', 'approved_at', 'completed_at', 'payout_status', 'posted_by', 'posted_at', 'approved_snapshot', 'discrepancies', 'reversed_by', 'reversed_at', 'reversal_reason'])]
class ShareOut extends Model
{
    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'payout_status' => 'unpaid',
    ];

    /** @use HasFactory<ShareOutFactory> */
    use HasFactory;

    /** Not calculated, or the preview went out of date. */
    public const DRAFT = 'draft';

    /** Calculated from the records as they are. */
    public const PREVIEWED = 'previewed';

    /** Figures frozen; nothing recorded in the ledgers yet. */
    public const APPROVED = 'approved';

    /** Share returns and deductions recorded; members can be paid. */
    public const POSTED = 'posted';

    /** A posted share out that was undone; kept for the record. */
    public const REVERSED = 'reversed';

    public const UNPAID = 'unpaid';

    public const PARTIAL = 'partial';

    public const PAID = 'paid';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'calculation_date' => 'date',
            'settings' => 'array',
            'blockers' => 'array',
            'cutoff_date' => 'date',
            'payout_date' => 'date',
            'computed_surplus' => 'decimal:2',
            'reserve_amount' => 'decimal:2',
            'undistributed_profit' => 'decimal:2',
            'total_capital_carried' => 'decimal:2',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
            'approved_snapshot' => 'array',
            'discrepancies' => 'array',
            'completed_at' => 'datetime',
            'total_savings' => 'decimal:2',
            'total_other_entitlements' => 'decimal:2',
            'total_shared_income' => 'decimal:2',
            'undistributed_income' => 'decimal:2',
            'total_share_value' => 'decimal:2',
            'total_interest_income' => 'decimal:2',
            'total_other_income' => 'decimal:2',
            'total_fine_income' => 'decimal:2',
            'total_expenses' => 'decimal:2',
            'distributable_profit' => 'decimal:2',
            'total_distributable' => 'decimal:2',
            'total_payout' => 'decimal:2',
            'rounding_difference' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return BelongsTo<FinancialCycle, $this>
     */
    public function financialCycle(): BelongsTo
    {
        return $this->belongsTo(FinancialCycle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function calculator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * @return HasManyThrough<ShareOutPayment, MemberShareOut, $this>
     */
    public function shareOutPayments(): HasManyThrough
    {
        return $this->hasManyThrough(ShareOutPayment::class, MemberShareOut::class);
    }

    /**
     * @return HasMany<MemberShareOut, $this>
     */
    public function memberShareOuts(): HasMany
    {
        return $this->hasMany(MemberShareOut::class);
    }

    /**
     * @return HasMany<ShareOutEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ShareOutEvent::class);
    }

    /**
     * Whether it can still be recalculated or deleted.
     */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::DRAFT, self::PREVIEWED], true);
    }

    public function record(string $action, User $user, ?string $note = null): void
    {
        $this->events()->create(['user_id' => $user->id, 'action' => $action, 'note' => $note]);
    }

    /**
     * Track how far a posted share out has been paid.
     */
    public function refreshPayoutStatus(): void
    {
        if ($this->status !== self::POSTED) {
            return;
        }

        $status = match (true) {
            ! $this->memberShareOuts()->where('status', '!=', MemberShareOut::PAID)->exists() => self::PAID,
            $this->memberShareOuts()->where('amount_paid', '>', 0)->exists() => self::PARTIAL,
            default => self::UNPAID,
        };

        $this->update(['payout_status' => $status, 'completed_at' => $status === self::PAID ? ($this->completed_at ?? now()) : null]);
    }
}
