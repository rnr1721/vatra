<?php

declare(strict_types=1);

namespace Vatra\Assistant;

/** An answer that is not a success. */
final class Refusal extends \RuntimeException
{
    /** @param int $status 0 when there was no answer at all */
    public function __construct(public readonly int $status, string $message, public readonly int $wait = 0, public readonly string $reason = '')
    {
        parent::__construct($message);
    }

    /** Whether the same request may succeed later. */
    public function isTemporary(): bool
    {
        return \in_array($this->status, [0, 408, 429], true) || $this->status >= 500;
    }
}

final class Http
{
    /**
     * @param list<string>              $headers
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    public static function send(string $method, string $url, array $headers, ?array $body, int $timeout): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => [...$headers, 'Content-Type: application/json'],
            'content' => null === $body ? '' : json_encode((object) $body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION),
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 0, // A redirect could carry a key to another place.
        ]]);
        $stream = @fopen($url, 'r', false, $context);
        if (false === $stream) {
            throw new Refusal(0, 'does not answer');
        }
        $answer = (string) stream_get_contents($stream);
        $meta = stream_get_meta_data($stream);
        fclose($stream);
        $lines = $meta['wrapper_data'] ?? [];
        $status = (int) (explode(' ', $lines[0] ?? '')[1] ?? 0);
        $data = json_decode($answer, true);
        if ($meta['timed_out'] || ('' !== $answer && !\is_array($data) && $status < 400)) {
            throw new Refusal(0, 'did not finish the answer');
        }
        if ($status >= 200 && $status < 300) {
            return \is_array($data) ? $data : [];
        }
        $wait = (int) (array_values((array) preg_filter('/^Retry-After: *(\d+)$/i', '$1', $lines))[0] ?? 0);
        $detail = $data['detail'] ?? $data['error']['message'] ?? $data['message'] ?? 'answered '.$status;

        throw new Refusal($status, \is_string($detail) ? $detail : 'answered '.$status, $wait, \is_string($data['code'] ?? null) ? $data['code'] : '');
    }
}
