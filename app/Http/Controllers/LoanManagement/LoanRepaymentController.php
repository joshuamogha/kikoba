<?php

namespace App\Http\Controllers\LoanManagement;

use App\Actions\LoanManagement\ApproveLoanRepayment;
use App\Actions\LoanManagement\BuildLoanRepaymentExport;
use App\Actions\LoanManagement\ChangeLoanRepayment;
use App\Actions\LoanManagement\RecordLoanRepayments;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentManagement\Concerns\ResolvesPaymentGroup;
use App\Http\Requests\LoanManagement\StoreLoanRepaymentRequest;
use App\Http\Requests\LoanManagement\UpdateLoanRepaymentRequest;
use App\Http\Resources\LoanManagement\LoanRepaymentResource;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\UserManagement\Group;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LoanRepaymentController extends Controller
{
    use ResolvesPaymentGroup;

    private const RELATIONS = ['loan', 'groupMember', 'paymentMethod'];

    /**
     * Show the page, or the group's repayments as JSON: everyone's for leaders and the Treasurer, otherwise the viewer's own.
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('backend.pages.loan-management.loan-repayments', ['groups' => $this->groupOptions($request->user())]);
        }

        $group = $this->groupFor($request);
        $canManage = Gate::allows('manageLoans', $group);
        $rows = $this->filteredQuery($request, $group, $canManage)
            ->with(self::RELATIONS)
            ->paginate(15)
            ->withQueryString();

        $loans = $group->loans()
            ->when(! $canManage, fn ($query) => $query->whereHas('groupMember', fn ($member) => $member->where('user_id', $request->user()->id)));

        return LoanRepaymentResource::collection($rows)->additional([
            'can_manage' => $canManage,
            'totals' => [
                'loan' => (float) (clone $loans)->sum('total_payable'),
                'repaid' => (float) (clone $loans)->sum('amount_paid'),
                'balance' => (float) (clone $loans)->sum('outstanding_balance'),
            ],
            'options' => $canManage ? [
                'export_columns' => TableExport::options(BuildLoanRepaymentExport::columns()),
                'loans' => $group->loans()->whereIn('status', ['active', 'overdue'])->with('groupMember:id,name')->orderBy('id')->get()
                    ->map(fn ($loan) => ['value' => $loan->id, 'label' => "{$loan->loan_number} - {$loan->groupMember->name} (owes ".number_format((float) $loan->outstanding_balance, 2).')', 'balance' => (float) $loan->outstanding_balance, 'disbursed' => $loan->disbursement_date->toDateString()])->all(),
                'payment_methods' => $this->options($group->paymentMethods()->where('is_active', true)->orderBy('display_order')->orderBy('id')),
            ] : null,
        ])->response();
    }

    /**
     * Download the repayments the list shows (same filters) with only the chosen columns, as Excel, CSV or a print-ready page to
     * save as PDF.
     */
    public function export(Request $request): BinaryFileResponse|StreamedResponse|View
    {
        $columns = BuildLoanRepaymentExport::columns();
        $choices = TableExport::choices($request, array_keys($columns));
        $group = $this->groupFor($request);
        $repayments = $this->filteredQuery($request, $group, Gate::allows('manageLoans', $group))->with(self::RELATIONS)->get();
        $status = $request->string('status')->toString();

        return TableExport::respond($choices['format'], 'loan-repayments-'.str($group->name)->slug(), $group->name, 'Loan repayments', ($status === '' ? 'All statuses' : ucfirst($status)).' · '.$group->currency, [
            TableExport::table($repayments, $columns, $choices['columns']),
        ]);
    }

    /**
     * The group's repayments narrowed by the list filters (search and status). Members who cannot manage loans only ever see their own.
     *
     * @return Builder<LoanRepayment>
     */
    private function filteredQuery(Request $request, Group $group, bool $canManage): Builder
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();

        return LoanRepayment::query()
            ->whereHas('loan', fn ($loan) => $loan->where('group_id', $group->id))
            ->when(! $canManage, fn ($query) => $query->whereHas('groupMember', fn ($member) => $member->where('user_id', $request->user()->id)))
            ->when(in_array($status, ['pending', 'approved'], true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('repayment_number', 'like', "%{$search}%")
                ->orWhereHas('loan', fn ($loan) => $loan->where('loan_number', 'like', "%{$search}%"))
                ->orWhereHas('groupMember', fn ($member) => $member->where('name', 'like', "%{$search}%"))))
            ->orderByDesc('payment_date')
            ->orderByDesc('id');
    }

    /**
     * Record one or several repayments (a date and an amount each) for the same loan. They are pending until approved.
     */
    public function store(StoreLoanRepaymentRequest $request, RecordLoanRepayments $recordRepayments): JsonResponse
    {
        $loan = $request->group()->loans()->findOrFail($request->validated('loan_id'));
        $repayments = $recordRepayments->handle($loan, $request->user(), $request->validated('payment_method_id'), $request->entries());

        foreach ($repayments as $repayment) {
            $repayment->load(self::RELATIONS);
        }

        return response()->json([
            'success' => true,
            'message' => count($repayments) > 1 ? count($repayments).' repayments recorded successfully.' : 'Repayment recorded successfully.',
            'data' => (new LoanRepaymentResource($repayments[0]))->resolve(),
            'records' => array_map(fn (LoanRepayment $repayment) => (new LoanRepaymentResource($repayment))->resolve(), $repayments),
        ], 201);
    }

    /**
     * Correct a repayment (date, amount, method, reference). An approved repayment is re-applied to the loan.
     */
    public function update(UpdateLoanRepaymentRequest $request, LoanRepayment $loanRepayment, ChangeLoanRepayment $change): JsonResponse
    {
        try {
            $change->update($loanRepayment, $request->safe()->only(['payment_method_id', 'payment_date', 'amount', 'external_reference']));
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return $this->saved($loanRepayment->refresh(), 'Repayment updated successfully.');
    }

    /**
     * Delete a repayment. An approved one also leaves the loan's schedule.
     */
    public function destroy(LoanRepayment $loanRepayment, ChangeLoanRepayment $change): JsonResponse
    {
        Gate::authorize('manageLoans', $loanRepayment->loan->group);

        try {
            $change->delete($loanRepayment);
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Repayment deleted.']);
    }

    public function approve(Request $request, LoanRepayment $loanRepayment, ApproveLoanRepayment $approve): JsonResponse
    {
        Gate::authorize('manageLoans', $loanRepayment->loan->group);

        try {
            $approve->handle($loanRepayment, $request->user());
        } catch (InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        return $this->saved($loanRepayment, 'Repayment approved.');
    }

    private function saved(LoanRepayment $repayment, string $message, int $status = 200): JsonResponse
    {
        $repayment->load(self::RELATIONS);

        return response()->json(['success' => true, 'message' => $message, 'data' => (new LoanRepaymentResource($repayment))->resolve()], $status);
    }
}
