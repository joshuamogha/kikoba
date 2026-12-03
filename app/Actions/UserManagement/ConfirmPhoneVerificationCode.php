<?php

namespace App\Actions\UserManagement;

use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ConfirmPhoneVerificationCode
{
    /**
     * Check the code the user typed against the latest one sent to their current number, and mark the phone as verified.
     * Two wrong guesses make a code useless, and an expired or used code never works.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $code): void
    {
        // The error is thrown after the transaction: thrown inside it, it would undo the wrong guess that was just counted.
        $error = DB::transaction(function () use ($user, $code): ?string {
            $latest = PhoneVerificationCode::query()
                ->where('user_id', $user->id)
                ->where('phone_number', $user->phone_number)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($latest === null || $latest->expires_at->isPast()) {
                return __('messages.verification.expired');
            }

            if ($latest->attempts >= PhoneVerificationCode::MAX_ATTEMPTS) {
                return __('messages.verification.too_many_tries');
            }

            if (! Hash::check($code, $latest->code_hash)) {
                $latest->increment('attempts');
                $left = PhoneVerificationCode::MAX_ATTEMPTS - $latest->attempts;

                return $left > 0
                    ? trans_choice('messages.verification.wrong_left', $left, ['left' => $left])
                    : __('messages.verification.wrong_ask_new');
            }

            $latest->update(['used_at' => now()]);
            $user->forceFill(['phone_verified_at' => now()])->save();

            return null;
        });

        if ($error !== null) {
            throw ValidationException::withMessages(['code' => $error]);
        }
    }
}
