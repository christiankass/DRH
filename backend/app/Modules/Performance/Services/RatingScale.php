<?php

namespace App\Modules\Performance\Services;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Organization\Services\Settings;
use App\Modules\Performance\Models\PerformanceCycle;

/**
 * Échelle de notation d'une campagne, entièrement paramétrée par l'institution : note maximale
 * (sur la campagne ou, à défaut, paramètre performance.rating_scale_max) et appréciations par
 * seuil (ex. « TB » à partir de 16). Aucune échelle officielle n'est supposée.
 */
class RatingScale
{
    public function __construct(private readonly Settings $settings) {}

    public function max(PerformanceCycle $cycle): float
    {
        $max = $cycle->rating_scale['max'] ?? $this->settings->get('performance.rating_scale_max');
        if (! $max || (float) $max <= 0) {
            throw ApiException::make('rating_scale_missing', 409);
        }

        return (float) $max;
    }

    /** Appréciation correspondant à une note (seuil le plus élevé atteint). */
    public function bandFor(PerformanceCycle $cycle, ?float $score): ?string
    {
        if ($score === null) {
            return null;
        }
        $bands = collect($cycle->rating_scale['bands'] ?? [])->sortByDesc('min');

        return $bands->first(fn ($b) => $score >= (float) $b['min'])['code'] ?? null;
    }

    /**
     * « CODE;seuil;libellé français;English label » par ligne. @return list<array{code: string, min: float, label: array}>
     */
    public static function parseBands(string $text): array
    {
        $bands = [];
        foreach (preg_split('/\R/', trim($text)) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode(';', $line));
            if (count($parts) < 3 || ! preg_match('/^[A-Za-z0-9_.\-]{1,30}$/', $parts[0]) || ! is_numeric($parts[1])) {
                throw ApiException::make('invalid_rating_band', 422, ['rating_bands' => [__('api.errors.invalid_rating_band').' ('.($i + 1).')']]);
            }
            $bands[] = ['code' => $parts[0], 'min' => (float) $parts[1], 'label' => array_filter(['fr' => $parts[2], 'en' => $parts[3] ?? null])];
        }

        return $bands;
    }
}
