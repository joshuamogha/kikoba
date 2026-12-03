<?php

namespace App\Actions\LoanManagement;

use App\Actions\NotificationManagement\SendMemberAlerts;
use App\Models\LoanManagement\LoanApplication;
use App\Models\UserManagement\User;
use InvalidArgumentException;

class ApproveLoanApplication
{
    public function __construct(private SendMemberAlerts $alerts) {}

    /**
     * Approve a submitted application for an amount, once its guarantors have accepted and a loan range covers the amount.
     *
     * @throws InvalidArgumentException with the reason the application cannot be approved
     */
    public function handle(LoanApplication $application, User $approver, float $approvedAmount): LoanApplication
    {
        throw_if($application->status !== 'submitted', InvalidArgumentException::class, 'Only a submitted application can be approved.');

        $product = $application->loanProduct;
        $required = $product->guarantors_required;

        throw_if(
            $application->loanGuarantors()->where('status', 'accepted')->count() < $required,
            InvalidArgumentException::class, "This product needs {$required} accepted guarantor(s) before approval.",
        );
        throw_if(
            $product->maximum_amount !== null && $approvedAmount > (float) $product->maximum_amount,
            InvalidArgumentException::class, 'The approved amount is above the product maximum.',
        );

        $term = $product->hasRanges() ? $product->termFor($approvedAmount) : $application->duration_months;

        throw_if($term === null, InvalidArgumentException::class, 'No loan range covers the approved amount.');

        $application->update([
            'status' => 'approved',
            'duration_months' => $term,
            'approved_amount' => $approvedAmount,
            'reviewed_by' => $approver->id,
            'reviewed_at' => now(),
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);

        $this->alerts->loanDecided($application);

        return $application;
    }
}
