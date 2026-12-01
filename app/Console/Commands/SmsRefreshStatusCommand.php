<?php

namespace App\Console\Commands;

use App\Models\SmsManagement\SmsMessage;
use App\Support\Sms\SmsGateway;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sms:refresh-status')]
#[Description('Ask the gateway what became of recent messages that are not delivered or failed yet')]
class SmsRefreshStatusCommand extends Command
{
    public function handle(SmsGateway $gateway): int
    {
        $updated = 0;

        // The gateway has no callbacks, so recent messages are asked about. Networks retry for up to 48 hours.
        SmsMessage::query()
            ->whereNotNull('provider_message_id')
            ->whereNotIn('status', [SmsMessage::DELIVERED, SmsMessage::FAILED])
            ->where('created_at', '>', now()->subDays(2))
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->each(function (SmsMessage $sms) use ($gateway, &$updated): void {
                $result = $gateway->status($sms->provider_message_id);

                if ($result === null || $result->status === $sms->status) {
                    return;
                }

                $sms->update([
                    'status' => $result->status,
                    'failure_code' => $result->failureCode,
                    'failure_reason' => $result->failureReason,
                    'delivered_at' => $result->status === SmsMessage::DELIVERED ? now() : null,
                ]);
                $updated++;
            });

        $this->components->info("{$updated} message(s) updated.");

        return self::SUCCESS;
    }
}
