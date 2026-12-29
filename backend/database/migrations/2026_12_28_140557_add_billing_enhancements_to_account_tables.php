<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_payments', function (Blueprint $table) {
            $table->boolean('is_advance')->default(false)->after('amount');
            $table->decimal('discount_amount', 10, 2)->default(0)->after('is_advance');
            $table->string('discount_reason', 255)->nullable()->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('account_payments', function (Blueprint $table) {
            $table->dropColumn(['is_advance', 'discount_amount', 'discount_reason']);
        });
    }
};
