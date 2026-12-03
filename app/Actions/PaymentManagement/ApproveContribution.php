<?php

namespace App\Actions\PaymentManagement;

use App\Actions\NotificationManagement\SendMemberAlerts;
use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\PaymentManagement\Contribution;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApproveContribution
{
    public function __construct(
        private RecordPaymentTransaction $record,
        private RecordSharePurchase $recordShares,
        private SendMemberAlerts $alerts,
    ) {}

    /**
     * Approve a pending contribution, log its payment and record the shares a Shares fund item buys. The row is locked, so two leaders
     * approving at once cannot post it twice.
     *
     * @throws InvalidArgumentException when it is not pending or its shares do not fit
     */
    public function handle(Contribution $contribution, User $approver): Contribution
    {
        DB::transaction(function () use ($contribution, $approver): void {
            $locked = Contribution::query()->lockForUpdate()->findOrFail($contribution->id);

            if ($locked->status !== 'pending') {
                throw new InvalidArgumentException('Only a pending contribution can be approved.');
            }

            $contribution->update(['status' => 'approved', 'approved_by' => $approver->id, 'approved_at' => now()]);
            $this->record->handle($contribution, $approver);
            $this->recordShares->recordFromContribution($contribution, $approver);
        });

        $this->alerts->contributionApproved($contribution);

        return $contribution;
    }
}
