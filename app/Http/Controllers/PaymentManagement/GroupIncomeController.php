<?php

namespace App\Http\Controllers\PaymentManagement;

use App\Actions\PaymentManagement\BuildIncomeExport;
use App\Actions\PaymentManagement\ManageGroupMoney;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentManagement\Concerns\ResolvesPaymentGroup;
use App\Http\Requests\PaymentManagement\StoreGroupIncomeRequest;
use App\Http\Resources\PaymentManagement\GroupIncomeResource;
use App\Models\PaymentManagement\GroupIncome;
use App\Models\UserManagement\Group;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GroupIncomeController extends Controller
{
    use ResolvesPaymentGroup;

    private const RELATIONS = ['groupFund', 'incomeCategory', 'paymentMethod'];

    /**
     * Show the page, or the group's incomes (with form options for managers) as JSON.
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('backend.pages.payment-management.group-incomes', ['groups' => $this->groupOptions($request->user())]);
        }

        $group = $this->groupFor($request);
        $canManage = $this->canManagePayments($group);
        $rows = $this->filteredQuery($request, $group)
            ->with(self::RELATIONS)
            ->paginate(15)
            ->withQueryString();

        return GroupIncomeResource::collection($rows)->additional([
            'can_manage' => $canManage,
            'filters' => [
                'cycles' => $group->financialCycles()
                    ->orderByRaw("case status when 'open' then 0 when 'draft' then 1 else 2 end")->orderByDesc('start_date')->get()
                    ->map(fn ($cycle) => ['value' => $cycle->id, 'label' => "{$cycle->name} ({$cycle->start_date->format('M Y')} - {$cycle->end_date->format('M Y')})"])->all(),
            ],
            'options' => $canManage ? [
                'export_columns' => TableExport::options(BuildIncomeExport::columns()),
                'funds' => $this->options($group->groupFunds()->where('status', 'active')->orderBy('name')),
                'categories' => $this->options($group->incomeCategories()->where('is_active', true)->orderBy('display_order')->orderBy('id')),
                'payment_methods' => $this->options($group->paymentMethods()->where('is_active', true)->orderBy('display_order')->orderBy('id')),
            ] : null,
        ])->response();
    }

    /**
     * Download the incomes the list shows (same filters) with only the chosen columns, as Excel, CSV or a print-ready page to
     * save as PDF.
     */
    public function export(Request $request): BinaryFileResponse|StreamedResponse|View
    {
        $group = $this->groupFor($request);
        $columns = BuildIncomeExport::columns();
        $choices = TableExport::choices($request, array_keys($columns));
        $incomes = $this->filteredQuery($request, $group)->with([...self::RELATIONS, 'financialCycle'])->get();
        $status = $request->string('status')->toString();

        return TableExport::respond($choices['format'], 'incomes-'.str($group->name)->slug(), $group->name, 'Incomes', ($status === '' ? 'All statuses' : ucfirst($status)).' · '.$group->currency, [
            TableExport::table($incomes, $columns, $choices['columns']),
        ]);
    }

    public function store(StoreGroupIncomeRequest $request, ManageGroupMoney $money): JsonResponse
    {
        return $this->saved($money->recordIncome($request->group(), $request->user(), $request->validated()), 'Income recorded successfully.', 201);
    }

    public function approve(Request $request, GroupIncome $groupIncome, ManageGroupMoney $money): JsonResponse
    {
        Gate::authorize('managePayments', $groupIncome->group);

        try {
            $money->approveIncome($groupIncome, $request->user());
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return $this->saved($groupIncome, 'Income approved.');
    }

    /**
     * The group's incomes narrowed by the list filters (search, status and financial cycle).
     *
     * @return HasMany<GroupIncome, Group>
     */
    private function filteredQuery(Request $request, Group $group): HasMany
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $cycleId = $request->integer('financial_cycle_id');

        return $group->groupIncomes()
            ->when(in_array($status, ['pending', 'approved'], true), fn ($query) => $query->where('status', $status))
            ->when($cycleId > 0, fn ($query) => $query->where('financial_cycle_id', $cycleId))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('income_number', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%")))
            ->orderByDesc('income_date')
            ->orderByDesc('id');
    }

    private function saved(GroupIncome $income, string $message, int $status = 200): JsonResponse
    {
        $income->load(self::RELATIONS);

        return response()->json(['success' => true, 'message' => $message, 'data' => (new GroupIncomeResource($income))->resolve()], $status);
    }
}
