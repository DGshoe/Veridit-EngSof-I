<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Inbox (ADR-011): the producer's event id is the key, so an event
        // delivered N times (at-least-once outbox relay) is processed once.
        Schema::create('inbox_events', function (Blueprint $table) {
            $table->string('id', 100)->primary();          // producer's event_id
            $table->string('type', 60);
            $table->unsignedSmallInteger('version');
            $table->string('source', 30);
            $table->timestamp('occurred_at');
            $table->json('data');                          // whitelisted event data (never CPF, password or token)
            $table->timestamp('received_at')->useCurrent();

            $table->index(['source', 'received_at']);
        });

        // One e-mail per event: state, attempts and last error (ADR-010).
        Schema::create('email_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('inbox_event_id', 100);
            $table->foreign('inbox_event_id')->references('id')->on('inbox_events');
            $table->string('template', 40);
            $table->string('recipient_email', 150);
            $table->string('recipient_name', 150);
            $table->string('status', 20)->default('pendente');
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['inbox_event_id', 'template']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_deliveries');
        Schema::dropIfExists('inbox_events');
    }
};
