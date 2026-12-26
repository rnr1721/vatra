<?php

declare(strict_types=1);

namespace Vatra\Assistant;

/** What a model wants a tool for. */
final readonly class Call
{
    /** @param array<string, mixed>|null $arguments null when the model has written something that is not JSON */
    public function __construct(public string $id, public string $tool, public ?array $arguments)
    {
    }
}

/**
 * One conversation with a model. There are many providers but only two languages, and both live here.
 * A turn of the model goes back exactly as it came: some models need their own reasoning returned after they have used a tool.
 */
abstract class Chat
{
    private const array PROVIDERS = [
        'anthropic' => ['anthropic', 'https://api.anthropic.com/v1/messages'],
        'deepseek' => ['openai', 'https://api.deepseek.com/chat/completions'],
        'fireworks' => ['openai', 'https://api.fireworks.ai/inference/v1/chat/completions'],
        'grok' => ['openai', 'https://api.x.ai/v1/chat/completions'],
        'novita' => ['openai', 'https://api.novita.ai/v3/openai/chat/completions'],
        'openai' => ['openai', 'https://api.openai.com/v1/chat/completions'],
        'openrouter' => ['openai', 'https://openrouter.ai/api/v1/chat/completions'],
        // Anything else that speaks one of the two languages, a model on your own machine too.
        'openai-compatible' => ['openai', null],
        'anthropic-compatible' => ['anthropic', null],
    ];

    /** @var list<array<string, mixed>> */
    protected array $messages = [];

    /**
     * @param array<string, mixed>                                                                 $extra anything else the provider understands
     * @param list<array{name: string, description: string, parameters: array<string, mixed>}> $tools
     */
    final private function __construct(
        protected readonly string $url,
        #[\SensitiveParameter] protected readonly string $key,
        protected readonly string $model,
        protected readonly array $extra,
        protected readonly string $system,
        protected readonly array $tools,
    ) {
    }

    /**
     * @param array<string, mixed>                                                                 $config
     * @param list<array{name: string, description: string, parameters: array<string, mixed>}> $tools
     */
    public static function open(array $config, string $system, array $tools): self
    {
        [$language, $url] = self::PROVIDERS[$config['provider'] ?? ''] ?? throw new \InvalidArgumentException('"provider" must be one of: '.implode(', ', array_keys(self::PROVIDERS)).'.');
        $url = $config['url'] ?? $url ?? throw new \InvalidArgumentException('This provider needs "url", the whole address with the path.');
        if (!\is_string($config['model'] ?? null)) {
            throw new \InvalidArgumentException('"model" is missing.');
        }
        $class = 'anthropic' === $language ? AnthropicChat::class : OpenAiChat::class;

        return new $class($url, $config['api_key'] ?? '', $config['model'], $config['extra'] ?? [], $system, $tools);
    }

    public function say(string $text): void
    {
        $this->messages[] = ['role' => 'user', 'content' => $text];
    }

    /** @return array{string, list<Call>} words and calls */
    abstract public function next(): array;

    /** @param array<string, string> $results call id => what the tool has answered */
    abstract public function results(array $results): void;

    /**
     * @param list<string>         $headers
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    protected function send(array $headers, array $body): array
    {
        foreach ([2, 6, 0] as $pause) {
            try {
                return Http::send('POST', $this->url, $headers, [...$body, ...$this->extra], 300);
            } catch (Refusal $refusal) {
                if (!$refusal->isTemporary() || 0 === $pause) {
                    throw $refusal;
                }
                sleep(max($pause, min($refusal->wait, 30)));
            }
        }
    }
}

final class OpenAiChat extends Chat
{
    public function next(): array
    {
        $answer = $this->send('' === $this->key ? [] : ['Authorization: Bearer '.$this->key], [
            'model' => $this->model,
            'messages' => [['role' => 'system', 'content' => $this->system], ...$this->messages],
            'tools' => array_map(static fn (array $tool): array => ['type' => 'function', 'function' => $tool], $this->tools),
        ]);
        $message = $answer['choices'][0]['message'] ?? throw new Refusal(0, 'answered without a message');
        $this->messages[] = $message;
        $calls = array_map(static function (array $call): Call {
            $written = $call['function']['arguments'] ?? '';
            $arguments = '' === $written ? [] : (\is_string($written) ? json_decode($written, true) : $written);

            return new Call($call['id'], $call['function']['name'], \is_array($arguments) ? $arguments : null);
        }, $message['tool_calls'] ?? []);

        return [trim((string) ($message['content'] ?? '')), $calls];
    }

    public function results(array $results): void
    {
        foreach ($results as $id => $result) {
            $this->messages[] = ['role' => 'tool', 'tool_call_id' => (string) $id, 'content' => $result];
        }
    }
}

final class AnthropicChat extends Chat
{
    public function next(): array
    {
        $answer = $this->send(['x-api-key: '.$this->key, 'anthropic-version: 2023-06-01'], [
            'model' => $this->model,
            'max_tokens' => 8192,
            'system' => $this->system,
            'messages' => $this->messages,
            'tools' => array_map(static fn (array $tool): array => ['name' => $tool['name'], 'description' => $tool['description'], 'input_schema' => $tool['parameters']], $this->tools),
        ]);
        $blocks = $answer['content'] ?? throw new Refusal(0, 'answered without content');
        // An empty input is an object for them and a list for PHP.
        $this->messages[] = ['role' => 'assistant', 'content' => array_map(static fn (array $b): array => 'tool_use' === $b['type'] ? ['input' => (object) $b['input']] + $b : $b, $blocks)];
        $words = array_column(array_filter($blocks, static fn (array $b): bool => 'text' === $b['type']), 'text');
        $calls = array_map(static fn (array $b): Call => new Call($b['id'], $b['name'], $b['input']), array_values(array_filter($blocks, static fn (array $b): bool => 'tool_use' === $b['type'])));

        return [trim(implode("\n", $words)), $calls];
    }

    public function results(array $results): void
    {
        $this->messages[] = ['role' => 'user', 'content' => array_map(
            static fn (string|int $id, string $result): array => ['type' => 'tool_result', 'tool_use_id' => (string) $id, 'content' => $result],
            array_keys($results),
            $results,
        )];
    }
}
