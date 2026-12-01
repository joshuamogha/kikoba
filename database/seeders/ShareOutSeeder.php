<?php

namespace Database\Seeders;

use App\Actions\ShareManagement\CalculateShareOut;
use App\Actions\ShareManagement\ShareOutSettings;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\GroupFund;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Database\Seeders\Concerns\SeedsGroupData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ShareOutSeeder extends Seeder
{
    use SeedsGroupData;

    /**
     * Seed the year-end share-out (mgao) of the closed 2025 cycle and pay it out.
     */
    public function run(): void
    {
        mt_srand(2030);

        foreach (Group::query()->orderBy('id')->get() as $group) {
            $code = $this->groupCode($group);
            $cycle = FinancialCycle::query()->where('group_id', $group->id)->where('cycle_number', 1)->firstOrFail();
            $methodIds = $this->paymentMethodIds($group->id);
            $chairId = $this->leaderUserId($group->id, 'Chairperson');

            // The same calculation a treasurer runs from the application.
            $shareOut = app(CalculateShareOut::class)->handle(
                $cycle,
                User::query()->findOrFail($this->leaderUserId($group->id, 'Treasurer')),
                $this->settings($cycle),
                '2025-12-20',
            );

            // Seeded as an older share out: it paid everything without recording returns or deductions.
            $shareOut->update([
                'settings' => null,
                'share_out_number' => sprintf('%s-SO-2025-001', $code),
                'status' => ShareOut::POSTED,
                'payout_status' => ShareOut::PAID,
                'posted_by' => $chairId,
                'posted_at' => '2025-12-22 14:00:00',
                'approved_by' => $chairId,
                'approved_at' => '2025-12-22 14:00:00',
                'completed_at' => '2025-12-28 16:00:00',
            ]);

            $paymentSequence = 0;

            foreach ($shareOut->memberShareOuts()->orderBy('id')->get() as $row) {
                $row->update([
                    'amount_paid' => $row->payout_amount,
                    'status' => MemberShareOut::PAID,
                    'paid_at' => '2025-12-27 11:00:00',
                ]);

                if ((float) $row->payout_amount <= 0) {
                    continue;
                }

                [$methodId, $reference] = $this->randomPayment($methodIds);

                DB::table('share_out_payments')->insert($this->stamp([
                    'member_share_out_id' => $row->id,
                    'payment_number' => sprintf('%s-SOP-2025-%04d', $code, ++$paymentSequence),
                    'payment_date' => '2025-12-27',
                    'amount' => $row->payout_amount,
                    'payment_method_id' => $methodId,
                    'external_reference' => $reference,
                    'status' => 'paid',
                    'approved_by' => $chairId,
                ]));
            }
        }
    }

    /**
     * The choices behind the demo share out: capital and savings returned, profit by shares held.
     *
     * @return array<string, mixed>
     */
    private function settings(FinancialCycle $cycle): array
    {
        return [
            'cutoff_date' => $cycle->end_date->toDateString(), 'profit_method' => 'paid_shares', 'share_scope' => 'cycle_only',
            'eligible_statuses' => ['active'], 'minimum_shares' => 0, 'share_valuation' => 'recorded', 'capital_scope' => 'cycle_only',
            'capital_policy' => 'return_all', 'equal_income_categories' => [], 'paid_funds' => GroupFund::query()->where('group_id', $cycle->group_id)->where('code', 'SAV')->pluck('id')
                ->map(fn (int $id) => ['fund_id' => $id, 'amount' => 'full'])->all(),
            'include_loan_penalties' => false, 'pool_policy' => 'all',
            'reserve_policy' => 'none', 'loan_policy' => 'deduct', 'loan_components' => ['penalty', 'interest', 'principal'],
            'loan_order' => 'oldest_first', 'offset_limit' => 'full', 'rounding' => 'largest_remainder', 'payout_rounding' => 'none',
            'preparer_roles' => ShareOutSettings::ROLES, 'approver_roles' => ShareOutSettings::ROLES, 'separate_approver' => false,
            'allow_partial_payouts' => true,
        ];
    }
}
