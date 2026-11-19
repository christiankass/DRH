<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Tests\TestCase;

/** Bilinguisme : toutes les réponses et tous les messages existent en français et en anglais. */
class LocaleTest extends TestCase
{
    public function test_accept_language_selects_the_language(): void
    {
        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'en-GB,en;q=0.9'])
            ->assertHeader('Content-Language', 'en')
            ->assertJsonPath('error.message', 'You must be signed in to access this resource.');

        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'fr-CD'])
            ->assertHeader('Content-Language', 'fr')
            ->assertJsonPath('error.message', 'Vous devez être connecté pour accéder à cette ressource.');
    }

    public function test_french_is_the_default(): void
    {
        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'de'])->assertHeader('Content-Language', 'fr');
        // Le client de test envoie « en-us » par défaut : on le vide pour simuler l'absence d'en-tête.
        $this->getJson('/api/v1/auth/me', ['Accept-Language' => ''])->assertHeader('Content-Language', 'fr');
    }

    public function test_user_preference_applies_without_header_and_can_be_changed(): void
    {
        $insp = $this->createOrganization('INSP', ['fr' => 'Institut National de Santé Publique', 'en' => 'National Institute of Public Health']);
        $this->createUser('rh@insp.test', [$insp]);
        $token = $this->login('rh@insp.test');

        $this->asToken($token)->putJson('/api/v1/me/locale', ['locale' => 'en'])
            ->assertOk()->assertJsonPath('data.locale', 'en');

        // Sans Accept-Language : la langue du compte s'applique.
        $this->app->forgetScopedInstances();
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept-Language' => ''])
            ->getJson('/api/v1/auth/me')
            ->assertHeader('Content-Language', 'en')
            ->assertJsonPath('data.organization.name_display', 'National Institute of Public Health');

        $this->asToken($token)->putJson('/api/v1/me/locale', ['locale' => 'de'])
            ->assertStatus(422)->assertJsonPath('error.errors.locale.0', 'La valeur sélectionnée pour langue est invalide.');
    }

    public function test_translation_files_have_the_same_keys_in_both_languages(): void
    {
        foreach (glob(lang_path('fr').'/*.php') as $file) {
            $name = basename($file);
            $fr = array_keys(Arr::dot(require $file));
            $en = array_keys(Arr::dot(require lang_path("en/{$name}")));
            sort($fr);
            sort($en);
            $this->assertSame($en, $fr, "Clés différentes entre fr/{$name} et en/{$name}");
        }
        $this->assertEqualsCanonicalizing(
            array_map('basename', glob(lang_path('fr').'/*.php')),
            array_map('basename', glob(lang_path('en').'/*.php')),
        );
    }
}
