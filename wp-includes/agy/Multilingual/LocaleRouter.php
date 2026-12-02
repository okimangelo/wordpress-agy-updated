<?php

declare(strict_types=1);

namespace WordPress\Agy\Multilingual;

/**
 * Locale-Aware URL Router, Fallback Resolver & hreflang Generator (Upgrade 6).
 */
final class LocaleRouter
{
    /** @var list<string> */
    private array $supportedLocales;

    /**
     * @param string       $defaultLocale
     * @param list<string> $supportedLocales
     */
    public function __construct(
        private readonly string $defaultLocale = 'en',
        array $supportedLocales = ['en'],
    ) {
        $normalized = array_map([TranslationGraph::class, 'normalizeLocale'], $supportedLocales);
        $default    = TranslationGraph::normalizeLocale($defaultLocale);
        if (!in_array($default, $normalized, true)) {
            array_unshift($normalized, $default);
        }
        $this->supportedLocales = array_values(array_unique($normalized));
    }

    /**
     * Parse a request path (e.g. "/es/pricing") into locale + canonical path.
     *
     * @return array{locale: string, path: string, prefixed: bool}
     */
    public function parsePath(string $requestPath): array
    {
        $trimmed = '/' . ltrim($requestPath, '/');
        $parts   = explode('/', ltrim($trimmed, '/'), 2);
        $first   = strtolower($parts[0] ?? '');

        if ($first !== '' && in_array($first, $this->supportedLocales, true)) {
            $rest = '/' . ltrim($parts[1] ?? '', '/');
            return [
                'locale'   => $first,
                'path'     => $rest,
                'prefixed' => true,
            ];
        }

        return [
            'locale'   => $this->defaultLocale,
            'path'     => $trimmed,
            'prefixed' => false,
        ];
    }

    /**
     * Resolve best-match locale with graceful fallback chain (e.g. "es-mx" -> "es" -> default).
     */
    public function resolveFallback(string $requestedLocale): string
    {
        $norm = TranslationGraph::normalizeLocale($requestedLocale);
        if (in_array($norm, $this->supportedLocales, true)) {
            return $norm;
        }

        $primary = explode('-', $norm)[0];
        if (in_array($primary, $this->supportedLocales, true)) {
            return $primary;
        }

        return $this->defaultLocale;
    }

    /**
     * Generate RFC-compliant <link rel="alternate" hreflang="..."> tags.
     *
     * @param string                $baseUrl
     * @param array<string, string> $localePaths locale => relative path
     * @return list<string>
     */
    public function buildHreflangTags(string $baseUrl, array $localePaths): array
    {
        $base = rtrim($baseUrl, '/');
        $tags = [];

        foreach ($localePaths as $locale => $path) {
            $norm   = TranslationGraph::normalizeLocale($locale);
            $prefix = $norm === $this->defaultLocale ? '' : '/' . $norm;
            $url    = $base . $prefix . '/' . ltrim($path, '/');
            $tags[] = sprintf('<link rel="alternate" hreflang="%s" href="%s" />', $norm, htmlspecialchars($url, ENT_QUOTES, 'UTF-8'));
        }

        if (isset($localePaths[$this->defaultLocale])) {
            $defaultUrl = $base . '/' . ltrim($localePaths[$this->defaultLocale], '/');
            $tags[]     = sprintf('<link rel="alternate" hreflang="x-default" href="%s" />', htmlspecialchars($defaultUrl, ENT_QUOTES, 'UTF-8'));
        }

        return $tags;
    }
}
