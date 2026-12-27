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
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Sends a call of a tool through the same API that everyone uses, inside the same process and as the same actor.
 * So permissions, rules, the journal and protection from repeated requests need no second implementation.
 */
final readonly class ToolCaller
{
    private const int PICTURE = 3 * 1024 * 1024;
    private const int TEXT = 200 * 1024;

    public function __construct(private HttpKernelInterface $kernel, private Toolbox $toolbox)
    {
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{content: list<array<string, string>>, isError: bool}|null null when there is no such tool
     */
    public function call(Actor $actor, string $name, array $arguments): ?array
    {
        try {
            $response = $this->request($actor, $name, $arguments);
        } catch (DomainError $error) {
            return self::result(self::refusal($error), true);
        }
        if (null === $response) {
            return null;
        }

        if ($response instanceof StreamedResponse) {
            return self::file($response);
        }
        $status = $response->getStatusCode();
        $body = (string) $response->getContent();
        if (202 === $status) {
            return self::result("NOT DONE YET: a rule of the project asks for approval. The task has not changed.\n".$body, false);
        }

        return self::result('' === $body ? 'Done.' : $body, $status >= 400);
    }

    /**
     * The same for those who want the answer of the API itself.
     *
     * @param array<string, mixed> $arguments
     *
     * @throws DomainError when the arguments make no sense
     */
    public function request(Actor $actor, string $name, array $arguments): ?Response
    {
        $tool = $this->toolbox->find($name);
        if (null === $tool && ApiRequest::NAME !== $name) {
            return null;
        }
        $key = $this->text($arguments, Tool::KEY, false);
        unset($arguments[Tool::KEY]);

        return null === $tool ? $this->any($actor, $arguments, $key) : $this->known($actor, $tool, $this->withIds($actor, $tool, $arguments), $key);
    }

    public static function refusal(DomainError $error): string
    {
        return json_encode(['code' => $error->errorCode, 'detail' => $error->getMessage()], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * People and models talk about WEB-12, and that is what they write first. So a key is as good as an id.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function withIds(Actor $actor, Tool $tool, array $arguments): array
    {
        foreach (array_intersect(Tool::PROJECTS, array_keys($tool->properties)) as $name) {
            if (\is_string($arguments[$name] ?? null) && 1 === preg_match('/^[A-Z][A-Z0-9]{1,9}$/D', $arguments[$name])) {
                $arguments[$name] = $this->projectId($actor, $arguments[$name]);
            }
        }
        foreach (array_intersect(Tool::TASKS, array_keys($tool->properties)) as $name) {
            if (\is_string($arguments[$name] ?? null) && 1 === preg_match('/^([A-Z][A-Z0-9]{1,9})-([1-9]\d{0,8})$/D', $arguments[$name], $m)) {
                $path = View::API.'/projects/'.$this->projectId($actor, $m[1]).'/tasks?number='.$m[2];
                $arguments[$name] = $this->read($actor, $path)[0]['id'] ?? throw DomainError::notFound('Task '.$arguments[$name]);
            }
        }

        return $arguments;
    }

    private function projectId(Actor $actor, string $key): string
    {
        $found = array_values(array_filter($this->read($actor, View::API.'/projects'), static fn (array $p): bool => $p['key'] === $key));

        return match (\count($found)) {
            0 => throw DomainError::notFound('Project '.$key),
            1 => $found[0]['id'],
            default => throw DomainError::conflict('ambiguous_key', \sprintf('You have several projects with the key %s in different workspaces. Use the id.', $key)),
        };
    }

    /** @return list<array<string, mixed>> */
    private function read(Actor $actor, string $path): array
    {
        return json_decode((string) $this->send($actor, 'GET', $path, null, null)->getContent(), true, flags: \JSON_THROW_ON_ERROR)['items'];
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
                throw new DomainError('invalid_id', \sprintf('The argument "%s" must be an id. Lists return it as "id". For tasks and projects a key like WEB-12 or WEB works too.', $name));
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

    /**
     * A model reads texts and sees pictures. Everything else and everything large would only fill its head.
     *
     * @return array{content: list<array<string, string>>, isError: bool}
     */
    private static function file(StreamedResponse $response): array
    {
        $type = (string) $response->headers->get('Content-Type');
        $size = (int) $response->headers->get('Content-Length');
        $isPicture = \in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
        if ($size <= ($isPicture ? self::PICTURE : self::TEXT)) {
            ob_start();
            $response->sendContent();
            $content = (string) ob_get_clean();
            if ($isPicture) {
                return ['content' => [['type' => 'image', 'data' => base64_encode($content), 'mimeType' => $type]], 'isError' => false];
            }
            if (mb_check_encoding($content, 'UTF-8') && !str_contains($content, "\0")) {
                return self::result($content, false);
            }
        }

        return self::result(\sprintf('This file (%s, %d bytes) is not a text or a picture, or it is too large to be shown here. Download it from the same path over HTTP with your token.', $type, $size), true);
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    private static function result(string $text, bool $isError): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }
}
