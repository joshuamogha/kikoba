<?php

namespace App\Http\Controllers\ShareManagement;

use App\Actions\ShareManagement\BuildShareOutExport;
use App\Http\Controllers\Controller;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Support\TableExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShareOutExportController extends Controller
{
    /**
     * Download the share out summary, or one member's statement. Those who do not manage share outs only get their own.
     */
    public function show(Request $request, Group $group, ShareOut $shareOut, BuildShareOutExport $export): BinaryFileResponse|StreamedResponse|View
    {
        Gate::authorize('view', $group);

        $format = TableExport::choices($request, [])['format'];
        $row = null;

        if (! Gate::allows('manageShareOuts', $group)) {
            $row = $shareOut->memberShareOuts()->whereHas('groupMember', fn ($member) => $member->where('user_id', $request->user()->id))->firstOrFail();
        } elseif ($request->filled('member_share_out_id')) {
            $row = $shareOut->memberShareOuts()->findOrFail($request->integer('member_share_out_id'));
        }

        $title = $row === null ? 'Share out summary' : 'Share out statement';
        $filename = str("{$shareOut->share_out_number} {$title}".($row === null ? '' : " {$row->groupMember->member_number}"))->slug()->toString();

        return TableExport::respond($format, $filename, $group->name, $title, "{$shareOut->share_out_number} · ".ucfirst($shareOut->status), $export->handle($shareOut, $row));
    }
}
