<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\LoanManagement\SubmitLoanApplication;
use App\Actions\NotificationManagement\SendMemberAlerts;
use App\Http\Controllers\Api\V1\Concerns\ActsAsMember;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AddGuarantorRequest;
use App\Http\Requests\Api\V1\StoreLoanApplicationRequest;
use App\Http\Resources\Api\V1\LoanApplicationResource;
use App\Models\LoanManagement\LoanApplication;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * The person's own loan applications. Every query starts from their own membership, so someone else's application is not found.
 */
class LoanApplicationController extends Controller
{
    use ActsAsMember;

    private const RELATIONS = ['loanProduct', 'loanGuarantors.groupMember', 'loan:id,loan_application_id,maturity_date'];

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        return LoanApplicationResource::collection(
            $this->member($request)->loanApplications()->with(self::RELATIONS)->latest('application_date')->latest('id')->paginate(20)->withQueryString()
        );
    }

    /**
     * Apply for a loan for the signed in person.
     */
    public function store(StoreLoanApplicationRequest $request, Group $group, SubmitLoanApplication $submit): JsonResponse
    {
        $application = $submit->handle(
            $group,
            $group->loanProducts()->findOrFail($request->validated('loan_product_id')),
            $request->user(),
            [...$request->validated(), 'group_member_id' => $this->member($request)->id],
        );

        return $this->answer($application, __('api.application_submitted'), 201);
    }

    /**
     * Withdraw an application that has not been decided yet.
     */
    public function cancel(Request $request, Group $group, int $loanApplication): JsonResponse
    {
        $application = $this->own($request, $loanApplication);

        $this->ensureOpen($application);
        $application->update(['status' => 'cancelled']);

        return $this->answer($application, __('api.application_cancelled'));
    }

    /**
     * Name a member who will guarantee the loan. They answer from their own phone.
     */
    public function addGuarantor(AddGuarantorRequest $request, Group $group, int $loanApplication, SendMemberAlerts $alerts): JsonResponse
    {
        $application = $this->own($request, $loanApplication);

        $this->ensureOpen($application);
        $alerts->guarantorRequested($application->loanGuarantors()->create([...$request->validated(), 'status' => 'pending']));

        return $this->answer($application, __('api.guarantor_added'), 201);
    }

    private function own(Request $request, int $id): LoanApplication
    {
        return $this->member($request)->loanApplications()->findOrFail($id);
    }

    /**
     * @throws ValidationException
     */
    private function ensureOpen(LoanApplication $application): void
    {
        if ($application->status !== 'submitted') {
            throw ValidationException::withMessages(['application' => __('api.application_closed')]);
        }
    }

    private function answer(LoanApplication $application, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message, 'data' => (new LoanApplicationResource($application->load(self::RELATIONS)))->resolve()], $status);
    }
}
