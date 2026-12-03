<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\GroupExpense;
use App\Models\PaymentManagement\GroupIncome;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Money the group itself earns or spends: incomes and expenses, each recorded, approved and (expenses) paid.
 */
class ManageGroupMoney
{
    public function __construct(private ResolveFinancialCycle $resolveCycle, private RecordPaymentTransaction $record) {}

    /**
     * @param  array<string, mixed>  $attributes  validated expense fields, with expense_date
     */
    public function recordExpense(Group $group, User $user, array $attributes): GroupExpense
    {
        $date = Carbon::parse($attributes['expense_date']);

        return DB::transaction(function () use ($group, $user, $attributes, $date): GroupExpense {
            $expense = $group->groupExpenses()->create([
                ...$attributes,
                'financial_cycle_id' => $this->resolveCycle->handle($group, $date, $user->id)->id,
                'expense_number' => 'PENDING-'.uniqid(),
                'status' => 'draft',
                'requested_by' => $user->id,
            ]);
            $expense->update(['expense_number' => sprintf('EXP-%d-%06d', $date->year, $expense->id)]);

            return $expense;
        });
    }

    /**
     * @throws InvalidArgumentException when the expense is not a draft
     */
    public function approveExpense(GroupExpense $expense, User $user): GroupExpense
    {
        throw_if($expense->status !== 'draft', InvalidArgumentException::class, 'Only a draft expense can be approved.');

        $expense->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);

        return $expense;
    }

    /**
     * @throws InvalidArgumentException when the expense is not approved
     */
    public function payExpense(GroupExpense $expense, User $user): GroupExpense
    {
        DB::transaction(function () use ($expense, $user): void {
            $locked = GroupExpense::query()->lockForUpdate()->findOrFail($expense->id);

            throw_if($locked->status !== 'approved', InvalidArgumentException::class, 'Only an approved expense can be paid.');

            $expense->update(['status' => 'paid', 'paid_at' => now()]);
            $this->record->handle($expense, $user);
        });

        return $expense;
    }

    /**
     * @param  array<string, mixed>  $attributes  validated income fields, with income_date
     */
    public function recordIncome(Group $group, User $user, array $attributes): GroupIncome
    {
        $date = Carbon::parse($attributes['income_date']);

        return DB::transaction(function () use ($group, $user, $attributes, $date): GroupIncome {
            $income = $group->groupIncomes()->create([
                ...$attributes,
                'financial_cycle_id' => $this->resolveCycle->handle($group, $date, $user->id)->id,
                'income_number' => 'PENDING-'.uniqid(),
                'status' => 'pending',
                'received_by' => $user->id,
            ]);
            $income->update(['income_number' => sprintf('INC-%d-%06d', $date->year, $income->id)]);

            return $income;
        });
    }

    /**
     * @throws InvalidArgumentException when the income is not pending
     */
    public function approveIncome(GroupIncome $income, User $user): GroupIncome
    {
        DB::transaction(function () use ($income, $user): void {
            $locked = GroupIncome::query()->lockForUpdate()->findOrFail($income->id);

            throw_if($locked->status !== 'pending', InvalidArgumentException::class, 'Only a pending income can be approved.');

            $income->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
            $this->record->handle($income, $user);
        });

        return $income;
    }
}
