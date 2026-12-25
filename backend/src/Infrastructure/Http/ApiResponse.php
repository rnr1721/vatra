<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

/** JSON with unescaped Unicode: shorter, and readable without a decoder. */
final class ApiResponse extends JsonResponse
{
    protected int $encodingOptions = \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR;
}
