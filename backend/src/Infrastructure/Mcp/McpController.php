<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Release;
use App\Domain\Actor\Actor;
use App\Infrastructure\Http\ApiResponse;
use App\Infrastructure\Http\IndexController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Model Context Protocol over Streamable HTTP, https://modelcontextprotocol.io/specification/2026-07-28
 *
 * Since 2026-07-28 the protocol has no sessions, every request stands on its own. Earlier versions start with
 * "initialize"; they are served too, without a session, which they allow. Answers are always plain JSON, never streams.
 */
final readonly class McpController
{
    private const string MODERN = '2026-07-28';
    private const array LEGACY = ['2025-11-25', '2025-06-18'];
    private const string META = 'io.modelcontextprotocol/';
    private const array SERVER = ['name' => 'vatra', 'title' => 'Vatra', 'version' => Release::VERSION];
    private const int HOUR = 3600000;

    public function __construct(
        private Toolbox $toolbox,
        private ToolCaller $caller,
        #[Autowire('%env(default::PUBLIC_URL)%')] private ?string $publicUrl,
    ) {
    }

    #[Route('/mcp', methods: ['POST'], options: [IndexController::SUMMARY => 'The same abilities as tools for language models, by the Model Context Protocol.'])]
    public function __invoke(Request $request, Actor $actor): Response
    {
        $id = null;
        try {
            $this->assertOrigin($request);
            $message = json_decode($request->getContent(), true);
            if (null === $message && \JSON_ERROR_NONE !== json_last_error()) {
                throw new McpError(McpError::PARSE_ERROR, 'The body must be JSON.');
            }
            if (!\is_array($message) || '2.0' !== ($message['jsonrpc'] ?? null) || !\is_string($message['method'] ?? null) || !\is_array($message['params'] ?? [])) {
                throw new McpError(McpError::INVALID_REQUEST, 'The body must be one JSON-RPC 2.0 request.');
            }
            if (!\array_key_exists('id', $message)) {
                return new Response(status: 202); // A notification. None of them changes anything here.
            }
            if (!\is_string($message['id']) && !\is_int($message['id'])) {
                throw new McpError(McpError::INVALID_REQUEST, 'The id must be a string or a whole number.');
            }
            $id = $message['id'];
            $params = $message['params'] ?? [];
            $isModern = $this->isModern($request, $message['method'], $params);
            $result = $this->answer($actor, $message['method'], $params, $isModern);
            if ($isModern) {
                $result = ['resultType' => 'complete'] + $result + ['_meta' => [self::META.'serverInfo' => self::SERVER]];
            }

            return new ApiResponse(['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) $result]);
        } catch (McpError $error) {
            return new ApiResponse(
                ['jsonrpc' => '2.0'] + (null === $id ? [] : ['id' => $id])
                    + ['error' => ['code' => $error->rpcCode, 'message' => $error->getMessage()] + (null === $error->data ? [] : ['data' => $error->data])],
                $error->status,
            );
        }
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function answer(Actor $actor, string $method, array $params, bool $isModern): array
    {
        $cache = $isModern ? ['ttlMs' => self::HOUR, 'cacheScope' => 'public'] : [];
        $capabilities = ['tools' => new \stdClass()];

        return match (true) {
            'tools/list' === $method => ['tools' => $this->toolbox->definitions()] + $cache,
            'tools/call' === $method => $this->call($actor, $params),
            $isModern && 'server/discover' === $method => [
                'supportedVersions' => [self::MODERN, ...self::LEGACY],
                'capabilities' => $capabilities,
                'instructions' => Toolbox::INSTRUCTIONS,
            ] + $cache,
            !$isModern && 'initialize' === $method => [
                'protocolVersion' => \in_array($params['protocolVersion'] ?? null, self::LEGACY, true) ? $params['protocolVersion'] : self::LEGACY[0],
                'capabilities' => $capabilities,
                'serverInfo' => self::SERVER,
                'instructions' => Toolbox::INSTRUCTIONS,
            ],
            !$isModern && 'ping' === $method => [],
            // Earlier versions expect errors of the protocol with status 200.
            default => throw new McpError(McpError::UNKNOWN_METHOD, \sprintf('Unknown method "%s".', $method), $isModern ? 404 : 200),
        };
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function call(Actor $actor, array $params): array
    {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];
        if (!\is_string($name) || !\is_array($arguments) || ([] !== $arguments && array_is_list($arguments))) {
            throw new McpError(McpError::INVALID_PARAMS, 'A call needs the name of a tool and its arguments as an object.', 200);
        }

        return $this->caller->call($actor, $name, $arguments) ?? throw new McpError(McpError::INVALID_PARAMS, \sprintf('Unknown tool "%s".', $name), 200);
    }

    /**
     * Which of the two kinds of protocol the client speaks, with all the checks the new one asks for.
     *
     * @param array<string, mixed> $params
     */
    private function isModern(Request $request, string $method, array $params): bool
    {
        $header = $request->headers->get('MCP-Protocol-Version');
        $meta = \is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
        $declared = $meta[self::META.'protocolVersion'] ?? null;
        if (null === $declared && (null === $header || \in_array($header, self::LEGACY, true) || 'initialize' === $method)) {
            return false;
        }

        $requested = $declared ?? $header;
        if (self::MODERN !== $requested) {
            throw new McpError(McpError::UNSUPPORTED_VERSION, 'Unsupported protocol version', data: ['supported' => [self::MODERN, ...self::LEGACY], 'requested' => $requested]);
        }
        if (null === $declared || !\is_array($meta[self::META.'clientCapabilities'] ?? null)) {
            throw new McpError(McpError::INVALID_PARAMS, 'Every request needs protocolVersion and clientCapabilities in _meta.');
        }
        // A proxy trusts the headers and we trust the body, so they must say the same.
        $this->assertHeader('MCP-Protocol-Version', $header, $declared);
        $this->assertHeader('Mcp-Method', $request->headers->get('Mcp-Method'), $method);
        if ('tools/call' === $method) {
            $name = $request->headers->get('Mcp-Name');
            if (null !== $name && 1 === preg_match('/^=\?base64\?(.*)\?=$/D', $name, $m)) {
                $name = base64_decode($m[1], true) ?: null;
            }
            $this->assertHeader('Mcp-Name', $name, $params['name'] ?? null);
        }

        return true;
    }

    private function assertHeader(string $name, ?string $header, mixed $body): void
    {
        if (null === $header || $header !== $body) {
            throw new McpError(McpError::HEADER_MISMATCH, \sprintf('Header mismatch: %s is missing or differs from the body.', $name));
        }
    }

    /** A browser names the site a request comes from. A strange site must not talk to a local server through the browser of its owner. */
    private function assertOrigin(Request $request): void
    {
        $origin = $request->headers->get('Origin');
        if (null === $origin) {
            return;
        }
        $host = parse_url($origin, \PHP_URL_HOST);
        $own = parse_url($this->publicUrl ?? '', \PHP_URL_HOST);
        if (!\is_string($host) || !\in_array($host, array_filter(['localhost', '127.0.0.1', '[::1]', $own]), true)) {
            throw new McpError(McpError::INVALID_REQUEST, 'Requests from this site are not allowed.', 403);
        }
    }
}
