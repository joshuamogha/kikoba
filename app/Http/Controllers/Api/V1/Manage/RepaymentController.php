<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\LoanManagement\ApproveLoanRepayment;
use App\Actions\LoanManagement\ChangeLoanRepayment;
use App\Actions\LoanManagement\RecordLoanRepayments;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoanManagement\StoreLoanRepaymentRequest;
use App\Http\Requests\LoanManagement\UpdateLoanRepaymentRequest;
use App\Http\Resources\Api\V1\Manage\RepaymentResource;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Loan repayments: recording them, and approving each so that it counts against the loan.
 */
class RepaymentController extends Controller
{
    use AnswersLeaders;

    private const RELATIONS = ['loan', 'groupMember', 'paymentMethod'];

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:pending,approved'], 'q' => ['nullable', 'string', 'max:100']]);
        $search = trim($request->string('q')->toString());

        return RepaymentResource::collection(LoanRepayment::query()->whereHas('loan', fn ($loan) => $loan->where('group_id', $group->id))->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->integer('loan_id') > 0, fn ($query) => $query->where('loan_id', $request->integer('loan_id')))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('repayment_number', 'like', "%{$search}%")
                ->orWhereHas('groupMember', fn ($member) => $member->where('name', 'like', "%{$search}%")->orWhere('member_number', 'like', "%{$search}%"))))
            ->orderByDesc('payment_date')->orderByDesc('id')->paginate(20)->withQueryString());
    }

    /**
     * Record one repayment, or several (send "payments") for the same loan. They are pending until approved.
     */
    public function store(StoreLoanRepaymentRequest $request, Group $group, RecordLoanRepayments $record): JsonResponse
    {
        $loan = $group->loans()->findOrFail($request->validated('loan_id'));
        $repayments = $record->handle($loan, $request->user(), $request->validated('payment_method_id'), $request->entries());

        return response()->json([
            'message' => count($repayments) > 1 ? count($repayments).' repayments have been recorded.' : 'The repayment has been recorded.',
            'data' => RepaymentResource::collection(collect($repayments)->each->load(self::RELATIONS))->resolve(),
        ], 201);
    }

    public function update(UpdateLoanRepaymentRequest $request, Group $group, LoanRepayment $loanRepayment, ChangeLoanRepayment $change): JsonResponse
    {
        $repayment = $this->attempt(fn () => $change->update($loanRepayment, $request->safe()->only(['payment_method_id', 'payment_date', 'amount', 'external_reference'])));

        return $this->answer(new RepaymentResource($repayment->load(self::RELATIONS)), 'The repayment has been updated.');
    }

    public function destroy(Group $group, LoanRepayment $loanRepayment, ChangeLoanRepayment $change): JsonResponse
    {
        $this->attempt(fn () => $change->delete($loanRepayment));

        return response()->json(['message' => 'The repayment has been deleted.']);
    }

    public function approve(Request $request, Group $group, LoanRepayment $loanRepayment, ApproveLoanRepayment $approve): JsonResponse
    {
        $this->attempt(fn () => $approve->handle($loanRepayment, $request->user()));

        return $this->answer(new RepaymentResource($loanRepayment->load(self::RELATIONS)), 'The repayment has been approved.');
    }
}
