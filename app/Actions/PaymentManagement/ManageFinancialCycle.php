<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use InvalidArgumentException;

class ManageFinancialCycle
{
    /**
     * @param  array<string, mixed>  $attributes  name, contribution_frequency_id, start_date, end_date
     */
    public function create(Group $group, array $attributes): FinancialCycle
    {
        return $group->financialCycles()->create([
            ...$attributes,
            'cycle_number' => $group->financialCycles()->max('cycle_number') + 1,
            'status' => 'draft',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidArgumentException when the cycle is closed
     */
    public function update(FinancialCycle $cycle, array $attributes): FinancialCycle
    {
        throw_if($cycle->status === 'closed', InvalidArgumentException::class, 'A closed cycle cannot be edited.');

        $cycle->update($attributes);

        return $cycle;
    }

    /**
     * Open a draft cycle, or reopen a closed one. A group has only one open cycle at a time, so the open one must be closed first.
     *
     * @throws InvalidArgumentException
     */
    public function open(FinancialCycle $cycle, User $user): FinancialCycle
    {
        throw_unless(in_array($cycle->status, ['draft', 'closed'], true), InvalidArgumentException::class, 'Only a draft or closed cycle can be opened.');

        $open = $cycle->group->financialCycles()->where('status', 'open')->whereKeyNot($cycle->id)->first();

        throw_if($open !== null, InvalidArgumentException::class, ($open?->name ?? 'Another cycle').' is still open. A group can have only one open cycle: close it before opening another.');

        $cycle->update([
            'status' => 'open',
            'opened_by' => $user->id,
            ...($cycle->status === 'closed' ? ['closed_by' => null, 'closed_at' => null] : []),
        ]);

        return $cycle;
    }

    /**
     * @throws InvalidArgumentException when the cycle is not open
     */
    public function close(FinancialCycle $cycle, User $user): FinancialCycle
    {
        throw_if($cycle->status !== 'open', InvalidArgumentException::class, 'Only an open cycle can be closed.');

        $cycle->update(['status' => 'closed', 'closed_by' => $user->id, 'closed_at' => now()]);

        return $cycle;
    }

    /**
     * Delete a cycle that nothing refers to. A cycle with records is closed instead.
     *
     * @throws InvalidArgumentException when records refer to the cycle
     */
    public function delete(FinancialCycle $cycle): void
    {
        $records = $cycle->contributions()->count()
            + $cycle->loanApplications()->count()
            + $cycle->loans()->count()
            + $cycle->memberFines()->count()
            + $cycle->groupIncomes()->count()
            + $cycle->groupExpenses()->count()
            + $cycle->memberShareTransactions()->count()
            + $cycle->shareOuts()->count();

        throw_if($records > 0, InvalidArgumentException::class, "This cycle has {$records} record(s) (contributions, shares, loans, ...), so it cannot be deleted. Close it instead.");

        $cycle->delete();
    }
}
