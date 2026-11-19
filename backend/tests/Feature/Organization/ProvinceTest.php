<?php

namespace Tests\Feature\Organization;

use Database\Seeders\ReferenceSeeder;
use Tests\TestCase;

class ProvinceTest extends TestCase
{
    public function test_the_26_provinces_are_listed_in_the_request_language(): void
    {
        $this->artisan('db:seed', ['--class' => ReferenceSeeder::class, '--database' => 'pgsql_owner', '--force' => true]);
        $this->artisan('db:seed', ['--class' => ReferenceSeeder::class, '--database' => 'pgsql_owner', '--force' => true]); // idempotent
        $this->createUser('agent@insp.test');
        $token = $this->login('agent@insp.test');

        $fr = $this->withToken($token)->withHeader('Accept-Language', 'fr')->getJson('/api/v1/provinces')->assertOk();
        $fr->assertJsonCount(26, 'data');
        $names = array_column($fr->json('data'), 'name_display');
        $this->assertContains('Kinshasa', $names);
        $this->assertContains('Nord-Kivu', $names);
        // Tri alphabétique tenant compte des accents : « Équateur » vient après « Bas-Uélé ».
        $this->assertSame('Bas-Uélé', $names[0]);
        $this->assertSame('Équateur', $names[1]);

        $en = $this->withToken($token)->withHeader('Accept-Language', 'en')->getJson('/api/v1/provinces')->assertOk();
        $this->assertContains('North Kivu', array_column($en->json('data'), 'name_display'));
        $this->assertCount(26, array_unique(array_column($en->json('data'), 'code')));
    }
}
