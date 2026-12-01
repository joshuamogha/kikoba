<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Notifications\WelcomeNotification;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    /**
     * Show the "verify your email" notice. Verifying an email is optional: it is what lets a forgotten password be recovered.
     */
    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        return $user->email === null || $user->hasVerifiedEmail()
            ? redirect()->route('profile.show')
            : view('auth.verify-email');
    }

    /**
     * Mark the authenticated user's email address as verified.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->fulfill();

            $request->user()->notify(new WelcomeNotification);
        }

        return redirect()->route('profile.show')->with('status', 'Your email address is verified.');
    }

    /**
     * Queue a new verification email.
     */
    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->email === null || $request->user()->hasVerifiedEmail()) {
            return redirect()->route('profile.show');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }
}
