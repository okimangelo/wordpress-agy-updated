<?php

declare(strict_types=1);

namespace AgyBuilder;

use AgyBuilder\View\Composers\AppComposer;

/**
 * Roots Sage-inspired Vite asset pipeline + Blade-syntax view compiler for AGY Builder.
 *
 * - Automatically detects Vite HMR (`public/hot`) during `npm run dev`
 * - Enqueues hashed Vite production bundles (`public/build/manifest.json`) after `npm run build`
 * - Falls back cleanly when Vite has not been built (zero broken assets out of the box)
 * - Compiles `resources/views/*.blade.php` templates with AppComposer data binding
 */
final class SageBridge
{
    public const MANIFEST_REL = 'public/build/manifest.json';
    public const HOT_REL      = 'public/hot';

    private string $themeDir;
    private string $themeUri;

    public function __construct(?string $themeDir = null, ?string $themeUri = null)
    {
        $this->themeDir = rtrim($themeDir ?? dirname(__DIR__), '/\\');
        $this->themeUri = rtrim($themeUri ?? (function_exists('get_template_directory_uri') ? (string) \get_template_directory_uri() : ''), '/');
    }

    /**
     * Resolve Vite asset URLs (either from HMR hotfile or compiled manifest.json).
     *
     * @param list<string> $entries Relative entrypoints (e.g. ['resources/js/app.js', 'resources/css/app.css'])
     * @return array{mode: 'hot'|'manifest'|'fallback', scripts: list<string>, styles: list<string>}
     */
    public function resolveAssets(array $entries = ['resources/js/app.js', 'resources/css/app.css']): array
    {
        $hotFile = $this->themeDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::HOT_REL);
        if (is_file($hotFile)) {
            $hotUrl = rtrim(trim((string) file_get_contents($hotFile)), '/');
            if ($hotUrl !== '') {
                $scripts = [$hotUrl . '/@vite/client'];
                $styles  = [];
                foreach ($entries as $entry) {
                    $url = $hotUrl . '/' . ltrim($entry, '/');
                    if (str_ends_with($entry, '.css')) {
                        $styles[] = $url;
                    } else {
                        $scripts[] = $url;
                    }
                }
                return ['mode' => 'hot', 'scripts' => $scripts, 'styles' => $styles];
            }
        }

