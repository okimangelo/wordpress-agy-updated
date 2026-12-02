<?php

declare(strict_types=1);

namespace WordPress\Agy\Cache;

/**
 * Native Critical CSS & ES Module Asset Orchestrator (Upgrade 5).
 */
final class AssetOrchestrator
{
    public const MAX_CRITICAL_CSS_BYTES = 14_336; // 14 KB first TCP congestion window target

    /** @var array<string, string> specifier => URL */
    private array $importMap = [];

    /** @var list<array{handle: string, src: string, blocking: bool, bytes: int}> */
    private array $enqueuedAssets = [];

    public function registerModule(string $specifier, string $url): void
    {
        $this->importMap[$specifier] = $url;
    }

    public function trackAsset(string $handle, string $src, bool $blocking, int $bytes = 0): void
    {
        $this->enqueuedAssets[] = [
            'handle'   => $handle,
            'src'      => $src,
            'blocking' => $blocking,
            'bytes'    => $bytes,
        ];
    }

    /**
     * Render a valid HTML <script type="importmap"> tag.
     */
    public function renderImportMapTag(): string
    {
        if ($this->importMap === []) {
            return '';
        }

        $payload = json_encode(['imports' => $this->importMap], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return sprintf('<script type="importmap">%s</script>', $payload);
    }

    /**
     * Minify and wrap Critical CSS if it fits within the 14 KB budget.
     *
     * @return array{html: string, bytes: int, within_budget: bool}
     */
    public function inlineCriticalCss(string $rawCss): array
    {
        $minified = preg_replace('/\/\*.*?\*\//s', '', $rawCss) ?? $rawCss;
        $minified = preg_replace('/\s+/', ' ', $minified) ?? $minified;
        $minified = trim(str_replace([' { ', ' } ', ': ', '; ', ', '], ['{', '}', ':', ';', ','], $minified));
        $bytes    = strlen($minified);

        return [
            'html'          => sprintf('<style id="agy-critical-css">%s</style>', $minified),
            'bytes'         => $bytes,
            'within_budget' => $bytes <= self::MAX_CRITICAL_CSS_BYTES,
        ];
    }

    /**
     * Audit tracked assets and report render-blocking offenders.
     *
     * @return list<array{handle: string, src: string, blocking: bool, bytes: int}>
     */
    public function getRenderBlockingAssets(): array
    {
        return array_values(array_filter(
            $this->enqueuedAssets,
            static fn (array $a): bool => $a['blocking']
        ));
    }
}
