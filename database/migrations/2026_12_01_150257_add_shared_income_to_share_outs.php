<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Income of the ticked types that a share out splits equally among active members.
     */
    public function up(): void
    {
        Schema::table('share_outs', function (Blueprint $table) {
            $table->decimal('total_shared_income', 18, 2)->default(0)->after('total_other_entitlements');
            $table->decimal('undistributed_income', 18, 2)->default(0)->after('total_shared_income');
        });

        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->decimal('shared_income', 18, 2)->default(0)->after('other_entitlements');
        });
    }

    public function down(): void
    {
        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->dropColumn('shared_income');
        });

        Schema::table('share_outs', function (Blueprint $table) {
            $table->dropColumn(['total_shared_income', 'undistributed_income']);
        });
    }
};
