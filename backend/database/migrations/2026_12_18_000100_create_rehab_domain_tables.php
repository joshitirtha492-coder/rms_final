<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every table here belongs to exactly one rehab (rehab_id). Queries are scoped automatically
 * by App\Models\Concerns\BelongsToRehab, so one rehab can never read another rehab's rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rehab_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->cascadeOnDelete();
            $table->string('key', 80);
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['rehab_id', 'key']);
        });

        Schema::create('sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('period', 20)->default('');
            $table->unsignedBigInteger('next_value')->default(1);
            $table->unique(['rehab_id', 'name', 'period']);
        });

        Schema::create('address_toles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->cascadeOnDelete();
            $table->char('local_level_code', 5);
            $table->unsignedTinyInteger('ward_number');
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['rehab_id', 'local_level_code', 'ward_number', 'name'], 'address_toles_unique');
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->string('patient_code', 20)->unique();
            $table->string('full_name', 150);
            $table->string('phone', 40);
            $table->string('email', 160)->nullable();
            $table->string('dob_bs', 10)->nullable();
            $table->date('dob_ad')->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->enum('gender', ['male', 'female', 'other']);
            $table->string('blood_group', 5)->nullable();
            $table->string('citizenship_number', 40)->nullable();
            $table->string('province', 60)->nullable();
            $table->string('district', 60)->nullable();
            $table->char('local_level_code', 5)->nullable();
            $table->unsignedTinyInteger('ward_number')->nullable();
            $table->string('tole', 120)->nullable();
            $table->string('responsible_name', 150);
            $table->string('responsible_relationship', 60);
            $table->string('responsible_phone', 40);
            $table->string('responsible_telephone', 40)->nullable();
            $table->string('responsible_province', 60)->nullable();
            $table->string('responsible_district', 60)->nullable();
            $table->char('responsible_local_level_code', 5)->nullable();
            $table->unsignedTinyInteger('responsible_ward_number')->nullable();
            $table->string('responsible_tole', 120)->nullable();
            $table->string('referred_by', 160)->nullable();
            $table->text('substance_history')->nullable();
            $table->text('medical_history')->nullable();
            $table->text('intake_notes')->nullable();
            $table->enum('status', ['in_treatment', 'discharged'])->default('in_treatment');
            $table->foreignId('current_admission_id')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['rehab_id', 'status']);
            $table->index(['rehab_id', 'full_name']);
        });

        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->unsignedInteger('treatment_number')->default(1);
            $table->date('admission_date');
            $table->enum('program', ['four_months', 'six_months', 'one_year', 'custom']);
            $table->unsignedSmallInteger('custom_days')->nullable();
            $table->date('expected_discharge_date')->nullable();
            $table->date('discharge_date')->nullable();
            $table->text('discharge_reason')->nullable();
            $table->enum('discharge_type', ['completed', 'self_discharge', 'referred', 'absconded', 'other'])->nullable();
            $table->enum('status', ['in_treatment', 'discharged'])->default('in_treatment');
            $table->enum('category', ['in_house', 'out_house', 'volunteer_staff'])->default('in_house');
            $table->decimal('monthly_fee', 14, 2)->nullable();
            $table->foreignId('assigned_staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('discharged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['rehab_id', 'status', 'admission_date']);
            $table->index(['patient_id', 'treatment_number']);
        });

        Schema::create('patient_category_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->string('from_category', 20)->nullable();
            $table->string('to_category', 20);
            $table->enum('source', ['manual', 'automatic']);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->morphs('documentable');
            $table->string('category', 40);
            $table->string('title', 160)->nullable();
            $table->string('original_name', 255);
            $table->string('stored_path', 255);
            $table->string('mime_type', 120);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['rehab_id', 'category']);
        });

        // Patient account ledger (as in the original system): charges and installment payments, never edited or deleted.
        Schema::create('account_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->enum('category', ['monthly_fee', 'medical_medicine', 'doctor_charge', 'other_charge']);
            $table->date('billing_month')->nullable();
            $table->string('description', 255);
            $table->decimal('amount', 14, 2);
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['patient_id', 'category', 'billing_month'], 'account_charges_month_unique');
            $table->unique(['rehab_id', 'idempotency_key']);
            $table->index(['patient_id', 'created_at']);
        });

        Schema::create('account_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('method', 30)->default('Cash');
            $table->string('reference', 120)->nullable();
            $table->string('notes', 255)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at');
            $table->timestamps();
            $table->unique(['rehab_id', 'idempotency_key']);
            $table->index(['rehab_id', 'received_at']);
            $table->index(['patient_id', 'received_at']);
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['rehab_id', 'name']);
        });

        // Expenses can only be recorded in the current month; earlier months are closed and read-only.
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('description', 255);
            $table->decimal('amount', 14, 2);
            $table->dateTime('expense_at');
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['rehab_id', 'idempotency_key']);
            $table->index(['rehab_id', 'expense_at', 'category_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->nullable()->constrained('rehabs')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description', 255);
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['rehab_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->nullable()->constrained('rehabs')->nullOnDelete();
            $table->string('type', 40);
            $table->string('recipient', 160);
            $table->enum('status', ['sent', 'failed', 'skipped']);
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['rehab_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach ([
            'email_logs', 'audit_logs', 'expenses', 'expense_categories', 'account_payments', 'account_charges',
            'documents', 'patient_category_changes', 'admissions',
            'patients', 'address_toles', 'sequences', 'rehab_settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
