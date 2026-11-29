<?php

namespace App\Models\ShareManagement;

use App\Models\PaymentManagement\Contribution;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\PaymentTransaction;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use App\Models\UserManagement\User;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['group_id', 'financial_cycle_id', 'group_member_id', 'contribution_id', 'source_transaction_id', 'member_share_out_id', 'payment_method_id', 'reason', 'transaction_number', 'transaction_type', 'number_of_shares', 'price_per_share', 'total_amount', 'transaction_date', 'period_start', 'status', 'reference', 'approved_by'])]
class MemberShareTransaction extends Model
{
    public const PURCHASE = 'purchase';

    /** Shares a member gave back for the money paid for them. */
    public const RETURN = 'return';

    /** A purchase, or what was left of it, cancelled because it was recorded by mistake. */
    public const REVERSAL = 'reversal';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'period_start' => 'date',
            'price_per_share' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    /**
     * Approved transactions that make up shareholdings: purchases add shares, returns and reversals take them away.
     *
     * @param  Builder<MemberShareTransaction>  $query
     */
    #[Scope]
    protected function holdings(Builder $query): void
    {
        $query->where('status', 'approved')->whereIn('transaction_type', [self::PURCHASE, self::RETURN, self::REVERSAL]);
    }

    /**
     * 1 when the transaction adds shares, -1 when it takes them away.
     */
    public function sign(): int
    {
        return $this->transaction_type === self::PURCHASE ? 1 : -1;
    }

    /**
     * A column as a signed value, for summing net holdings in the database.
     */
    public static function signed(string $column): Expression
    {
        return DB::raw("case when transaction_type = 'purchase' then {$column} else -{$column} end");
    }

    /**
     * The returns and reversals that took shares off this purchase.
     *
     * @return HasMany<MemberShareTransaction, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(self::class, 'source_transaction_id')->where('status', 'approved');
    }

    /**
     * @return MorphMany<PaymentTransaction, $this>
     */
    public function paymentTransactions(): MorphMany
    {
        return $this->morphMany(PaymentTransaction::class, 'reference');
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
     * @return BelongsTo<GroupMember, $this>
     */
    public function groupMember(): BelongsTo
    {
        return $this->belongsTo(GroupMember::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * The contribution that records the money paid for these shares.
     *
     * @return BelongsTo<Contribution, $this>
     */
    public function contribution(): BelongsTo
    {
        return $this->belongsTo(Contribution::class);
    }
}
