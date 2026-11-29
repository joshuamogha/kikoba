<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Returns and reversals are share transactions of their own that point at the purchase they take shares from.
     */
    public function up(): void
    {
        Schema::table('member_share_transactions', function (Blueprint $table) {
            $table->foreignId('source_transaction_id')->nullable()->after('group_member_id')->constrained('member_share_transactions')->restrictOnDelete();
            $table->foreignId('payment_method_id')->nullable()->after('total_amount')->constrained('payment_methods')->restrictOnDelete();
            $table->string('reason')->nullable()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('member_share_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_transaction_id');
            $table->dropConstrainedForeignId('payment_method_id');
            $table->dropColumn('reason');
        });
    }
};
