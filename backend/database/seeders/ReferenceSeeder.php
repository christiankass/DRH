<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReferenceSeeder extends Seeder
{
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
    }
}
