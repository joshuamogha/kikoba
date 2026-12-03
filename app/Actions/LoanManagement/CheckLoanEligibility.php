<?php

namespace App\Actions\LoanManagement;

use App\Models\LoanManagement\LoanProduct;
use App\Models\PaymentManagement\ContributionItem;
use App\Models\UserManagement\Group;

class CheckLoanEligibility
{
    /**
     * What stops a member from applying for this amount of this product: the product's limits and loan ranges or duration, the
     * savings multiplier, and an open loan when the group allows only one at a time.
     *
     * @return array<int, array{0: string, 1: string}> pairs of the input name and the message, empty when the member may apply
     */
    public function handle(Group $group, LoanProduct $product, int $memberId, float $amount, ?int $months): array
    {
        $problems = [];

        if ($amount < (float) $product->minimum_amount || ($product->maximum_amount !== null && $amount > (float) $product->maximum_amount)) {
            $problems[] = ['requested_amount', __('messages.loan.outside_limits')];
        }

        if ($product->hasRanges()) {
            if ($product->termFor($amount) === null) {
                $problems[] = ['requested_amount', __('messages.loan.no_range')];
            }
        } elseif ($months === null) {
            $problems[] = ['duration_months', __('messages.loan.duration_required')];
        } elseif ($months < $product->minimum_duration_months || $months > $product->maximum_duration_months) {
            $problems[] = ['duration_months', __('messages.loan.duration_between', ['min' => $product->minimum_duration_months, 'max' => $product->maximum_duration_months])];
        }

        $multiplier = (float) $product->maximum_savings_multiplier;
        $savings = (float) ContributionItem::query()
            ->whereHas('contribution', fn ($contribution) => $contribution->where('group_member_id', $memberId)->where('status', 'approved'))
            ->sum('amount');

        if ($multiplier > 0 && $amount > $savings * $multiplier) {
            $problems[] = ['requested_amount', __('messages.loan.above_savings', ['multiplier' => $multiplier, 'limit' => number_format($savings * $multiplier, 2)])];
        }

        if (! $group->ensureGroupSetting()->allow_multiple_loans && $this->hasOpenLoan($group, $memberId)) {
            $problems[] = ['group_member_id', __('messages.loan.open_loan')];
        }

        return $problems;
    }

    private function hasOpenLoan(Group $group, int $memberId): bool
    {
        return $group->loanApplications()->where('group_member_id', $memberId)->where('status', 'submitted')->exists()
            || $group->loans()->where('group_member_id', $memberId)->whereIn('status', ['active', 'overdue'])->exists()
            || $group->loanApplications()->where('group_member_id', $memberId)->where('status', 'approved')->doesntHave('loan')->exists();
    }
}
