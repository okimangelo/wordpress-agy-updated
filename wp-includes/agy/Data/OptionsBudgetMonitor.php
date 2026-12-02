<?php

declare(strict_types=1);

namespace WordPress\Agy\Data;

/**
 * Audits wp_options autoload byte budgets and identifies bloated keys (Upgrade 2).
 */
final class OptionsBudgetMonitor
{
    public const DEFAULT_MAX_AUTOLOAD_BYTES = 800_000; // ~800 KB budget
    public const DEFAULT_KEY_WARN_BYTES     = 25_000;  // 25 KB per individual key

    public function __construct(
        private readonly int $maxAutoloadBytes = self::DEFAULT_MAX_AUTOLOAD_BYTES,
        private readonly int $keyWarnBytes = self::DEFAULT_KEY_WARN_BYTES,
    ) {
    }

    /**
     * Audit an associative map of autoloaded options (option_name => serialized/raw value).
     *
     * @param array<string, string> $autoloadedOptions
     * @return array{
     *     total_bytes: int,
     *     budget_bytes: int,
     *     within_budget: bool,
     *     utilization_pct: float,
     *     oversized_keys: list<array{name: string, bytes: int}>
     * }
     */
    public function audit(array $autoloadedOptions): array
    {
        $total     = 0;
        $oversized = [];

        foreach ($autoloadedOptions as $name => $value) {
            $bytes = strlen($value);
            $total += $bytes;

            if ($bytes >= $this->keyWarnBytes) {
                $oversized[] = [
                    'name'  => $name,
                    'bytes' => $bytes,
                ];
            }
        }

        usort($oversized, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);

        return [
            'total_bytes'     => $total,
            'budget_bytes'    => $this->maxAutoloadBytes,
            'within_budget'   => $total <= $this->maxAutoloadBytes,
            'utilization_pct' => $this->maxAutoloadBytes > 0
                ? round(($total / $this->maxAutoloadBytes) * 100, 2)
                : 0.0,
            'oversized_keys'  => $oversized,
        ];
    }
}
