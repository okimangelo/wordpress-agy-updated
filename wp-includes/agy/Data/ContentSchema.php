<?php

declare(strict_types=1);

namespace WordPress\Agy\Data;

use InvalidArgumentException;

/**
 * Declarative Typed Content Schema replacing untyped wp_postmeta EAV storage (Upgrade 2).
 */
final class ContentSchema
{
    public const VALID_TYPES = [
        'string',
        'text',
        'int',
        'float',
        'bool',
        'datetime',
        'enum',
        'json',
        'foreign_key',
    ];

    /** @var array<string, array{type: string, nullable: bool, default: mixed, length: ?int, values: list<string>, unique: bool, index: bool, references: ?string}> */
    private array $fields = [];

    /** @var list<list<string>> */
    private array $compositeIndexes = [];

    public function __construct(
        public readonly string $name,
        public readonly string $tableName,
        public readonly int $version = 1,
    ) {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $tableName)) {
            throw new InvalidArgumentException(sprintf('Invalid SQL table name: "%s".', $tableName));
        }
    }

    /**
     * Add a typed field to the schema.
     *
     * @param array{nullable?: bool, default?: mixed, length?: ?int, values?: list<string>, unique?: bool, index?: bool, references?: ?string} $options
     */
    public function field(string $name, string $type, array $options = []): self
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException(sprintf('Invalid column name: "%s".', $name));
        }
        if (!in_array($type, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported field type: "%s".', $type));
        }
        if ($type === 'enum' && empty($options['values'])) {
            throw new InvalidArgumentException(sprintf('Enum field "%s" requires non-empty "values".', $name));
        }

        $this->fields[$name] = [
            'type'       => $type,
            'nullable'   => (bool) ($options['nullable'] ?? false),
            'default'    => $options['default'] ?? null,
            'length'     => isset($options['length']) ? (int) $options['length'] : null,
            'values'     => array_values($options['values'] ?? []),
            'unique'     => (bool) ($options['unique'] ?? false),
            'index'      => (bool) ($options['index'] ?? false),
            'references' => isset($options['references']) ? (string) $options['references'] : null,
        ];

        return $this;
    }

    /**
     * Declare a composite index across multiple fields.
     *
     * @param list<string> $columns
     */
    public function compositeIndex(array $columns): self
    {
        foreach ($columns as $col) {
            if (!isset($this->fields[$col])) {
                throw new InvalidArgumentException(sprintf('Cannot index unknown field "%s".', $col));
            }
        }
        $this->compositeIndexes[] = array_values($columns);
        return $this;
    }

    /**
     * @return array<string, array{type: string, nullable: bool, default: mixed, length: ?int, values: list<string>, unique: bool, index: bool, references: ?string}>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * @return list<list<string>>
     */
    public function getCompositeIndexes(): array
    {
        return $this->compositeIndexes;
    }

    /**
     * Validate a record payload against this schema.
     *
     * @param array<string, mixed> $payload
     * @return list<string> List of validation error messages (empty if valid).
     */
    public function validate(array $payload): array
    {
        $errors = [];

        foreach ($this->fields as $name => $spec) {
            $exists = array_key_exists($name, $payload);
            $value  = $exists ? $payload[$name] : $spec['default'];

            if ($value === null) {
                if (!$spec['nullable']) {
                    $errors[] = sprintf('Field "%s" is required and cannot be null.', $name);
                }
                continue;
            }

            $valid = match ($spec['type']) {
                'string', 'text', 'datetime' => is_string($value),
                'int', 'foreign_key'         => is_int($value),
                'float'                      => is_float($value) || is_int($value),
                'bool'                       => is_bool($value),
                'enum'                       => is_string($value) && in_array($value, $spec['values'], true),
                'json'                       => is_array($value) || is_string($value),
                default                      => false,
            };

            if (!$valid) {
                $errors[] = sprintf('Field "%s" failed %s validation.', $name, $spec['type']);
            }
        }

        return $errors;
    }
}
