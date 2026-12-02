<?php

declare(strict_types=1);

namespace WordPress\Agy\Hooks;

use InvalidArgumentException;

/**
 * Strongly-typed Hook Registry bridging static analysis & WordPress actions/filters (Upgrade 3).
 */
final class TypedHookRegistry
{
    /** @var array<string, string> hookName => expected PHP type or class-string */
    private array $contracts = [];

    /** @var array<string, array<int, list<callable>>> */
    private array $listeners = [];

    /**
     * Register a hook contract defining the required payload type.
     *
     * @param string $hookName
     * @param string $expectedType Built-in type (string, int, float, bool, array) or class/interface name.
     */
    public function defineContract(string $hookName, string $expectedType): void
    {
        $this->contracts[$hookName] = $expectedType;
    }

    public function hasContract(string $hookName): bool
    {
        return isset($this->contracts[$hookName]);
    }

    /**
     * Subscribe to a typed hook.
     */
    public function listen(string $hookName, callable $callback, int $priority = 10): void
    {
        $this->listeners[$hookName][$priority][] = $callback;
        ksort($this->listeners[$hookName]);

        if (function_exists('add_filter')) {
            \add_filter($hookName, $callback, $priority, 4);
        }
    }

    /**
     * Dispatch a typed filter, validating both input and final output against the contract.
     */
    public function filter(string $hookName, mixed $value, mixed ...$context): mixed
    {
        $this->assertType($hookName, $value, 'input');

        if (function_exists('apply_filters')) {
            $result = \apply_filters($hookName, $value, ...$context);
        } else {
            $result = $value;
            foreach ($this->listeners[$hookName] ?? [] as $callbacks) {
                foreach ($callbacks as $callback) {
                    $result = $callback($result, ...$context);
                }
            }
        }

        $this->assertType($hookName, $result, 'output');
        return $result;
    }

    /**
     * Dispatch a typed action, validating the primary event payload against the contract.
     */
    public function dispatch(string $hookName, mixed $payload, mixed ...$context): void
    {
        $this->assertType($hookName, $payload, 'payload');

        if (function_exists('do_action')) {
            \do_action($hookName, $payload, ...$context);
            return;
        }

        foreach ($this->listeners[$hookName] ?? [] as $callbacks) {
            foreach ($callbacks as $callback) {
                $callback($payload, ...$context);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function getContracts(): array
    {
        return $this->contracts;
    }

    private function assertType(string $hookName, mixed $value, string $direction): void
    {
        if (!isset($this->contracts[$hookName])) {
            return;
        }

        $expected = $this->contracts[$hookName];
        $valid    = match ($expected) {
            'string' => is_string($value),
            'int'    => is_int($value),
            'float'  => is_float($value) || is_int($value),
            'bool'   => is_bool($value),
            'array'  => is_array($value),
            'object' => is_object($value),
            default  => is_object($value) && ($value instanceof $expected),
        };

        if (!$valid) {
            throw new InvalidArgumentException(
                sprintf(
                    'Typed hook "%s" %s expects %s, got %s.',
                    $hookName,
                    $direction,
                    $expected,
                    get_debug_type($value)
                )
            );
        }
    }
}
