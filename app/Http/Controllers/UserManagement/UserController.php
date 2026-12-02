<?php

namespace App\Http\Controllers\UserManagement;

use App\Http\Controllers\Controller;
use App\Models\UserManagement\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * List system users, with optional search by name, phone number or email.
     */
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());

        $users = User::query()
            ->withCount('groupMembers')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', '%'.User::phoneSearchTerm($search).'%')
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('backend.pages.users.index', ['users' => $users, 'search' => $search]);
    }

    /**
     * Send a user a new verification link. The email is sent through the queue, so a queue worker must be running.
     */
    public function resendVerificationEmail(User $user): RedirectResponse
    {
        if ($user->email === null) {
            return back()->with('error', "{$user->name} has no email address to verify.");
        }

        if ($user->hasVerifiedEmail()) {
            return back()->with('status', "The email of {$user->name} is already verified.");
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', "A new verification link is being sent to {$user->email}.");
    }

    /**
     * Mark a user's email address as verified, for platform admins who have confirmed it another way. A verified email is the one
     * a forgotten password is recovered through, so this is logged with who did it.
     */
    public function verifyEmail(Request $request, User $user): RedirectResponse
    {
        if ($user->email === null) {
            return back()->with('error', "{$user->name} has no email address to verify.");
        }

        if ($user->hasVerifiedEmail()) {
            return back()->with('status', "The email of {$user->name} is already verified.");
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        Log::info("The email of user {$user->id} ({$user->email}) was verified by platform admin {$request->user()->id}.");

        return back()->with('status', "The email of {$user->name} is now verified.");
    }
}
