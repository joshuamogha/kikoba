<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Share outs made before rounding existed paid exactly their net payable.
     */
    public function up(): void
    {
        DB::table('member_share_outs')->update(['payout_amount' => DB::raw('net_payable')]);
        DB::table('share_outs')->update(['total_payout' => DB::raw('total_distributable')]);
    }

    public function down(): void {}
};
