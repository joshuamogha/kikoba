<?php

namespace App\Models\ShareManagement;

use App\Models\LoanManagement\Loan;
use App\Models\UserManagement\GroupMember;
use Database\Factories\ShareManagement\MemberShareOutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['share_out_id', 'group_member_id', 'total_savings', 'number_of_shares', 'share_value', 'capital_carried', 'profit_weight', 'blocked_reason', 'breakdown', 'profit_amount', 'other_entitlements', 'shared_income', 'outstanding_loan', 'loan_deduction', 'outstanding_fines', 'fine_deduction', 'other_deductions', 'net_payable', 'payout_amount', 'amount_paid', 'status', 'paid_at'])]
class MemberShareOut extends Model
{
    /** @use HasFactory<MemberShareOutFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const PARTIAL = 'partial';

    public const PAID = 'paid';

    /**
     * Why this member cannot be paid right now, or null. Where loans must be repaid first, the entitlement is kept but held back
     * while the member still owes on a loan given up to the cutoff.
     */
    public function payoutBlock(ShareOut $shareOut): ?string
    {
        if (($shareOut->settings['loan_policy'] ?? null) !== 'require_repayment') {
            return null;
        }

        $owed = Loan::query()
            ->where('group_id', $shareOut->group_id)
            ->where('group_member_id', $this->group_member_id)
            ->whereDate('disbursement_date', '<=', $shareOut->cutoff_date)
            ->sum('outstanding_balance');

        return $owed > 0 ? 'The loan of '.number_format((float) $owed, 2).' must be repaid before payout.' : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'total_savings' => 'decimal:2',
            'share_value' => 'decimal:2',
            'capital_carried' => 'decimal:2',
            'breakdown' => 'array',
            'profit_amount' => 'decimal:2',
            'other_entitlements' => 'decimal:2',
            'shared_income' => 'decimal:2',
            'outstanding_loan' => 'decimal:2',
            'loan_deduction' => 'decimal:2',
            'outstanding_fines' => 'decimal:2',
            'fine_deduction' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'net_payable' => 'decimal:2',
            'payout_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ShareOut, $this>
     */
    public function shareOut(): BelongsTo
    {
        return $this->belongsTo(ShareOut::class);
    }

    /**
     * @return BelongsTo<GroupMember, $this>
     */
    public function groupMember(): BelongsTo
    {
        return $this->belongsTo(GroupMember::class);
    }

    /**
     * @return HasMany<ShareOutPayment, $this>
     */
    public function shareOutPayments(): HasMany
    {
        return $this->hasMany(ShareOutPayment::class);
    }
}
