<?php

namespace App\Actions\NotificationManagement;

use App\Models\LoanManagement\LoanApplication;
use App\Models\LoanManagement\LoanGuarantor;
use App\Models\LoanManagement\LoanInstallment;
use App\Models\PaymentManagement\Contribution;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use App\Notifications\MemberAlert;
use Throwable;

/**
 * The events a member is told about in the mobile app. Every alert is in Swahili, whatever language the request that caused it was in,
 * and goes to the member's account (nothing is sent for a member who has none). Each is kept in the inbox and sent as a push to the
 * phones registered for it.
 */
class SendMemberAlerts
{
    public function contributionApproved(Contribution $contribution): void
    {
        $contribution->loadMissing(['group', 'groupMember']);

        $this->send($contribution->groupMember, 'contribution_approved', [
            'amount' => $this->money($contribution->group, $contribution->total_amount),
            'group' => $contribution->group->name,
        ], $contribution->group, ['contribution_id' => $contribution->id]);
    }

    /**
     * The decision on a loan application: approved or rejected.
     */
    public function loanDecided(LoanApplication $application): void
    {
        $application->loadMissing(['group', 'groupMember']);

        $this->send($application->groupMember, $application->status === 'approved' ? 'loan_approved' : 'loan_rejected', [
            'number' => $application->application_number,
            'amount' => $this->money($application->group, $application->approved_amount ?? $application->requested_amount),
            'group' => $application->group->name,
        ], $application->group, ['loan_application_id' => $application->id]);
    }

    public function guarantorRequested(LoanGuarantor $guarantor): void
    {
        $guarantor->loadMissing(['groupMember', 'loanApplication.group', 'loanApplication.groupMember']);
        $application = $guarantor->loanApplication;

        $this->send($guarantor->groupMember, 'guarantor_requested', [
            'borrower' => $application->groupMember->name,
            'amount' => $this->money($application->group, $guarantor->guaranteed_amount),
            'group' => $application->group->name,
        ], $application->group, ['guarantor_request_id' => $guarantor->id]);
    }

    /**
     * Every member who has an account is told what they receive when a share-out is posted.
     */
    public function shareOutPosted(ShareOut $shareOut): void
    {
        $shareOut->loadMissing(['group', 'financialCycle']);

        $shareOut->memberShareOuts()->with('groupMember.user')->each(fn ($row) => $this->send($row->groupMember, 'share_out_posted', [
            'cycle' => $shareOut->financialCycle->name,
            'group' => $shareOut->group->name,
            'amount' => $this->money($shareOut->group, $row->payout_amount),
        ], $shareOut->group, ['share_out_id' => $shareOut->id]));
    }

    public function installmentDue(LoanInstallment $installment, bool $dueToday): void
    {
        $installment->loadMissing(['loan.group', 'loan.groupMember']);
        $loan = $installment->loan;

        $this->send($loan->groupMember, $dueToday ? 'installment_due_today' : 'installment_due', [
            'loan' => $loan->loan_number,
            'amount' => $this->money($loan->group, (float) $installment->total_due - (float) $installment->total_paid),
            'date' => $installment->due_date->toDateString(),
        ], $loan->group, ['loan_id' => $loan->id]);
    }

    /**
     * @param  array<string, string|int>  $params
     * @param  array<string, int>  $reference
     */
    private function send(GroupMember $member, string $type, array $params, Group $group, array $reference): void
    {
        try {
            $member->loadMissing('user');

            $member->user?->notify((new MemberAlert($type, $params, ['group_id' => $group->id, ...$reference]))->locale('sw'));
        } catch (Throwable $exception) {
            // Telling the member is never a reason to undo what was just recorded.
            report($exception);
        }
    }

    private function money(Group $group, float|int|string $amount): string
    {
        return $group->currency.' '.number_format((float) $amount, 0);
    }
}
