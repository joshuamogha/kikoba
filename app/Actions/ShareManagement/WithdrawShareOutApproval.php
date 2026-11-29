<?php

namespace App\Actions\ShareManagement;

use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawShareOutApproval
{
    /**
     * Take back an approval that has not been posted. Nothing was recorded, so the share out simply becomes a draft again.
     *
     * @throws ValidationException
     */
    public function handle(ShareOut $shareOut, User $user, string $reason): void
    {
        DB::transaction(function () use ($shareOut, $user, $reason): void {
            $shareOut = ShareOut::query()->lockForUpdate()->findOrFail($shareOut->id);

            if ($shareOut->status !== ShareOut::APPROVED) {
                throw ValidationException::withMessages(['status' => 'Only an approved share out that is not posted yet can be withdrawn.']);
            }

            $shareOut->update(['status' => ShareOut::DRAFT, 'approved_by' => null, 'approved_at' => null, 'approved_snapshot' => null, 'discrepancies' => null]);
            $shareOut->record('withdrawn', $user, $reason);
        });
    }
}
