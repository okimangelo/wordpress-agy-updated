<?php

declare(strict_types=1);

namespace WordPress\Agy\Data;

use InvalidArgumentException;

/**
 * Compiles ContentSchema definitions into MySQL/MariaDB or SQLite DDL (Upgrade 2).
 */
final class SqlSchemaCompiler
{
    public const DIALECT_MYSQL  = 'mysql';
    public const DIALECT_SQLITE = 'sqlite';

    /**
     * Compile a ContentSchema into one or more DDL statements.
     *
     * @return list<string>
     */
    public function compile(ContentSchema $schema, string $dialect = self::DIALECT_MYSQL): array
    {
        if ($dialect !== self::DIALECT_MYSQL && $dialect !== self::DIALECT_SQLITE) {
            throw new InvalidArgumentException(sprintf('Unsupported SQL dialect: "%s".', $dialect));
        }

        $q       = $dialect === self::DIALECT_MYSQL ? '`' : '"';
        $table   = $q . $schema->tableName . $q;
        $columns = [];
        $indexes = [];

        $columns[] = $dialect === self::DIALECT_MYSQL
            ? "{$q}id{$q} BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY"
            : "{$q}id{$q} INTEGER PRIMARY KEY AUTOINCREMENT";

        foreach ($schema->getFields() as $name => $spec) {
            $sqlType  = $this->mapType($spec, $dialect);
            $nullable = $spec['nullable'] ? 'NULL' : 'NOT NULL';
            $default  = $this->formatDefault($spec['default']);
            $unique   = $spec['unique'] ? ' UNIQUE' : '';

            $columns[] = trim("{$q}{$name}{$q} {$sqlType} {$nullable}{$default}{$unique}");

            if ($spec['index'] && !$spec['unique']) {
                $idxName   = "idx_{$schema->tableName}_{$name}";
                $indexes[] = "CREATE INDEX IF NOT EXISTS {$q}{$idxName}{$q} ON {$table} ({$q}{$name}{$q});";
            }
        }

        $columns[] = "{$q}created_at{$q} " . ($dialect === self::DIALECT_MYSQL ? 'DATETIME NOT NULL' : 'TEXT NOT NULL');
        $columns[] = "{$q}updated_at{$q} " . ($dialect === self::DIALECT_MYSQL ? 'DATETIME NOT NULL' : 'TEXT NOT NULL');

        foreach ($schema->getCompositeIndexes() as $cols) {
            $idxName   = 'idx_' . $schema->tableName . '_' . implode('_', $cols);
            $colList   = implode(', ', array_map(static fn (string $c): string => "{$q}{$c}{$q}", $cols));
            $indexes[] = "CREATE INDEX IF NOT EXISTS {$q}{$idxName}{$q} ON {$table} ({$colList});";
        }

        $suffix = $dialect === self::DIALECT_MYSQL ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;' : ';';
        $create = "CREATE TABLE IF NOT EXISTS {$table} (\n  " . implode(",\n  ", $columns) . "\n){$suffix}";

        return [$create, ...$indexes];
    }

    /**
     * @param array{type: string, length: ?int, values: list<string>} $spec
     */
    private function mapType(array $spec, string $dialect): string
    {
        $len = $spec['length'] ?? 255;

        if ($dialect === self::DIALECT_SQLITE) {
            return match ($spec['type']) {
                'string', 'text', 'datetime', 'enum', 'json' => 'TEXT',
                'int', 'bool', 'foreign_key'                 => 'INTEGER',
                'float'                                      => 'REAL',
                default                                      => 'TEXT',
            };
        }

        return match ($spec['type']) {
            'string'      => "VARCHAR({$len})",
            'text'        => 'LONGTEXT',
            'int'         => 'BIGINT',
            'foreign_key' => 'BIGINT UNSIGNED',
            'float'       => 'DOUBLE',
            'bool'        => 'TINYINT(1)',
            'datetime'    => 'DATETIME',
            'json'        => 'JSON',
            'enum'        => 'ENUM(' . implode(', ', array_map(static fn (string $v): string => "'" . addslashes($v) . "'", $spec['values'])) . ')',
            default       => 'TEXT',
        };
    }

    private function formatDefault(mixed $default): string
    {
        if ($default === null) {
            return '';
        }
        if (is_bool($default)) {
            return ' DEFAULT ' . ($default ? '1' : '0');
        }
        if (is_int($default) || is_float($default)) {
            return ' DEFAULT ' . $default;
        }
        return " DEFAULT '" . addslashes((string) $default) . "'";
    }
}
