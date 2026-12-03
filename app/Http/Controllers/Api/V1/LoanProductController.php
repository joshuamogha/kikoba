<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\LoanManagement\PreviewLoanTerm;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PreviewLoanRequest;
use App\Http\Resources\Api\V1\LoanProductResource;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class LoanProductController extends Controller
{
    /**
     * The loan products a member can apply for, with their loan ranges.
     */
    public function index(Group $group): AnonymousResourceCollection
    {
        return LoanProductResource::collection($group->loanProducts()->where('status', 'active')->with('loanProductRanges')->orderBy('name')->get());
    }

    /**
     * The term and the date a loan would end for an amount, before the person applies.
     */
    public function preview(PreviewLoanRequest $request, Group $group, PreviewLoanTerm $preview): JsonResponse
    {
        $product = $group->loanProducts()->findOrFail($request->validated('loan_product_id'));

        return response()->json(['data' => $preview->handle(
            $product,
            (float) $request->validated('amount'),
            $request->filled('duration_months') ? $request->integer('duration_months') : null,
            Carbon::parse($request->validated('disbursement_date') ?? today()),
        )]);
    }
}
