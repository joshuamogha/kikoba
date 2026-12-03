<?php

namespace App\Http\Middleware;

use App\Models\UserManagement\Group;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIsGroupMember
{
    /**
     * Keep the mobile API to the groups the person belongs to, and remember their membership as `member` so that no endpoint takes a
     * member id from the request. A group the person is not in is answered as not found, so its existence is not revealed.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $group = $request->route('group');

        $member = $group instanceof Group
            ? $group->groupMembers()->where('user_id', $request->user()->id)->first()
            : null;

        abort_if($member === null, 404);

        $request->attributes->set('member', $member);

        return $next($request);
    }
}
