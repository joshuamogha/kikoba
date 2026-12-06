<?php

namespace App\Http\Controllers\UserManagement;

use App\Actions\UserManagement\BuildMemberExport;
use App\Actions\UserManagement\BuildMemberList;
use App\Actions\UserManagement\ImportGroupMembers;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentManagement\Concerns\ResolvesPaymentGroup;
use App\Http\Requests\UserManagement\ImportGroupMembersRequest;
use App\Support\TableExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GroupMemberListController extends Controller
{
    use ResolvesPaymentGroup;

    /**
     * Show the members page, or the chosen group's members as JSON.
     */
    public function index(Request $request, BuildMemberList $list): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('backend.pages.user-management.members', ['groups' => $this->groupOptions($request->user())]);
        }

        $group = $this->groupFor($request);

        return $list->handle($request, $group, Gate::allows('manageMembers', $group));
    }

    /**
     * Download the members the list shows (same search and status) with only the chosen columns, as Excel, CSV or a print-ready
     * page to save as PDF. Only those who manage members may, as the export includes account emails.
     */
    public function export(Request $request, BuildMemberList $list): BinaryFileResponse|StreamedResponse|View
    {
        $group = $this->groupFor($request);
        Gate::authorize('manageMembers', $group);

        $columns = BuildMemberExport::columns();
        $choices = TableExport::choices($request, array_keys($columns));
        $status = $request->string('status')->toString();

        return TableExport::respond($choices['format'], 'members-'.str($group->name)->slug(), $group->name, 'Members', ($status === '' ? 'All statuses' : ucfirst($status)).' · '.$group->name, [
            TableExport::table($list->query($request, $group)->get(), $columns, $choices['columns']),
        ]);
    }

    /**
     * The CSV template for importing members.
     */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ImportGroupMembers::COLUMNS, escape: '\\');
            fputcsv($out, ['Asha Juma', '0712345678'], escape: '\\');
            fputcsv($out, ['John Mushi', '+255754123456'], escape: '\\');
            fclose($out);
        }, 'members-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Import members from an uploaded CSV file.
     */
    public function import(ImportGroupMembersRequest $request, ImportGroupMembers $import): JsonResponse
    {
        try {
            $result = $import->handle($request->group(), $request->user(), $request->file('file'));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['file' => [$exception->getMessage()]]], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['imported'].' '.str('member')->plural($result['imported']).' imported'.($result['skipped'] === [] ? '.' : ', '.count($result['skipped']).' skipped.'),
            'data' => $result,
        ]);
    }
}
