<?php

namespace App\Actions\ShareManagement;

use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Support\Money;
use App\Support\TableExport;
use Illuminate\Support\Str;

/**
 * @phpstan-import-type Section from TableExport
 */
class BuildShareOutExport
{
    /**
     * The summary of a share out, or the statement of one member when their row is given: the cycle dates, the rules chosen, the
     * group totals, the member figures and what is still unpaid.
     *
     * @return array<int, Section>
     */
    public function handle(ShareOut $shareOut, ?MemberShareOut $only = null): array
    {
        $rows = $shareOut->memberShareOuts()
            ->with(['groupMember', 'shareOutPayments' => fn ($payments) => $payments->orderBy('payment_date')->orderBy('id')])
            ->orderBy('group_member_id')
            ->get();
        $unpaid = $rows->sum(fn (MemberShareOut $row) => Money::cents($row->payout_amount) - Money::cents($row->amount_paid));
        $cycle = $shareOut->financialCycle;

        $details = [
            ['Share out', $shareOut->share_out_number],
            ['Status', ucfirst($shareOut->status).($shareOut->status === ShareOut::POSTED ? " ({$shareOut->payout_status})" : '')],
            ['Cycle', "{$cycle->name}: {$cycle->start_date->toDateString()} to {$cycle->end_date->toDateString()}"],
            ['Financial cutoff', $shareOut->cutoff_date?->toDateString()],
            ['Planned payout date', $shareOut->payout_date?->toDateString()],
            ['Calculated on', $shareOut->calculation_date->toDateString()],
            ['Currency', $shareOut->group->currency],
        ];

        $totals = [
            ['Capital returned', (float) $shareOut->total_share_value],
            ['Capital carried forward', (float) $shareOut->total_capital_carried],
            ['Savings returned', (float) $shareOut->total_savings],
            ['Other funds paid back', (float) $shareOut->total_other_entitlements],
            ['Income shared equally', (float) $shareOut->total_shared_income],
            ['Undistributed shared income', (float) $shareOut->undistributed_income],
            ['Surplus from the records', (float) $shareOut->computed_surplus],
            ['Reserve', (float) $shareOut->reserve_amount],
            ['Profit pool', (float) $shareOut->distributable_profit],
            ['Undistributed profit', (float) $shareOut->undistributed_profit],
            ['Net payable to members', (float) $shareOut->total_distributable],
            ['Rounding difference', (float) $shareOut->rounding_difference],
            ['Amount to pay', (float) $shareOut->total_payout],
            ['Unpaid', $unpaid / 100],
        ];

        $columns = [
            'member_number' => ['label' => 'Number', 'amount' => false, 'value' => fn (MemberShareOut $row) => $row->groupMember->member_number],
            'name' => ['label' => 'Member', 'amount' => false, 'value' => fn (MemberShareOut $row) => $row->groupMember->name],
            'shares' => ['label' => 'Shares', 'amount' => true, 'value' => fn (MemberShareOut $row) => $row->number_of_shares],
            ...(($shareOut->settings['profit_method'] ?? null) === 'average_monthly_shares' ? [
                'average' => ['label' => 'Average shares', 'amount' => false, 'value' => fn (MemberShareOut $row) => $row->breakdown['qualifying_shares'] ?? 0],
                'counted' => ['label' => 'Shares counted for profit', 'amount' => true, 'value' => fn (MemberShareOut $row) => $row->breakdown['counted_shares'] ?? 0],
            ] : []),
            'capital' => ['label' => 'Capital returned', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->share_value],
            'carried' => ['label' => 'Carried forward', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->capital_carried],
            'savings' => ['label' => 'Savings', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->total_savings],
            'other' => ['label' => 'Other funds', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->other_entitlements],
            'income' => ['label' => 'Income share', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->shared_income],
            'profit' => ['label' => 'Profit', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->profit_amount],
            'loans' => ['label' => 'Loan deducted', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->loan_deduction],
            'fines' => ['label' => 'Fines deducted', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->fine_deduction],
            'net' => ['label' => 'Net payable', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->net_payable],
            'payout' => ['label' => 'Rounded payable', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->payout_amount],
            'paid' => ['label' => 'Paid', 'amount' => true, 'value' => fn (MemberShareOut $row) => (float) $row->amount_paid],
            'unpaid' => ['label' => 'Unpaid', 'amount' => true, 'value' => fn (MemberShareOut $row) => (Money::cents($row->payout_amount) - Money::cents($row->amount_paid)) / 100],
        ];

        $sections = [
            $this->pairs('Share out', $details),
            $this->pairs('Rules chosen', $this->rules($shareOut->settings, $shareOut->group->groupFunds()->pluck('name', 'id')->all(), $shareOut->group->incomeCategories()->pluck('name', 'id')->all())),
            $this->pairs('Group totals', $totals),
        ];

        if ($only === null) {
            return [...$sections, TableExport::table($rows, $columns, null, 'Members')];
        }

        $row = $rows->firstWhere('id', $only->id);

        return [
            ...$sections,
            $this->pairs("Statement of {$row->groupMember->name} ({$row->groupMember->member_number})", [
                ...collect($columns)->except(['member_number', 'name'])->map(fn (array $column) => [$column['label'], $column['value']($row)])->values()->all(),
                ['Loan still owed after the deduction', (float) ($row->breakdown['loan_remaining'] ?? 0)],
                ['Payout held back because', $row->blocked_reason],
            ]),
            TableExport::table($row->shareOutPayments, [
                'number' => ['label' => 'Payment', 'amount' => false, 'value' => fn ($payment) => $payment->payment_number],
                'date' => ['label' => 'Date', 'amount' => false, 'value' => fn ($payment) => $payment->payment_date->toDateString()],
                'status' => ['label' => 'Status', 'amount' => false, 'value' => fn ($payment) => ucfirst($payment->status)],
                'amount' => ['label' => 'Amount', 'amount' => false, 'value' => fn ($payment) => (float) $payment->amount],
            ], null, 'Payments'),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $settings
     * @param  array<int, string>  $fundNames
     * @param  array<int, string>  $incomeNames
     * @return array<int, array{0: string, 1: string}>
     */
    private function rules(?array $settings, array $fundNames, array $incomeNames): array
    {
        if ($settings === null) {
            return [['Settings', 'Made before settings were recorded']];
        }

        return collect($settings)->map(fn (mixed $value, string $key) => [
            $key === 'equal_income_categories' ? 'Income shared equally' : Str::ucfirst(str_replace('_', ' ', $key)),
            match (true) {
                $key === 'equal_income_categories' => collect($value)->map(fn (int|string $id) => $incomeNames[$id] ?? "Type {$id}")->implode(', ') ?: 'None',
                $key === 'paid_funds' => collect($value)
                    ->map(fn (array $choice) => ($fundNames[$choice['fund_id']] ?? "Fund {$choice['fund_id']}").($choice['amount'] === 'full' ? ' (in full)' : ' (what remains)'))
                    ->implode(', ') ?: 'None',
                is_array($value) => implode(', ', $value),
                in_array($key, ['include_loan_penalties', 'separate_approver', 'allow_partial_payouts'], true) => $value ? 'Yes' : 'No',
                default => str_replace('_', ' ', (string) $value),
            },
        ])->values()->all();
    }

    /**
     * A two column table of labels and values.
     *
     * @param  array<int, array{0: string, 1: string|int|float|null}>  $rows
     * @return Section
     */
    private function pairs(string $title, array $rows): array
    {
        return ['title' => $title, 'headings' => ['Item', 'Value'], 'rows' => $rows, 'totals' => null];
    }
}
