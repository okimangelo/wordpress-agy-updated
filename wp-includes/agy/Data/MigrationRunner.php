<?php

declare(strict_types=1);

namespace WordPress\Agy\Data;

use Closure;
use RuntimeException;

/**
 * Versioned, checksummed SQL migration runner replacing fragile dbDelta() calls (Upgrade 2).
 */
final class MigrationRunner
{
    /** @var array<string, array{id: string, up: Closure, down: Closure, checksum: string}> */
    private array $migrations = [];

    /** @var array<string, array{id: string, checksum: string, applied_at: string}> */
    private array $applied = [];

    public function register(string $id, Closure $up, Closure $down, string $checksumSeed = ''): void
    {
        $this->migrations[$id] = [
            'id'       => $id,
            'up'       => $up,
            'down'     => $down,
            'checksum' => hash('sha256', $id . ':' . $checksumSeed),
        ];
        ksort($this->migrations);
    }

    /**
     * Execute all pending migrations in lexicographical order.
     *
     * @return list<string> Applied migration IDs.
     */
    public function migrate(): array
    {
        $executed = [];
        foreach ($this->migrations as $id => $migration) {
            if (isset($this->applied[$id])) {
                if ($this->applied[$id]['checksum'] !== $migration['checksum']) {
                    throw new RuntimeException(sprintf('Migration "%s" checksum mismatch — never edit an applied migration.', $id));
                }
                continue;
            }

            ($migration['up'])();
            $this->applied[$id] = [
                'id'         => $id,
                'checksum'   => $migration['checksum'],
                'applied_at' => gmdate('c'),
            ];
            $executed[] = $id;
        }

        return $executed;
    }

    /**
     * Roll back the last N applied migrations.
     *
     * @return list<string> Rolled-back migration IDs.
     */
    public function rollback(int $steps = 1): array
    {
        $ids        = array_reverse(array_keys($this->applied));
        $rolledBack = [];

        foreach (array_slice($ids, 0, max(0, $steps)) as $id) {
            if (!isset($this->migrations[$id])) {
                throw new RuntimeException(sprintf('Cannot rollback unregistered migration "%s".', $id));
            }
            ($this->migrations[$id]['down'])();
            unset($this->applied[$id]);
            $rolledBack[] = $id;
        }

        return $rolledBack;
    }

    /**
     * @return list<string>
     */
    public function getAppliedIds(): array
    {
        return array_keys($this->applied);
    }
}
