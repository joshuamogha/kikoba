<?php

namespace App\Actions\ShareManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ResolveShareHoldings
{
    /**
     * Each member's shares at the cutoff, keyed by group member id.
     *
     * Capital: `lots` are the purchases whose capital this share out settles, less every return and reversal whenever dated, so
     * capital already given back is never given twice.
     *
     * Profit: `units` is the weight of the chosen method (shares, the total bought in the averaging months, or share-days) and
     * `qualifying` the number compared with the minimum. A reversal always removes shares, because they were never really
     * bought. A return removes them from its effective date.
     *
     * With the average method, `months` are the shares of the averaging months and `later_months` what was bought and counted in
     * each month after them. `counted` is the number of shares the profit is worked out on.
     *
     * @param  array<string, mixed>  $settings
     * @return Collection<int, array{lots: array<int, array{id: int, shares: int, price: int, date: string, period: string, cycle_id: int}>, units: int, qualifying: float, months: array<string, int>, later_months: array<string, array{bought: int, counted: float}>, counted: float|null}>
     */
    public function handle(FinancialCycle $cycle, array $settings): Collection
    {
        $start = $cycle->start_date->toDateString();
        $cutoff = $settings['cutoff_date'];
        $method = $settings['profit_method'];

        return MemberShareTransaction::query()
            ->where('group_id', $cycle->group_id)
            ->whereHas('financialCycle', fn ($query) => $query->whereDate('start_date', '<=', $start))
            ->holdings()
            ->where('transaction_type', MemberShareTransaction::PURCHASE)
            ->whereDate('transaction_date', '<=', $cutoff)
            ->with(['adjustments' => fn ($query) => $query->where('status', 'approved')])
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get()
            ->groupBy('group_member_id')
            ->map(function (Collection $purchases) use ($cycle, $settings, $start, $cutoff, $method): array {
                $lots = [];
                $units = 0;
                $held = 0;
                $months = [];
                $later = [];

                foreach ($purchases as $purchase) {
                    $inCycle = $purchase->financial_cycle_id === $cycle->id;
                    $remaining = $purchase->number_of_shares - (int) $purchase->adjustments->sum('number_of_shares');

                    if ($remaining > 0 && ($inCycle || $settings['capital_scope'] === 'all_held')) {
                        $lots[] = [
                            'id' => $purchase->id,
                            'shares' => $remaining,
                            'price' => Money::cents($purchase->price_per_share),
                            'date' => $purchase->transaction_date->toDateString(),
                            'period' => ($purchase->period_start ?? $purchase->transaction_date)->format('Y-m'),
                            'cycle_id' => $purchase->financial_cycle_id,
                        ];
                    }

                    if (! $inCycle && $settings['share_scope'] === 'cycle_only') {
                        continue;
                    }

                    $held += $this->sharesOn($purchase, $cutoff);

                    if ($method === 'average_monthly_shares') {
                        $this->addToMonth($purchase, $cycle, $settings, $months, $later);
                    } elseif ($method === 'share_days') {
                        $units += $this->shareDays($purchase, $start, $cutoff);
                    }
                }

                ksort($months);
                ksort($later);

                [$units, $counted, $laterMonths] = $method === 'average_monthly_shares'
                    ? $this->averaged($months, $later, $settings)
                    : [$units, null, []];

                $units = match ($method) {
                    'paid_shares' => $held,
                    'equal' => 1,
                    'none' => 0,
                    default => $units,
                };

                return [
                    'lots' => $lots,
                    'units' => $units,
                    'qualifying' => $method === 'average_monthly_shares' ? array_sum($months) / (int) $settings['averaging_months'] : $held,
                    'months' => $months,
                    'later_months' => $laterMonths,
                    'counted' => $counted,
                ];
            });
    }

