<?php

namespace App\Actions\ShareManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\GroupFund;
use App\Models\PaymentManagement\IncomeCategory;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupRole;
use App\Models\UserManagement\User;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The policies a group chooses for a share out. Nothing here has a default: every choice is made by a person.
 */
class ShareOutSettings
{
    public const ROLES = [...GroupRole::LEADERSHIP, GroupRole::TREASURER];

    /** Settings that belong to one cycle and are never saved in a template. */
    public const CYCLE_ONLY = ['cutoff_date', 'payout_date', 'manual_surplus', 'manual_surplus_reason'];

    /** Settings that decide who may prepare and approve. */
    public const APPROVAL = ['preparer_roles', 'approver_roles', 'separate_approver'];

    /**
     * The group's funds as choices for `paid_funds`. The Shares fund is listed but cannot be chosen: its money is the share
     * capital, which the capital settings already return or carry forward. The General fund pays its expenses out of the profit,
     * so it can only be paid back in full, or those expenses would be taken off twice.
     *
     * @return array<int, array{id: int, name: string, is_shares: bool, full_only: bool}>
     */
    public static function funds(Group $group): array
    {
        return $group->groupFunds()->with('fundType:id,code')->orderBy('name')->get()
            ->map(fn (GroupFund $fund) => [
                'id' => $fund->id,
                'name' => $fund->name,
                'is_shares' => $fund->code === 'SHR' || $fund->fundType?->code === 'SHR',
                'full_only' => $fund->code === BuildShareOut::GENERAL_FUND,
            ])
            ->all();
    }

    /**
     * The group's income types as choices for `equal_income_categories`.
     *
     * @return array<int, array{value: int, label: string}>
     */
    public static function incomeTypes(Group $group): array
    {
        return $group->incomeCategories()->orderBy('display_order')->orderBy('id')->get()
            ->map(fn (IncomeCategory $category) => ['value' => $category->id, 'label' => $category->name])
            ->all();
    }

    /**
     * Whether the user holds one of the roles in the group. Platform admins may do anything.
     *
     * @param  array<int, string>  $roles
     */
    public static function userHolds(User $user, Group $group, array $roles): bool
    {
        return $user->is_platform_admin || $user->holdsGroupRole($group, $roles);
    }

