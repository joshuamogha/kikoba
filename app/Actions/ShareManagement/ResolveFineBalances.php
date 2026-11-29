<?php

namespace App\Actions\ShareManagement;

use App\Models\SettingManagement\MemberFine;
use App\Models\UserManagement\Group;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ResolveFineBalances
{
    /**
     * What each of the group's fines still owed at the end of the cutoff date, oldest fine first, whichever cycle it was issued
     * in. The balance counts approved payments dated up to the cutoff, and is never more than the fine owes today, so that
     * deducting it cannot overpay it. Waived fines and fines that owe nothing are left out.
     *
     * @return Collection<int, array{fine: MemberFine, balance: int}> balances in cents
     */
    public function handle(Group $group, Carbon $cutoff, bool $lock = false): Collection
    {
        $date = $cutoff->toDateString();

        return $group->memberFines()
            ->where('status', '!=', 'waived')
            ->whereDate('fine_date', '<=', $date)
            ->withSum(['finePayments as paid_by_cutoff' => fn ($query) => $query->where('status', 'approved')->whereDate('payment_date', '<=', $date)], 'amount')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('fine_date')
            ->orderBy('id')
            ->get()
            ->map(function (MemberFine $fine): array {
                $atCutoff = Money::cents($fine->amount) - Money::cents($fine->paid_by_cutoff);

                return ['fine' => $fine, 'balance' => max(0, min($atCutoff, Money::cents($fine->balance)))];
            })
            ->filter(fn (array $row) => $row['balance'] > 0)
            ->values();
    }
}
