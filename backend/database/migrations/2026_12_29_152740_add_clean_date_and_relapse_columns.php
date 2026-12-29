<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('clean_date')->nullable()->after('joining_date');
            $table->boolean('is_relapsed')->default(false)->after('clean_date');
            $table->date('relapsed_at')->nullable()->after('is_relapsed');
        });
        Schema::table('patients', function (Blueprint $table) {
            $table->boolean('is_relapsed')->default(false)->after('status');
            $table->date('relapsed_at')->nullable()->after('is_relapsed');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['clean_date', 'is_relapsed', 'relapsed_at']);
        });
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(['is_relapsed', 'relapsed_at']);
        });
    }
};
