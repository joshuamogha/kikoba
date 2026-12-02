<?php

namespace App\Console\Commands;

use App\Actions\SmsManagement\SendSms;
use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\User;
use App\Support\Sms\LogSmsGateway;
use App\Support\Sms\SmsGateway;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sms:test {phone : A Tanzanian mobile number, written any way, e.g. 0712345678} {--message= : The text to send}')]
#[Description('Send one real SMS straight through the gateway (not the queue) to check that it works. It costs one SMS.')]
class SmsTestCommand extends Command
{
    public function handle(SendSms $sendSms, SmsGateway $gateway): int
    {
        $phone = User::normalizePhone((string) $this->argument('phone'));

        if (! User::isTanzanianMobile($phone)) {
            $this->components->error('That is not a Tanzanian mobile number. Use a form such as 0712345678 or +255712345678.');

            return self::FAILURE;
        }

        if ($gateway instanceof LogSmsGateway) {
            $this->components->warn('KAPU_SMS_API_KEY is not set, so nothing is really sent: the message is only written to the log.');
        }

        $sms = $sendSms->handle($phone, (string) ($this->option('message') ?: 'Test message from '.config('app.name').'. Your SMS gateway works.'), 'test');

        if ($sms->status === SmsMessage::FAILED) {
            $this->components->error("Not sent: {$sms->failure_code} - {$sms->failure_reason}");

            return self::FAILURE;
        }

        $this->components->info("Accepted by the gateway for {$phone}: {$sms->provider_message_id} ({$sms->status}). Check the phone, then run sms:refresh-status to see whether it was delivered.");

        return self::SUCCESS;
    }
}
