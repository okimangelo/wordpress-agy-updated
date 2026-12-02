<?php

declare(strict_types=1);

namespace WordPress\Agy\Multilingual;

use InvalidArgumentException;
use WordPress\Agy\Data\ContentSchema;

/**
 * Native Phase 4 Translation Graph linking canonical content across locales (Upgrade 6).
 */
final class TranslationGraph
{
    /** @var array<string, array<string, array{content_id: int, source_hash: string, updated_at: string, is_canonical: bool}>> */
    private array $groups = [];

    /**
     * Return the canonical SQL ContentSchema for wp_agy_translations.
     */
    public static function tableSchema(string $prefix = 'wp_'): ContentSchema
    {
        return (new ContentSchema('translations', $prefix . 'agy_translations', 1))
            ->field('translation_group', 'string', ['length' => 64, 'index' => true])
            ->field('locale', 'string', ['length' => 16, 'index' => true])
            ->field('content_id', 'foreign_key', ['index' => true])
            ->field('source_hash', 'string', ['length' => 64])
            ->field('is_canonical', 'bool', ['default' => false])
            ->compositeIndex(['translation_group', 'locale']);
    }

    /**
     * Link a content item to a translation group for a given locale.
     */
    public function link(
        string $groupId,
        string $locale,
        int $contentId,
        string $contentBody,
        bool $isCanonical = false,
    ): void {
        $locale = self::normalizeLocale($locale);
        $this->groups[$groupId][$locale] = [
            'content_id'   => $contentId,
            'source_hash'  => hash('sha256', $contentBody),
            'updated_at'   => gmdate('c'),
            'is_canonical' => $isCanonical,
        ];
    }

    /**
     * Mark the canonical source as updated, allowing stale-translation detection.
     */
    public function updateCanonicalContent(string $groupId, string $locale, string $newContentBody): void
    {
        $locale = self::normalizeLocale($locale);
        if (!isset($this->groups[$groupId][$locale])) {
            throw new InvalidArgumentException(sprintf('Locale "%s" not found in group "%s".', $locale, $groupId));
        }

        $this->groups[$groupId][$locale]['source_hash'] = hash('sha256', $newContentBody);
        $this->groups[$groupId][$locale]['updated_at']  = gmdate('c');
    }

    /**
     * Identify locales whose recorded source_hash lags behind the canonical locale's hash.
     *
     * @return list<string>
     */
    public function getStaleLocales(string $groupId): array
    {
        $entries = $this->groups[$groupId] ?? [];
        $canonicalHash = null;

        foreach ($entries as $entry) {
            if ($entry['is_canonical']) {
                $canonicalHash = $entry['source_hash'];
                break;
            }
        }

        if ($canonicalHash === null) {
            return [];
        }

        $stale = [];
        foreach ($entries as $locale => $entry) {
            if (!$entry['is_canonical'] && !hash_equals($canonicalHash, $entry['source_hash'])) {
                $stale[] = $locale;
            }
        }

        return $stale;
    }

    /**
     * @return array<string, array{content_id: int, source_hash: string, updated_at: string, is_canonical: bool}>
     */
    public function getTranslations(string $groupId): array
    {
        return $this->groups[$groupId] ?? [];
    }

    public static function normalizeLocale(string $locale): string
    {
        $normalized = strtolower(str_replace('_', '-', trim($locale)));
        if (!preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/', $normalized)) {
            throw new InvalidArgumentException(sprintf('Invalid BCP-47 locale: "%s".', $locale));
        }
        return $normalized;
    }
}
