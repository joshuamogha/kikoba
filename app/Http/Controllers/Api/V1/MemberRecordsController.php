<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ReportManagement\BuildMemberStatement;
use App\Actions\ReportManagement\RenderMemberStatementPdf;
use App\Http\Controllers\Api\V1\Concerns\ActsAsMember;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContributionResource;
use App\Http\Resources\Api\V1\FineResource;
use App\Http\Resources\Api\V1\ShareOutResource;
use App\Http\Resources\Api\V1\ShareTransactionResource;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The person's own records in a group, read only. Every query starts from their own membership.
 */
class MemberRecordsController extends Controller
{
    use ActsAsMember;

    /**
     * Contributions, newest first. Pass financial_cycle_id for one cycle.
     */
    public function contributions(Request $request, Group $group): AnonymousResourceCollection
    {
        return ContributionResource::collection(
            $this->member($request)->contributions()
                ->when($request->filled('financial_cycle_id'), fn ($query) => $query->where('financial_cycle_id', $request->integer('financial_cycle_id')))
                ->with(['contributionItems.groupFund', 'paymentMethod', 'financialCycle'])
                ->latest('contribution_date')->latest('id')
                ->paginate(20)->withQueryString()
        );
    }

    /**
     * Share purchases, returns and reversals, newest first. Pass financial_cycle_id for one cycle.
     */
    public function shares(Request $request, Group $group): AnonymousResourceCollection
    {
        return ShareTransactionResource::collection(
            $this->member($request)->memberShareTransactions()->holdings()
                ->when($request->filled('financial_cycle_id'), fn ($query) => $query->where('financial_cycle_id', $request->integer('financial_cycle_id')))
                ->with('financialCycle')
                ->latest('transaction_date')->latest('id')
                ->paginate(20)->withQueryString()
        );
    }

    /**
     * Fines, newest first.
     */
    public function fines(Request $request, Group $group): AnonymousResourceCollection
    {
        return FineResource::collection(
            $this->member($request)->memberFines()->with('fineType')->latest('fine_date')->latest('id')->paginate(20)->withQueryString()
        );
    }

    /**
     * What the person receives from share-outs that have been posted, and how much of it was paid.
     */
    public function shareOuts(Request $request, Group $group): AnonymousResourceCollection
    {
        return ShareOutResource::collection(
            $this->member($request)->memberShareOuts()
                ->whereHas('shareOut', fn ($shareOut) => $shareOut->where('status', ShareOut::POSTED))
                ->with(['shareOut.financialCycle', 'shareOutPayments.paymentMethod'])
                ->latest('id')
                ->paginate(20)->withQueryString()
        );
    }

    /**
     * The person's statement for a financial cycle: shares and contributions by month, and their loans.
     */
    public function statement(Request $request, Group $group, BuildMemberStatement $build): JsonResponse
    {
        $cycle = $this->cycle($request, $group);

        return response()->json(['data' => $cycle === null ? null : [
            'group' => ['name' => $group->name, 'currency' => $group->currency],
            'cycle' => ['id' => $cycle->id, 'name' => $cycle->name, 'start_date' => $cycle->start_date->toDateString(), 'end_date' => $cycle->end_date->toDateString()],
            ...$build->handle($this->member($request), $cycle),
        ]]);
    }

    /**
     * The same statement as a PDF file, in Swahili, made on the server.
     */
    public function statementPdf(Request $request, Group $group, BuildMemberStatement $build, RenderMemberStatementPdf $render): Response
    {
        $cycle = $this->cycle($request, $group);

        abort_if($cycle === null, 404);

        $member = $this->member($request);
        $name = 'taarifa-'.str($member->name)->slug().'-'.str($cycle->name)->slug().'.pdf';

        return response($render->handle($group, $cycle, $build->handle($member, $cycle)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
        ]);
    }
}
