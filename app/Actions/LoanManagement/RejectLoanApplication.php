<?php

namespace App\Actions\LoanManagement;

use App\Actions\NotificationManagement\SendMemberAlerts;
use App\Models\LoanManagement\LoanApplication;
use App\Models\UserManagement\User;
use InvalidArgumentException;

class RejectLoanApplication
{
    public function __construct(private SendMemberAlerts $alerts) {}

    /**
     * @throws InvalidArgumentException when the application is not waiting for a decision
     */
    public function handle(LoanApplication $application, User $reviewer, string $reason): LoanApplication
    {
        throw_if($application->status !== 'submitted', InvalidArgumentException::class, 'Only a submitted application can be rejected.');

        $application->update(['status' => 'rejected', 'rejection_reason' => $reason, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        $this->alerts->loanDecided($application);

        return $application;
    }
}
