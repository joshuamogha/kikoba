<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * People who already have an account are not asked for a code: only accounts created from now on verify their phone.
     */
    public function up(): void
    {
        DB::table('users')->whereNull('phone_verified_at')->update(['phone_verified_at' => now()]);
    }

    public function down(): void {}
};
