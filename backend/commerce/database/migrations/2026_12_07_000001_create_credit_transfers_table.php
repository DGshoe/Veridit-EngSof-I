<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-013/014 — credit transfers between members of the same organization.
 * Organizations own no wallet: credits move from one member's personal wallet
 * to another's, with one debit and one credit in the ledger (reference
 * "transfer" + transfer id) written in the same transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');            // Identity organization — no FK (ADR-012)
            $table->string('organization_name', 150);   // as Identity reported it at the time (audit)
            $table->uuid('sender_user_id');
            $table->uuid('recipient_user_id');
            $table->unsignedInteger('amount');
            $table->string('idempotency_key', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['sender_user_id', 'idempotency_key']);
            $table->index(['sender_user_id', 'created_at']);
            $table->index(['recipient_user_id', 'created_at']);
            $table->index(['organization_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE credit_transfers ADD CONSTRAINT credit_transfers_amount_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE credit_transfers ADD CONSTRAINT credit_transfers_distinct_users CHECK (sender_user_id <> recipient_user_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transfers');
    }
};
