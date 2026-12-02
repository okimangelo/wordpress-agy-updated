<?php

declare(strict_types=1);

namespace WordPress\Agy\AgentWeb;

/**
 * Generative Engine Optimization (GEO) Content Negotiator:
 * Serves clean Markdown, JSON-LD @graph, and /llms.txt for AI crawlers and agents (Upgrade 8).
 */
final class GeoContentNegotiator
{
    /**
     * Check whether an HTTP Accept header prefers Markdown output.
     */
    public function wantsMarkdown(string $acceptHeader): bool
    {
        return stripos($acceptHeader, 'text/markdown') !== false;
    }

    /**
     * Convert a WordPress HTML/block post into clean, frontmatter-annotated Markdown.
     *
     * @param array{title: string, url: string, published_at: string, author?: string, excerpt?: string, html: string} $post
     */
    public function renderPostAsMarkdown(array $post): string
    {
        $frontmatter = [
            '---',
            'title: "' . str_replace('"', '\"', $post['title']) . '"',
            'url: ' . $post['url'],
            'published_at: ' . $post['published_at'],
        ];
        if (!empty($post['author'])) {
            $frontmatter[] = 'author: "' . str_replace('"', '\"', $post['author']) . '"';
        }
        $frontmatter[] = '---';

        $body = $this->htmlToMarkdown($post['html']);
        return implode("\n", $frontmatter) . "\n\n# {$post['title']}\n\n{$body}\n";
    }

    /**
     * Generate a clean /llms.txt index following the llms.txt specification.
     *
     * @param list<array{title: string, url: string, summary: string}> $entries
     */
    public function renderLlmsTxt(string $siteName, string $siteSummary, array $entries): string
    {
        $lines = [
            "# {$siteName}",
            '',
            "> {$siteSummary}",
            '',
            '## Primary Content',
            '',
        ];

        foreach ($entries as $entry) {
            $lines[] = sprintf('- [%s](%s): %s', $entry['title'], $entry['url'], $entry['summary']);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Build a structured JSON-LD @graph document for a site article.
     *
     * @param array{title: string, url: string, published_at: string, author: string, site_name: string, site_url: string} $meta
     * @return array<string, mixed>
     */
    public function buildJsonLdGraph(array $meta): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type' => 'WebSite',
                    '@id'   => rtrim($meta['site_url'], '/') . '/#website',
                    'name'  => $meta['site_name'],
                    'url'   => $meta['site_url'],
                ],
                [
                    '@type'         => 'Article',
                    'headline'      => $meta['title'],
                    'url'           => $meta['url'],
                    'datePublished' => $meta['published_at'],
                    'author'        => [
                        '@type' => 'Person',
                        'name'  => $meta['author'],
                    ],
                ],
            ],
        ];
    }

    private function htmlToMarkdown(string $html): string
    {
        // Strip Gutenberg block comment delimiters first.
        $text = preg_replace('/<!--\s*\/?wp:[^>]*-->/', '', $html) ?? $html;
        $text = preg_replace('/<h1[^>]*>(.*?)<\/h1>/is', "# $1\n\n", $text) ?? $text;
        $text = preg_replace('/<h2[^>]*>(.*?)<\/h2>/is', "## $1\n\n", $text) ?? $text;
        $text = preg_replace('/<h3[^>]*>(.*?)<\/h3>/is', "### $1\n\n", $text) ?? $text;
        $text = preg_replace('/<strong[^>]*>(.*?)<\/strong>/is', '**$1**', $text) ?? $text;
        $text = preg_replace('/<em[^>]*>(.*?)<\/em>/is', '*$1*', $text) ?? $text;
        $text = preg_replace('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', '[$2]($1)', $text) ?? $text;
        $text = preg_replace('/<li[^>]*>(.*?)<\/li>/is', "- $1\n", $text) ?? $text;
        $text = preg_replace('/<p[^>]*>(.*?)<\/p>/is', "$1\n\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
