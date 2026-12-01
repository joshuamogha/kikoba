<?php

namespace App\Actions\SmsManagement;

use App\Jobs\DeliverSms;
use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\User;
use App\Support\Sms\SmsGateway;

class SendSms
{
    public function __construct(private SmsGateway $gateway) {}

    /**
     * Record a message and send it through the queue. Only Tanzanian mobile numbers can be sent to: for any other number the
     * record is marked failed and nothing is queued. The record holds `$logged` instead of the message when given, so that a
     * one-time code is never kept in the log.
     */
    public function queue(string $to, string $message, string $purpose, ?User $user = null, ?string $logged = null): SmsMessage
    {
        $sms = $this->record($to, $message, $purpose, $user, $logged);

        if ($sms->status !== SmsMessage::FAILED) {
            DeliverSms::dispatch($sms->id, $message);
        }

        return $sms;
    }

    /**
     * Record a message and send it now.
     */
    public function handle(string $to, string $message, string $purpose, ?User $user = null, ?string $logged = null): SmsMessage
    {
        $sms = $this->record($to, $message, $purpose, $user, $logged);

        return $sms->status === SmsMessage::FAILED ? $sms : $this->deliver($sms, $message);
    }

    /**
     * Send a recorded message and keep what the gateway answered.
     */
    public function deliver(SmsMessage $sms, string $message): SmsMessage
    {
        $result = $this->gateway->send($sms->recipient, $message);

        $sms->update($result->accepted
            ? ['provider_message_id' => $result->messageId, 'status' => $result->status]
            : ['status' => SmsMessage::FAILED, 'failure_code' => $result->failureCode, 'failure_reason' => $result->failureReason]);

        return $sms;
    }

    private function record(string $to, string $message, string $purpose, ?User $user, ?string $logged): SmsMessage
    {
        $sms = SmsMessage::query()->create([
            'user_id' => $user?->id,
            'recipient' => $to,
            'purpose' => $purpose,
            'message' => $logged ?? $message,
        ]);

        if (! User::isTanzanianMobile($to)) {
            $sms->update(['status' => SmsMessage::FAILED, 'failure_code' => 'INVALID', 'failure_reason' => 'Not a Tanzanian mobile number.']);
        }

        return $sms;
    }
}
