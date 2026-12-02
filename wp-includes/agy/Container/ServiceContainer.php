<?php

declare(strict_types=1);

namespace WordPress\Agy\Container;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Lightweight PSR-4 Dependency Injection Container for WordPress Core modernization (Upgrade 3).
 */
final class ServiceContainer
{
    /** @var array<string, array{factory: Closure|string, shared: bool}> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, list<string>> */
    private array $tags = [];

    /**
     * Register a transient or singleton binding.
     *
     * @param string         $id
     * @param Closure|string $concrete
     * @param bool           $shared
     */
    public function bind(string $id, Closure|string $concrete, bool $shared = false): void
    {
        $this->bindings[$id] = [
            'factory' => $concrete,
            'shared'  => $shared,
        ];
        unset($this->instances[$id]);
    }

    /**
     * Register a shared singleton service.
     *
     * @param string         $id
     * @param Closure|string $concrete
     */
    public function singleton(string $id, Closure|string $concrete): void
    {
        $this->bind($id, $concrete, true);
    }

    /**
     * Register an already-constructed object instance.
     */
    public function instance(string $id, object $service): void
    {
        $this->instances[$id] = $service;
    }

    /**
     * Tag one or more service IDs for grouped lookup.
     *
     * @param list<string> $serviceIds
     */
    public function tag(string $tag, array $serviceIds): void
    {
        foreach ($serviceIds as $id) {
            $this->tags[$tag][] = $id;
        }
        $this->tags[$tag] = array_values(array_unique($this->tags[$tag] ?? []));
    }

    /**
     * Resolve all services registered under a given tag.
     *
     * @return list<object>
     */
    public function tagged(string $tag): array
    {
        $resolved = [];
        foreach ($this->tags[$tag] ?? [] as $id) {
            $resolved[] = $this->get($id);
        }
        return $resolved;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->bindings[$id]) || class_exists($id);
    }

    /**
     * Resolve a service by ID or class name, auto-wiring constructor dependencies.
     *
     * @template T of object
     * @param class-string<T>|string $id
     * @return object
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (isset($this->bindings[$id])) {
            $entry   = $this->bindings[$id];
            $factory = $entry['factory'];
            $object  = $factory instanceof Closure
                ? $factory($this)
                : $this->autowire($factory);

            if (!is_object($object)) {
                throw new RuntimeException(sprintf('Service factory for "%s" did not return an object.', $id));
            }

            if ($entry['shared']) {
                $this->instances[$id] = $object;
            }

            return $object;
        }

        if (class_exists($id)) {
            return $this->autowire($id);
        }

        throw new RuntimeException(sprintf('Service "%s" is not bound in the container.', $id));
    }

    /**
     * @param class-string $className
     */
    private function autowire(string $className): object
    {
        $reflection = new ReflectionClass($className);
        if (!$reflection->isInstantiable()) {
            throw new RuntimeException(sprintf('Class "%s" is not instantiable.', $className));
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
            return $reflection->newInstance();
        }

        $arguments = [];
        foreach ($constructor->getParameters() as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $depName = $type->getName();
                if ($this->has($depName)) {
                    $arguments[] = $this->get($depName);
                    continue;
                }
            }

            if ($param->isDefaultValueAvailable()) {
                $arguments[] = $param->getDefaultValue();
                continue;
            }

            throw new RuntimeException(
                sprintf('Unable to autowire parameter "$%s" of "%s".', $param->getName(), $className)
            );
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
