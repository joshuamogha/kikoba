<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\Contribution;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DeleteContribution
{
    /**
     * Delete a contribution with its items and its logged payment transaction.
     *
     * @throws InvalidArgumentException when the contribution records a share purchase
     */
    public function handle(Contribution $contribution): void
    {
        throw_if($contribution->shareTransactions()->exists(), InvalidArgumentException::class, UpdateContribution::SHARE_LINKED_MESSAGE);
        throw_if($contribution->isInClosedCycle(), InvalidArgumentException::class, UpdateContribution::CLOSED_CYCLE_MESSAGE);

        DB::transaction(function () use ($contribution): void {
            $contribution->paymentTransactions()->delete();
            $contribution->contributionItems()->delete();
            $contribution->delete();
        });
    }
}
