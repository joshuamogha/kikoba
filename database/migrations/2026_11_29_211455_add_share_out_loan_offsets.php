<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A loan repayment made out of a share out moves no cash: it has no payment method and links to the member's share out.
     */
    public function up(): void
    {
        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->decimal('loan_deduction', 18, 2)->default(0)->after('outstanding_loan');
        });

        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->foreignId('payment_method_id')->nullable()->change();
            $table->foreignId('member_share_out_id')->nullable()->after('group_member_id')->constrained('member_share_outs')->restrictOnDelete();

            $table->unique(['member_share_out_id', 'loan_id']);
        });
    }

    /**
     * Rolling back fails while share out offsets exist, because they have no payment method.
     */
    public function down(): void
    {
        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropForeign(['member_share_out_id']);
            $table->dropUnique(['member_share_out_id', 'loan_id']);
            $table->dropColumn('member_share_out_id');
            $table->foreignId('payment_method_id')->nullable(false)->change();
        });

        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->dropColumn('loan_deduction');
        });
    }
};
