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
     * @param  array<string, mixed>  $settings
     * @return Collection<int, array{lots: array<int, array{id: int, shares: int, price: int, date: string, period: string, cycle_id: int}>, units: int, qualifying: float, months: array<string, int>}>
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
                        $units += $this->averagedShares($purchase, $cycle, $settings, $months);
                    } elseif ($method === 'share_days') {
                        $units += $this->shareDays($purchase, $start, $cutoff);
                    }
                }

                $units = match ($method) {
                    'paid_shares' => $held,
                    'equal' => 1,
                    'none' => 0,
                    default => $units,
                };

                ksort($months);

                return [
                    'lots' => $lots,
                    'units' => $units,
                    'qualifying' => $method === 'average_monthly_shares' ? $units / (int) $settings['averaging_months'] : $held,
                    'months' => $months,
                ];
            });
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
     * A purchase counts towards the average when it is for one of the first N months of the cycle and was paid by the end of
     * month N plus the grace days. Later purchases are capital only.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, int>  $months
     */
    private function averagedShares(MemberShareTransaction $purchase, FinancialCycle $cycle, array $settings, array &$months): int
    {
        $first = $cycle->start_date->copy()->startOfMonth();
        $last = $first->copy()->addMonthsNoOverflow((int) $settings['averaging_months'] - 1);
        $deadline = $last->copy()->endOfMonth()->addDays((int) $settings['grace_days'])->toDateString();
        $month = ($purchase->period_start ?? $purchase->transaction_date)->copy()->startOfMonth();

        if ($purchase->financial_cycle_id !== $cycle->id || $month->lt($first) || $month->gt($last) || $purchase->transaction_date->toDateString() > $deadline) {
            return 0;
        }

        $shares = $this->sharesOn($purchase, min($deadline, $settings['cutoff_date']));
        $key = $month->format('Y-m');
        $months[$key] = ($months[$key] ?? 0) + $shares;

        return $shares;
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
