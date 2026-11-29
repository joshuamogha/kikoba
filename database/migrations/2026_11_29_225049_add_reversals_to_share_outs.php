<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A reversed share out stays on record and its cycle can be shared out again, so a cycle may have more than one.
     */
    public function up(): void
    {
        // The foreign key needs an index of its own before the unique one can go.
        Schema::table('share_outs', fn (Blueprint $table) => $table->index('financial_cycle_id'));
        Schema::table('share_outs', fn (Blueprint $table) => $table->dropUnique(['financial_cycle_id']));

        foreach (['share_outs', 'share_out_payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reversed_at')->nullable();
                $table->string('reversal_reason', 1000)->nullable();
            });
        }
    }

    /**
     * Rolling back fails while a cycle has more than one share out.
     */
    public function down(): void
    {
        foreach (['share_outs', 'share_out_payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('reversed_by');
                $table->dropColumn(['reversed_at', 'reversal_reason']);
            });
        }

        Schema::table('share_outs', fn (Blueprint $table) => $table->unique('financial_cycle_id'));
        Schema::table('share_outs', fn (Blueprint $table) => $table->dropIndex(['financial_cycle_id']));
    }
};
