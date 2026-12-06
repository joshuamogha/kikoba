<?php

namespace App\Http\Controllers\PaymentManagement;

use App\Actions\PaymentManagement\BuildExpenseExport;
use App\Actions\PaymentManagement\ManageGroupMoney;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentManagement\Concerns\ResolvesPaymentGroup;
use App\Http\Requests\PaymentManagement\StoreGroupExpenseRequest;
use App\Http\Resources\PaymentManagement\GroupExpenseResource;
use App\Models\PaymentManagement\GroupExpense;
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

class GroupExpenseController extends Controller
{
    use ResolvesPaymentGroup;

    private const RELATIONS = ['groupFund', 'groupExpenseCategory', 'paymentMethod'];

    /**
     * Show the page, or the group's expenses (with form options for managers) as JSON.
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('backend.pages.payment-management.group-expenses', ['groups' => $this->groupOptions($request->user())]);
        }

        $group = $this->groupFor($request);
        $canManage = $this->canManagePayments($group);
        $rows = $this->filteredQuery($request, $group)
            ->with(self::RELATIONS)
            ->paginate(15)
            ->withQueryString();

        return GroupExpenseResource::collection($rows)->additional([
            'can_manage' => $canManage,
            'filters' => [
                'cycles' => $group->financialCycles()
                    ->orderByRaw("case status when 'open' then 0 when 'draft' then 1 else 2 end")->orderByDesc('start_date')->get()
                    ->map(fn ($cycle) => ['value' => $cycle->id, 'label' => "{$cycle->name} ({$cycle->start_date->format('M Y')} - {$cycle->end_date->format('M Y')})"])->all(),
            ],
            'options' => $canManage ? [
                'export_columns' => TableExport::options(BuildExpenseExport::columns()),
                'funds' => $this->options($group->groupFunds()->where('status', 'active')->orderBy('name')),
                'categories' => $this->options($group->groupExpenseCategories()->where('is_active', true)->orderBy('display_order')->orderBy('id')),
                'payment_methods' => $this->options($group->paymentMethods()->where('is_active', true)->orderBy('display_order')->orderBy('id')),
            ] : null,
        ])->response();
    }

    /**
     * Download the expenses the list shows (same filters) with only the chosen columns, as Excel, CSV or a print-ready page to
     * save as PDF.
     */
    public function export(Request $request): BinaryFileResponse|StreamedResponse|View
    {
        $group = $this->groupFor($request);
        $columns = BuildExpenseExport::columns();
        $choices = TableExport::choices($request, array_keys($columns));
        $expenses = $this->filteredQuery($request, $group)->with([...self::RELATIONS, 'financialCycle'])->get();
        $status = $request->string('status')->toString();

        return TableExport::respond($choices['format'], 'expenses-'.str($group->name)->slug(), $group->name, 'Expenses', ($status === '' ? 'All statuses' : ucfirst($status)).' · '.$group->currency, [
            TableExport::table($expenses, $columns, $choices['columns']),
        ]);
    }

    public function store(StoreGroupExpenseRequest $request, ManageGroupMoney $money): JsonResponse
    {
        return $this->saved($money->recordExpense($request->group(), $request->user(), $request->validated()), 'Expense recorded successfully.', 201);
    }

    public function approve(Request $request, GroupExpense $groupExpense, ManageGroupMoney $money): JsonResponse
    {
        Gate::authorize('managePayments', $groupExpense->group);

        try {
            $money->approveExpense($groupExpense, $request->user());
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return $this->saved($groupExpense, 'Expense approved.');
    }

    public function pay(Request $request, GroupExpense $groupExpense, ManageGroupMoney $money): JsonResponse
    {
        Gate::authorize('managePayments', $groupExpense->group);

        try {
            $money->payExpense($groupExpense, $request->user());
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return $this->saved($groupExpense, 'Expense marked as paid.');
    }

    /**
     * The group's expenses narrowed by the list filters (search, status and financial cycle).
     *
     * @return HasMany<GroupExpense, Group>
     */
    private function filteredQuery(Request $request, Group $group): HasMany
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $cycleId = $request->integer('financial_cycle_id');

        return $group->groupExpenses()
            ->when(in_array($status, ['draft', 'approved', 'paid'], true), fn ($query) => $query->where('status', $status))
            ->when($cycleId > 0, fn ($query) => $query->where('financial_cycle_id', $cycleId))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('expense_number', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%")->orWhere('payee_name', 'like', "%{$search}%")))
            ->orderByDesc('expense_date')
            ->orderByDesc('id');
    }

    private function saved(GroupExpense $expense, string $message, int $status = 200): JsonResponse
    {
        $expense->load(self::RELATIONS);

        return response()->json(['success' => true, 'message' => $message, 'data' => (new GroupExpenseResource($expense))->resolve()], $status);
    }
}
