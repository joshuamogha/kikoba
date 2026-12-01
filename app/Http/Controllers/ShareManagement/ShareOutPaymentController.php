<?php

namespace App\Http\Controllers\ShareManagement;

use App\Actions\PaymentManagement\RecordPaymentTransaction;
use App\Actions\ReportManagement\BuildCashReconciliation;
use App\Actions\ShareManagement\ReverseShareOutPayment;
use App\Actions\ShareManagement\ShareOutSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShareManagement\StoreShareOutPaymentRequest;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\ShareManagement\ShareOutPayment;
use App\Models\UserManagement\Group;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ShareOutPaymentController extends Controller
{
    /**
     * Record a payment made to one member of a posted share out, if the group has the cash for it.
     */
    public function store(StoreShareOutPaymentRequest $request, Group $group, ShareOut $shareOut, BuildCashReconciliation $cash, RecordPaymentTransaction $recordPayment): JsonResponse
    {
        if ($shareOut->status !== ShareOut::POSTED) {
            return $this->failure('member_share_out_id', 'Approve and post the share out before recording payments.');
        }

        if ($shareOut->payout_status === ShareOut::PAID) {
            return $this->failure('member_share_out_id', 'This share out is already fully paid.');
        }

        $payment = DB::transaction(function () use ($request, $group, $shareOut, $cash, $recordPayment): ShareOutPayment|JsonResponse {
            // One payment of the group at a time, so two cannot spend the same cash.
            Group::query()->lockForUpdate()->findOrFail($group->id);

            // Lock the row so two payments recorded at once cannot pay more than is owed.
            $row = MemberShareOut::query()->lockForUpdate()->findOrFail($request->integer('member_share_out_id'));
            $balance = Money::cents($row->payout_amount) - Money::cents($row->amount_paid);
            $amount = Money::cents($request->input('amount'));

            if ($shareOut->settings !== null && ! $shareOut->settings['allow_partial_payouts'] && $amount < $balance) {
                return $this->failure('amount', 'Part payments are not allowed in this share out: pay the full '.number_format($balance / 100, 2).'.');
            }

            $block = $row->payoutBlock($shareOut);

            if ($block !== null) {
                return $this->failure('amount', $block);
            }

            if ($amount > $balance) {
                return $this->failure('amount', 'The amount is more than the '.number_format($balance / 100, 2).' still owed to this member.');
            }

            $available = Money::cents($cash->handle($group, null, null, null)['balance']);

            if ($amount > $available) {
                return $this->failure('amount', 'The group does not have enough cash: the cash reconciliation shows '.number_format($available / 100, 2).' available.');
            }

            $payment = $row->shareOutPayments()->create([
                'payment_number' => sprintf('%s-P%04d', $shareOut->share_out_number, ShareOutPayment::query()
                    ->whereIn('member_share_out_id', $shareOut->memberShareOuts()->select('id'))->count() + 1),
                'payment_date' => $request->input('payment_date'),
                'amount' => Money::decimal($amount),
                'payment_method_id' => $request->integer('payment_method_id'),
                'external_reference' => $request->input('external_reference'),
                'status' => ShareOutPayment::PAID,
                'approved_by' => $request->user()->id,
            ]);

            $recordPayment->handle($payment, $request->user());

            $paid = Money::cents($row->amount_paid) + $amount;
            $settled = $paid >= Money::cents($row->payout_amount);

            $row->update([
                'amount_paid' => Money::decimal($paid),
                'status' => $settled ? MemberShareOut::PAID : MemberShareOut::PARTIAL,
                'paid_at' => $settled ? now() : null,
            ]);

            $shareOut->refreshPayoutStatus();

            return $payment;
        });

        if ($payment instanceof JsonResponse) {
            return $payment;
        }

        return response()->json(['message' => 'Payment recorded.'], 201);
    }

    /**
     * Cancel a payment, keeping it on record.
     */
    public function reverse(Request $request, Group $group, ShareOut $shareOut, ShareOutPayment $shareOutPayment, ReverseShareOutPayment $reverse): JsonResponse
    {
        Gate::authorize('manageShareOuts', $group);
        abort_unless($shareOut->settings === null || ShareOutSettings::userHolds($request->user(), $group, $shareOut->settings['approver_roles']), 403, 'Your role may not reverse payments for this group.');

        $reason = $request->validate(['reason' => ['required', 'string', 'max:900']])['reason'];

        $reverse->handle($shareOut, $shareOutPayment, $request->user(), $reason);

        return response()->json(['message' => 'Payment reversed.']);
    }

    private function failure(string $field, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
    }
}
