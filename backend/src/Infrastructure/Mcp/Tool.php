<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

/**
 * One request to the API under a name that a language model understands.
 * It has no logic of its own: arguments named in the path go there, the rest go to the query string or to the body.
 */
final readonly class Tool
{
    public const string KEY = 'idempotency_key';

    /** Arguments where a key, WEB or WEB-12, is accepted instead of an id. */
    public const array PROJECTS = ['project_id', 'project'];
    public const array TASKS = ['task_id', 'task', 'parent_id', 'parent'];

    /**
     * @param string                              $path       with arguments in braces, for example /api/v1/tasks/{task_id}
     * @param array<string, array<string, mixed>> $properties JSON Schema of the arguments
     * @param list<string>                        $required
     * @param string|null                         $wider      the path to use when an optional argument of $path is not given
     */
    public function __construct(
        public string $name,
        public string $description,
        public string $method,
        public string $path,
        public array $properties = [],
        public array $required = [],
        public ?string $wider = null,
    ) {
    }

    public function isReadOnly(): bool
    {
        return 'GET' === $this->method;
    }

    /** @return array<string, mixed> as the protocol describes a tool */
    public function definition(): array
    {
        $properties = $this->properties;
        if (!$this->isReadOnly()) {
            $properties[self::KEY] = ['type' => 'string', 'description' => 'Any unique text. If the connection breaks, repeat the call with the same text: it will not happen twice.'];
        }

        return [
            'name' => $this->name,
            'description' => $this->description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) $properties,
                'required' => $this->required,
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => $this->isReadOnly(), 'openWorldHint' => false],
        ];
    }
}
