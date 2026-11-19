<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jetons d'accès Sanctum. Identifiants des comptes en UUID (uuidMorphs).
 * Table technique sans organization_id : pas de RLS ; le jeton est haché (SHA-256).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('expires_at')->nullable()->index();
            $table->timestampsTz();
        });

        DB::statement("COMMENT ON TABLE personal_access_tokens IS 'Jetons d''accès API (Laravel Sanctum), hachés. Révoqués à la déconnexion.'");
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON personal_access_tokens TO sigrh_app');
        DB::statement('GRANT USAGE, SELECT ON SEQUENCE personal_access_tokens_id_seq TO sigrh_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
