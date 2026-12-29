<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A repeated "Save patient" (double click, retry after a timeout) returns the first patient instead of a duplicate. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->after('created_by');
            $table->unique(['rehab_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['rehab_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
