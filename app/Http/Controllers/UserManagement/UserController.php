<?php

namespace App\Http\Controllers\UserManagement;

use App\Actions\UserManagement\SendPhoneVerificationCode;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserManagement\UserResource;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * The Users page, or the users as JSON: one page of 15 with a live search by name, phone number or email, and a filter by
     * group (a group's id, or "none" for people who belong to no group).
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('backend.pages.users.index', [
                'groups' => Group::query()->orderBy('name')->get(['id', 'name'])->map(fn (Group $group) => ['value' => $group->id, 'label' => $group->name])->all(),
            ]);
        }

        $search = trim($request->string('q')->toString());
        $group = $request->string('group_id')->toString();

        $users = User::query()
            ->withCount('groupMembers')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', '%'.User::phoneSearchTerm($search).'%')
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($group === 'none', fn ($query) => $query->whereDoesntHave('groupMembers'))
            ->when(ctype_digit($group) && $group !== '', fn ($query) => $query->whereHas('groupMembers', fn ($members) => $members->where('group_id', (int) $group)))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return UserResource::collection($users)->response();
    }

    /**
     * Send a user a new verification link. The email is sent through the queue, so a queue worker must be running.
     */
    public function resendVerificationEmail(Request $request, User $user): RedirectResponse|JsonResponse
    {
        if ($user->email === null) {
            return $this->answer($request, "{$user->name} has no email address to verify.", false);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->answer($request, "The email of {$user->name} is already verified.");
        }

        $user->sendEmailVerificationNotification();

        return $this->answer($request, "A new verification link is being sent to {$user->email}.");
    }

    /**
     * Mark a user's email address as verified, for platform admins who have confirmed it another way. A verified email is the one
     * a forgotten password is recovered through, so this is logged with who did it.
     */
    public function verifyEmail(Request $request, User $user): RedirectResponse|JsonResponse
    {
        if ($user->email === null) {
            return $this->answer($request, "{$user->name} has no email address to verify.", false);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->answer($request, "The email of {$user->name} is already verified.");
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        Log::info("The email of user {$user->id} ({$user->email}) was verified by platform admin {$request->user()->id}.");

        return $this->answer($request, "The email of {$user->name} is now verified.");
    }

    /**
     * Send a user a new phone verification code, for someone who never received theirs. It is queued like every code, and the same
     * waiting time and hourly limit apply, because each code is an SMS that is paid for.
     */
    public function resendPhoneCode(Request $request, User $user, SendPhoneVerificationCode $send): JsonResponse
    {
        if ($user->hasVerifiedPhone()) {
            return $this->answer($request, "The phone number of {$user->name} is already verified.");
        }

        $send->handle($user);

        return $this->answer($request, "A new code is being sent to {$user->phone_number}.");
    }

    /**
     * Mark a user's phone number as verified, for platform admins who have confirmed it another way. Codes still waiting to be used
     * are discarded, and who did it is logged.
     */
    public function verifyPhone(Request $request, User $user): JsonResponse
    {
        if ($user->hasVerifiedPhone()) {
            return $this->answer($request, "The phone number of {$user->name} is already verified.");
        }

        $user->forceFill(['phone_verified_at' => now()])->save();
        PhoneVerificationCode::query()->where('user_id', $user->id)->whereNull('used_at')->delete();

        Log::info("The phone number of user {$user->id} ({$user->phone_number}) was verified by platform admin {$request->user()->id}.");

        return $this->answer($request, "The phone number of {$user->name} is now verified.");
    }

    /**
     * The answer to an action: JSON for the Users screen, a redirect with a message for a plain form.
     */
    private function answer(Request $request, string $message, bool $ok = true): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'status' : 'error', $message);
    }
}
