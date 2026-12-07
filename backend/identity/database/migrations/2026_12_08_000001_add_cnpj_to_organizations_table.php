<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CNPJ of the organization: required and unique for every new organization
 * (OrganizationRequest). Nullable only for organizations created before this
 * column existed; their owner or an administrator fills it in later.
 * Stored normalized (14 upper-case characters, alphanumeric CNPJ included).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->char('cnpj', 14)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropUnique(['cnpj']);
            $table->dropColumn('cnpj');
        });
    }
};
