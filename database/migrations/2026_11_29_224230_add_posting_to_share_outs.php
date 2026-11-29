<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('share_outs', function (Blueprint $table) {
            $table->string('payout_status', 20)->default('unpaid')->after('status')->index();
            $table->foreignId('posted_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable()->after('posted_by');
            // The settings, figures and what posting will record, as they were approved.
            $table->json('approved_snapshot')->nullable();
            // Why an approved share out could not be posted.
            $table->json('discrepancies')->nullable();
        });

        Schema::create('share_out_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_out_id')->constrained('share_outs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 30);
            $table->string('note', 1000)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_out_events');

        Schema::table('share_outs', function (Blueprint $table) {
            $table->dropIndex(['payout_status']);
            $table->dropConstrainedForeignId('posted_by');
            $table->dropColumn(['payout_status', 'posted_at', 'approved_snapshot', 'discrepancies']);
        });
    }
};
