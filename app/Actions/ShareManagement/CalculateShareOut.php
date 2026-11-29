<?php

namespace App\Actions\ShareManagement;

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CalculateShareOut
{
    public function __construct(private BuildShareOut $build) {}

    /**
     * Preview the share out of a closed cycle, or replace its preview, using the chosen settings.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws ValidationException
     */
    public function handle(FinancialCycle $cycle, User $calculator, array $settings, ?string $calculationDate = null): ShareOut
    {
        if ($cycle->status !== 'closed') {
            throw ValidationException::withMessages(['financial_cycle_id' => 'Only a closed cycle can be shared out.']);
        }

        return DB::transaction(function () use ($cycle, $calculator, $settings, $calculationDate): ShareOut {
            // Locked so that a recalculation cannot overwrite a share out that was approved a moment ago.
            $existing = ShareOut::query()->where('financial_cycle_id', $cycle->id)->where('status', '!=', ShareOut::REVERSED)->lockForUpdate()->first();

            if ($existing !== null && ! $existing->isOpen()) {
                throw ValidationException::withMessages(['financial_cycle_id' => 'This share out is already approved and can no longer be recalculated.']);
            }

            $result = $this->build->handle($cycle, $settings);

            $attributes = [
                ...$result['totals'],
                'calculation_date' => $calculationDate ?? $cycle->group->todayDate(),
                'settings' => $settings,
                'cutoff_date' => $settings['cutoff_date'],
                'payout_date' => $settings['payout_date'] ?? null,
                'blockers' => $result['blockers'],
                'fingerprint' => BuildShareOut::fingerprint($result),
                'calculated_by' => $calculator->id,
                'status' => ShareOut::PREVIEWED,
            ];

            if ($existing !== null) {
                $existing->memberShareOuts()->delete();
                $existing->update($attributes);
                $shareOut = $existing;
            } else {
                // A cycle shared out again after a reversal needs a new number.
                $reversed = $cycle->shareOuts()->count();

                $shareOut = ShareOut::query()->create($attributes + [
                    'group_id' => $cycle->group_id,
                    'financial_cycle_id' => $cycle->id,
                    'share_out_number' => sprintf('G%d-SO-%s-%02d', $cycle->group_id, Carbon::parse($cycle->end_date)->year, $cycle->cycle_number).($reversed > 0 ? '-'.($reversed + 1) : ''),
                ]);
            }

            foreach ($result['members'] as $memberId => $figures) {
                MemberShareOut::query()->create($figures + [
                    'share_out_id' => $shareOut->id,
                    'group_member_id' => $memberId,
                    'amount_paid' => 0,
                    'status' => MemberShareOut::PENDING,
                ]);
            }

            $shareOut->record('previewed', $calculator);

            return $shareOut;
        });
    }
}
