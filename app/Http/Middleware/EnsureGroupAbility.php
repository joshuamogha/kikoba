<?php

namespace App\Http\Middleware;

use App\Models\LoanManagement\LoanInstallment;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\PaymentManagement\FinePayment;
use App\Models\ShareManagement\ShareOutPayment;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMemberRole;
use App\Models\UserManagement\GroupRole;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsureGroupAbility
{
    /**
     * Keep the leader endpoints of one group to the people whose role allows the ability (a GroupPolicy method). The group in the
     * path becomes the group_id of the request, so the website's form requests apply as they are, and any record named in the path
     * must belong to that group. A person without the role is told so (403); one outside the group is told nothing exists (404).
     */
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $group = $request->route('group');

        abort_unless($group instanceof Group && Gate::allows('view', $group), 404);
        abort_unless(Gate::allows($ability, $group), 403);

        foreach ($request->route()->parameters() as $parameter) {
            abort_if($parameter instanceof Model && ! $this->belongsTo($parameter, $group), 404);
        }

        $request->merge(['group_id' => $group->id]);

        return $next($request);
    }

    /**
     * Whether a record named in the path belongs to the group. System roles belong to no group and are shared by all of them.
     */
    private function belongsTo(Model $record, Group $group): bool
    {
        return match (true) {
            $record instanceof Group => true,
            $record instanceof GroupRole => $record->group_id === null || $record->group_id === $group->id,
            $record instanceof LoanRepayment, $record instanceof LoanInstallment => $record->loan->group_id === $group->id,
            $record instanceof FinePayment => $record->memberFine->group_id === $group->id,
            $record instanceof ShareOutPayment => $record->memberShareOut->shareOut->group_id === $group->id,
            $record instanceof GroupMemberRole => $record->groupMember->group_id === $group->id,
            default => $record->getAttribute('group_id') === $group->id,
        };
    }
}
