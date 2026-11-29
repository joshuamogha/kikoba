<?php

namespace App\Actions\ShareManagement;

use App\Models\LoanManagement\Loan;
use App\Models\UserManagement\Group;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ResolveLoanBalances
{
    private const PARTS = ['penalty', 'interest', 'principal'];

    /**
     * What each of the group's loans still owed at the end of the cutoff date, oldest loan first, whichever cycle it was given in.
     * The balance counts approved repayments dated up to the cutoff, and late penalties only on installments that were due before
     * it (a penalty is added once an installment is past due). It is never more than the loan owes today, so that deducting it
     * cannot overpay a loan that was repaid after the cutoff. Loans that owe nothing are left out.
     *
     * `parts` splits the balance into penalty, interest and principal, each capped the same way.
     *
     * @return Collection<int, array{loan: Loan, balance: int, parts: array{penalty: int, interest: int, principal: int}}> amounts in cents
     */
    public function handle(Group $group, Carbon $cutoff, bool $lock = false): Collection
    {
        $date = $cutoff->toDateString();
        $paidByCutoff = fn ($query) => $query->where('status', 'approved')->whereDate('payment_date', '<=', $date);

        return $group->loans()
            ->whereDate('disbursement_date', '<=', $date)
            ->withSum(['loanRepayments as repaid_by_cutoff' => $paidByCutoff], 'amount')
            ->withSum(['loanRepayments as penalty_by_cutoff' => $paidByCutoff], 'penalty_amount')
            ->withSum(['loanRepayments as interest_by_cutoff' => $paidByCutoff], 'interest_amount')
            ->withSum(['loanRepayments as principal_by_cutoff' => $paidByCutoff], 'principal_amount')
            ->withSum(['loanInstallments as later_penalties' => fn ($query) => $query->whereDate('due_date', '>=', $date)], 'penalty_due')
            ->with('loanInstallments')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('disbursement_date')
            ->orderBy('id')
            ->get()
            ->map(function (Loan $loan): array {
                $atCutoff = Money::cents($loan->total_payable) - Money::cents($loan->later_penalties) - Money::cents($loan->repaid_by_cutoff);
                $balance = max(0, min($atCutoff, Money::cents($loan->outstanding_balance)));
                $parts = [];

                foreach (self::PARTS as $part) {
                    $charged = Money::cents($loan->{"{$part}_amount"}) - ($part === 'penalty' ? Money::cents($loan->later_penalties) : 0);
                    $unpaidNow = $loan->loanInstallments->sum(fn ($installment) => Money::cents($installment->{"{$part}_due"}) - Money::cents($installment->{"{$part}_paid"}));
                    $parts[$part] = (int) max(0, min($charged - Money::cents($loan->{"{$part}_by_cutoff"}), $unpaidNow, $balance));
                }

                return ['loan' => $loan, 'balance' => $balance, 'parts' => $parts];
            })
            ->filter(fn (array $row) => $row['balance'] > 0)
            ->values();
    }
}
