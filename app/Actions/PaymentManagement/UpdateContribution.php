<?php

namespace App\Actions\PaymentManagement;

use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\PaymentManagement\Contribution;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\UserManagement\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UpdateContribution
{
    public const SHARE_LINKED_MESSAGE = 'This contribution records a share purchase, so it cannot be deleted. Reverse the purchase on the Shares page instead.';

    public const CLOSED_CYCLE_MESSAGE = 'A contribution in a closed cycle cannot be deleted. Reopen the cycle first.';

    public const ADJUSTED_SHARES_MESSAGE = 'Some of these shares were already returned or reversed, so the member, month and share amount cannot change.';

    public function __construct(private ResolveFinancialCycle $resolveCycle, private RecordSharePurchase $recordShares) {}

    /**
     * Correct a contribution: member, date, month, method, reference, the amount per fund and, when given, the cycle. Leaders may
     * edit any contribution, including one in a closed or shared-out cycle; share outs are not recalculated. An approved
     * contribution keeps its status and its payment transaction is updated to match. Shares it bought follow it, and are recorded
     * again when the member, month or share amount changes.
     *
     * @param  array<string, mixed>  $attributes  group_member_id, payment_method_id, contribution_date, external_reference, notes, financial_cycle_id
     * @param  array<int, array{group_fund_id: int|string, amount: int|float|string}>  $items
     *
     * @throws InvalidArgumentException when shares that were returned or reversed would have to change
     */
    public function handle(Contribution $contribution, User $user, Carbon $period, array $attributes, array $items): Contribution
    {
        DB::transaction(function () use ($contribution, $user, $period, $attributes, $items): void {
            $paidMonth = $contribution->contributionItems()->first()?->period_start;
            $sharesBefore = $this->sharesAmount($contribution);
            $memberBefore = $contribution->group_member_id;

            $cycleId = $attributes['financial_cycle_id'] ?? ($paidMonth?->isSameMonth($period)
                ? $contribution->financial_cycle_id
                : $this->resolveCycle->forMonth($contribution->group, $period, $user->id)->id);

            $contribution->update([
                ...$attributes,
                'financial_cycle_id' => $cycleId,
                'total_amount' => collect($items)->sum('amount'),
            ]);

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

            $sharesChanged = $contribution->group_member_id !== $memberBefore
                || $paidMonth?->isSameMonth($period) === false
                || $this->sharesAmount($contribution) !== $sharesBefore;

            $this->syncShares($contribution, $user, $sharesChanged);
        });

        return $contribution->refresh();
    }

    /**
     * The amount, in cents, the contribution puts into the Shares fund.
     */
    private function sharesAmount(Contribution $contribution): int
    {
        return Money::cents($contribution->contributionItems()->whereHas('groupFund.fundType', fn ($type) => $type->where('code', 'SHR'))->sum('amount'));
    }

    private function syncShares(Contribution $contribution, User $user, bool $sharesChanged): void
    {
        $purchases = $contribution->shareTransactions()->pluck('id');
        $adjustments = MemberShareTransaction::query()->whereIn('source_transaction_id', $purchases);

        if ($sharesChanged) {
            throw_if($adjustments->exists(), InvalidArgumentException::class, self::ADJUSTED_SHARES_MESSAGE);

            $contribution->shareTransactions()->delete();

            if ($contribution->status === 'approved') {
                $this->recordShares->recordFromContribution($contribution->unsetRelations(), $user);
            }

            return;
        }

        $contribution->shareTransactions()->update([
            'financial_cycle_id' => $contribution->financial_cycle_id,
            'transaction_date' => $contribution->contribution_date->toDateString(),
            'reference' => $contribution->external_reference,
        ]);
        $adjustments->whereNull('member_share_out_id')->update(['financial_cycle_id' => $contribution->financial_cycle_id]);
    }
}
