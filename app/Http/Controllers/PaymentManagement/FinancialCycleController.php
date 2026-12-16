<?php

namespace App\Http\Controllers\PaymentManagement;

use App\Actions\PaymentManagement\ManageFinancialCycle;
use App\Actions\PaymentManagement\MoveContributions;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentManagement\Concerns\ResolvesPaymentGroup;
use App\Http\Requests\PaymentManagement\MoveContributionsRequest;
use App\Http\Requests\PaymentManagement\StoreFinancialCycleRequest;
use App\Http\Requests\PaymentManagement\UpdateFinancialCycleRequest;
use App\Http\Resources\PaymentManagement\FinancialCycleResource;
use App\Models\PaymentManagement\Contribution;
use App\Models\PaymentManagement\FinancialCycle;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

class FinancialCycleController extends Controller
{
    use ResolvesPaymentGroup;

    /**
     * Show the page, or the group's cycles (with the frequency options) as JSON.
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('backend.pages.payment-management.financial-cycles', ['groups' => $this->groupOptions($request->user())]);
        }

        $group = $this->groupFor($request);
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();

        $cycles = $group->financialCycles()
            ->with('contributionFrequency:id,name')
            ->when(in_array($status, ['draft', 'open', 'closed'], true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return FinancialCycleResource::collection($cycles)->additional([
            'can_manage' => $this->canManagePayments($group),
            'options' => [
                'frequencies' => $this->options($group->contributionFrequencies()->where('is_active', true)->orderBy('display_order')->orderBy('id')),
                'move_targets' => $this->options($group->financialCycles()->where('status', '!=', 'closed')->orderByDesc('start_date')),
            ],
        ])->response();
    }

    public function store(StoreFinancialCycleRequest $request, ManageFinancialCycle $cycles): JsonResponse
    {
        return $this->saved($cycles->create($request->group(), $request->validated()), 'Cycle created successfully.', 201);
    }

    public function update(UpdateFinancialCycleRequest $request, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        abort_unless($financialCycle->group_id === $request->group()->id, 404);

        return $this->change(fn () => $cycles->update($financialCycle, $request->validated()), $financialCycle, 'Cycle updated successfully.');
    }

    public function open(Request $request, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        Gate::authorize('managePayments', $financialCycle->group);

        $reopened = $financialCycle->status === 'closed';

        return $this->change(fn () => $cycles->open($financialCycle, $request->user()), $financialCycle, $reopened ? 'Cycle reopened.' : 'Cycle opened.');
    }

    /**
     * Delete a cycle that nothing refers to. A cycle with records is closed instead.
     */
    public function destroy(Request $request, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        Gate::authorize('managePayments', $financialCycle->group);

        try {
            $cycles->delete($financialCycle);
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Cycle deleted.']);
    }

    public function close(Request $request, FinancialCycle $financialCycle, ManageFinancialCycle $cycles): JsonResponse
    {
        Gate::authorize('managePayments', $financialCycle->group);

        return $this->change(fn () => $cycles->close($financialCycle, $request->user()), $financialCycle, 'Cycle closed.');
    }

    /**
     * The contributions that would move from this cycle to the chosen one.
     */
    public function movable(MoveContributionsRequest $request, FinancialCycle $financialCycle, MoveContributions $move): JsonResponse
    {
        try {
            $move->ensureCanMove($financialCycle, $request->target());
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        $contributions = $move->candidates($financialCycle, $request->date('paid_from'))
            ->with(['groupMember:id,name', 'contributionItems:id,contribution_id,period_start'])
            ->get();

        return response()->json(['data' => $contributions->map(fn (Contribution $contribution) => [
            'id' => $contribution->id,
            'contribution_number' => $contribution->contribution_number,
            'member' => $contribution->groupMember->name,
            'contribution_date' => $contribution->contribution_date->toDateString(),
            'period' => ($contribution->contributionItems->first()?->period_start ?? $contribution->contribution_date)->format('Y-m'),
            'total_amount' => (float) $contribution->total_amount,
            'status' => $contribution->status,
        ])]);
    }

    public function move(MoveContributionsRequest $request, FinancialCycle $financialCycle, MoveContributions $move): JsonResponse
    {
        try {
            $moved = $move->handle($financialCycle, $request->target(), only: $request->validated('contribution_ids'));
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return response()->json(['success' => true, 'message' => "Moved {$moved['contributions']} contribution(s) and {$moved['shares']} share record(s)."]);
    }

    private function change(Closure $change, FinancialCycle $cycle, string $message): JsonResponse
    {
        try {
            $change();
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return $this->saved($cycle, $message);
    }

    private function saved(FinancialCycle $cycle, string $message, int $status = 200): JsonResponse
    {
        $cycle->load('contributionFrequency:id,name');

        return response()->json(['success' => true, 'message' => $message, 'data' => (new FinancialCycleResource($cycle))->resolve()], $status);
    }
}
