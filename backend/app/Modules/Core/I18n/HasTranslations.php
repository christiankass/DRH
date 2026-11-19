<?php

namespace App\Modules\Core\I18n;

trait HasTranslations
{
    /** Valeur traduite d'un attribut i18n_text dans la langue courante (avec repli). */
    public function translate(string $attribute, ?string $locale = null): ?string
    {
        return I18nText::resolve($this->getAttribute($attribute), $locale);
    }
}
