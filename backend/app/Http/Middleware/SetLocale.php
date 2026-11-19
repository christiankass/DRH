<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Langue de la réponse : ?lang=, puis Accept-Language. Sans indication explicite, la langue
 * du compte (ou de l'institution) est appliquée plus tard par ResolveOrganization.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('sigrh.locales');
        $locale = null;

        $query = $request->query('lang');
        if (is_string($query) && in_array($query, $supported, true)) {
            $locale = $query;
        } elseif ($request->headers->has('Accept-Language')) {
            $preferred = $request->getPreferredLanguage($supported);
            // getPreferredLanguage renvoie la première langue supportée faute de correspondance.
            $locale = collect($request->getLanguages())
                ->map(fn ($l) => substr(strtolower($l), 0, 2))
                ->contains($preferred) ? $preferred : null;
        }

        $request->attributes->set('locale_explicit', $locale !== null);
        app()->setLocale($locale ?? config('sigrh.default_locale'));

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
