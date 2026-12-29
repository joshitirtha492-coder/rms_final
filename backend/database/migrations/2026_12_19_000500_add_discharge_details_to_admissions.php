<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Discharge form details, printed on the discharge summary. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->string('discharge_condition', 20)->nullable()->after('discharge_type')->comment('improved, stable, unchanged, deteriorated');
            $table->text('discharge_summary')->nullable()->after('discharge_condition')->comment('Treatment given and progress');
            $table->text('discharge_medications')->nullable()->after('discharge_summary');
            $table->text('discharge_advice')->nullable()->after('discharge_medications')->comment('Follow-up advice and recommendations');
            $table->date('follow_up_date')->nullable()->after('discharge_advice');
            $table->string('handed_over_to', 150)->nullable()->after('follow_up_date');
            $table->string('handed_over_relationship', 60)->nullable()->after('handed_over_to');
            $table->string('handed_over_phone', 40)->nullable()->after('handed_over_relationship');
        });
    }

    public function down(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->dropColumn(['discharge_condition', 'discharge_summary', 'discharge_medications', 'discharge_advice', 'follow_up_date', 'handed_over_to', 'handed_over_relationship', 'handed_over_phone']);
        });
    }
};
