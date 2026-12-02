<?php

declare(strict_types=1);

namespace WordPress\Agy\AgentWeb;

use WordPress\Agy\Data\ContentSchema;

/**
 * Generates OpenAPI 3.1.0 specifications directly from registered ContentSchemas (Upgrade 8).
 */
final class OpenApiGenerator
{
    /**
     * @param list<ContentSchema> $schemas
     * @return array<string, mixed>
     */
    public function generate(string $siteTitle, string $serverUrl, array $schemas): array
    {
        $paths      = [];
        $components = ['schemas' => []];

        foreach ($schemas as $schema) {
            $componentName = ucfirst($schema->name);
            $properties    = [
                'id'         => ['type' => 'integer', 'readOnly' => true],
                'created_at' => ['type' => 'string', 'format' => 'date-time', 'readOnly' => true],
                'updated_at' => ['type' => 'string', 'format' => 'date-time', 'readOnly' => true],
            ];
            $required = [];

            foreach ($schema->getFields() as $fieldName => $spec) {
                $properties[$fieldName] = $this->mapFieldToJsonSchema($spec);
                if (!$spec['nullable'] && $spec['default'] === null) {
                    $required[] = $fieldName;
                }
            }

            $components['schemas'][$componentName] = [
                'type'       => 'object',
                'properties' => $properties,
                'required'   => $required,
            ];

            $collectionPath = '/wp-json/agy/v1/content/' . $schema->name;
            $itemPath       = $collectionPath . '/{id}';

            $paths[$collectionPath] = [
                'get' => [
                    'summary'   => "List {$schema->name} records",
                    'responses' => [
                        '200' => [
                            'description' => 'OK',
                            'content'     => [
                                'application/json' => [
                                    'schema' => [
                                        'type'  => 'array',
                                        'items' => ['$ref' => "#/components/schemas/{$componentName}"],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'post' => [
                    'summary'     => "Create a {$schema->name} record",
                    'requestBody' => [
                        'required' => true,
                        'content'  => [
                            'application/json' => [
                                'schema' => ['$ref' => "#/components/schemas/{$componentName}"],
                            ],
                        ],
                    ],
                    'responses' => ['201' => ['description' => 'Created']],
                ],
            ];

            $paths[$itemPath] = [
                'get' => [
                    'summary'    => "Fetch a single {$schema->name} record",
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'OK',
                            'content'     => [
                                'application/json' => [
                                    'schema' => ['$ref' => "#/components/schemas/{$componentName}"],
                                ],
                            ],
                        ],
                    ],
                ],
            ];
        }

        return [
            'openapi'    => '3.1.0',
            'info'       => [
                'title'   => $siteTitle . ' — WordPress AGY Typed API',
                'version' => '1.0.0',
            ],
            'servers'    => [['url' => rtrim($serverUrl, '/')]],
            'paths'      => $paths,
            'components' => $components,
        ];
    }

    /**
     * @param array{type: string, nullable: bool, values: list<string>} $spec
     * @return array<string, mixed>
     */
    private function mapFieldToJsonSchema(array $spec): array
    {
        $base = match ($spec['type']) {
            'string', 'text' => ['type' => 'string'],
            'datetime'       => ['type' => 'string', 'format' => 'date-time'],
            'int', 'foreign_key' => ['type' => 'integer'],
            'float'          => ['type' => 'number'],
            'bool'           => ['type' => 'boolean'],
            'json'           => ['type' => 'object'],
            'enum'           => ['type' => 'string', 'enum' => $spec['values']],
            default          => ['type' => 'string'],
        };

        if ($spec['nullable']) {
            $base['type'] = [$base['type'], 'null'];
        }

        return $base;
    }
}
