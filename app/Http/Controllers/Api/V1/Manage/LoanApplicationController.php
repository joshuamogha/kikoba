<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\LoanManagement\ApproveLoanApplication;
use App\Actions\LoanManagement\RecordExistingLoan;
use App\Actions\LoanManagement\RejectLoanApplication;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoanManagement\ApproveLoanApplicationRequest;
use App\Http\Requests\LoanManagement\RecordLoanRequest;
use App\Http\Requests\LoanManagement\RejectLoanApplicationRequest;
use App\Http\Resources\Api\V1\Manage\LoanApplicationResource;
use App\Models\LoanManagement\LoanApplication;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Loan applications of every member, for the leaders and the Treasurer to decide.
 */
class LoanApplicationController extends Controller
{
    use AnswersLeaders;

    private const RELATIONS = ['groupMember', 'loanProduct', 'loanGuarantors.groupMember', 'loan:id,loan_application_id'];

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:submitted,approved,rejected,cancelled'], 'q' => ['nullable', 'string', 'max:100']]);
        $search = trim($request->string('q')->toString());

        return LoanApplicationResource::collection($group->loanApplications()->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->integer('group_member_id') > 0, fn ($query) => $query->where('group_member_id', $request->integer('group_member_id')))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('application_number', 'like', "%{$search}%")
                ->orWhereHas('groupMember', fn ($member) => $member->where('name', 'like', "%{$search}%")->orWhere('member_number', 'like', "%{$search}%"))))
            ->orderByDesc('application_date')->orderByDesc('id')->paginate(20)->withQueryString());
    }

    public function show(Group $group, LoanApplication $loanApplication): JsonResponse
    {
        return $this->answer(new LoanApplicationResource($loanApplication->load(self::RELATIONS)), 'Application loaded.');
    }

    public function approve(ApproveLoanApplicationRequest $request, Group $group, LoanApplication $loanApplication, ApproveLoanApplication $approve): JsonResponse
    {
        $this->attempt(fn () => $approve->handle($loanApplication, $request->user(), (float) $request->validated('approved_amount')));

        return $this->answer(new LoanApplicationResource($loanApplication->load(self::RELATIONS)), 'The application has been approved.');
    }

    public function reject(RejectLoanApplicationRequest $request, Group $group, LoanApplication $loanApplication, RejectLoanApplication $reject): JsonResponse
    {
        $this->attempt(fn () => $reject->handle($loanApplication, $request->user(), $request->validated('rejection_reason')));

        return $this->answer(new LoanApplicationResource($loanApplication->load(self::RELATIONS)), 'The application has been rejected.');
    }

    public function cancel(Group $group, LoanApplication $loanApplication): JsonResponse
    {
        $this->attempt(function () use ($loanApplication): void {
            throw_if($loanApplication->status !== 'submitted', InvalidArgumentException::class, 'Only a submitted application can be cancelled.');

            $loanApplication->update(['status' => 'cancelled']);
        });

        return $this->answer(new LoanApplicationResource($loanApplication->load(self::RELATIONS)), 'The application has been cancelled.');
    }

    /**
     * Record a loan that already happened: the application, its guarantors and the loan with its schedule in one step.
     */
    public function record(RecordLoanRequest $request, Group $group, RecordExistingLoan $recordLoan): JsonResponse
    {
        [$application, $loan] = $recordLoan->handle(
            $group,
            $group->loanProducts()->findOrFail($request->validated('loan_product_id')),
            $request->user(),
            $request->validated(),
            Carbon::parse($request->validated('application_date')),
            Carbon::parse($request->validated('disbursement_date')),
        );

        return response()->json(['message' => "Loan {$loan->loan_number} has been recorded.", 'data' => ['application_id' => $application->id, 'loan_id' => $loan->id, 'loan_number' => $loan->loan_number]], 201);
    }
}
