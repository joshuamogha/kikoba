<?php

namespace App\Http\Controllers\PaymentManagement;

use App\Actions\PaymentManagement\BuildPaymentTransactionExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentManagement\Concerns\ResolvesPaymentGroup;
use App\Http\Resources\PaymentManagement\PaymentTransactionResource;
use App\Models\PaymentManagement\PaymentTransaction;
use App\Models\UserManagement\Group;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentTransactionController extends Controller
{
    use ResolvesPaymentGroup;

    private const RELATIONS = ['paymentMethod:id,name', 'groupMember:id,name'];

    /**
     * Show the page, or the group's payment transactions as JSON: all for leaders and the Treasurer, otherwise the viewer's own.
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('backend.pages.payment-management.payment-transactions', ['groups' => $this->groupOptions($request->user())]);
        }

        $group = $this->groupFor($request);
        $canManage = $this->canManagePayments($group);

        $rows = $this->filteredQuery($request, $group, $canManage)
            ->with(self::RELATIONS)
            ->paginate(15)
            ->withQueryString();

        return PaymentTransactionResource::collection($rows)->additional([
            'can_manage' => $canManage,
            'options' => $canManage ? ['export_columns' => TableExport::options(BuildPaymentTransactionExport::columns())] : null,
        ])->response();
    }

    /**
     * Download the transactions the list shows (same filters) with only the chosen columns, as Excel, CSV or a print-ready page to
     * save as PDF. Members who cannot manage payments only ever get their own.
     */
    public function export(Request $request): BinaryFileResponse|StreamedResponse|View
    {
        $group = $this->groupFor($request);
        $columns = BuildPaymentTransactionExport::columns();
        $choices = TableExport::choices($request, array_keys($columns));
        $transactions = $this->filteredQuery($request, $group, $this->canManagePayments($group))->with(self::RELATIONS)->get();
        $status = $request->string('status')->toString();

        return TableExport::respond($choices['format'], 'payment-transactions-'.str($group->name)->slug(), $group->name, 'Payment transactions', ($status === '' ? 'All statuses' : ucfirst($status)).' · '.$group->currency, [
            TableExport::table($transactions, $columns, $choices['columns']),
        ]);
    }

    /**
     * The group's transactions narrowed by the list filters (search and status). Members who cannot manage payments only ever see
     * their own.
     *
     * @return HasMany<PaymentTransaction, Group>
     */
    private function filteredQuery(Request $request, Group $group, bool $canManage): HasMany
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();

        return $group->paymentTransactions()
            ->when(! $canManage, fn ($query) => $query->whereHas('groupMember', fn ($member) => $member->where('user_id', $request->user()->id)))
            ->when(in_array($status, ['pending', 'completed', 'failed'], true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('transaction_number', 'like', "%{$search}%")->orWhere('provider_transaction_id', 'like', "%{$search}%")))
            ->orderByDesc('id');
    }
}
