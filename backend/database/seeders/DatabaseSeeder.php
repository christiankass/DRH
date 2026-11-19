<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Référentiels techniques uniquement : langues, devises, catalogue de permissions, rôles
 * modèles. Aucune donnée métier officielle (grilles, taux, congés) n'est pré-remplie.
 * À exécuter avec la connexion propriétaire :
 *   php artisan db:seed --database=pgsql_owner
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ReferenceSeeder::class, PermissionSeeder::class]);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
