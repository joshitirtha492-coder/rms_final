<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Software subscription of each rehab (tracked by the platform owner). Status shown to the owner is worked out
 * from these dates plus rehabs.status: suspended (owner switched it off), expired (past expiry), due soon, active.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rehabs', function (Blueprint $table) {
            $table->string('subscription_plan', 60)->nullable()->after('suspended_reason');
            $table->decimal('subscription_fee', 12, 2)->nullable()->after('subscription_plan');
            $table->dateTime('subscription_starts_at')->nullable()->after('subscription_fee');
            $table->dateTime('subscription_due_at')->nullable()->after('subscription_starts_at')->comment('Next payment due');
            $table->dateTime('subscription_expires_at')->nullable()->after('subscription_due_at')->index();
            $table->string('subscription_notes', 255)->nullable()->after('subscription_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('rehabs', function (Blueprint $table) {
            $table->dropIndex(['subscription_expires_at']);
            $table->dropColumn(['subscription_plan', 'subscription_fee', 'subscription_starts_at', 'subscription_due_at', 'subscription_expires_at', 'subscription_notes']);
        });
    }
};
