<?php

namespace App\Modules\Core\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Migration qui exécute un fichier du MPD (database/schema/*.sql) tel quel.
 *
 * Les fichiers SQL restent la source de vérité de la conception (décision D-TECH-4) :
 * contraintes composites, exclusions, déclencheurs et RLS ne sont pas réécrits avec le
 * Schema Builder. Une migration par fichier, dans l'ordre des préfixes.
 *
 * Retour arrière : non pris en charge fichier par fichier. Repartir d'une base vide avec
 * `php artisan migrate:fresh --database=pgsql_owner --drop-views --drop-types`.
 */
abstract class SqlFileMigration extends Migration
{
    /** Nom du fichier dans database/schema, ex. 00_fondations.sql */
    abstract protected function file(): string;

    public function up(): void
    {
        $path = rtrim(config('sigrh.schema_path'), '/').'/'.$this->file();
        if (! is_file($path)) {
            throw new RuntimeException("Fichier de schéma introuvable : {$path}");
        }
        DB::unprepared(file_get_contents($path));
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration de schéma irréversible ('.$this->file().'). '.
            'Utilisez migrate:fresh --drop-views --drop-types sur une base de développement.'
        );
    }
}
