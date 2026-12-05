<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Référentiels : langues, devises, provinces, jours fériés légaux nationaux, catalogue de
 * permissions, rôles modèles. Le paramétrage officiel propre à chaque institution (retraite,
 * congés, cotisations, IPR) se charge avec « php artisan sigrh:rdc-defaults <code> » ou depuis
 * l'écran Paramètres ; les grilles salariales et primes restent à saisir par l'institution.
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
