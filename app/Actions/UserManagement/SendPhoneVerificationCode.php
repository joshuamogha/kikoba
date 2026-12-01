<?php

namespace App\Actions\UserManagement;

use App\Actions\SmsManagement\SendSms;
use App\Models\SettingManagement\SiteSetting;
use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SendPhoneVerificationCode
{
    /** Seconds before another code may be sent, and codes allowed in an hour: every code is an SMS that is paid for. */
    public const COOLDOWN = 60;

    public const PER_HOUR = 5;

    public function __construct(private SendSms $sendSms) {}

    /**
     * Give the user a new 6-digit code for their current phone number and queue the SMS that carries it. Earlier codes stop
     * working. A problem with the gateway shows later, on the verification page, once the queue has tried to send it.
     *
     * @throws ValidationException when a code was asked for too soon, too many were asked for, or the number cannot receive SMS
     */
    public function handle(User $user): void
    {
        // Counted from the SMS log: each new code replaces the one before, so the codes themselves cannot be counted.
        $recent = SmsMessage::query()
            ->where('user_id', $user->id)
            ->where('purpose', 'phone_verification')
            ->where('status', '!=', SmsMessage::FAILED)
            ->where('created_at', '>', now()->subHour())
            ->latest('id')
            ->get();

        if ($recent->isNotEmpty() && $recent->first()->created_at->gt(now()->subSeconds(self::COOLDOWN))) {
            $wait = self::COOLDOWN - (int) $recent->first()->created_at->diffInSeconds(now());

            throw ValidationException::withMessages(['code' => "Please wait {$wait} seconds before asking for another code."]);
        }

        if ($recent->count() >= self::PER_HOUR) {
            throw ValidationException::withMessages(['code' => 'Too many codes were sent. Please try again in an hour.']);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $name = Str::limit((string) SiteSetting::current()->get('name'), 30, '');

        $sms = $this->sendSms->queue(
            $user->phone_number,
            "{$name} code: {$code}. It is valid for ".PhoneVerificationCode::LIFETIME.' minutes. Do not share it with anyone.',
            'phone_verification',
            $user,
            "{$name} code: ****** (verification)",
        );

        if ($sms->status === SmsMessage::FAILED) {
            throw ValidationException::withMessages(['code' => self::explain($sms)]);
        }

        PhoneVerificationCode::query()->where('user_id', $user->id)->whereNull('used_at')->delete();
        PhoneVerificationCode::query()->create([
            'user_id' => $user->id,
            'phone_number' => $user->phone_number,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(PhoneVerificationCode::LIFETIME),
        ]);
    }

    /**
     * What the person is told about a failed SMS. The gateway's own message is kept in the SMS record, not shown.
     */
    public static function explain(SmsMessage $sms): string
    {
        return $sms->failure_code === 'INVALID'
            ? 'That phone number cannot receive SMS. Check it and try again.'
            : 'We could not send the code right now. Please try again in a few minutes.';
    }
}
