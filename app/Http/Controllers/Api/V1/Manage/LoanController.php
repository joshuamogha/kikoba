<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\LoanManagement\DisburseLoan;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoanManagement\StoreLoanRequest;
use App\Http\Resources\Api\V1\Manage\LoanResource;
use App\Models\LoanManagement\Loan;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

/**
 * Loans of every member: disbursing an approved application and following each loan.
 */
class LoanController extends Controller
{
    use AnswersLeaders;

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:active,overdue,paid,written_off'], 'q' => ['nullable', 'string', 'max:100']]);
        $search = trim($request->string('q')->toString());

        return LoanResource::collection($group->loans()->with(['groupMember', 'loanProduct'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->integer('group_member_id') > 0, fn ($query) => $query->where('group_member_id', $request->integer('group_member_id')))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('loan_number', 'like', "%{$search}%")
                ->orWhereHas('groupMember', fn ($member) => $member->where('name', 'like', "%{$search}%")->orWhere('member_number', 'like', "%{$search}%"))))
            ->orderByDesc('disbursement_date')->orderByDesc('id')->paginate(20)->withQueryString());
    }

    public function show(Group $group, Loan $loan): JsonResponse
    {
        $loan->load(['groupMember', 'loanProduct', 'loanInstallments' => fn ($query) => $query->orderBy('installment_number'), 'loanRepayments' => fn ($query) => $query->with(['loan', 'groupMember', 'paymentMethod'])->orderByDesc('payment_date')->orderByDesc('id')]);

        return $this->answer(new LoanResource($loan), 'Loan loaded.');
    }

    /**
     * Disburse an approved application: create the loan and its installment schedule.
     */
    public function store(StoreLoanRequest $request, Group $group, DisburseLoan $disburse): JsonResponse
    {
        $application = $group->loanApplications()->findOrFail($request->validated('loan_application_id'));
        $loan = $disburse->handle($application, $request->user(), Carbon::parse($request->validated('disbursement_date')));

        return $this->answer(new LoanResource($loan->load(['groupMember', 'loanProduct'])), 'The loan has been disbursed.', 201);
    }
}
