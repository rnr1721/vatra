<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Actor\Actor;
use App\Domain\Shared\DomainError;
use App\Infrastructure\Http\AuthenticationListener;
use App\Infrastructure\Http\IdempotencyListener;
use App\Infrastructure\Http\View;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Sends a call of a tool through the same API that everyone uses, inside the same process and as the same actor.
 * So permissions, rules, the journal and protection from repeated requests need no second implementation.
 */
final readonly class ToolCaller
{
    public function __construct(private HttpKernelInterface $kernel, private Toolbox $toolbox)
    {
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{content: list<array{type: string, text: string}>, isError: bool}|null null when there is no such tool
     */
    public function call(Actor $actor, string $name, array $arguments): ?array
    {
        $tool = $this->toolbox->find($name);
        if (null === $tool && ApiRequest::NAME !== $name) {
            return null;
        }
        try {
            $key = $this->text($arguments, Tool::KEY, false);
            unset($arguments[Tool::KEY]);
            $response = null === $tool ? $this->any($actor, $arguments, $key) : $this->known($actor, $tool, $arguments, $key);
        } catch (DomainError $error) {
            return self::result(json_encode(['code' => $error->errorCode, 'detail' => $error->getMessage()], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), true);
        }

        $status = $response->getStatusCode();
        $body = (string) $response->getContent();
        if (202 === $status) {
            return self::result("NOT DONE YET: a rule of the project asks for approval. The task has not changed.\n".$body, false);
        }

        return self::result('' === $body ? 'Done.' : $body, $status >= 400);
    }

    /** @param array<string, mixed> $arguments */
    private function known(Actor $actor, Tool $tool, array $arguments, ?string $key): Response
    {
        // A misspelled name first: it explains better why something is missing.
        foreach (array_keys($arguments) as $name) {
            if (!isset($tool->properties[$name])) {
                throw new DomainError('unknown_field', \sprintf('Unknown argument "%s". Allowed: %s.', $name, implode(', ', array_keys($tool->properties))));
            }
        }
        foreach ($tool->required as $name) {
            if (!isset($arguments[$name])) {
                throw new DomainError('field_required', \sprintf('The argument "%s" is required.', $name));
            }
        }

        preg_match_all('/\{(\w+)\}/', $tool->path, $inPath);
        $path = $tool->path;
        if (null !== $tool->wider && [] === array_intersect_key(array_filter($arguments, static fn (mixed $v): bool => null !== $v), array_flip($inPath[1]))) {
            $path = $tool->wider;
        }
        foreach ($inPath[1] as $name) {
            $value = $this->text($arguments, $name, $path === $tool->path);
            $allowed = $tool->properties[$name]['enum'] ?? null;
            if (null !== $value && null !== $allowed && !\in_array($value, $allowed, true)) {
                throw new DomainError('invalid_field', \sprintf('The argument "%s" must be one of: %s.', $name, implode(', ', $allowed)));
            }
            if (null !== $value && null === $allowed && 1 !== preg_match('/^[0-9a-f-]{36}$/iD', $value)) {
                throw new DomainError('invalid_id', \sprintf('The argument "%s" must be the id, not the key or the name. Lists return it as "id". For WEB-12 use list_tasks with the project and "number": 12.', $name));
            }
            $path = str_replace('{'.$name.'}', (string) $value, $path);
            unset($arguments[$name]);
        }

        return $tool->isReadOnly()
            ? $this->send($actor, 'GET', $path.([] === $arguments ? '' : '?'.http_build_query(self::query($arguments), '', '&', \PHP_QUERY_RFC3986)), null, null)
            : $this->send($actor, $tool->method, $path, $arguments, $key);
    }

    /** @param array<string, mixed> $arguments */
    private function any(Actor $actor, array $arguments, ?string $key): Response
    {
        $method = (string) $this->text($arguments, 'method', true);
        $path = (string) $this->text($arguments, 'path', true);
        if (!\in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new DomainError('invalid_field', 'The argument "method" must be one of: GET, POST, PUT, PATCH, DELETE.');
        }
        if (1 !== preg_match('#^'.View::API.'(?:[/?]|$)#D', $path)) {
            throw new DomainError('invalid_field', \sprintf('The argument "path" must start with %s.', View::API));
        }
        $body = $arguments['body'] ?? null;
        if (null !== $body && (!\is_array($body) || ([] !== $body && array_is_list($body)))) {
            throw new DomainError('invalid_field', 'The argument "body" must be an object.');
        }

        return $this->send($actor, $method, $path, $body, $key);
    }

    /** @param array<string, mixed>|null $body */
    private function send(Actor $actor, string $method, string $uri, ?array $body, ?string $key): Response
    {
        // Never null: Symfony would then read the body of the outer request, the whole JSON-RPC message.
        $request = Request::create($uri, $method, content: null === $body ? '' : json_encode((object) $body, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION));
        if (null !== $key) {
            $request->headers->set(IdempotencyListener::HEADER, $key);
        }
        // The token has been checked at the door, and an inner request cannot come from outside.
        $request->attributes->set(AuthenticationListener::ACTOR, $actor);

        return $this->kernel->handle($request, HttpKernelInterface::SUB_REQUEST);
    }

    /** @param array<string, mixed> $arguments */
    private function text(array $arguments, string $name, bool $required): ?string
    {
        $value = $arguments[$name] ?? null;
        if (null === $value && $required) {
            throw new DomainError('field_required', \sprintf('The argument "%s" is required.', $name));
        }
        if (null !== $value && !\is_string($value)) {
            throw new DomainError('invalid_field', \sprintf('The argument "%s" must be a string.', $name));
        }

        return $value;
    }

    /**
     * A query string knows only texts.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private static function query(array $arguments): array
    {
        return array_map(
            static fn (mixed $v): mixed => \is_bool($v) ? ($v ? 'true' : 'false') : (\is_array($v) ? self::query($v) : $v),
            array_filter($arguments, static fn (mixed $v): bool => null !== $v),
        );
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    private static function result(string $text, bool $isError): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }
}
