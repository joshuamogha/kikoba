<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\Contribution;
use App\Models\UserManagement\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UpdateContribution
{
    public const SHARE_LINKED_MESSAGE = 'This contribution records a share purchase. Change the share purchase on the Shares page instead.';

    public const CLOSED_CYCLE_MESSAGE = 'A contribution in a closed cycle cannot be edited or deleted, and none can be moved into one. Reopen the cycle first.';

    public function __construct(private ResolveFinancialCycle $resolveCycle) {}

    /**
     * Correct a contribution: member, date, month, method, reference and the amount per fund. An approved contribution keeps its
     * status and its logged payment transaction is updated to match.
     *
     * @param  array<string, mixed>  $attributes  group_member_id, payment_method_id, contribution_date, external_reference, notes
     * @param  array<int, array{group_fund_id: int|string, amount: int|float|string}>  $items
     *
     * @throws InvalidArgumentException when the contribution records a share purchase, or its old or new cycle is closed
     */
    public function handle(Contribution $contribution, User $user, Carbon $period, array $attributes, array $items): Contribution
    {
        throw_if($contribution->shareTransactions()->exists(), InvalidArgumentException::class, self::SHARE_LINKED_MESSAGE);
        throw_if($contribution->isInClosedCycle(), InvalidArgumentException::class, self::CLOSED_CYCLE_MESSAGE);

        DB::transaction(function () use ($contribution, $user, $period, $attributes, $items): void {
            $paidMonth = $contribution->contributionItems()->first()?->period_start;

            $contribution->update([
                ...$attributes,
                'financial_cycle_id' => $paidMonth?->isSameMonth($period)
                    ? $contribution->financial_cycle_id
                    : $this->resolveCycle->forMonth($contribution->group, $period, $user->id)->id,
                'total_amount' => collect($items)->sum('amount'),
            ]);

            throw_if($contribution->load('financialCycle')->isInClosedCycle(), InvalidArgumentException::class, self::CLOSED_CYCLE_MESSAGE);

            $contribution->contributionItems()->delete();
            $contribution->contributionItems()->createMany(collect($items)->map(fn (array $item) => [
                'group_fund_id' => $item['group_fund_id'],
                'amount' => $item['amount'],
                'period_start' => $period->toDateString(),
                'period_end' => $period->copy()->endOfMonth()->toDateString(),
            ])->all());

            $contribution->paymentTransactions()->update([
                'group_member_id' => $contribution->group_member_id,
                'payment_method_id' => $contribution->payment_method_id,
                'amount' => $contribution->total_amount,
                'provider_transaction_id' => $contribution->external_reference,
            ]);
        });

        return $contribution->refresh();
    }
}
