<?php

namespace App\Models\SettingManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\FinePayment;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use App\Models\UserManagement\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['group_id', 'financial_cycle_id', 'group_member_id', 'fine_type_id', 'fine_number', 'reason', 'fine_date', 'due_date', 'amount', 'amount_paid', 'balance', 'status', 'issued_by', 'approved_by', 'waiver_reason'])]
class MemberFine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fine_date' => 'date',
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance' => 'decimal:2',
        ];
    }

    /**
     * Add a payment to what has been paid, and update the balance and status to match.
     */
    public function applyPayment(string|float $amount): void
    {
        $paid = Money::cents($this->amount_paid) + Money::cents($amount);
        $balance = max(0, Money::cents($this->amount) - $paid);

        $this->update(['amount_paid' => Money::decimal($paid), 'balance' => Money::decimal($balance), 'status' => $balance === 0 ? 'paid' : 'partial']);
    }

    /**
     * Take back a payment that was reversed. A fine waived since then stays waived.
     */
    public function reversePayment(string|float $amount): void
    {
        $paid = max(0, Money::cents($this->amount_paid) - Money::cents($amount));

        $this->update([
            'amount_paid' => Money::decimal($paid),
            ...($this->status === 'waived' ? [] : ['balance' => Money::decimal(Money::cents($this->amount) - $paid), 'status' => $paid === 0 ? 'pending' : 'partial']),
        ]);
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
     * @return BelongsTo<FineType, $this>
     */
    public function fineType(): BelongsTo
    {
        return $this->belongsTo(FineType::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<FinePayment, $this>
     */
    public function finePayments(): HasMany
    {
        return $this->hasMany(FinePayment::class);
    }
}
