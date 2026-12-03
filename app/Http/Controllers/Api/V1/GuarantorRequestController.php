<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ActsAsMember;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RespondGuaranteeRequest;
use App\Http\Resources\Api\V1\GuarantorRequestResource;
use App\Models\LoanManagement\LoanGuarantor;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Requests for the person to guarantee other members' loans.
 */
class GuarantorRequestController extends Controller
{
    use ActsAsMember;

    private const RELATIONS = ['loanApplication.groupMember', 'loanApplication.loanProduct'];

    /**
     * Those waiting for an answer come first.
     */
    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        return GuarantorRequestResource::collection(
            $this->member($request)->loanGuarantors()->with(self::RELATIONS)
                ->orderByRaw("case status when 'pending' then 0 else 1 end")->latest('id')
                ->paginate(20)->withQueryString()
        );
    }

    /**
     * Accept or decline. Only a request that is still waiting, for an application that is still open, can be answered.
     */
    public function respond(RespondGuaranteeRequest $request, Group $group, int $guarantorRequest): JsonResponse
    {
        /** @var LoanGuarantor $guarantor */
        $guarantor = $this->member($request)->loanGuarantors()->with(self::RELATIONS)->findOrFail($guarantorRequest);

        if ($guarantor->status !== 'pending' || $guarantor->loanApplication->status !== 'submitted') {
            throw ValidationException::withMessages(['decision' => __('api.guarantee_closed')]);
        }

        $guarantor->update([
            'status' => $request->validated('decision'),
            'remarks' => $request->validated('remarks'),
            'responded_at' => now(),
        ]);

        return response()->json([
            'message' => __($request->validated('decision') === 'accepted' ? 'api.guarantee_accepted' : 'api.guarantee_declined'),
            'data' => (new GuarantorRequestResource($guarantor))->resolve(),
        ]);
    }
}
