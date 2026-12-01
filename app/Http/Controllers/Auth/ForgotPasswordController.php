<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Models\UserManagement\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    /**
     * Show the forgot password form.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Queue a password reset link for the account matching the email or phone number. The link only goes to a verified email
     * address: a mistyped one would otherwise send the means of taking over an account to a stranger.
     */
    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $login = trim($request->string('login')->toString());

        $user = filter_var($login, FILTER_VALIDATE_EMAIL) !== false
            ? User::query()->where('email', Str::lower($login))->first()
            : User::query()->where('phone_number', User::normalizePhone($login))->first();

        if ($user?->email !== null && $user->hasVerifiedEmail()) {
            $status = Password::sendResetLink(['email' => $user->email]);

            if ($status === Password::RESET_THROTTLED) {
                return back()->withInput($request->only('login'))->withErrors(['login' => __($status)]);
            }
        }

        return back()->with('status', 'If an account matches and has a verified email address, a password reset link has been sent to it.');
    }
}
