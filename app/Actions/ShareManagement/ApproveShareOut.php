<?php

namespace App\Actions\ShareManagement;

use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveShareOut
{
    public function __construct(private BuildShareOut $build) {}

    /**
     * Freeze a previewed share out: keep a snapshot of its settings, figures and what posting will record. Nothing is written to
     * the ledgers. The figures are worked out again first: when anything behind them changed, the preview becomes a draft that
     * has to be recalculated.
     *
     * @throws ValidationException
     */
    public function handle(ShareOut $shareOut, User $approver): void
    {
        $error = DB::transaction(function () use ($shareOut, $approver): ?string {
            // Share outs, payouts and share adjustments of a group happen one at a time.
            Group::query()->lockForUpdate()->findOrFail($shareOut->group_id);

            $shareOut = ShareOut::query()->lockForUpdate()->findOrFail($shareOut->id);

            if ($shareOut->status !== ShareOut::PREVIEWED) {
                return $shareOut->status === ShareOut::DRAFT ? 'Recalculate the share out before approving it.' : 'This share out is already approved.';
            }

            $result = $this->build->handle($shareOut->financialCycle, $shareOut->settings, lock: true);

            if (BuildShareOut::fingerprint($result) !== $shareOut->fingerprint) {
                $message = 'Records behind this share out have changed since the calculation. Recalculate it and check the figures.';
                $shareOut->update(['status' => ShareOut::DRAFT]);
                $shareOut->record('invalidated', $approver, $message);

                return $message;
            }

            if ($result['blockers'] !== []) {
                return $result['blockers'][0];
            }

            if ($result['members'] === []) {
                return 'There are no members to pay in this share out.';
            }

            $shareOut->update([
                'status' => ShareOut::APPROVED,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'approved_snapshot' => ['settings' => $shareOut->settings, ...$result],
            ]);
            $shareOut->record('approved', $approver);

            return null;
        });

        // Thrown here, so that marking a stale preview as a draft is kept.
        if ($error !== null) {
            throw ValidationException::withMessages(['status' => $error]);
        }
    }
}
