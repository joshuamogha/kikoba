<?php

namespace App\Http\Controllers\Auth;

use App\Actions\UserManagement\ConfirmPhoneVerificationCode;
use App\Actions\UserManagement\SendPhoneVerificationCode;
use App\Http\Controllers\Controller;
use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PhoneVerificationController extends Controller
{
    /**
     * Show the page where the code sent by SMS is entered.
     */
    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedPhone()) {
            return redirect()->route('dashboard');
        }

        // The SMS is sent by the queue, so a failure is only known now.
        $last = SmsMessage::query()->where('user_id', $user->id)->where('purpose', 'phone_verification')->latest('id')->first();

        return view('auth.verify-phone', ['sendError' => $last?->status === SmsMessage::FAILED ? SendPhoneVerificationCode::explain($last) : null]);
    }

    /**
     * Check the code.
     */
    public function verify(Request $request, ConfirmPhoneVerificationCode $confirm): RedirectResponse
    {
        if ($request->user()->hasVerifiedPhone()) {
            return redirect()->route('dashboard');
        }

        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.digits' => 'Enter the 6-digit code.']);

        $confirm->handle($request->user(), $data['code']);

        return redirect()->route('dashboard')->with('status', 'Your phone number is verified.');
    }

    /**
     * Send a new code to the number on the account.
     */
    public function resend(Request $request, SendPhoneVerificationCode $send): RedirectResponse
    {
        if ($request->user()->hasVerifiedPhone()) {
            return redirect()->route('dashboard');
        }

        $send->handle($request->user());

        return back()->with('status', 'We are sending a new code to '.$request->user()->phone_number.'.');
    }

    /**
     * Correct a mistyped number before it is verified, and send the code to the new one.
     */
    public function changeNumber(Request $request, SendPhoneVerificationCode $send): RedirectResponse
    {
        $user = $request->user();

        abort_if($user->hasVerifiedPhone(), 403);

        $phone = User::normalizePhone($request->string('phone_number')->toString());
        $request->merge(['phone_number' => $phone]);

        $data = $request->validate([
            'phone_number' => ['required', 'regex:/^255[67][0-9]{8}$/', 'unique:users,phone_number,'.$user->id],
        ], ['phone_number.regex' => 'Enter a valid Tanzanian mobile number, for example 0712345678 or +255712345678.']);

        $user->forceFill(['phone_number' => $data['phone_number']])->save();

        try {
            $send->handle($user);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->with('status', 'Your number was changed.');
        }

        return back()->with('status', 'We are sending a code to '.$user->phone_number.'.');
    }
}
