<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ActsAsMember;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CycleResource;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SummaryController extends Controller
{
    use ActsAsMember;

    /**
     * The person's home screen for a group: what they hold, owe and are owed.
     */
    public function show(Request $request, Group $group): JsonResponse
    {
        $member = $this->member($request);
        $cycle = $this->cycle($request, $group);

        $holdings = $member->memberShareTransactions()->holdings();
        $shares = (int) $holdings->clone()->sum(MemberShareTransaction::signed('number_of_shares'));
        $sharesValue = $holdings->clone()->sum(MemberShareTransaction::signed('total_amount'));

        $contributed = $cycle === null ? 0 : $member->contributions()->where('status', 'approved')->where('financial_cycle_id', $cycle->id)->sum('total_amount');

        $payouts = $member->memberShareOuts()->whereHas('shareOut', fn ($shareOut) => $shareOut->where('status', ShareOut::POSTED))->get();
        $owedToMember = $payouts->sum(fn ($row) => max(0, Money::cents($row->payout_amount) - Money::cents($row->amount_paid)));

        return response()->json(['data' => [
            'group' => ['id' => $group->id, 'name' => $group->name, 'currency' => $group->currency],
            'cycle' => $cycle === null ? null : (new CycleResource($cycle))->resolve(),
            'shares' => $shares,
            'shares_value' => Money::decimal(Money::cents($sharesValue)),
            'contributed_this_cycle' => Money::decimal(Money::cents($contributed)),
            'loan_outstanding' => Money::decimal(Money::cents($member->loans()->sum('outstanding_balance'))),
            'fines_balance' => Money::decimal(Money::cents($member->memberFines()->where('status', '!=', 'waived')->sum('balance'))),
            'payout_balance' => Money::decimal($owedToMember),
        ]]);
    }
}
