<?php

namespace App\Actions\ShareManagement;

use App\Actions\PaymentManagement\RecordPaymentTransaction;
use App\Actions\PaymentManagement\ResolveFinancialCycle;
use App\Models\PaymentManagement\Contribution;
use App\Models\PaymentManagement\GroupFund;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use App\Models\UserManagement\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordSharePurchase
{
    /**
     * How many months a purchase may be carried forward when the monthly maximum is full.
     */
    public const MAX_MONTHS = 12;

    public function __construct(private ResolveFinancialCycle $resolveCycle, private RecordPaymentTransaction $recordPayment) {}

    /**
     * How many shares fit in each month, starting with $startPeriod. When the member's monthly maximum is reached, the rest of the
     * shares move to the next month, and so on. Nothing is recorded here.
     *
     * @return array<int, array{period: Carbon, shares: int}>
     *
     * @throws InvalidArgumentException when the shares do not fit in the next MAX_MONTHS months
     */
    public function allocate(GroupMember $member, int $shares, Carbon $startPeriod, ?int $maximumPerMonth): array
    {
        if ($maximumPerMonth === null) {
            return [['period' => $startPeriod->copy(), 'shares' => $shares]];
        }

        $allocations = [];
        $period = $startPeriod->copy();
        $remaining = $shares;

        for ($month = 0; $month < self::MAX_MONTHS && $remaining > 0; $month++) {
            $take = min($remaining, $maximumPerMonth - $this->heldIn($member, $period));

            if ($take > 0) {
                $allocations[] = ['period' => $period->copy(), 'shares' => $take];
                $remaining -= $take;
            }

            $period->addMonthNoOverflow();
        }

        if ($remaining > 0) {
            throw new InvalidArgumentException('There is no room for these shares in the next '.self::MAX_MONTHS.' months.');
        }

        return $allocations;
    }

    /**
     * Record an approved purchase, one record per month it is spread over. $createdAt, when given, becomes the created and updated time.
     *
     * @return array<int, MemberShareTransaction>
     *
     * @throws InvalidArgumentException when the shares do not fit in the next MAX_MONTHS months
     */
    public function handle(Group $group, GroupMember $member, User $approver, int $shares, Carbon $date, Carbon $startPeriod, ?string $reference, float $price, ?int $maximumPerMonth, ?Carbon $createdAt = null, ?Contribution $contribution = null): array
    {
        $allocations = $this->allocate($member, $shares, $startPeriod, $maximumPerMonth);

        return DB::transaction(function () use ($group, $member, $approver, $allocations, $date, $reference, $price, $createdAt, $contribution): array {
            $records = [];

            foreach ($allocations as ['period' => $period, 'shares' => $count]) {
                $attributes = [
                    'financial_cycle_id' => $contribution?->financial_cycle_id ?? $this->resolveCycle->forMonth($group, $period, $approver->id)->id,
                    'group_member_id' => $member->id,
                    'transaction_number' => 'PENDING-'.uniqid(),
                    'transaction_type' => 'purchase',
                    'number_of_shares' => $count,
                    'price_per_share' => $price,
                    'total_amount' => round($count * $price, 2),
                    'transaction_date' => $date->toDateString(),
                    'period_start' => $period->toDateString(),
                    'status' => 'approved',
                    'reference' => $reference,
                    'approved_by' => $approver->id,
                    'contribution_id' => $contribution?->id,
                ];

                $transaction = $group->memberShareTransactions()->forceCreate($createdAt === null ? $attributes : [...$attributes, 'created_at' => $createdAt, 'updated_at' => $createdAt]);

                $transaction->withoutTimestamps(fn () => $transaction->update(['transaction_number' => sprintf('SHR-%d-%06d', $date->year, $transaction->id)]));

                if ($contribution === null) {
                    $this->recordContribution($transaction, $approver, $createdAt);
                }

                $records[] = $transaction;
            }

            return $records;
        });
    }

    /**
     * How many whole shares an amount buys at the group's share price, or null when the price is not set or the amount is not an
     * exact multiple of it.
     */
    public function sharesFor(Group $group, float $amount): ?int
    {
        $price = (float) $group->ensureGroupSetting()->share_price;

        if ($price <= 0) {
            return null;
        }

        $shares = (int) round($amount / $price);

        return $shares > 0 && abs($shares * $price - $amount) < 0.005 ? $shares : null;
    }

    /**
     * Record the shares bought by an approved contribution that has an item in the Shares fund. The share records link to the
     * contribution, so no second contribution is made. Nothing is recorded when it has no such item or one that is not a whole
     * number of shares.
     *
     * @return array<int, MemberShareTransaction>
     *
     * @throws InvalidArgumentException when the shares do not fit in the next MAX_MONTHS months
     */
    public function recordFromContribution(Contribution $contribution, User $approver): array
    {
        $group = $contribution->group;
        $item = $contribution->contributionItems()
            ->whereHas('groupFund.fundType', fn ($type) => $type->where('code', 'SHR'))
            ->first();

        $shares = $item === null ? null : $this->sharesFor($group, (float) $item->amount);

        if ($shares === null || $contribution->shareTransactions()->exists()) {
            return [];
        }

        $setting = $group->ensureGroupSetting();

        return $this->handle(
            $group,
            $contribution->groupMember,
            $approver,
            $shares,
            $contribution->contribution_date,
            $item->period_start ?? $contribution->contribution_date,
            $contribution->external_reference,
            (float) $setting->share_price,
            $setting->maximum_shares,
            contribution: $contribution,
        );
    }

    /**
     * Record the money paid for a share purchase as an approved contribution to the group's Shares fund (with its payment
     * transaction), and link it to the purchase. Nothing is recorded when the group has no Shares fund or no payment method,
     * or when the purchase already has a contribution.
     */
    public function recordContribution(MemberShareTransaction $purchase, User $approver, ?Carbon $createdAt = null): ?Contribution
    {
        $group = $purchase->group;
        $fund = $this->sharesFund($group, $approver->id);
        $methodId = $group->paymentMethods()->where('code', 'CASH')->value('id') ?? $group->paymentMethods()->orderBy('id')->value('id');

        if ($purchase->contribution_id !== null || $fund === null || $methodId === null) {
            return null;
        }

        $stamps = $createdAt === null ? [] : ['created_at' => $createdAt, 'updated_at' => $createdAt];

        $contribution = $group->contributions()->forceCreate([
            'group_id' => $group->id,
            'financial_cycle_id' => $purchase->financial_cycle_id,
            'group_member_id' => $purchase->group_member_id,
            'contribution_number' => 'PENDING-'.uniqid(),
            'contribution_date' => $purchase->transaction_date->toDateString(),
            'total_amount' => $purchase->total_amount,
            'payment_method_id' => $methodId,
            'external_reference' => $purchase->reference,
            'status' => 'approved',
            'notes' => "Share purchase {$purchase->transaction_number}: {$purchase->number_of_shares} shares",
            'received_by' => $approver->id,
            'approved_by' => $approver->id,
            'approved_at' => $createdAt ?? now(),
            ...$stamps,
        ]);

        $period = $purchase->period_start ?? $purchase->transaction_date;

        $contribution->contributionItems()->forceCreate([
            'contribution_id' => $contribution->id,
            'group_fund_id' => $fund->id,
            'period_start' => $period->copy()->startOfMonth()->toDateString(),
            'period_end' => $period->copy()->endOfMonth()->toDateString(),
            'amount' => $purchase->total_amount,
            ...$stamps,
        ]);

        $contribution->withoutTimestamps(fn () => $contribution->update(['contribution_number' => sprintf('CON-%d-%06d', $purchase->transaction_date->year, $contribution->id)]));
        $purchase->withoutTimestamps(fn () => $purchase->update(['contribution_id' => $contribution->id]));
        $this->recordPayment->handle($contribution, $approver);

        return $contribution;
    }

    /**
     * The group's active fund for share capital (fund type code SHR). Groups that were set up without one get a "Hisa (Shares)" fund
     * the first time shares are recorded, as long as they have the Shares fund type and no fund already uses the code SHR.
     */
    public function sharesFund(Group $group, ?int $userId = null): ?GroupFund
    {
        $fund = $group->groupFunds()
            ->where('status', 'active')
            ->whereHas('fundType', fn ($type) => $type->where('code', 'SHR'))
            ->orderBy('id')
            ->first();

        $typeId = $group->fundTypes()->where('code', 'SHR')->value('id');

        if ($fund !== null || $typeId === null || $group->groupFunds()->where('code', 'SHR')->exists()) {
            return $fund;
        }

        return $group->groupFunds()->create([
            'fund_type_id' => $typeId,
            'name' => 'Hisa (Shares)',
            'code' => 'SHR',
            'description' => 'Share capital bought by members.',
            'minimum_contribution' => 0,
            'is_mandatory' => false,
            'is_distributable' => true,
            'is_loanable' => false,
            'status' => 'active',
            'created_by' => $userId ?? $group->created_by,
        ]);
    }

    /**
     * A short text such as "2 in January 2026, 5 in February 2026".
     *
     * @param  array<int, MemberShareTransaction>  $records
     */
    public static function describe(array $records): string
    {
        return collect($records)->map(fn (MemberShareTransaction $record) => $record->number_of_shares.' in '.$record->period_start->format('F Y'))->implode(', ');
    }

    public function heldIn(GroupMember $member, Carbon $period): int
    {
        return (int) MemberShareTransaction::query()
            ->where('group_member_id', $member->id)
            ->holdings()
            ->whereNull('member_share_out_id')
            ->whereDate('period_start', $period->toDateString())
            ->sum(MemberShareTransaction::signed('number_of_shares'));
    }
}
