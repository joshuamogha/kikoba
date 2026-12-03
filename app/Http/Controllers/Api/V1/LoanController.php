<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ActsAsMember;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\LoanResource;
use App\Models\UserManagement\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The person's own loans, read only.
 */
class LoanController extends Controller
{
    use ActsAsMember;

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        return LoanResource::collection(
            $this->member($request)->loans()->with('loanProduct')->latest('disbursement_date')->latest('id')->paginate(20)->withQueryString()
        );
    }

    /**
     * One loan with its installment schedule and repayments.
     */
    public function show(Request $request, Group $group, int $loan): LoanResource
    {
        return new LoanResource($this->member($request)->loans()->with([
            'loanProduct',
            'loanInstallments' => fn ($query) => $query->orderBy('installment_number'),
            'loanRepayments' => fn ($query) => $query->with('paymentMethod')->orderByDesc('payment_date')->orderByDesc('id'),
        ])->findOrFail($loan));
    }
}