    /**
     * Rules for the `settings` input of a cycle, or of the group's template when there is no cycle.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Group $group, ?FinancialCycle $cycle = null): array
    {
        $months = $cycle === null ? 120 : (int) $cycle->start_date->copy()->startOfMonth()->diffInMonths($cycle->end_date->copy()->startOfMonth()) + 1;
        $choice = fn (array $values) => ['required', Rule::in($values)];
        $funds = collect(self::funds($group));
        $generalFunds = $funds->where('full_only', true)->pluck('id')->all();
        $money = ['numeric', 'min:0', 'max:9999999999999'];
        $percentage = ['numeric', 'min:0', 'max:100'];

        $rules = [
            'profit_method' => $choice(['paid_shares', 'average_monthly_shares', 'share_days', 'equal', 'none']),
            'averaging_months' => ['exclude_unless:settings.profit_method,average_monthly_shares', 'required', 'integer', 'min:1', "max:{$months}"],
            'grace_days' => ['exclude_unless:settings.profit_method,average_monthly_shares', 'required', 'integer', 'min:0', 'max:366'],
            'later_months' => ['exclude_unless:settings.profit_method,average_monthly_shares', ...$choice(['excluded', 'capped'])],
            // The average is of what was bought month by month, so shares carried in from earlier cycles have no place in it.
            'share_scope' => $choice(['cycle_only', 'carried_forward']) + [2 => Rule::when(fn ($input) => data_get($input, 'settings.profit_method') === 'average_monthly_shares', ['in:cycle_only'])],
            'eligible_statuses' => ['required', 'array', 'min:1'],
            'eligible_statuses.*' => [Rule::in(['active', 'suspended', 'exited', 'pending'])],
            'minimum_shares' => ['required', 'integer', 'min:0', 'max:1000000'],
            'share_valuation' => $choice(['recorded', 'fixed']),
            'fixed_share_price' => ['exclude_unless:settings.share_valuation,fixed', 'required', 'numeric', 'gt:0', 'max:9999999999999'],
            'capital_scope' => $choice(['cycle_only', 'all_held']),
            'capital_policy' => $choice(['return_all', 'carry_forward', 'percentage']),
            'capital_percentage' => ['exclude_unless:settings.capital_policy,percentage', 'required', ...$percentage],
            // The income types shared equally among active members instead of counting as profit.
            'equal_income_categories' => ['present', 'array'],
            'equal_income_categories.*' => ['integer', 'distinct', Rule::in(array_column(self::incomeTypes($group), 'value'))],
            // The funds whose contributions are paid back; the others stay in the group.
            'paid_funds' => ['present', 'array'],
            'paid_funds.*.fund_id' => ['required', 'integer', 'distinct', Rule::in($funds->where('is_shares', false)->pluck('id')->all())],
            'paid_funds.*.amount' => [...$choice(['full', 'remaining']), function (string $attribute, mixed $value, Closure $fail) use ($generalFunds): void {
                if ($value === 'remaining' && in_array((int) request()->input(str_replace('.amount', '.fund_id', $attribute)), $generalFunds, true)) {
                    $fail('The General fund can only be paid back in full: its expenses are already taken off the profit.');
                }
            }],
            'include_loan_penalties' => ['required', 'boolean'],
            'pool_policy' => $choice(['all', 'percentage', 'fixed']),
            'pool_value' => ['exclude_if:settings.pool_policy,all', 'required', ...$money, Rule::when(fn ($input) => data_get($input, 'settings.pool_policy') === 'percentage', ['max:100'])],
            'reserve_policy' => $choice(['none', 'fixed', 'percentage']),
            'reserve_value' => ['exclude_if:settings.reserve_policy,none', 'required', ...$money, Rule::when(fn ($input) => data_get($input, 'settings.reserve_policy') === 'percentage', ['max:100'])],
            'manual_surplus' => ['nullable', ...$money],
            'manual_surplus_reason' => ['nullable', 'required_with:settings.manual_surplus', 'string', 'max:1000'],
            'loan_policy' => $choice(['require_repayment', 'deduct', 'carry_forward']),
            'loan_components' => ['exclude_unless:settings.loan_policy,deduct', 'required', 'array', 'min:1'],
            'loan_components.*' => [Rule::in(['penalty', 'interest', 'principal'])],
            'loan_order' => ['exclude_unless:settings.loan_policy,deduct', ...$choice(['oldest_first', 'largest_first'])],
            'offset_limit' => ['exclude_unless:settings.loan_policy,deduct', ...$choice(['full', 'fixed', 'percentage'])],
            'offset_value' => ['exclude_unless:settings.loan_policy,deduct', 'exclude_if:settings.offset_limit,full', 'required', ...$money, Rule::when(fn ($input) => data_get($input, 'settings.offset_limit') === 'percentage', ['max:100'])],
            'rounding' => $choice(['largest_remainder', 'retain']),
            // What each member is paid is made a whole number; the exact net payable is kept beside it.
            'payout_rounding' => $choice(['none', 'nearest', 'down']),
            'preparer_roles' => ['required', 'array', 'min:1'],
            'preparer_roles.*' => [Rule::in(self::ROLES)],
            'approver_roles' => ['required', 'array', 'min:1'],
            'approver_roles.*' => [Rule::in(self::ROLES)],
            'separate_approver' => ['required', 'boolean'],
            'allow_partial_payouts' => ['required', 'boolean'],
        ];

        if ($cycle === null) {
            $rules = array_diff_key($rules, array_flip(self::CYCLE_ONLY));
        } else {
            $rules = [
                'cutoff_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$cycle->start_date->toDateString(), 'before_or_equal:'.min($cycle->end_date->toDateString(), $cycle->group->todayDate())],
                'payout_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:settings.cutoff_date'],
                ...$rules,
            ];
        }

        return collect($rules)->mapWithKeys(fn (array $rule, string $key) => ["settings.{$key}" => $rule])->all();
    }
}
