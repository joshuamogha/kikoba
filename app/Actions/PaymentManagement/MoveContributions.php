<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\Contribution;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MoveContributions
{
    /**
     * The contributions of a cycle, optionally only those paid on or after a date, or only the chosen ones.
     *
     * @param  array<int, int|string>|null  $ids
     * @return Builder<Contribution>
     */
    public function candidates(FinancialCycle $from, ?Carbon $paidFrom = null, ?array $ids = null): Builder
    {
        return Contribution::query()
            ->where('financial_cycle_id', $from->id)
            ->when($paidFrom !== null, fn ($query) => $query->whereDate('contribution_date', '>=', $paidFrom))
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('id');
    }

    /**
     * Move contributions, with the shares they bought and any returns or reversals of those shares, to another cycle of the group.
     * Only the cycle changes: amounts, months, dates and cash records stay as they are. The source cycle may be closed.
     *
     * @param  array<int, int|string>|null  $only  the ids of the contributions to move; all that match when null
     * @return array{contributions: int, shares: int}
     *
     * @throws InvalidArgumentException
     */
    public function handle(FinancialCycle $from, FinancialCycle $to, ?Carbon $paidFrom = null, ?array $only = null): array
    {
        return DB::transaction(function () use ($from, $to, $paidFrom, $only): array {
            // Share outs and share adjustments of a group take the same lock, so neither can start during the move.
            Group::query()->lockForUpdate()->findOrFail($from->group_id);

            $this->ensureCanMove($from->refresh(), $to->refresh());

            $ids = $this->candidates($from, $paidFrom, $only)->lockForUpdate()->pluck('id');
            $purchases = MemberShareTransaction::query()->whereIn('contribution_id', $ids)->pluck('id');

            $shares = MemberShareTransaction::query()
                ->whereNull('member_share_out_id')
                ->where(fn ($query) => $query->whereIn('id', $purchases)->orWhereIn('source_transaction_id', $purchases))
                ->update(['financial_cycle_id' => $to->id]);

            Contribution::query()->whereIn('id', $ids)->update(['financial_cycle_id' => $to->id]);

            return ['contributions' => $ids->count(), 'shares' => $shares];
        });
    }

    /**
     * @throws InvalidArgumentException when the cycles differ in group, the target is closed, or either has a share out that is in force
     */
    public function ensureCanMove(FinancialCycle $from, FinancialCycle $to): void
    {
        throw_if($from->is($to), InvalidArgumentException::class, 'Choose two different cycles.');
        throw_if($from->group_id !== $to->group_id, InvalidArgumentException::class, 'Both cycles must belong to the same group.');
        throw_if($to->status === 'closed', InvalidArgumentException::class, "{$to->name} is closed. Contributions can only be moved into a cycle that is not closed.");

        foreach ([$from, $to] as $cycle) {
            throw_if(
                $cycle->shareOuts()->whereIn('status', [ShareOut::APPROVED, ShareOut::POSTED])->exists(),
                InvalidArgumentException::class,
                "{$cycle->name} has an approved or posted share out. Withdraw its approval, or reverse it, first.",
            );
        }
    }
}
