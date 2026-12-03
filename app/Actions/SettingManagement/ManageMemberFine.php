<?php

namespace App\Actions\SettingManagement;

use App\Actions\PaymentManagement\RecordPaymentTransaction;
use App\Actions\PaymentManagement\ResolveFinancialCycle;
use App\Models\PaymentManagement\FinePayment;
use App\Models\SettingManagement\MemberFine;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ManageMemberFine
{
    public function __construct(private ResolveFinancialCycle $resolveCycle, private RecordPaymentTransaction $record) {}

    /**
     * Issue a fine to a member.
     *
     * @param  array<string, mixed>  $attributes  group_member_id, fine_type_id, reason, fine_date, due_date, amount
     */
    public function issue(Group $group, User $user, array $attributes): MemberFine
    {
        $date = Carbon::parse($attributes['fine_date']);

        return DB::transaction(function () use ($group, $user, $attributes, $date): MemberFine {
            $fine = $group->memberFines()->create([
                ...$attributes,
                'financial_cycle_id' => $this->resolveCycle->handle($group, $date, $user->id)->id,
                'fine_number' => 'PENDING-'.uniqid(),
                'amount_paid' => 0,
                'balance' => $attributes['amount'],
                'status' => 'pending',
                'issued_by' => $user->id,
            ]);
            $fine->update(['fine_number' => sprintf('FN-%d-%06d', $date->year, $fine->id)]);

            return $fine;
        });
    }

    /**
     * @throws InvalidArgumentException when the fine is already settled
     */
    public function waive(MemberFine $fine, User $user, string $reason): MemberFine
    {
        throw_unless(in_array($fine->status, ['pending', 'partial'], true), InvalidArgumentException::class, 'Only an unpaid fine can be waived.');

        $fine->update(['status' => 'waived', 'balance' => 0, 'waiver_reason' => $reason, 'approved_by' => $user->id]);

        return $fine;
    }

    /**
     * Record a payment towards a fine.
     *
     * @param  array<string, mixed>  $attributes  amount, payment_method_id, payment_date, external_reference
     *
     * @throws InvalidArgumentException when the fine is already settled
     */
    public function pay(MemberFine $fine, User $user, array $attributes): MemberFine
    {
        DB::transaction(function () use ($fine, $user, $attributes): void {
            $locked = MemberFine::query()->lockForUpdate()->findOrFail($fine->id);

            throw_unless(in_array($locked->status, ['pending', 'partial'], true), InvalidArgumentException::class, 'This fine has nothing left to pay.');

            $payment = FinePayment::query()->create([
                ...$attributes,
                'member_fine_id' => $fine->id,
                'payment_number' => 'PENDING-'.uniqid(),
                'status' => 'approved',
                'received_by' => $user->id,
            ]);
            $payment->update(['payment_number' => sprintf('FP-%d-%06d', now()->year, $payment->id)]);

            $fine->refresh()->applyPayment($payment->amount);
            $this->record->handle($payment, $user);
        });

        return $fine->refresh();
    }
}
