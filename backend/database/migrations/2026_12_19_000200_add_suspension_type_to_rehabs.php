<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a rehab is switched off: "payment" = temporary hold until the subscription is paid (resumed on renewal),
 * "other" = a normal suspension. Data is never touched; only sign-in is blocked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rehabs', function (Blueprint $table) {
            $table->string('suspension_type', 20)->nullable()->after('suspended_reason');
            $table->dateTime('suspended_at')->nullable()->after('suspension_type');
        });
    }

    public function down(): void
    {
        Schema::table('rehabs', function (Blueprint $table) {
            $table->dropColumn(['suspension_type', 'suspended_at']);
        });
    }
};
