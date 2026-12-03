<?php

namespace App\Console\Commands;

use App\Actions\NotificationManagement\SendMemberAlerts;
use App\Models\LoanManagement\LoanInstallment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('loans:notify-due {--days=3 : How many days before the due date to remind}')]
#[Description('Tell members in the mobile app about installments due in a few days and those due today')]
class NotifyDueInstallments extends Command
{
    /**
     * Each installment is reminded once in advance and once on its due date, so this is meant to run once a day.
     */
    public function handle(SendMemberAlerts $alerts): int
    {
        $sent = 0;

        foreach ([[today()->addDays((int) $this->option('days')), false], [today(), true]] as [$date, $dueToday]) {
            LoanInstallment::query()
                ->whereIn('status', ['pending', 'partial'])
                ->whereDate('due_date', $date)
                ->whereHas('loan', fn ($loan) => $loan->whereIn('status', ['active', 'overdue']))
                ->each(function (LoanInstallment $installment) use ($alerts, $dueToday, &$sent): void {
                    $alerts->installmentDue($installment, $dueToday);
                    $sent++;
                });
        }

        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
