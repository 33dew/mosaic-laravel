<?php

namespace Mosaic\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $locales */
        $locales = config()->array('mosaic.locales');
        $locale = $locales === [] ? null : $this->preferred($request, $locales);

        if ($locale !== null) {
            app()->setLocale($locale);
        }

        return $next($request);
    }

    /**
     * @param  list<string>  $locales
     */
    private function preferred(Request $request, array $locales): ?string
    {
        $supported = [];

        foreach ($locales as $locale) {
            $supported[strtolower(str_replace('-', '_', $locale))] = $locale;
        }

        foreach ($request->getLanguages() as $language) {
            $language = strtolower($language);
            $primary = explode('_', $language)[0];

            if (isset($supported[$language])) {
                return $supported[$language];
            }

            if (isset($supported[$primary])) {
                return $supported[$primary];
            }
        }

        return null;
    }
}
