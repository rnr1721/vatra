<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

/** An error of the protocol itself. Errors of tools go into their results, where the model can read and correct them. */
final class McpError extends \RuntimeException
{
    public const int PARSE_ERROR = -32700;
    public const int INVALID_REQUEST = -32600;
    public const int UNKNOWN_METHOD = -32601;
    public const int INVALID_PARAMS = -32602;
    public const int HEADER_MISMATCH = -32020;
    public const int UNSUPPORTED_VERSION = -32022;

    /** @param array<string, mixed>|null $data */
    public function __construct(public readonly int $rpcCode, string $message, public readonly int $status = 400, public readonly ?array $data = null)
    {
        parent::__construct($message);
    }
}
