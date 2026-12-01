<?php

namespace App\Http\Controllers\ShareManagement;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShareManagement\MemberShareOutResource;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShareOutPayoutController extends Controller
{
    /**
     * What is owed on the group's posted share outs: everyone's for those who manage them, otherwise the viewer's own. Capital
     * carried forward is not owed in cash and is totalled apart.
     */
    public function index(Request $request, Group $group): View|JsonResponse
    {
        Gate::authorize('view', $group);

        if (! $request->expectsJson()) {
            return view('backend.pages.groups.share-outs.payouts', ['group' => $group]);
        }

        $query = MemberShareOut::query()
            ->whereHas('shareOut', fn ($shareOut) => $shareOut->where('group_id', $group->id)->where('status', ShareOut::POSTED))
            ->when(! Gate::allows('manageShareOuts', $group), fn ($rows) => $rows->whereHas('groupMember', fn ($member) => $member->where('user_id', $request->user()->id)));

        $totals = $query->clone()->toBase()
            ->selectRaw('coalesce(sum(payout_amount), 0) as net, coalesce(sum(amount_paid), 0) as paid, coalesce(sum(capital_carried), 0) as carried')
            ->first();

        $rows = $query
            ->when($request->boolean('unpaid'), fn ($rows) => $rows->whereColumn('amount_paid', '<', 'payout_amount'))
            ->with(['groupMember', 'shareOut.financialCycle:id,name'])
            ->orderByDesc('share_out_id')
            ->orderBy('group_member_id')
            ->paginate(15)
            ->withQueryString();

        $rows->getCollection()->each(fn (MemberShareOut $row) => $row->blocked_reason = $row->payoutBlock($row->shareOut));

        return MemberShareOutResource::collection($rows)->additional([
            'totals' => [
                'net' => (float) $totals->net,
                'paid' => (float) $totals->paid,
                'unpaid' => round((float) $totals->net - (float) $totals->paid, 2),
                'carried' => (float) $totals->carried,
            ],
        ])->response();
    }
}
