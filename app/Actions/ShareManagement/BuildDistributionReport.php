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
     * shares held, the profit, the net payable and the rounded amount to pay. Amounts are formatted for display.
     *
     * @param  Collection<int, MemberShareOut>|null  $rows  the member rows to show; every member when null
     * @return array{header: array<int, array{0: string, 1: string}>, title: string, columns: array<int, array{key: string, label: string, right: bool}>, rows: array<int, array<string, string>>, totals: array<string, string>}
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
            'profit' => Money::cents($row->profit_amount),
            'net' => Money::cents($row->net_payable),
            'payout' => Money::cents($row->payout_amount),
        ]);

        $counted = $lines->sum('counted');
        $profit = $lines->sum('profit');
        $money = fn (int $cents): string => number_format($cents / 100, 2);

        return [
            'title' => 'Share distribution report',
            'header' => array_values(array_filter([
                ['Group', $shareOut->group->name],
                ['Share out', "{$shareOut->share_out_number} · ".ucfirst($shareOut->status)],
                ['Cycle', "{$cycle->name}: {$cycle->start_date->toDateString()} to {$cycle->end_date->toDateString()}"],
                ['Financial cutoff', $shareOut->cutoff_date?->toDateString() ?? ''],
                ['Profit pool', $number((float) $shareOut->distributable_profit)],
                ['Total counted shares', $number($counted)],
                $counted > 0 ? ['Profit per counted share', $number($profit / 100 / $counted)] : null,
                ['Payout rounding', str_replace('_', ' ', $shareOut->settings['payout_rounding'] ?? 'none')],
                ['Currency', $shareOut->group->currency],
            ])),
            'columns' => [
                ['key' => 'name', 'label' => 'Name', 'right' => false],
                ['key' => 'average', 'label' => 'Monthly average shares', 'right' => true],
                ['key' => 'counted', 'label' => 'Shares counted for profit', 'right' => true],
                ['key' => 'total', 'label' => 'Total shares (all)', 'right' => true],
                ['key' => 'profit', 'label' => 'Profit to be received', 'right' => true],
                ['key' => 'net', 'label' => 'Net payable', 'right' => true],
                ['key' => 'payout', 'label' => 'Rounded payable', 'right' => true],
            ],
            'rows' => $lines->map(fn (array $line) => [
                'name' => "{$line['name']} ({$line['number']})",
                'average' => $line['average'] === null ? '–' : $number($line['average']),
                'counted' => $number($line['counted']),
                'total' => (string) $line['total'],
                'profit' => $money($line['profit']),
                'net' => $money($line['net']),
                'payout' => $money($line['payout']),
            ])->all(),
            'totals' => [
                'name' => 'Total',
                'average' => '',
                'counted' => $number($counted),
                'total' => (string) $lines->sum('total'),
                'profit' => $money($profit),
                'net' => $money($lines->sum('net')),
                'payout' => $money($lines->sum('payout')),
            ],
        ];
    }
}
