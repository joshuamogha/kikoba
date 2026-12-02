<?php

namespace App\Actions\ShareManagement;

use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Support\Money;
use Illuminate\Support\Collection;

class BuildDistributionReport
{
    /**
     * The distribution report of a share out: for each member the monthly average, the shares profit is worked out on, all the
     * shares held and their capital, the profit, other income, the net payable and the rounded amount to pay. Amounts are
     * formatted for display. The header is in three columns, and a column of capital carried forward is added when any is.
     *
     * @param  Collection<int, MemberShareOut>|null  $rows  the member rows to show; every member when null
     * @return array{header: array<int, array<int, array{0: string, 1: string}>>, notes: array<int, string>, title: string, columns: array<int, array{key: string, label: string, right: bool}>, rows: array<int, array<string, string>>, totals: array<string, string>}
     */
    public function handle(ShareOut $shareOut, ?Collection $rows = null): array
    {
        $rows ??= $shareOut->memberShareOuts()->with('groupMember')->orderBy('group_member_id')->get();
        $cycle = $shareOut->financialCycle;
        $number = fn (float $value): string => number_format($value, 2);
        $isAverage = ($shareOut->settings['profit_method'] ?? null) === 'average_monthly_shares';

        $lines = $rows->map(fn (MemberShareOut $row) => [
            'name' => $row->groupMember->name,
            'number' => $row->groupMember->member_number,
            'average' => $isAverage ? (float) ($row->breakdown['qualifying_shares'] ?? 0) : null,
            'counted' => (float) ($row->breakdown['counted_shares'] ?? $row->breakdown['qualifying_shares'] ?? $row->number_of_shares),
            'total' => $row->number_of_shares,
            // The value of every share the member holds, whether it is paid back now or carried forward.
            'capital' => Money::cents($row->share_value) + Money::cents($row->capital_carried),
            'carried' => Money::cents($row->capital_carried),
            // Income shared equally and the money paid back from other funds.
            'income' => Money::cents($row->shared_income) + Money::cents($row->other_entitlements),
            'profit' => Money::cents($row->profit_amount),
            'net' => Money::cents($row->net_payable),
            'payout' => Money::cents($row->payout_amount),
        ]);

        $counted = $lines->sum('counted');
        $profit = $lines->sum('profit');
        $money = fn (int $cents): string => number_format($cents / 100, 2);
        $hasCarried = $lines->sum('carried') > 0;

        $columns = [
            ['key' => 'name', 'label' => 'Name', 'right' => false],
            ['key' => 'average', 'label' => 'Monthly average shares', 'right' => true],
            ['key' => 'counted', 'label' => 'Shares counted for profit', 'right' => true],
            ['key' => 'total', 'label' => 'Total shares (all)', 'right' => true],
            ['key' => 'capital', 'label' => 'Share capital', 'right' => true],
            ...($hasCarried ? [['key' => 'carried', 'label' => 'Capital carried forward', 'right' => true]] : []),
            ['key' => 'profit', 'label' => 'Profit to be received', 'right' => true],
            ['key' => 'income', 'label' => 'Other income', 'right' => true],
            ['key' => 'net', 'label' => 'Net payable', 'right' => true],
            ['key' => 'payout', 'label' => 'Rounded payable', 'right' => true],
        ];

        return [
            'title' => 'Share distribution report',
            'header' => [
                [
                    ['Group', $shareOut->group->name],
                    ['Share out', "{$shareOut->share_out_number} · ".ucfirst($shareOut->status)],
                    ['Currency', $shareOut->group->currency],
                ],
                [
                    ['Cycle', "{$cycle->name}: {$cycle->start_date->toDateString()} to {$cycle->end_date->toDateString()}"],
                    ['Financial cutoff', $shareOut->cutoff_date?->toDateString() ?? ''],
                    ['Payout rounding', str_replace('_', ' ', $shareOut->settings['payout_rounding'] ?? 'none')],
                ],
                array_values(array_filter([
                    ['Profit pool', $number((float) $shareOut->distributable_profit)],
                    ['Total counted shares', $number($counted)],
                    $counted > 0 ? ['Profit per counted share', $number($profit / 100 / $counted)] : ['Profit per counted share', '–'],
                ])),
            ],
            'notes' => [
                'Share capital is the value of all the member\'s shares at the price paid. Other income is the income shared equally plus the money paid back from other funds.',
            ],
            'columns' => $columns,
            'rows' => $lines->map(fn (array $line) => [
                'name' => "{$line['name']} ({$line['number']})",
                'average' => $line['average'] === null ? '–' : $number($line['average']),
                'counted' => $number($line['counted']),
                'total' => (string) $line['total'],
                'capital' => $money($line['capital']),
                'carried' => $money($line['carried']),
                'profit' => $money($line['profit']),
                'income' => $money($line['income']),
                'net' => $money($line['net']),
                'payout' => $money($line['payout']),
            ])->all(),
            'totals' => [
                'name' => 'Total',
                'average' => '',
                'counted' => $number($counted),
                'total' => (string) $lines->sum('total'),
                'capital' => $money($lines->sum('capital')),
                'carried' => $money($lines->sum('carried')),
                'profit' => $money($profit),
                'income' => $money($lines->sum('income')),
                'net' => $money($lines->sum('net')),
                'payout' => $money($lines->sum('payout')),
            ],
        ];
    }
}
