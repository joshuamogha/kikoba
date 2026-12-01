<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient', 20)->index();
            $table->string('purpose', 40)->index();
            // A one-time code is masked here, so the log never holds a working code.
            $table->string('message', 1000);
            $table->string('provider_message_id', 60)->nullable()->unique();
            $table->string('status', 20)->default('queued')->index();
            $table->string('failure_code', 30)->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
