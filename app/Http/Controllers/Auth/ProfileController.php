<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Show the signed-in user's profile and group memberships.
     */
    public function show(Request $request): View
    {
        $user = $request->user();

        $memberships = $user->groupMembers()
            ->with(['group', 'membershipType', 'groupMemberRoles.groupRole'])
            ->get();

        return view('backend.pages.profile', ['user' => $user, 'memberships' => $memberships]);
    }

    /**
     * Add or change the email address. It has to be verified again before it can be used to recover a password.
     */
    public function updateEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => Str::lower(trim($request->string('email')->toString()))]);

        $data = $request->validate(['email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)]]);

        if ($data['email'] !== $user->email) {
            $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
            $user->sendEmailVerificationNotification();
        }

        return back()->with('status', 'We sent a verification link to '.$data['email'].'. Verify it so you can recover a forgotten password.');
    }
}
