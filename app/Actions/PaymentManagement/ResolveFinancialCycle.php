<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\UserManagement\Group;
use Illuminate\Support\Carbon;

class ResolveFinancialCycle
{
    /**
     * The cycle that covers the date: an open one first, then a draft one (which is opened, because the leaders defined it for these
     * months, unless another cycle is already open), then any other, such as a closed cycle when old data is back-captured. When no
     * cycle covers the date, a calendar-year cycle is created, shortened so that it never overlaps an existing cycle. A group has only
     * one open cycle at a time: the new cycle is opened only when none is open, otherwise it is created closed (it holds old data).
     */
    public function handle(Group $group, Carbon $date, int $userId): FinancialCycle
    {
        return $this->resolve($group, $date, $date, $date, $userId);
    }

    /**
     * The cycle for a month that is paid for (contributions and shares). A cycle may start or end in the middle of a month, so every
     * cycle that covers any day of the month counts, with the same preference as above: a shared month goes to the open cycle.
     */
    public function forMonth(Group $group, Carbon $period, int $userId): FinancialCycle
    {
        return $this->resolve($group, $period->copy()->startOfMonth(), $period->copy()->endOfMonth(), $period, $userId);
    }

    /**
     * The cycle a newly added contribution belongs to: the group's current (open) cycle, whatever month it pays for. Without an open
     * cycle it falls back to the cycle of that month.
     */
    public function forNewContribution(Group $group, Carbon $period, int $userId): FinancialCycle
    {
        return $group->financialCycles()->where('status', 'open')->orderByDesc('start_date')->first() ?? $this->forMonth($group, $period, $userId);
    }

    private function resolve(Group $group, Carbon $from, Carbon $to, Carbon $date, int $userId): FinancialCycle
    {
        $covering = $group->financialCycles()
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->orderBy('start_date')
            ->get();

        $existing = $covering->firstWhere('status', 'open') ?? $covering->firstWhere('status', 'draft') ?? $covering->first();

        $hasOpenCycle = $group->financialCycles()->where('status', 'open')->exists();

        if ($existing !== null) {
            if ($existing->status === 'draft' && ! $hasOpenCycle) {
                $existing->update(['status' => 'open', 'opened_by' => $userId]);
            }

            return $existing;
        }

        $start = $date->copy()->startOfYear();
        $end = $date->copy()->endOfYear();

        $previousEnd = $group->financialCycles()->whereDate('end_date', '<', $date)->whereDate('end_date', '>=', $start)->max('end_date');
        $nextStart = $group->financialCycles()->whereDate('start_date', '>', $date)->whereDate('start_date', '<=', $end)->min('start_date');

        if ($previousEnd !== null) {
            $start = Carbon::parse($previousEnd)->addDay();
        }

        if ($nextStart !== null) {
            $end = Carbon::parse($nextStart)->subDay();
        }

        return $group->financialCycles()->create([
            'contribution_frequency_id' => $group->ensureGroupSetting()->contribution_frequency_id,
            'name' => 'Cycle '.$date->year,
            'cycle_number' => $group->financialCycles()->max('cycle_number') + 1,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            ...$hasOpenCycle
                ? ['status' => 'closed', 'closed_by' => $userId, 'closed_at' => now()]
                : ['status' => 'open', 'opened_by' => $userId],
        ]);
    }
}
