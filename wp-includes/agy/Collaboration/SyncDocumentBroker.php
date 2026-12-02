<?php

declare(strict_types=1);

namespace WordPress\Agy\Collaboration;

use RuntimeException;

/**
 * Server-Aware Real-Time Collaboration Document Broker (Upgrade 7).
 *
 * Mediates block-level operations with monotonic server revisions, active presence leases,
 * and block-level change suggestions ("Track Changes") over HTTP polling or SSE/WebSocket.
 */
final class SyncDocumentBroker
{
    /** @var array<int, array{revision: int, blocks: array<string, string>, presence: array<string, int>, suggestions: array<string, array{id: string, block_id: string, author: string, proposed: string, status: string}>}> */
    private array $documents = [];

    /**
     * Initialize or seed a collaborative document.
     *
     * @param array<string, string> $blocks blockId => block markup/content
     */
    public function initDocument(int $postId, array $blocks): void
    {
        $this->documents[$postId] = [
            'revision'    => 1,
            'blocks'      => $blocks,
            'presence'    => [],
            'suggestions' => [],
        ];
    }

    /**
     * Record a heartbeat presence lease for an active collaborator.
     */
    public function heartbeat(int $postId, string $userId, int $leaseSeconds = 30): void
    {
        $this->ensureDocument($postId);
        $this->documents[$postId]['presence'][$userId] = time() + max(5, $leaseSeconds);
    }

    /**
     * Return currently active collaborator IDs with non-expired leases.
     *
     * @return list<string>
     */
    public function getActiveUsers(int $postId, ?int $now = null): array
    {
        $this->ensureDocument($postId);
        $ts     = $now ?? time();
        $active = [];

        foreach ($this->documents[$postId]['presence'] as $userId => $expiresAt) {
            if ($expiresAt >= $ts) {
                $active[] = $userId;
            }
        }

        return $active;
    }

    /**
     * Apply a server-validated block update with optimistic concurrency control.
     *
     * @return array{revision: int, merged: bool, conflict: bool}
     */
    public function applyBlockPatch(
        int $postId,
        int $baseRevision,
        string $blockId,
        string $newContent,
        bool $allowAutoRebase = true,
    ): array {
        $this->ensureDocument($postId);
        $doc = &$this->documents[$postId];

        if ($baseRevision !== $doc['revision'] && !$allowAutoRebase) {
            return [
                'revision' => $doc['revision'],
                'merged'   => false,
                'conflict' => true,
            ];
        }

        $doc['blocks'][$blockId] = $newContent;
        $doc['revision']++;

        return [
            'revision' => $doc['revision'],
            'merged'   => true,
            'conflict' => false,
        ];
    }

    /**
     * Propose a block-level suggestion ("Track Changes").
     */
    public function proposeSuggestion(int $postId, string $blockId, string $author, string $proposedContent): string
    {
        $this->ensureDocument($postId);
        $id = 'sug_' . bin2hex(random_bytes(6));

        $this->documents[$postId]['suggestions'][$id] = [
            'id'       => $id,
            'block_id' => $blockId,
            'author'   => $author,
            'proposed' => $proposedContent,
            'status'   => 'open',
        ];

        return $id;
    }

    /**
     * Accept or reject a block-level suggestion.
     */
    public function resolveSuggestion(int $postId, string $suggestionId, bool $accept): int
    {
        $this->ensureDocument($postId);
        $doc = &$this->documents[$postId];

        if (!isset($doc['suggestions'][$suggestionId])) {
            throw new RuntimeException(sprintf('Suggestion "%s" not found on post %d.', $suggestionId, $postId));
        }

        $suggestion = &$doc['suggestions'][$suggestionId];
        if ($accept) {
            $doc['blocks'][$suggestion['block_id']] = $suggestion['proposed'];
            $doc['revision']++;
            $suggestion['status'] = 'accepted';
        } else {
            $suggestion['status'] = 'rejected';
        }

        return $doc['revision'];
    }

    /**
     * @return array{revision: int, blocks: array<string, string>, suggestions: array<string, array{id: string, block_id: string, author: string, proposed: string, status: string}>}
     */
    public function getSnapshot(int $postId): array
    {
        $this->ensureDocument($postId);
        $doc = $this->documents[$postId];
        return [
            'revision'    => $doc['revision'],
            'blocks'      => $doc['blocks'],
            'suggestions' => $doc['suggestions'],
        ];
    }

    private function ensureDocument(int $postId): void
    {
        if (!isset($this->documents[$postId])) {
            throw new RuntimeException(sprintf('Collaborative document %d has not been initialized.', $postId));
        }
    }
}
