<?php

namespace App\Actions\ShareManagement;

use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\FinePayment;
use App\Models\PaymentManagement\GroupFund;
use App\Models\SettingManagement\MemberFine;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\GroupMember;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BuildShareOut
{
    /**
     * Fund whose income and expenses are shared out with the interest and fines.
     */
    public const GENERAL_FUND = 'GEN';

    /** What is paid back from this fund is shown as savings; the other funds are shown together. */
    public const SAVINGS_FUND = 'SAV';

    public function __construct(
        private ResolveShareHoldings $shareHoldings,
        private ResolveLoanBalances $loanBalances,
        private ResolveFineBalances $fineBalances,
    ) {}

    /**
     * Work out a share out without recording anything. The same records and settings always give the same result.
     *
     * `totals` are the share out's figures, `members` its member rows keyed by group member id, `posting` what approving it
     * records for each member, and `blockers` the reasons it cannot be approved.
     *
     * @param  array<string, mixed>  $settings
     * @return array{totals: array<string, string>, members: array<int, array<string, mixed>>, posting: array<int, array<string, array<int, array<string, mixed>>>>, blockers: array<int, string>}
     */
    public function handle(FinancialCycle $cycle, array $settings, bool $lock = false): array
    {
        $group = $cycle->group;
        $cutoff = Carbon::parse($settings['cutoff_date']);
        $blockers = [];

        $holdings = $this->shareHoldings->handle($cycle, $settings);
        $loans = $this->loanBalances->handle($group, $cutoff, $lock)->groupBy(fn (array $row) => $row['loan']->group_member_id);
        $fines = $this->fineBalances->handle($group, $cutoff, $lock)->groupBy(fn (array $row) => $row['fine']->group_member_id);
        [$sharedIncome, $expensesFromShared] = $this->sharedIncome($cycle, $settings);
        $paidBack = $this->paidBack($cycle, $settings, $expensesFromShared);
        $savingsFundId = $this->fundId($cycle, self::SAVINGS_FUND);

        $members = $group->groupMembers()
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        // Who takes part in the profit. Excluding someone here never touches their capital or savings. A member recorded as
        // joining after the cutoff takes part only when they have shares or savings from before it.
        $eligible = $members->map(fn (GroupMember $member) => (Carbon::parse($member->joined_at)->lte($cutoff) || ($holdings[$member->id]['qualifying'] ?? 0) > 0 || $paidBack->has($member->id))
            && in_array($this->statusAt($member, $cutoff), $settings['eligible_statuses'], true)
            && ($holdings[$member->id]['qualifying'] ?? 0) >= (int) $settings['minimum_shares']);

        $weights = $members->map(fn (GroupMember $member) => ! $eligible[$member->id] ? 0 : match ($settings['profit_method']) {
            'equal' => 1,
            'none' => 0,
            default => $holdings[$member->id]['units'] ?? 0,
        })->all();

        [$income, $available, $reserve, $pool] = $this->pool($cycle, $settings, $expensesFromShared, $blockers);

        if ($pool > 0 && array_sum($weights) <= 0) {
            $blockers[] = 'There is a profit to share but no eligible member has any weight under the chosen method and eligibility rules.';
        }

        $payable = $pool <= $available - $reserve ? $pool : 0;
        $profits = $settings['rounding'] === 'retain' ? Money::allocateRoundingDown($payable, $weights) : Money::allocate($payable, $weights);

        // Shared income goes in equal parts to everyone active at the cutoff, whatever their shares or the profit rules.
        $active = $members->map(fn (GroupMember $member) => Carbon::parse($member->joined_at)->lte($cutoff) && $this->statusAt($member, $cutoff) === 'active' ? 1 : 0)->all();

        if ($sharedIncome > 0 && array_sum($active) === 0) {
            $blockers[] = 'There is income to share equally but no member was active at the cutoff.';
        }

        $incomeShares = $settings['rounding'] === 'retain' ? Money::allocateRoundingDown($sharedIncome, $active) : Money::allocate($sharedIncome, $active);

        $rows = [];
        $posting = [];

        foreach ($members as $id => $member) {
            $lots = $holdings[$id]['lots'] ?? [];
            [$returns, $returned, $returnedShares] = $this->capitalReturned($lots, $settings);
            $held = array_sum(array_map(fn (array $lot) => $lot['shares'] * $lot['price'], $lots));
            $heldShares = array_sum(array_column($lots, 'shares'));
            $memberFunds = $paidBack->get($id, []);
            $memberSavings = $memberFunds[$savingsFundId] ?? 0;
            $otherFunds = array_sum($memberFunds) - $memberSavings;
            $profit = $profits[$id] ?? 0;
            $incomeShare = $incomeShares[$id] ?? 0;
            $memberLoans = $loans->get($id, collect());
            $memberFines = $fines->get($id, collect());
            $loanOwed = (int) $memberLoans->sum('balance');
            $fineOwed = (int) $memberFines->sum('balance');

            // Nothing to show for someone who takes no part and holds or owes nothing.
            if (! $eligible[$id] && $held + $memberSavings + $otherFunds + $incomeShare + $loanOwed + $fineOwed === 0) {
                continue;
            }

            $gross = $memberSavings + $otherFunds + $incomeShare + $returned + $profit;
            [$loanPlan, $loanDeduction] = $this->loanOffsets($memberLoans, $gross, $settings);
            [$finePlan, $fineDeduction] = $this->fineOffsets($memberFines, $gross - $loanDeduction);

            if ($settings['share_valuation'] === 'fixed') {
                foreach ($lots as $lot) {
                    if ($lot['price'] !== Money::cents($settings['fixed_share_price'])) {
                        $blockers[] = "{$member->name} holds shares bought at ".number_format($lot['price'] / 100, 2).', not at the fixed price. Capital is never revalued: use the recorded prices.';

                        break;
                    }
                }
            }

            $rows[$id] = [
                'total_savings' => Money::decimal($memberSavings),
                'number_of_shares' => $heldShares,
                'share_value' => Money::decimal($returned),
                'capital_carried' => Money::decimal($held - $returned),
                'profit_weight' => $weights[$id],
                'profit_amount' => Money::decimal($profit),
                'other_entitlements' => Money::decimal($otherFunds),
                'shared_income' => Money::decimal($incomeShare),
                'outstanding_loan' => Money::decimal($loanOwed),
                'loan_deduction' => Money::decimal($loanDeduction),
                'outstanding_fines' => Money::decimal($fineOwed),
                'fine_deduction' => Money::decimal($fineDeduction),
                'other_deductions' => '0.00',
                'net_payable' => Money::decimal($gross - $loanDeduction - $fineDeduction),
                'payout_amount' => Money::decimal(Money::roundToWhole($gross - $loanDeduction - $fineDeduction, $settings['payout_rounding'] ?? 'none')),
                'blocked_reason' => $settings['loan_policy'] === 'require_repayment' && $loanOwed > 0
                    ? 'The loan of '.number_format($loanOwed / 100, 2).' must be repaid before payout.'
                    : null,
                'breakdown' => [
                    'eligible' => $eligible[$id],
                    'shares_returned' => $returnedShares,
                    'qualifying_shares' => round((float) ($holdings[$id]['qualifying'] ?? 0), 2),
                    'months' => $holdings[$id]['months'] ?? [],
                    ...($settings['profit_method'] === 'average_monthly_shares' ? [
                        'later_months' => $holdings[$id]['later_months'] ?? [],
                        'counted_shares' => $holdings[$id]['counted'] ?? 0,
                    ] : []),
                    'loan_remaining' => Money::decimal($loanOwed - $loanDeduction),
                    'funds' => array_map(fn (int $cents) => Money::decimal($cents), $memberFunds),
                ],
            ];

            $posting[$id] = ['returns' => $returns, 'loans' => $loanPlan, 'fines' => $finePlan];
        }

        if ($this->hasUnrecordedReturns($cycle, $settings)) {
            $blockers[] = 'An earlier share out paid back capital without recording share returns, so carried-forward shares could be counted twice. Use shares of this cycle only.';
        }

        if ($this->hasUnpostedShareOut($cycle, $settings)) {
            $blockers[] = 'An earlier share out is approved but not posted, so its share returns are not recorded yet. Post it, or use shares of this cycle only.';
        }

        $total = fn (string $column) => Money::decimal(array_sum(array_map(fn (array $row) => Money::cents($row[$column]), $rows)));
        $allocated = array_sum($profits);

        return [
            'totals' => [
                'total_savings' => $total('total_savings'),
                'total_other_entitlements' => $total('other_entitlements'),
                'total_shared_income' => Money::decimal($sharedIncome),
                'undistributed_income' => Money::decimal($sharedIncome - array_sum($incomeShares)),
                'total_share_value' => $total('share_value'),
                'total_capital_carried' => $total('capital_carried'),
                'total_interest_income' => Money::decimal($income['interest']),
                'total_other_income' => Money::decimal($income['other']),
                'total_fine_income' => Money::decimal($income['fines']),
                'total_expenses' => Money::decimal($income['expenses']),
                'computed_surplus' => Money::decimal($income['surplus']),
                'reserve_amount' => Money::decimal($reserve),
                'distributable_profit' => Money::decimal($pool),
                'undistributed_profit' => Money::decimal($pool - $allocated),
                'total_distributable' => $total('net_payable'),
                'total_payout' => $total('payout_amount'),
                'rounding_difference' => Money::decimal(array_sum(array_map(fn (array $row) => Money::cents($row['payout_amount']) - Money::cents($row['net_payable']), $rows))),
            ],
            'members' => $rows,
            'posting' => $posting,
            'blockers' => array_values(array_unique($blockers)),
        ];
    }

    /**
     * A short value that changes whenever the figures, what would be recorded or the blockers change.
     *
     * @param  array<string, mixed>  $result
     */
    public static function fingerprint(array $result): string
    {
        return hash('sha256', json_encode($result, JSON_THROW_ON_ERROR));
    }

    /**
     * The surplus of the cycle up to the cutoff, the reserve taken from it first, and the profit pool taken from what remains.
     * Only money actually received and spending that is approved or paid count.
     *
     * @param  array<string, mixed>  $settings
     *                                          Income of the types shared equally is not part of the surplus, nor are the expenses it already paid for.
     * @param  array<int, int>  $expensesFromShared  expenses in cents that shared income already covered, by fund id
     * @param  array<int, string>  $blockers
     * @return array{0: array{interest: int, fines: int, other: int, expenses: int, surplus: int}, 1: int, 2: int, 3: int} amounts in cents
     */
    private function pool(FinancialCycle $cycle, array $settings, array $expensesFromShared, array &$blockers): array
    {
        $period = fn ($query, string $column) => $query->whereDate($column, '>=', $cycle->start_date)->whereDate($column, '<=', $settings['cutoff_date']);
        $generalFundId = $this->fundId($cycle, self::GENERAL_FUND);

        $repayments = $period(LoanRepayment::query()
            ->where('status', 'approved')
            ->whereHas('loan', fn ($loan) => $loan->where('group_id', $cycle->group_id)), 'payment_date');
        $interest = Money::cents($repayments->clone()->sum('interest_amount'))
            + ($settings['include_loan_penalties'] ? Money::cents($repayments->clone()->sum('penalty_amount')) : 0);

        $fines = Money::cents($period(FinePayment::query()
            ->where('status', 'approved')
            ->whereHas('memberFine', fn ($fine) => $fine->where('group_id', $cycle->group_id)), 'payment_date')->sum('amount'));

        $other = $generalFundId === null ? 0 : Money::cents($period($cycle->groupIncomes()
            ->where('group_fund_id', $generalFundId)->where('status', 'approved')
            ->whereNotIn('income_category_id', $settings['equal_income_categories'] ?? []), 'income_date')->sum('amount'));

        $expenses = $generalFundId === null ? 0 : Money::cents($period($cycle->groupExpenses()
            ->where('group_fund_id', $generalFundId)->whereIn('status', ['approved', 'paid']), 'expense_date')->sum('amount'))
            - ($expensesFromShared[$generalFundId] ?? 0);

        $surplus = max(0, $interest + $fines + $other - $expenses);
        $available = isset($settings['manual_surplus']) ? Money::cents($settings['manual_surplus']) : $surplus;

        $reserve = match ($settings['reserve_policy']) {
            'fixed' => Money::cents($settings['reserve_value']),
            'percentage' => Money::percentage($available, $settings['reserve_value']),
            default => 0,
        };

        if ($reserve > $available) {
            $blockers[] = 'The reserve is larger than the surplus.';
            $reserve = $available;
        }

        $pool = $settings['profit_method'] === 'none' ? 0 : match ($settings['pool_policy']) {
            'percentage' => Money::percentage($available - $reserve, $settings['pool_value']),
            'fixed' => Money::cents($settings['pool_value']),
            default => $available - $reserve,
        };

        if ($pool > $available - $reserve) {
            $blockers[] = 'The profit to share ('.number_format($pool / 100, 2).') is more than the '.number_format(($available - $reserve) / 100, 2).' left after the reserve.';
        }

        return [['interest' => $interest, 'fines' => $fines, 'other' => $other, 'expenses' => $expenses, 'surplus' => $surplus], $available, $reserve, $pool];
    }

    /**
     * Which shares are given back, oldest first. Only whole shares can be returned, so a percentage is rounded down.
     *
     * @param  array<int, array{id: int, shares: int, price: int}>  $lots
     * @param  array<string, mixed>  $settings
     * @return array{0: array<int, array{purchase_id: int, shares: int}>, 1: int, 2: int} what to record, the capital in cents and the shares
     */
    private function capitalReturned(array $lots, array $settings): array
    {
        $held = array_sum(array_column($lots, 'shares'));

        $wanted = match ($settings['capital_policy']) {
            'return_all' => $held,
            'percentage' => (int) floor($held * (float) $settings['capital_percentage'] / 100 + 1e-9),
            default => 0,
        };

        $returns = [];
        $amount = 0;
        $left = $wanted;

        foreach ($lots as $lot) {
            $take = min($left, $lot['shares']);

            if ($take <= 0) {
                break;
            }

            $returns[] = ['purchase_id' => $lot['id'], 'shares' => $take];
            $amount += $take * $lot['price'];
            $left -= $take;
        }

        return [$returns, $amount, $wanted];
    }

    /**
     * @param  Collection<int, array{loan: Loan, balance: int, parts: array<string, int>}>  $loans
     * @param  array<string, mixed>  $settings
     * @return array{0: array<int, array{loan_id: int, amount: int, components: array<int, string>|null}>, 1: int}
     */
    private function loanOffsets(Collection $loans, int $gross, array $settings): array
    {
        if ($settings['loan_policy'] !== 'deduct') {
            return [[], 0];
        }

        $components = array_values(array_intersect(['penalty', 'interest', 'principal'], $settings['loan_components']));
        $every = count($components) === 3;
        $eligible = $loans->map(fn (array $row) => [
            'loan_id' => $row['loan']->id,
            'amount' => $every ? $row['balance'] : min($row['balance'], array_sum(array_intersect_key($row['parts'], array_flip($components)))),
        ]);

        // Loans arrive oldest first.
        if ($settings['loan_order'] === 'largest_first') {
            $eligible = $eligible->sortByDesc('amount')->values();
        }

        $left = min($gross, (int) $eligible->sum('amount'), match ($settings['offset_limit']) {
            'fixed' => Money::cents($settings['offset_value']),
            'percentage' => Money::percentage($gross, $settings['offset_value']),
            default => PHP_INT_MAX,
        });

        $plan = [];

        foreach ($eligible as $loan) {
            $amount = min($left, $loan['amount']);

            if ($amount > 0) {
                $plan[] = ['loan_id' => $loan['loan_id'], 'amount' => $amount, 'components' => $every ? null : $components];
                $left -= $amount;
            }
        }

        return [$plan, array_sum(array_column($plan, 'amount'))];
    }

    /**
     * Fines are deducted from what the loans leave, oldest first.
     *
     * @param  Collection<int, array{fine: MemberFine, balance: int}>  $fines
     * @return array{0: array<int, array{fine_id: int, amount: int}>, 1: int}
     */
    private function fineOffsets(Collection $fines, int $available): array
    {
        $plan = [];

        foreach ($fines as ['fine' => $fine, 'balance' => $balance]) {
            $amount = min($available, $balance);

            if ($amount > 0) {
                $plan[] = ['fine_id' => $fine->id, 'amount' => $amount];
                $available -= $amount;
            }
        }

        return [$plan, array_sum(array_column($plan, 'amount'))];
    }

    /**
     * The approved income of the ticked types, up to the cutoff, to be shared equally. Expenses come off first: those of the
     * fund the income was recorded on, as far as that income reaches. Expenses beyond it still count against the fund.
     *
     * @param  array<string, mixed>  $settings
     * @return array{0: int, 1: array<int, int>} the amount to share, and the expenses it covered by fund id, in cents
     */
    private function sharedIncome(FinancialCycle $cycle, array $settings): array
    {
        $categories = $settings['equal_income_categories'] ?? [];

        if ($categories === []) {
            return [0, []];
        }

        $byFund = $cycle->groupIncomes()
            ->whereIn('income_category_id', $categories)
            ->where('status', 'approved')
            ->whereDate('income_date', '>=', $cycle->start_date)
            ->whereDate('income_date', '<=', $settings['cutoff_date'])
            ->selectRaw('group_fund_id, sum(amount) as total')
            ->groupBy('group_fund_id')
            ->orderBy('group_fund_id')
            ->pluck('total', 'group_fund_id');

        $shared = 0;
        $covered = [];

        foreach ($byFund as $fundId => $total) {
            $income = Money::cents($total);
            $covered[$fundId] = min($income, $this->spent($cycle, (int) $fundId, $settings['cutoff_date']));
            $shared += $income - $covered[$fundId];
        }

        return [$shared, $covered];
    }

    /**
     * The approved and paid expenses of a fund in the cycle up to the cutoff, in cents.
     */
    private function spent(FinancialCycle $cycle, int $fundId, string $cutoff): int
    {
        return Money::cents($cycle->groupExpenses()
            ->where('group_fund_id', $fundId)
            ->whereIn('status', ['approved', 'paid'])
            ->whereDate('expense_date', '<=', $cutoff)
            ->sum('amount'));
    }

    /**
     * What each member gets back from the funds the group ticked, in cents: their approved contributions of the cycle up to the
     * cutoff, either in full or as their part of what remains after the fund's approved and paid expenses.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<int, int>  $expensesFromShared
     * @return Collection<int, array<int, int>> by group member id, then fund id
     */
    private function paidBack(FinancialCycle $cycle, array $settings, array $expensesFromShared): Collection
    {
        $members = [];

        foreach ($settings['paid_funds'] ?? [] as $choice) {
            $fundId = (int) $choice['fund_id'];

            $paid = DB::table('contribution_items')
                ->join('contributions', 'contributions.id', '=', 'contribution_items.contribution_id')
                ->where('contributions.financial_cycle_id', $cycle->id)
                ->where('contributions.status', 'approved')
                ->whereDate('contributions.contribution_date', '<=', $settings['cutoff_date'])
                ->where('contribution_items.group_fund_id', $fundId)
                ->groupBy('contributions.group_member_id')
                ->orderBy('contributions.group_member_id')
                ->selectRaw('contributions.group_member_id as member_id, SUM(contribution_items.amount) as total')
                ->pluck('total', 'member_id')
                ->map(fn ($total) => Money::cents($total))
                ->all();

            if ($choice['amount'] === 'remaining') {
                // Expenses that shared income already covered are not taken from the contributions too.
                $spent = $this->spent($cycle, $fundId, $settings['cutoff_date']) - ($expensesFromShared[$fundId] ?? 0);

                $paid = Money::allocate(max(0, array_sum($paid) - $spent), $paid);
            }

            foreach ($paid as $memberId => $cents) {
                $members[$memberId][$fundId] = $cents;
            }
        }

        return collect($members);
    }

    /**
     * The member's status at the cutoff. Only exits are dated, so any other status is the one the member has now.
     */
    private function statusAt(GroupMember $member, Carbon $cutoff): string
    {
        if ($member->left_at !== null && Carbon::parse($member->left_at)->lte($cutoff)) {
            return 'exited';
        }

        return $member->membership_status === 'exited' ? 'active' : $member->membership_status;
    }

    /**
     * Whether carried-forward shares would be counted although an earlier share out already paid their capital back without
     * recording it.
     *
     * @param  array<string, mixed>  $settings
     */
    private function hasUnrecordedReturns(FinancialCycle $cycle, array $settings): bool
    {
        return ($settings['capital_scope'] === 'all_held' || $settings['share_scope'] === 'carried_forward')
            && ShareOut::query()
                ->where('group_id', $cycle->group_id)
                ->where('financial_cycle_id', '!=', $cycle->id)
                ->whereIn('status', [ShareOut::APPROVED, ShareOut::POSTED])
                ->whereNull('settings')
                ->where('total_share_value', '>', 0)
                ->exists();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function hasUnpostedShareOut(FinancialCycle $cycle, array $settings): bool
    {
        return ($settings['capital_scope'] === 'all_held' || $settings['share_scope'] === 'carried_forward')
            && ShareOut::query()
                ->where('group_id', $cycle->group_id)
                ->where('financial_cycle_id', '!=', $cycle->id)
                ->where('status', ShareOut::APPROVED)
                ->whereNotNull('settings')
                ->exists();
    }

    private function fundId(FinancialCycle $cycle, string $code): ?int
    {
        return GroupFund::query()->where('group_id', $cycle->group_id)->where('code', $code)->value('id');
    }
}
