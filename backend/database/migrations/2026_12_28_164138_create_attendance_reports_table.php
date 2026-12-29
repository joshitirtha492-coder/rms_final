<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->cascadeOnDelete();
            $table->date('report_date');
            $table->unsignedInteger('staff_count')->default(0);
            $table->unsignedInteger('in_house_count')->default(0);
            $table->unsignedInteger('out_house_count')->default(0);
            $table->unsignedInteger('day_care_volunteer_count')->default(0);
            $table->unsignedInteger('family_visit_count')->default(0);
            $table->unsignedInteger('total_family_count')->default(0);
            $table->json('custom_items')->nullable();
            $table->unsignedInteger('grand_total')->default(0);
            $table->string('notes', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['rehab_id', 'report_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_reports');
    }
};
