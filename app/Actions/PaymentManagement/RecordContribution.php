<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\Contribution;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RecordContribution
{
    public function __construct(private ResolveFinancialCycle $resolveCycle) {}

    /**
     * Record one pending contribution: its funds, and the cycle of the month it pays for.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array{group_fund_id: int|string, amount: int|float|string}>  $items
     */
    public function handle(Group $group, User $user, Carbon $date, Carbon $period, array $attributes, array $items): Contribution
    {
        return DB::transaction(function () use ($group, $user, $date, $period, $attributes, $items): Contribution {
            $contribution = $group->contributions()->create([
                ...$attributes,
                'financial_cycle_id' => $this->resolveCycle->forMonth($group, $period, $user->id)->id,
                'contribution_number' => 'PENDING-'.uniqid(),
                'total_amount' => collect($items)->sum('amount'),
                'status' => 'pending',
                'received_by' => $user->id,
            ]);

            $contribution->contributionItems()->createMany(
                collect($items)->map(fn (array $item) => [
                    'group_fund_id' => $item['group_fund_id'],
                    'amount' => $item['amount'],
                    'period_start' => $period->toDateString(),
                    'period_end' => $period->copy()->endOfMonth()->toDateString(),
                ])->all()
            );
            $contribution->update(['contribution_number' => sprintf('CON-%d-%06d', $date->year, $contribution->id)]);

            return $contribution;
        });
    }
}
