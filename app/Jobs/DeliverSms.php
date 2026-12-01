<?php

namespace App\Jobs;

use App\Actions\SmsManagement\SendSms;
use App\Models\SmsManagement\SmsMessage;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one recorded SMS. The job is encrypted because the message can hold a one-time code, and it is never repeated: after a
 * timeout the gateway may still have queued the message, so sending it again could deliver it twice.
 */
class DeliverSms implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public int $smsMessageId, public string $message) {}

    public function handle(SendSms $send): void
    {
        $sms = SmsMessage::query()->find($this->smsMessageId);

        // Only a message that has not been sent yet goes out, so running the job twice cannot send it twice.
        if ($sms !== null && $sms->status === SmsMessage::QUEUED && $sms->provider_message_id === null) {
            $send->deliver($sms, $this->message);
        }
    }

    public function failed(Throwable $exception): void
    {
        SmsMessage::query()->whereKey($this->smsMessageId)->where('status', SmsMessage::QUEUED)
            ->update(['status' => SmsMessage::FAILED, 'failure_code' => 'JOB', 'failure_reason' => 'The SMS job failed before it was sent.']);
    }
}
