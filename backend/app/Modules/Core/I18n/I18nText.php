<?php

namespace App\Modules\Core\I18n;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Cast des colonnes i18n_text (jsonb {"fr": "...", "en": "..."}).
 * Lecture : tableau ['fr' => ?, 'en' => ?]. Écriture : tableau limité aux langues supportées,
 * au moins une valeur non vide (même règle que le domaine SQL i18n_text).
 */
class I18nText implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }

        return is_array($value) ? $value : json_decode($value, true);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $value = [config('sigrh.default_locale') => $value];
        }
        $value = array_filter(
            array_intersect_key($value, array_flip(config('sigrh.locales'))),
            fn ($v) => is_string($v) && $v !== ''
        );
        if ($value === []) {
            throw new InvalidArgumentException("Le libellé {$key} doit avoir au moins une langue renseignée.");
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    /** Résout un libellé : langue demandée, puis français, puis anglais (comme la fonction SQL i18n()). */
    public static function resolve(?array $text, ?string $locale = null): ?string
    {
        if ($text === null) {
            return null;
        }
        foreach (array_unique([$locale ?? app()->getLocale(), ...config('sigrh.locales')]) as $lang) {
            if (! empty($text[$lang])) {
                return $text[$lang];
            }
        }

        return null;
    }
}
