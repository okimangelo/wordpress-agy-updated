<?php

declare(strict_types=1);

namespace WordPress\Agy\AgentWeb;

use Closure;
use Throwable;

/**
 * Model Context Protocol (MCP) JSON-RPC 2.0 Bridge for the WordPress Abilities API (Upgrade 8).
 */
final class McpAbilitiesBridge
{
    public const PROTOCOL_VERSION = '2025-06-18';

    /**
     * @var array<string, array{
     *     name: string,
     *     description: string,
     *     input_schema: array<string, mixed>,
     *     required_capability: string,
     *     handler: Closure
     * }>
     */
    private array $abilities = [];

    /**
     * Register an ability so it is discoverable and callable via MCP.
     *
     * @param array<string, mixed> $inputSchema JSON Schema for tool arguments.
     */
    public function registerAbility(
        string $name,
        string $description,
        array $inputSchema,
        string $requiredCapability,
        Closure $handler,
    ): void {
        $this->abilities[$name] = [
            'name'                => $name,
            'description'         => $description,
            'input_schema'        => $inputSchema,
            'required_capability' => $requiredCapability,
            'handler'             => $handler,
        ];
    }

    /**
     * Handle a single MCP JSON-RPC 2.0 request envelope with caller capability checks.
     *
     * @param array<string, mixed> $request
     * @param list<string>         $callerCapabilities
     * @return array<string, mixed>
     */
    public function handleJsonRpc(array $request, array $callerCapabilities = []): array
    {
        $id     = $request['id'] ?? null;
        $method = (string) ($request['method'] ?? '');
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];

        return match ($method) {
            'initialize' => [
                'jsonrpc' => '2.0',
                'id'      => $id,
                'result'  => [
                    'protocolVersion' => self::PROTOCOL_VERSION,
                    'capabilities'    => ['tools' => ['listChanged' => false]],
                    'serverInfo'      => ['name' => 'wordpress-agy-mcp', 'version' => '1.0.0'],
                ],
            ],
            'tools/list' => [
                'jsonrpc' => '2.0',
                'id'      => $id,
                'result'  => [
                    'tools' => array_values(array_map(
                        static fn (array $a): array => [
                            'name'        => $a['name'],
                            'description' => $a['description'],
                            'inputSchema' => $a['input_schema'],
                        ],
                        $this->abilities
                    )),
                ],
            ],
            'tools/call' => $this->executeToolCall($id, $params, $callerCapabilities),
            default => [
                'jsonrpc' => '2.0',
                'id'      => $id,
                'error'   => ['code' => -32601, 'message' => sprintf('Method not found: %s', $method)],
            ],
        };
    }

    /**
     * @param array<string, mixed> $params
     * @param list<string>         $callerCapabilities
     * @return array<string, mixed>
     */
    private function executeToolCall(mixed $id, array $params, array $callerCapabilities): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        if (!isset($this->abilities[$name])) {
            return [
                'jsonrpc' => '2.0',
                'id'      => $id,
                'error'   => ['code' => -32602, 'message' => sprintf('Unknown ability: %s', $name)],
            ];
        }

        $ability = $this->abilities[$name];
        $reqCap  = $ability['required_capability'];
        if ($reqCap !== '' && !in_array($reqCap, $callerCapabilities, true) && !in_array('administrator', $callerCapabilities, true)) {
            return [
                'jsonrpc' => '2.0',
                'id'      => $id,
                'error'   => ['code' => -32003, 'message' => sprintf('Forbidden: missing capability "%s".', $reqCap)],
            ];
        }

        try {
            $output = ($ability['handler'])($args);
            $text   = is_string($output) ? $output : json_encode($output, JSON_THROW_ON_ERROR);
            return [
                'jsonrpc' => '2.0',
                'id'      => $id,
                'result'  => [
                    'content' => [['type' => 'text', 'text' => $text]],
                    'isError' => false,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'jsonrpc' => '2.0',
                'id'      => $id,
                'result'  => [
                    'content' => [['type' => 'text', 'text' => $e->getMessage()]],
                    'isError' => true,
                ],
            ];
        }
    }
}
