<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Help center: rehab users raise tickets, the platform owner answers them.
 * Every row carries rehab_id, so a rehab only ever sees its own tickets.
 * support_reads remembers when each user last opened a ticket (drives the unread badges).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->string('ticket_code', 20)->nullable()->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete()->comment('Raised by');
            $table->string('subject', 150);
            $table->string('category', 20);
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open');
            $table->dateTime('last_activity_at');
            $table->boolean('last_reply_by_platform')->default(false);
            $table->dateTime('resolved_at')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamps();
            $table->unique(['rehab_id', 'idempotency_key']);
            $table->index(['rehab_id', 'status', 'last_activity_at']);
            $table->index(['status', 'last_activity_at']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_platform')->default(false);
            $table->text('body');
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['ticket_id', 'idempotency_key']);
            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('support_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rehab_id')->constrained('rehabs')->restrictOnDelete();
            $table->foreignId('message_id')->constrained('support_messages')->cascadeOnDelete();
            $table->string('original_name', 200);
            $table->string('stored_path', 255);
            $table->string('mime_type', 120);
            $table->unsignedInteger('size');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('support_reads', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('read_at');
            $table->primary(['ticket_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_reads');
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};