        $manifestPath = $this->themeDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::MANIFEST_REL);
        if (is_file($manifestPath)) {
            $decoded = json_decode((string) file_get_contents($manifestPath), true);
            if (is_array($decoded)) {
                $scripts = [];
                $styles  = [];
                $baseUri = ($this->themeUri !== '' ? $this->themeUri . '/' : '') . 'public/build/';
                foreach ($entries as $entry) {
                    if (!isset($decoded[$entry]) || !is_array($decoded[$entry])) {
                        continue;
                    }
                    $item = $decoded[$entry];
                    if (!empty($item['file']) && is_string($item['file'])) {
                        $url = $baseUri . ltrim($item['file'], '/');
                        if (str_ends_with($item['file'], '.css')) {
                            $styles[] = $url;
                        } else {
                            $scripts[] = $url;
                        }
                    }
                    foreach ((array) ($item['css'] ?? []) as $cssFile) {
                        if (is_string($cssFile) && $cssFile !== '') {
                            $styles[] = $baseUri . ltrim($cssFile, '/');
                        }
                    }
                }
                if ($scripts !== [] || $styles !== []) {
                    return [
                        'mode'    => 'manifest',
                        'scripts' => array_values(array_unique($scripts)),
                        'styles'  => array_values(array_unique($styles)),
                    ];
                }
            }
        }

        return ['mode' => 'fallback', 'scripts' => [], 'styles' => []];
    }

    /**
     * Enqueue resolved Sage/Vite assets into WordPress when active.
     */
    public function enqueueViteAssets(bool $isEditor = false): void
    {
        if (!function_exists('wp_enqueue_style') || !function_exists('wp_enqueue_script')) {
            return;
        }

        $entries  = $isEditor ? ['resources/css/editor.css'] : ['resources/js/app.js', 'resources/css/app.css'];
        $resolved = $this->resolveAssets($entries);

        if ($resolved['mode'] === 'fallback') {
            return;
        }

        foreach ($resolved['styles'] as $idx => $href) {
            \wp_enqueue_style("agy-sage-style-{$idx}", $href, ['agy-builder-style'], null);
        }

        foreach ($resolved['scripts'] as $idx => $src) {
            $handle = "agy-sage-script-{$idx}";
            \wp_enqueue_script($handle, $src, [], null, true);
            \add_filter(
                'script_loader_tag',
                static function (string $tag, string $h) use ($handle): string {
                    if ($h !== $handle || str_contains($tag, 'type="module"')) {
                        return $tag;
                    }
                    return (string) preg_replace('/^<script\b/', '<script type="module"', $tag, 1);
                },
                10,
                2
            );
        }
    }

    /**
     * Compile a Blade-syntax template string into executable PHP.
     */
    public static function compileBlade(string $source): string
    {
        // Strip Blade comments {{-- ... --}}
        $out = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);

        // Raw echo {!! expr !!}
        $out = (string) preg_replace('/\{!!\s*(.+?)\s*!!\}/s', '<?php echo $1; ?>', $out);

        // Escaped echo {{ expr }}
        $out = (string) preg_replace(
            '/\{\{\s*(.+?)\s*\}\}/s',
            '<?php echo htmlspecialchars((string) ($1), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\'); ?>',
            $out
        );

        // Control directives (line-anchored greedy match supports nested calls like !empty($title))
        $directives = [
            '/^[ \t]*@if\s*\((.+)\)[ \t]*$/m'      => '<?php if ($1): ?>',
            '/^[ \t]*@elseif\s*\((.+)\)[ \t]*$/m'  => '<?php elseif ($1): ?>',
            '/^[ \t]*@else\b[ \t]*$/m'             => '<?php else: ?>',
            '/^[ \t]*@endif\b[ \t]*$/m'            => '<?php endif; ?>',
            '/^[ \t]*@foreach\s*\((.+)\)[ \t]*$/m' => '<?php foreach ($1): ?>',
            '/^[ \t]*@endforeach\b[ \t]*$/m'       => '<?php endforeach; ?>',
            '/@include\s*\(\s*[\'"]([^\'"]+)[\'"]\s*\)/' => '<?php echo $this->renderView(\'$1\', get_defined_vars()); ?>',
        ];

        foreach ($directives as $pattern => $replacement) {
            $out = (string) preg_replace($pattern, $replacement, $out);
        }

        return $out;
    }

    /**
     * Render a view from resources/views/<dot.name>.blade.php with AppComposer data.
     *
     * @param array<string, mixed> $data
     */
    public function renderView(string $viewName, array $data = []): string
    {
        $relPath  = str_replace('.', DIRECTORY_SEPARATOR, trim($viewName, '.')) . '.blade.php';
        $fullPath = $this->themeDir . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . $relPath;

        if (!is_file($fullPath)) {
            throw new \RuntimeException("Sage view not found: {$viewName} ({$fullPath})");
        }

        $compiled  = self::compileBlade((string) file_get_contents($fullPath));
        $cacheDir  = (defined('WP_CONTENT_DIR') ? constant('WP_CONTENT_DIR') . '/cache/agy-views' : sys_get_temp_dir() . '/agy-views');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . md5($fullPath . '|' . $compiled) . '.php';
        if (!is_file($cacheFile)) {
            file_put_contents($cacheFile, $compiled);
        }

        $merged = array_merge(AppComposer::with(), $data);
        unset($merged['this']);

        ob_start();
        (function (string $__cacheFile, array $__vars): void {
            extract($__vars, EXTR_SKIP);
            include $__cacheFile;
        })->call($this, $cacheFile, $merged);

        return (string) ob_get_clean();
    }
}