    /**
     * The profit weight of the average method. The average is the shares of the averaging months divided by their number. When
     * later months count, each adds what was bought in it, but never more than that average.
     *
     * The weight is then kept multiplied by the number of averaging months, so that an average with a fraction stays exact.
     *
     * @param  array<string, int>  $months
     * @param  array<string, int>  $later
     * @param  array<string, mixed>  $settings
     * @return array{0: int, 1: float, 2: array<string, array{bought: int, counted: float}>} the weight, the shares counted and the later months
     */
    private function averaged(array $months, array $later, array $settings): array
    {
        $count = (int) $settings['averaging_months'];
        $total = array_sum($months);

        if (($settings['later_months'] ?? 'excluded') !== 'capped') {
            return [$total, (float) $total, array_map(fn (int $bought) => ['bought' => $bought, 'counted' => 0.0], $later)];
        }

        $weight = $total * $count;
        $rows = [];

        foreach ($later as $month => $bought) {
            // The average is $total / $count, so both sides are compared multiplied by $count.
            $part = max(0, min($bought * $count, $total));
            $weight += $part;
            $rows[$month] = ['bought' => $bought, 'counted' => round($part / $count, 2)];
        }

        return [$weight, round($weight / $count, 2), $rows];
    }

    /**
     * Shares of a purchase still counting for profit on a date.
     */
    private function sharesOn(MemberShareTransaction $purchase, string $date): int
    {
        $removed = $purchase->adjustments
            ->filter(fn (MemberShareTransaction $row) => $row->transaction_type === MemberShareTransaction::REVERSAL || $row->transaction_date->toDateString() <= $date)
            ->sum('number_of_shares');

        return $purchase->number_of_shares - (int) $removed;
    }

    /**
     * Add a purchase of the cycle to the month it is for. An averaging month counts when it was paid by the end of the last
     * averaging month plus the grace days; a later month when it was paid by the end of that month plus the grace days. A month
     * that starts after the cutoff is left out.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, int>  $months
     * @param  array<string, int>  $later
     */
    private function addToMonth(MemberShareTransaction $purchase, FinancialCycle $cycle, array $settings, array &$months, array &$later): void
    {
        $first = $cycle->start_date->copy()->startOfMonth();
        $last = $first->copy()->addMonthsNoOverflow((int) $settings['averaging_months'] - 1);
        $month = ($purchase->period_start ?? $purchase->transaction_date)->copy()->startOfMonth();

        if ($purchase->financial_cycle_id !== $cycle->id || $month->lt($first) || $month->gt($cycle->end_date) || $month->toDateString() > $settings['cutoff_date']) {
            return;
        }

        $isLater = $month->gt($last);
        $deadline = ($isLater ? $month : $last)->copy()->endOfMonth()->addDays((int) $settings['grace_days'])->toDateString();

        if ($purchase->transaction_date->toDateString() > $deadline) {
            return;
        }

        $shares = $this->sharesOn($purchase, min($deadline, $settings['cutoff_date']));
        $key = $month->format('Y-m');

        if ($isLater) {
            $later[$key] = ($later[$key] ?? 0) + $shares;
        } else {
            $months[$key] = ($months[$key] ?? 0) + $shares;
        }
    }

    /**
     * Shares times the calendar days they were held in the cycle: from the later of the cycle start and the payment date,
     * counting that day, through the cutoff. Shares returned stop counting on the effective date of the return.
     */
    private function shareDays(MemberShareTransaction $purchase, string $start, string $cutoff): int
    {
        $from = max($start, $purchase->transaction_date->toDateString());
        $days = fn (string $date): int => $date > $cutoff ? 0 : (int) Carbon::parse($date)->diffInDays(Carbon::parse($cutoff)) + 1;
        $total = 0;
        $reversed = 0;
        $returnedDays = 0;

        foreach ($purchase->adjustments as $row) {
            if ($row->transaction_type === MemberShareTransaction::REVERSAL) {
                $reversed += $row->number_of_shares;
            } else {
                $returnedDays += $row->number_of_shares * $days(max($from, $row->transaction_date->toDateString()));
            }
        }

        $total = ($purchase->number_of_shares - $reversed) * $days($from) - $returnedDays;

        return max(0, $total);
    }
}
