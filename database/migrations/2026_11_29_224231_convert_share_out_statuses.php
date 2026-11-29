<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Until now approving a share out also settled it, so approved and completed ones are posted. A calculated draft with
     * settings is a preview. There is no rollback: restore from a backup.
     */
    public function up(): void
    {
        DB::table('share_outs')->whereIn('status', ['approved', 'completed'])->orderBy('id')->each(function (object $shareOut): void {
            $paid = DB::table('member_share_outs')->where('share_out_id', $shareOut->id)->where('amount_paid', '>', 0)->exists();

            DB::table('share_outs')->where('id', $shareOut->id)->update([
                'payout_status' => $shareOut->status === 'completed' ? 'paid' : ($paid ? 'partial' : 'unpaid'),
                'status' => 'posted',
                'posted_by' => $shareOut->approved_by,
                'posted_at' => $shareOut->approved_at,
            ]);
        });

        DB::table('share_outs')->where('status', 'draft')->whereNotNull('fingerprint')->update(['status' => 'previewed']);
    }

    public function down(): void {}
};
