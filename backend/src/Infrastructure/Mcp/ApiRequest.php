<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

/** The tool for everything that has no tool of its own: rules, roles, members, statuses and so on. */
final class ApiRequest
{
    public const string NAME = 'api_request';

    /** @return array<string, mixed> */
    public static function definition(): array
    {
        return [
            'name' => self::NAME,
            'description' => 'Any other request to the API of Vatra, for example to set up roles, members, statuses, fields or rules. GET /api/v1 lists every path with a short explanation.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'method' => ['type' => 'string', 'enum' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']],
                    'path' => ['type' => 'string', 'description' => 'Starts with /api/v1, may have a query string.'],
                    'body' => ['type' => 'object', 'description' => 'For everything but GET.'],
                    Tool::KEY => ['type' => 'string', 'description' => 'Any unique text. Repeated with the same text, a change will not happen twice.'],
                ],
                'required' => ['method', 'path'],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'openWorldHint' => false],
        ];
    }
}
