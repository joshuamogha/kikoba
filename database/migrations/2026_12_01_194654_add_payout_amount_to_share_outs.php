<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a member is paid, after the group's rounding, next to the exact net payable.
     */
    public function up(): void
    {
        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->decimal('payout_amount', 18, 2)->default(0)->after('net_payable');
        });

        Schema::table('share_outs', function (Blueprint $table) {
            $table->decimal('total_payout', 18, 2)->default(0)->after('total_distributable');
            $table->decimal('rounding_difference', 18, 2)->default(0)->after('total_payout');
        });
    }

    public function down(): void
    {
        Schema::table('share_outs', function (Blueprint $table) {
            $table->dropColumn(['total_payout', 'rounding_difference']);
        });

        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->dropColumn('payout_amount');
        });
    }
};
