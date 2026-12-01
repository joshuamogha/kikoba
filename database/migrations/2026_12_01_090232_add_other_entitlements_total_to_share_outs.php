<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a share out pays back from funds other than Savings.
     */
    public function up(): void
    {
        Schema::table('share_outs', function (Blueprint $table) {
            $table->decimal('total_other_entitlements', 18, 2)->default(0)->after('total_savings');
        });
    }

    public function down(): void
    {
        Schema::table('share_outs', function (Blueprint $table) {
            $table->dropColumn('total_other_entitlements');
        });
    }
};
