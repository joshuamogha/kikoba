<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\PaymentManagement\ManageGroupMoney;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentManagement\StoreGroupIncomeRequest;
use App\Http\Resources\Api\V1\Manage\IncomeResource;
use App\Models\PaymentManagement\GroupIncome;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * What the group earns outside member contributions: recorded as pending, then approved.
 */
class IncomeController extends Controller
{
    use AnswersLeaders;

    private const RELATIONS = ['groupFund', 'incomeCategory', 'paymentMethod'];

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:pending,approved']]);

        return IncomeResource::collection($group->groupIncomes()->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->orderByDesc('income_date')->orderByDesc('id')->paginate(20)->withQueryString());
    }

    public function store(StoreGroupIncomeRequest $request, Group $group, ManageGroupMoney $money): JsonResponse
    {
        return $this->answer(new IncomeResource($money->recordIncome($group, $request->user(), $request->validated())->load(self::RELATIONS)), 'The income has been recorded.', 201);
    }

    public function approve(Request $request, Group $group, GroupIncome $groupIncome, ManageGroupMoney $money): JsonResponse
    {
        $this->attempt(fn () => $money->approveIncome($groupIncome, $request->user()));

        return $this->answer(new IncomeResource($groupIncome->load(self::RELATIONS)), 'The income has been approved.');
    }
}
