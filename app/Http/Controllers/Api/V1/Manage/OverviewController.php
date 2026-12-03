<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Controller;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * What the signed in person may do for a group as a leader, and what is waiting for them.
 */
class OverviewController extends Controller
{
    private const ABILITIES = ['managePayments', 'manageLoans', 'manageMembers', 'manageRoles', 'manageShareOuts'];

    /**
     * The abilities the app uses to show or hide the leader area. Open to every member of the group.
     */
    public function abilities(Group $group): JsonResponse
    {
        return response()->json(['data' => collect(self::ABILITIES)->mapWithKeys(fn (string $ability) => [
            str($ability)->snake()->prepend('can_')->toString() => Gate::allows($ability, $group),
        ])->all()]);
    }

    /**
     * Counts of the records waiting for a decision, for the badges of the leader area.
     */
    public function pending(Group $group): JsonResponse
    {
        return response()->json(['data' => [
            'contributions' => $group->contributions()->where('status', 'pending')->count(),
            'loan_applications' => $group->loanApplications()->where('status', 'submitted')->count(),
            'loans_to_disburse' => $group->loanApplications()->where('status', 'approved')->whereDoesntHave('loan')->count(),
            'repayments' => LoanRepayment::query()->where('status', 'pending')->whereHas('loan', fn ($loan) => $loan->where('group_id', $group->id))->count(),
            'expenses' => $group->groupExpenses()->where('status', 'draft')->count(),
            'incomes' => $group->groupIncomes()->where('status', 'pending')->count(),
            'unpaid_fines' => $group->memberFines()->whereIn('status', ['pending', 'partial'])->count(),
        ]]);
    }

    /**
     * The choices the leader forms need: members, funds, payment methods, fine types, products, categories and cycles.
     */
    public function options(Group $group): JsonResponse
    {
        $named = fn ($query) => $query->orderBy('name')->get(['id', 'name'])->map(fn ($row) => ['id' => $row->id, 'name' => $row->name])->all();

        return response()->json(['data' => [
            'members' => $group->groupMembers()->where('membership_status', 'active')->orderBy('name')->get(['id', 'name', 'member_number'])
                ->map(fn ($member) => ['id' => $member->id, 'name' => $member->name, 'member_number' => $member->member_number])->all(),
            'funds' => $named($group->groupFunds()->where('status', 'active')),
            'payment_methods' => $named($group->paymentMethods()->where('is_active', true)),
            'fine_types' => $named($group->fineTypes()->where('status', 'active')),
            'loan_products' => $named($group->loanProducts()->where('status', 'active')),
            'expense_categories' => $named($group->groupExpenseCategories()->where('is_active', true)),
            'income_categories' => $named($group->incomeCategories()->where('is_active', true)),
            'contribution_frequencies' => $named($group->contributionFrequencies()->where('is_active', true)),
        ]]);
    }
}
