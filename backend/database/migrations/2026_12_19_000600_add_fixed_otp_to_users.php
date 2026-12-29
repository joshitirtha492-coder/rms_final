<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Permanent 6-digit 2FA code set by the platform owner for a rehab admin (stored hashed). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('fixed_otp_hash', 255)->nullable()->after('two_factor_confirmed_at'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('fixed_otp_hash'));
    }
};
