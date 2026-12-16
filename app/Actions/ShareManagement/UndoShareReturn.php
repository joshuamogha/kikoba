<?php

namespace App\Actions\ShareManagement;

use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UndoShareReturn
{
    public function __construct(private RecordSharePurchase $recordPurchase) {}

    /**
     * Undo a share return recorded by mistake. The member holds the shares again under the original purchase and contribution.
     * The return is kept, marked reversed, and its money-out payment transaction is removed.
     *
     * @throws ValidationException
     */
    public function handle(Group $group, MemberShareTransaction $return): void
    {
        DB::transaction(function () use ($group, $return): void {
            // Share outs, payouts and share adjustments of a group happen one at a time.
            Group::query()->lockForUpdate()->findOrFail($group->id);

            $return = MemberShareTransaction::query()->with('groupMember')->lockForUpdate()->findOrFail($return->id);

            if ($return->transaction_type !== MemberShareTransaction::RETURN || $return->status !== 'approved' || $return->member_share_out_id !== null) {
                $this->fail('Only a return made on the Shares page can be undone.');
            }

            // A share out approved or posted since the return was worked out without these shares.
            if (ShareOut::query()
                ->where('financial_cycle_id', $return->financial_cycle_id)
                ->whereIn('status', [ShareOut::APPROVED, ShareOut::POSTED])
                ->where(fn ($query) => $query->where('approved_at', '>=', $return->created_at)->orWhere('posted_at', '>=', $return->created_at))
                ->exists()) {
                $this->fail('A share out of this cycle was approved or posted after the return. Withdraw or reverse it first.');
            }

            $maximum = $group->ensureGroupSetting()->maximum_shares;
            $period = $return->period_start ?? $return->transaction_date;

            if ($maximum !== null && $this->recordPurchase->heldIn($return->groupMember, $period) + $return->number_of_shares > $maximum) {
                $this->fail('The member has since bought shares for '.$period->format('F Y').', so undoing this return would go over the monthly maximum.');
            }

            $return->paymentTransactions()->delete();
            $return->update(['status' => 'reversed']);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
