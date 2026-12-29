<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each rehab (client organisation). Every rehab-owned row elsewhere carries rehab_id.
        Schema::create('rehabs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('name_ne', 160)->nullable();
            $table->string('code', 10)->unique()->comment('Unique prefix for IDs: staff, patients, invoices, receipts');
            $table->string('email', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('pan_vat_number', 30)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active')->index();
            $table->string('suspended_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->nullable()->constrained('rehabs')->restrictOnDelete();
            $table->boolean('is_platform_admin')->default(false);
            $table->string('staff_code', 30)->nullable()->unique();
            $table->string('name', 150);
            $table->string('email', 160)->unique();
            $table->string('phone', 40)->nullable();
            $table->string('designation', 120)->nullable();
            $table->date('joining_date')->nullable();
            $table->string('province', 60)->nullable();
            $table->string('district', 60)->nullable();
            $table->char('local_level_code', 5)->nullable();
            $table->unsignedTinyInteger('ward_number')->nullable();
            $table->string('tole', 120)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->string('locale', 5)->default('en');
            $table->boolean('notify_new_patient')->default(true);
            $table->rememberToken();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['rehab_id', 'is_active']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('rehabs');
    }
};
