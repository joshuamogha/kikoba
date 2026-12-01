<?php

namespace App\Http\Controllers\ShareManagement;

use App\Actions\ShareManagement\BuildDistributionReport;
use App\Http\Controllers\Controller;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShareOutDistributionReportController extends Controller
{
    /**
     * The distribution report as a page to print or save as PDF, or to download as an image. Those who do not manage share outs
     * only see their own row.
     */
    public function show(Request $request, Group $group, ShareOut $shareOut, BuildDistributionReport $report): View
    {
        Gate::authorize('view', $group);

        $rows = $shareOut->memberShareOuts()
            ->with('groupMember')
            ->when(! Gate::allows('manageShareOuts', $group), fn ($query) => $query->whereHas('groupMember', fn ($member) => $member->where('user_id', $request->user()->id)))
            ->orderBy('group_member_id')
            ->get();

        return view('backend.exports.distribution-report', [
            'report' => $report->handle($shareOut, $rows),
            'filename' => str("{$shareOut->share_out_number} distribution report")->slug()->toString(),
        ]);
    }
}
