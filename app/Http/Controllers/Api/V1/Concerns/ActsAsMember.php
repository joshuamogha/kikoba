<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Http\Controllers\PaymentManagement\Concerns\ListsFinancialCycles;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use Illuminate\Http\Request;

/**
 * For the endpoints of one group: the signed in person's own membership (found by the group.member middleware) and the financial
 * cycle they are looking at.
 */
trait ActsAsMember
{
    use ListsFinancialCycles;

    protected function member(Request $request): GroupMember
    {
        return $request->attributes->get('member');
    }

    /**
     * The cycle named by financial_cycle_id, otherwise the one covering today.
     */
    protected function cycle(Request $request, Group $group): ?FinancialCycle
    {
        return $this->chosenCycle($request, $group, $this->cyclesOf($group));
    }
}
