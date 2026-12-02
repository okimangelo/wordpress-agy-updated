<?php

declare(strict_types=1);

namespace WordPress\Agy\Updates;

use InvalidArgumentException;

/**
 * SemVer Constraint Evaluator & Shared Vendor Dependency Resolver (Upgrade 4).
 */
final class DependencyResolver
{
    /**
     * Check if a concrete SemVer version satisfies a constraint (^, ~, >=, <=, >, <, or exact).
     */
    public function satisfies(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);
        $version    = ltrim(trim($version), 'v');

        if (str_starts_with($constraint, '^')) {
            $base = ltrim(substr($constraint, 1), 'v');
            [$major] = $this->parseSemVer($base);
            $upper   = ($major + 1) . '.0.0';
            return version_compare($version, $base, '>=') && version_compare($version, $upper, '<');
        }

        if (str_starts_with($constraint, '~')) {
            $base = ltrim(substr($constraint, 1), 'v');
            [$major, $minor] = $this->parseSemVer($base);
            $upper           = $major . '.' . ($minor + 1) . '.0';
            return version_compare($version, $base, '>=') && version_compare($version, $upper, '<');
        }

        foreach (['>=', '<=', '>', '<', '='] as $op) {
            if (str_starts_with($constraint, $op)) {
                $target = ltrim(substr($constraint, strlen($op)), 'v');
                $cmpOp  = $op === '=' ? '==' : $op;
                return version_compare($version, $target, $cmpOp);
            }
        }

        return version_compare($version, ltrim($constraint, 'v'), '==');
    }

    /**
     * Resolve shared library versions across multiple plugins against an available registry.
     *
     * @param array<string, array<string, string>> $pluginRequirements pluginSlug => [package => constraint]
     * @param array<string, list<string>>          $availableVersions  package => [versions...]
     * @return array{resolved: array<string, string>, conflicts: array<string, list<string>>}
     */
    public function resolve(array $pluginRequirements, array $availableVersions): array
    {
        /** @var array<string, list<array{plugin: string, constraint: string}>> $byPackage */
        $byPackage = [];
        foreach ($pluginRequirements as $plugin => $deps) {
            foreach ($deps as $package => $constraint) {
                $byPackage[$package][] = ['plugin' => $plugin, 'constraint' => $constraint];
            }
        }

        $resolved  = [];
        $conflicts = [];

        foreach ($byPackage as $package => $reqs) {
            $candidates = $availableVersions[$package] ?? [];
            usort($candidates, static fn (string $a, string $b): int => version_compare($b, $a));

            $matched = null;
            foreach ($candidates as $candidate) {
                $allSatisfied = true;
                foreach ($reqs as $req) {
                    if (!$this->satisfies($candidate, $req['constraint'])) {
                        $allSatisfied = false;
                        break;
                    }
                }
                if ($allSatisfied) {
                    $matched = $candidate;
                    break;
                }
            }

            if ($matched !== null) {
                $resolved[$package] = $matched;
            } else {
                $conflicts[$package] = array_map(
                    static fn (array $r): string => sprintf('%s requires %s', $r['plugin'], $r['constraint']),
                    $reqs
                );
            }
        }

        return [
            'resolved'  => $resolved,
            'conflicts' => $conflicts,
        ];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function parseSemVer(string $version): array
    {
        $parts = explode('.', $version);
        if (count($parts) < 2) {
            throw new InvalidArgumentException(sprintf('Invalid SemVer string: "%s".', $version));
        }
        return [(int) $parts[0], (int) $parts[1], (int) ($parts[2] ?? 0)];
    }
}
