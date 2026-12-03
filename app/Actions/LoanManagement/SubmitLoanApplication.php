<?php

namespace App\Actions\LoanManagement;

use App\Actions\PaymentManagement\ResolveFinancialCycle;
use App\Models\LoanManagement\LoanApplication;
use App\Models\LoanManagement\LoanProduct;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;

class SubmitLoanApplication
{
    public function __construct(private ResolveFinancialCycle $resolveCycle) {}

    /**
     * Record a submitted application dated today. The term comes from the product's loan ranges when it has them, otherwise from
     * the duration asked for.
     *
     * @param  array{group_member_id: int, requested_amount: float|int|string, purpose: string, duration_months?: int|null}  $data
     */
    public function handle(Group $group, LoanProduct $product, User $by, array $data): LoanApplication
    {
        return DB::transaction(function () use ($group, $product, $by, $data): LoanApplication {
            $application = $group->loanApplications()->create([
                ...$data,
                'loan_product_id' => $product->id,
                'duration_months' => $product->termFor((float) $data['requested_amount']) ?? $data['duration_months'] ?? null,
                'financial_cycle_id' => $this->resolveCycle->handle($group, now(), $by->id)->id,
                'application_number' => 'PENDING-'.uniqid(),
                'interest_rate' => $product->interest_rate,
                'loan_interest_method_id' => $product->loan_interest_method_id,
                'application_date' => now()->toDateString(),
                'status' => 'submitted',
            ]);
            $application->update(['application_number' => sprintf('LA-%d-%06d', now()->year, $application->id)]);

            return $application;
        });
    }
}
