<?php

namespace Database\Seeders;

use App\Modules\Organization\Reference\RdcOfficialRules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReferenceSeeder extends Seeder
{
    /** @var list<array{string, string, string}> code ISO 3166-2:CD, nom français, nom anglais */
    public const PROVINCES = [
        ['CD-BC', 'Kongo-Central', 'Kongo Central'],
        ['CD-BU', 'Bas-Uélé', 'Bas-Uele'],
        ['CD-EQ', 'Équateur', 'Equateur'],
        ['CD-HK', 'Haut-Katanga', 'Haut-Katanga'],
        ['CD-HL', 'Haut-Lomami', 'Haut-Lomami'],
        ['CD-HU', 'Haut-Uélé', 'Haut-Uele'],
        ['CD-IT', 'Ituri', 'Ituri'],
        ['CD-KC', 'Kasaï-Central', 'Kasai-Central'],
        ['CD-KE', 'Kasaï-Oriental', 'Kasai-Oriental'],
        ['CD-KG', 'Kwango', 'Kwango'],
        ['CD-KL', 'Kwilu', 'Kwilu'],
        ['CD-KN', 'Kinshasa', 'Kinshasa'],
        ['CD-KS', 'Kasaï', 'Kasai'],
        ['CD-LO', 'Lomami', 'Lomami'],
        ['CD-LU', 'Lualaba', 'Lualaba'],
        ['CD-MA', 'Maniema', 'Maniema'],
        ['CD-MN', 'Mai-Ndombe', 'Mai-Ndombe'],
        ['CD-MO', 'Mongala', 'Mongala'],
        ['CD-NK', 'Nord-Kivu', 'North Kivu'],
        ['CD-NU', 'Nord-Ubangi', 'North Ubangi'],
        ['CD-SA', 'Sankuru', 'Sankuru'],
        ['CD-SK', 'Sud-Kivu', 'South Kivu'],
        ['CD-SU', 'Sud-Ubangi', 'South Ubangi'],
        ['CD-TA', 'Tanganyika', 'Tanganyika'],
        ['CD-TO', 'Tshopo', 'Tshopo'],
        ['CD-TU', 'Tshuapa', 'Tshuapa'],
    ];

    public function run(): void
    {
        $db = DB::connection($this->command?->option('database') ?? null);

        foreach ([
            ['code' => 'fr', 'name' => ['fr' => 'Français', 'en' => 'French'], 'is_default' => true],
            ['code' => 'en', 'name' => ['fr' => 'Anglais', 'en' => 'English'], 'is_default' => false],
        ] as $language) {
            $db->table('languages')->upsert(
                [['code' => $language['code'], 'name' => json_encode($language['name'], JSON_UNESCAPED_UNICODE), 'is_active' => true, 'is_default' => $language['is_default']]],
                ['code'], ['name']
            );
        }

        foreach ([
            ['code' => 'CDF', 'name' => ['fr' => 'Franc congolais', 'en' => 'Congolese franc'], 'symbol' => 'FC'],
            ['code' => 'USD', 'name' => ['fr' => 'Dollar américain', 'en' => 'US dollar'], 'symbol' => '$'],
        ] as $currency) {
            $db->table('currencies')->upsert(
                [['code' => $currency['code'], 'name' => json_encode($currency['name'], JSON_UNESCAPED_UNICODE), 'symbol' => $currency['symbol']]],
                ['code'], ['name', 'symbol']
            );
        }

        // Les 26 provinces de la RDC (Constitution de 2006, art. 2 ; découpage effectif depuis 2015).
        // Codes ISO 3166-2:CD.
        foreach (self::PROVINCES as [$code, $fr, $en]) {
            $db->table('provinces')->upsert(
                [['code' => $code, 'name' => json_encode(['fr' => $fr, 'en' => $en], JSON_UNESCAPED_UNICODE), 'is_active' => true]],
                ['code'], ['name']
            );
        }

        // Jours fériés légaux nationaux (ordonnance n° 23/042 du 30 mars 2023), organization_id NULL.
        // Les dates déjà saisies ne sont pas modifiées. Règle de report d'un jour férié tombant un
        // dimanche : à confirmer avant de l'appliquer (voir docs/reglementation).
        foreach (RdcOfficialRules::HOLIDAY_YEARS as $year) {
            foreach (RdcOfficialRules::PUBLIC_HOLIDAYS as [$day, $fr, $en]) {
                $date = "{$year}-{$day}";
                $exists = $db->table('public_holidays')->whereNull('organization_id')->whereNull('province_id')
                    ->where('holiday_date', $date)->exists();
                if (! $exists) {
                    $db->table('public_holidays')->insert([
                        'holiday_date' => $date, 'name' => json_encode(['fr' => $fr, 'en' => $en], JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        }
    }
}
