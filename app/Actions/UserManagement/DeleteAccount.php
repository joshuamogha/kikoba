<?php

namespace App\Actions\UserManagement;

use App\Models\LoanManagement\Loan;
use App\Models\UserManagement\GroupMember;
use App\Models\UserManagement\GroupMemberRole;
use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DeleteAccount
{
    /**
     * Why the account cannot be deleted yet, or null when it can. A borrower must repay first, so the group never loses
     * track of a debt, and a platform administrator must hand the platform over.
     */
    public function blockedReason(User $user): ?string
    {
        if ($user->is_platform_admin) {
            return __('messages.account_delete.platform_admin');
        }

        $hasOpenLoan = Loan::query()
            ->whereIn('group_member_id', $user->groupMembers()->select('id'))
            ->where('status', 'active')
            ->where('outstanding_balance', '>', 0)
            ->exists();

        return $hasOpenLoan ? __('messages.account_delete.open_loan') : null;
    }

    /**
     * Remove the person's details and access. The account row and the group's financial records stay, because other members'
     * statements and audit trails depend on them, but nothing in them identifies the person any more.
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $photo = $user->profile_photo;
            $email = $user->email;

            $memberIds = $user->groupMembers()->pluck('id');

            // The placeholder numbers are written with a query because the model would strip them down to digits.
            foreach ($memberIds as $memberId) {
                GroupMember::query()->whereKey($memberId)->update([
                    'name' => 'Deleted member',
                    'phone_number' => 'deleted-'.$memberId,
                    'membership_status' => 'exited',
                    'left_at' => now()->toDateString(),
                    'exit_reason' => 'Account deleted',
                ]);
            }

            GroupMemberRole::query()->whereIn('group_member_id', $memberIds)->active()
                ->update(['status' => 'ended', 'ends_at' => now()->toDateString()]);

            $user->tokens()->delete();
            $user->deviceTokens()->delete();
            $user->notifications()->delete();
            PhoneVerificationCode::query()->where('user_id', $user->id)->delete();
            DB::table('sms_messages')->where('user_id', $user->id)->delete();
            if ($email !== null) {
                DB::table('password_reset_tokens')->where('email', $email)->delete();
            }

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            $user->forceFill([
                'name' => 'Deleted account',
                'email' => null,
                'gender' => null,
                'date_of_birth' => null,
                'profile_photo' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'status' => 'deleted',
                'is_active' => false,
                'phone_verified_at' => null,
                'email_verified_at' => null,
            ])->save();

            User::query()->whereKey($user->id)->update(['phone_number' => 'deleted-'.$user->id]);

            if ($photo !== null) {
                Storage::disk('public')->delete($photo);
            }
        });
    }
}
