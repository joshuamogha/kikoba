<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A fine paid out of a share out moves no cash: it has no payment method and links to the member's share out.
     */
    public function up(): void
    {
        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->decimal('fine_deduction', 18, 2)->default(0)->after('outstanding_fines');
        });

        Schema::table('fine_payments', function (Blueprint $table) {
            $table->foreignId('payment_method_id')->nullable()->change();
            $table->foreignId('member_share_out_id')->nullable()->after('member_fine_id')->constrained('member_share_outs')->restrictOnDelete();

            $table->unique(['member_share_out_id', 'member_fine_id']);
        });
    }

    /**
     * Rolling back fails while share out offsets exist, because they have no payment method.
     */
    public function down(): void
    {
        Schema::table('fine_payments', function (Blueprint $table) {
            $table->dropForeign(['member_share_out_id']);
            $table->dropUnique(['member_share_out_id', 'member_fine_id']);
            $table->dropColumn('member_share_out_id');
            $table->foreignId('payment_method_id')->nullable(false)->change();
        });

        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->dropColumn('fine_deduction');
        });
    }
};
