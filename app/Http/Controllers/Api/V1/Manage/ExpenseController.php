<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\PaymentManagement\ManageGroupMoney;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentManagement\StoreGroupExpenseRequest;
use App\Http\Resources\Api\V1\Manage\ExpenseResource;
use App\Models\PaymentManagement\GroupExpense;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * What the group spends: recorded as a draft, approved, then marked as paid.
 */
class ExpenseController extends Controller
{
    use AnswersLeaders;

    private const RELATIONS = ['groupFund', 'groupExpenseCategory', 'paymentMethod'];

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:draft,approved,paid'], 'financial_cycle_id' => ['nullable', 'integer']]);

        return ExpenseResource::collection($group->groupExpenses()->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('financial_cycle_id'), fn ($query) => $query->where('financial_cycle_id', $request->integer('financial_cycle_id')))
            ->orderByDesc('expense_date')->orderByDesc('id')->paginate(20)->withQueryString());
    }

    public function store(StoreGroupExpenseRequest $request, Group $group, ManageGroupMoney $money): JsonResponse
    {
        return $this->answer(new ExpenseResource($money->recordExpense($group, $request->user(), $request->validated())->load(self::RELATIONS)), 'The expense has been recorded.', 201);
    }

    public function approve(Request $request, Group $group, GroupExpense $groupExpense, ManageGroupMoney $money): JsonResponse
    {
        $this->attempt(fn () => $money->approveExpense($groupExpense, $request->user()));

        return $this->answer(new ExpenseResource($groupExpense->load(self::RELATIONS)), 'The expense has been approved.');
    }

    public function pay(Request $request, Group $group, GroupExpense $groupExpense, ManageGroupMoney $money): JsonResponse
    {
        $this->attempt(fn () => $money->payExpense($groupExpense, $request->user()));

        return $this->answer(new ExpenseResource($groupExpense->load(self::RELATIONS)), 'The expense has been marked as paid.');
    }
}
