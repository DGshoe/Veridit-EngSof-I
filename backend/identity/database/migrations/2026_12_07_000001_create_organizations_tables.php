<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-013 — organization profile with memberships by role, plus the
 * transactional outbox used to publish membership events (ADR-011).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('status', 20)->default('ativa');          // ativa | desativada
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });

        // Membership history: an ended membership is kept (ended_at) for audit.
        Schema::create('organization_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('role', 20);                              // proprietario | administrador | membro
            $table->timestamps();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 30)->nullable();            // removido | saiu | organizacao_desativada

            $table->index(['user_id', 'ended_at']);
            $table->index(['organization_id', 'ended_at']);
        });

        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations');
            $table->foreignUuid('user_id')->constrained('users');    // invited (already registered) user
            $table->string('role', 20);
            $table->foreignUuid('invited_by')->constrained('users');
            $table->string('status', 20)->default('pendente');       // pendente | aceito | recusado | cancelado
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['organization_id', 'status']);
        });

        // Partial unique indexes (PostgreSQL and SQLite): at most one ACTIVE
        // membership per user and organization, one active owner per
        // organization and one pending invitation per user and organization.
        DB::statement('CREATE UNIQUE INDEX org_memberships_active_unique ON organization_memberships (organization_id, user_id) WHERE ended_at IS NULL');
        DB::statement("CREATE UNIQUE INDEX org_memberships_one_owner ON organization_memberships (organization_id) WHERE ended_at IS NULL AND role = 'proprietario'");
        DB::statement("CREATE UNIQUE INDEX org_invitations_pending_unique ON organization_invitations (organization_id, user_id) WHERE status = 'pendente'");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_status_check CHECK (status IN ('ativa','desativada'))");
            DB::statement("ALTER TABLE organization_memberships ADD CONSTRAINT org_memberships_role_check CHECK (role IN ('proprietario','administrador','membro'))");
            DB::statement("ALTER TABLE organization_invitations ADD CONSTRAINT org_invitations_role_check CHECK (role IN ('administrador','membro'))");
            DB::statement("ALTER TABLE organization_invitations ADD CONSTRAINT org_invitations_status_check CHECK (status IN ('pendente','aceito','recusado','cancelado'))");
        }

        // Transactional outbox (ADR-011): written in the same transaction as the change.
        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 80);
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable();

            $table->index(['published_at', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_messages');
        Schema::dropIfExists('organization_invitations');
        Schema::dropIfExists('organization_memberships');
        Schema::dropIfExists('organizations');
    }
};
