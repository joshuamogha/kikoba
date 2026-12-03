<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\PaymentManagement\ManageFinancialCycle;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentManagement\StoreFinancialCycleRequest;
use App\Http\Requests\PaymentManagement\UpdateFinancialCycleRequest;
use App\Http\Resources\Api\V1\Manage\CycleResource;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Financial cycles of the group: creating, opening and closing them.
 */
class CycleController extends Controller
{
    use AnswersLeaders;

    public function index(Group $group): AnonymousResourceCollection
    {
        return CycleResource::collection($group->financialCycles()->with('contributionFrequency:id,name')->orderByDesc('start_date')->get());
    }

    public function store(StoreFinancialCycleRequest $request, Group $group, ManageFinancialCycle $cycles): JsonResponse
    {
        return $this->answer(new CycleResource($cycles->create($group, $request->validated())->load('contributionFrequency:id,name')), 'The cycle has been created.', 201);
    }

    public function update(UpdateFinancialCycleRequest $request, Group $group, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        $this->attempt(fn () => $cycles->update($financialCycle, $request->validated()));

        return $this->answer(new CycleResource($financialCycle->load('contributionFrequency:id,name')), 'The cycle has been updated.');
    }

    public function open(Request $request, Group $group, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        $this->attempt(fn () => $cycles->open($financialCycle, $request->user()));

        return $this->answer(new CycleResource($financialCycle->load('contributionFrequency:id,name')), 'The cycle is open.');
    }

    public function close(Request $request, Group $group, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        $this->attempt(fn () => $cycles->close($financialCycle, $request->user()));

        return $this->answer(new CycleResource($financialCycle->load('contributionFrequency:id,name')), 'The cycle has been closed.');
    }

    public function destroy(Group $group, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        $this->attempt(fn () => $cycles->delete($financialCycle));

        return response()->json(['message' => 'The cycle has been deleted.']);
    }
}
