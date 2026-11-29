<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('share_out_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->unique()->constrained('groups')->cascadeOnDelete();
            $table->json('settings');
            $table->foreignId('saved_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('share_outs', function (Blueprint $table) {
            // Share outs made before settings existed have none.
            $table->json('settings')->nullable()->after('calculation_date');
            $table->date('cutoff_date')->nullable()->after('settings');
            $table->date('payout_date')->nullable()->after('cutoff_date');
            $table->decimal('computed_surplus', 18, 2)->default(0)->after('total_expenses');
            $table->decimal('reserve_amount', 18, 2)->default(0)->after('computed_surplus');
            $table->decimal('undistributed_profit', 18, 2)->default(0)->after('distributable_profit');
            $table->decimal('total_capital_carried', 18, 2)->default(0)->after('total_share_value');
            $table->json('blockers')->nullable();
            $table->string('fingerprint', 64)->nullable();
        });

        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->decimal('capital_carried', 18, 2)->default(0)->after('share_value');
            $table->unsignedBigInteger('profit_weight')->default(0)->after('capital_carried');
            $table->string('blocked_reason')->nullable()->after('status');
            $table->json('breakdown')->nullable()->after('blocked_reason');
        });

        Schema::table('loan_repayments', function (Blueprint $table) {
            // The parts of the loan a share out deduction may pay; null pays any part.
            $table->json('components')->nullable()->after('penalty_amount');
        });

        Schema::table('member_share_transactions', function (Blueprint $table) {
            $table->foreignId('member_share_out_id')->nullable()->after('source_transaction_id')->constrained('member_share_outs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('member_share_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('member_share_out_id');
        });

        Schema::table('loan_repayments', function (Blueprint $table) {
            $table->dropColumn('components');
        });

        Schema::table('member_share_outs', function (Blueprint $table) {
            $table->dropColumn(['capital_carried', 'profit_weight', 'blocked_reason', 'breakdown']);
        });

        Schema::table('share_outs', function (Blueprint $table) {
            $table->dropColumn(['settings', 'cutoff_date', 'payout_date', 'computed_surplus', 'reserve_amount', 'undistributed_profit', 'total_capital_carried', 'blockers', 'fingerprint']);
        });

        Schema::dropIfExists('share_out_configurations');
    }
};
