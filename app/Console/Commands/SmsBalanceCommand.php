<?php

namespace App\Console\Commands;

use App\Support\Sms\SmsGateway;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('sms:balance')]
#[Description('Show how many SMS are left on the gateway account, and warn when it is low')]
class SmsBalanceCommand extends Command
{
    public function handle(SmsGateway $gateway): int
    {
        $balance = $gateway->balance();

        if ($balance === null) {
            $this->components->warn('The balance could not be read. Is KAPU_SMS_API_KEY set?');

            return self::FAILURE;
        }

        $this->components->info("{$balance} SMS left.");

        if ($balance < config('services.kapu_sms.low_balance')) {
            Log::warning("The SMS balance is low: {$balance} left. Top it up so verification codes keep arriving.");
            $this->components->warn('The balance is low.');
        }

        return self::SUCCESS;
    }
}
