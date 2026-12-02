<?php

declare(strict_types=1);

namespace WordPress\Agy\Data;

use InvalidArgumentException;

/**
 * Dialect-aware, parameterized SQL Query Builder for custom structured tables (Upgrade 2).
 */
final class QueryBuilder
{
    private const ALLOWED_OPS = ['=', '!=', '<', '<=', '>', '>=', 'LIKE'];

    /** @var list<string> */
    private array $columns = ['*'];

    /** @var list<array{column: string, op: string, value: mixed}> */
    private array $wheres = [];

    /** @var list<array{column: string, direction: string}> */
    private array $orderBy = [];

    private ?int $limit = null;
    private ?int $offset = null;

    public function __construct(
        private readonly string $table,
        private readonly string $dialect = SqlSchemaCompiler::DIALECT_MYSQL,
    ) {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $table)) {
            throw new InvalidArgumentException(sprintf('Invalid table identifier: "%s".', $table));
        }
    }

    /**
     * @param list<string> $columns
     */
    public function select(array $columns): self
    {
        foreach ($columns as $col) {
            if ($col !== '*' && !preg_match('/^[a-z][a-z0-9_]*$/', $col)) {
                throw new InvalidArgumentException(sprintf('Invalid column identifier: "%s".', $col));
            }
        }
        $this->columns = $columns;
        return $this;
    }

    public function where(string $column, string $operator, mixed $value): self
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $column)) {
            throw new InvalidArgumentException(sprintf('Invalid column identifier: "%s".', $column));
        }
        $op = strtoupper(trim($operator));
        if (!in_array($op, self::ALLOWED_OPS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported operator: "%s".', $operator));
        }

        $this->wheres[] = [
            'column' => $column,
            'op'     => $op,
            'value'  => $value,
        ];
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $column)) {
            throw new InvalidArgumentException(sprintf('Invalid column identifier: "%s".', $column));
        }
        $dir = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orderBy[] = ['column' => $column, 'direction' => $dir];
        return $this;
    }

    public function limit(int $limit, ?int $offset = null): self
    {
        $this->limit  = max(0, $limit);
        $this->offset = $offset !== null ? max(0, $offset) : null;
        return $this;
    }

    /**
     * Compile a parameterized SELECT statement.
     *
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function toSelectSql(): array
    {
        $q        = $this->dialect === SqlSchemaCompiler::DIALECT_MYSQL ? '`' : '"';
        $cols     = implode(', ', array_map(static fn (string $c): string => $c === '*' ? '*' : "{$q}{$c}{$q}", $this->columns));
        $sql      = "SELECT {$cols} FROM {$q}{$this->table}{$q}";
        $bindings = [];

        if ($this->wheres !== []) {
            $clauses = [];
            foreach ($this->wheres as $w) {
                $clauses[]  = "{$q}{$w['column']}{$q} {$w['op']} ?";
                $bindings[] = $w['value'];
            }
            $sql .= ' WHERE ' . implode(' AND ', $clauses);
        }

        if ($this->orderBy !== []) {
            $orders = array_map(
                static fn (array $o): string => "{$q}{$o['column']}{$q} {$o['direction']}",
                $this->orderBy
            );
            $sql .= ' ORDER BY ' . implode(', ', $orders);
        }

        if ($this->limit !== null) {
            $sql .= " LIMIT {$this->limit}";
            if ($this->offset !== null) {
                $sql .= " OFFSET {$this->offset}";
            }
        }

        return ['sql' => $sql, 'bindings' => $bindings];
    }

    /**
     * Compile a parameterized INSERT statement.
     *
     * @param array<string, mixed> $data
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function toInsertSql(array $data): array
    {
        if ($data === []) {
            throw new InvalidArgumentException('Insert payload cannot be empty.');
        }

        $q        = $this->dialect === SqlSchemaCompiler::DIALECT_MYSQL ? '`' : '"';
        $cols     = [];
        $holders  = [];
        $bindings = [];

        foreach ($data as $col => $val) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $col)) {
                throw new InvalidArgumentException(sprintf('Invalid column identifier: "%s".', $col));
            }
            $cols[]     = "{$q}{$col}{$q}";
            $holders[]  = '?';
            $bindings[] = is_array($val) ? json_encode($val, JSON_THROW_ON_ERROR) : $val;
        }

        $sql = sprintf(
            'INSERT INTO %s%s%s (%s) VALUES (%s)',
            $q,
            $this->table,
            $q,
            implode(', ', $cols),
            implode(', ', $holders)
        );

        return ['sql' => $sql, 'bindings' => $bindings];
    }
}
