<?php

namespace App\Http\Controllers\Auth;

use App\Actions\UserManagement\SendPhoneVerificationCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\UserManagement\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    /**
     * Show the registration form.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Create the account, text a code to the phone number and, when an email was given, send the (queued) verification link.
     */
    public function store(RegisterRequest $request, SendPhoneVerificationCode $sendCode): RedirectResponse
    {
        $user = new User($request->validated());
        $user->forceFill(['is_active' => true, 'status' => 'active'])->save();

        event(new Registered($user));

        Auth::login($user);

        try {
            $sendCode->handle($user);
        } catch (ValidationException $exception) {
            // The account exists; the code can be asked for again on the next page.
            return redirect()->route('phone.verification.notice')->withErrors($exception->errors());
        }

        return redirect()->route('phone.verification.notice')->with('status', 'We are sending a 6-digit code to '.$user->phone_number.'. It should arrive within a minute.');
    }
}
