<?php

namespace App\Modules\Core\Http;

/**
 * Règles de validation d'un libellé bilingue {"fr": "...", "en": "..."} : au moins une langue
 * renseignée (même règle que le domaine SQL i18n_text), chaque valeur limitée en longueur.
 */
final class I18nRules
{
    /** @return array<string, list<string>> */
    public static function for(string $field, bool $required = true, int $max = 255, bool $sometimes = false): array
    {
        // Modification partielle : le libellé absent de la requête n'est pas validé.
        if ($sometimes && ! request()->has($field)) {
            return [$field => ['sometimes']];
        }
        $presence = $sometimes ? ['sometimes'] : [];
        if (! $required) {
            return [
                $field => [...$presence, 'nullable', 'array:fr,en'],
                "{$field}.fr" => ['nullable', 'string', "max:{$max}"],
                "{$field}.en" => ['nullable', 'string', "max:{$max}"],
            ];
        }

        return [
            $field => [...$presence, 'required', 'array:fr,en'],
            "{$field}.fr" => ["required_without:{$field}.en", 'nullable', 'string', "max:{$max}"],
            "{$field}.en" => ["required_without:{$field}.fr", 'nullable', 'string', "max:{$max}"],
        ];
    }

    /** Libellé nettoyé (langues vides retirées) ou null. */
    public static function clean(?array $value): ?array
    {
        if ($value === null) {
            return null;
        }
        $value = array_filter(array_intersect_key($value, array_flip(config('sigrh.locales'))), fn ($v) => is_string($v) && trim($v) !== '');

        return $value === [] ? null : array_map('trim', $value);
    }
}
