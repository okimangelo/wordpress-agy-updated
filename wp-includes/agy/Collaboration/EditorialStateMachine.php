<?php

declare(strict_types=1);

namespace WordPress\Agy\Collaboration;

use InvalidArgumentException;
use RuntimeException;

/**
 * Configurable Editorial State Machine & Atomic Scheduled Content Bundles (Upgrade 7).
 */
final class EditorialStateMachine
{
    public const DEFAULT_TRANSITIONS = [
        'pitch'        => ['draft' => 'edit_posts'],
        'draft'        => ['in_review' => 'edit_posts', 'scheduled' => 'publish_posts', 'published' => 'publish_posts'],
        'in_review'    => ['draft' => 'edit_others_posts', 'legal_review' => 'edit_others_posts', 'approved' => 'publish_posts'],
        'legal_review' => ['draft' => 'edit_others_posts', 'approved' => 'approve_legal'],
        'approved'     => ['scheduled' => 'publish_posts', 'published' => 'publish_posts', 'draft' => 'edit_others_posts'],
        'scheduled'    => ['published' => 'publish_posts', 'draft' => 'edit_others_posts'],
        'published'    => ['draft' => 'publish_posts'],
    ];

    /** @var array<string, array<string, string>> */
    private array $transitions;

    /** @var array<int, string> contentId => state */
    private array $states = [];

    /** @var list<array{content_id: int, from: string, to: string, actor: string, timestamp: string, note: string}> */
    private array $auditTrail = [];

    /** @var array<string, array{id: string, publish_at: int, items: list<int>, status: string}> */
    private array $bundles = [];

    /**
     * @param array<string, array<string, string>> $transitions
     */
    public function __construct(array $transitions = self::DEFAULT_TRANSITIONS)
    {
        $this->transitions = $transitions;
    }

    public function setInitialState(int $contentId, string $state = 'draft'): void
    {
        if (!isset($this->transitions[$state])) {
            throw new InvalidArgumentException(sprintf('Unknown workflow state: "%s".', $state));
        }
        $this->states[$contentId] = $state;
    }

    public function getState(int $contentId): string
    {
        return $this->states[$contentId] ?? 'draft';
    }

    /**
     * Transition a content item to a new state if allowed and the actor holds the required capability.
     *
     * @param list<string> $actorCapabilities
     */
    public function transition(
        int $contentId,
        string $targetState,
        string $actor,
        array $actorCapabilities,
        string $note = '',
    ): string {
        $current = $this->getState($contentId);
        $allowed = $this->transitions[$current] ?? [];

        if (!isset($allowed[$targetState])) {
            throw new RuntimeException(sprintf('Transition "%s" -> "%s" is not permitted.', $current, $targetState));
        }

        $requiredCap = $allowed[$targetState];
        if (!in_array($requiredCap, $actorCapabilities, true) && !in_array('administrator', $actorCapabilities, true)) {
            throw new RuntimeException(
                sprintf('Actor "%s" lacks required capability "%s" for transition "%s" -> "%s".', $actor, $requiredCap, $current, $targetState)
            );
        }

        $this->states[$contentId] = $targetState;
        $this->auditTrail[]       = [
            'content_id' => $contentId,
            'from'       => $current,
            'to'         => $targetState,
            'actor'      => $actor,
            'timestamp'  => gmdate('c'),
            'note'       => $note,
        ];

        return $targetState;
    }

    /**
     * Create an atomic scheduled release bundle for multiple content IDs.
     *
     * @param list<int> $contentIds
     */
    public function scheduleBundle(string $bundleId, array $contentIds, int $publishTimestamp, string $actor, array $actorCapabilities): void
    {
        foreach ($contentIds as $id) {
            $this->transition($id, 'scheduled', $actor, $actorCapabilities, "Bundle {$bundleId}");
        }

        $this->bundles[$bundleId] = [
            'id'         => $bundleId,
            'publish_at' => $publishTimestamp,
            'items'      => array_values(array_unique($contentIds)),
            'status'     => 'scheduled',
        ];
    }

    /**
     * Atomically publish all scheduled bundles due at or before $nowTimestamp.
     *
     * @return list<string> Published bundle IDs.
     */
    public function publishDueBundles(int $nowTimestamp): array
    {
        $published = [];
        foreach ($this->bundles as $id => &$bundle) {
            if ($bundle['status'] !== 'scheduled' || $bundle['publish_at'] > $nowTimestamp) {
                continue;
            }
            foreach ($bundle['items'] as $contentId) {
                $this->transition($contentId, 'published', 'system:scheduler', ['publish_posts'], "Atomic bundle {$id}");
            }
            $bundle['status'] = 'published';
            $published[]      = $id;
        }
        unset($bundle);

        return $published;
    }

    /**
     * @return list<array{content_id: int, from: string, to: string, actor: string, timestamp: string, note: string}>
     */
    public function getAuditTrail(): array
    {
        return $this->auditTrail;
    }
}
