<?php

declare(strict_types=1);

namespace Vatra\Importer;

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

final readonly class Answer
{
    /**
     * @param array<mixed>          $data
     * @param array<string, string> $headers with names in small letters
     */
    public function __construct(public int $status, public array $data, public array $headers)
    {
    }
}

final class Http
{
    /**
     * @param list<string>              $headers
     * @param array<string, mixed>|string|null $body a string is sent as it is
     */
    public static function send(string $method, string $url, array $headers, array|string|null $body = null): Answer
    {
        $stream = @fopen($url, 'r', false, stream_context_create(['http' => [
            'method' => $method,
            'header' => [...$headers, ...(\is_string($body) ? [] : ['Content-Type: application/json']), 'User-Agent: Vatra-Importer'],
            'content' => \is_string($body) ? $body : (null === $body ? '' : json_encode((object) $body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)),
            'timeout' => \is_string($body) ? 300 : 30,
            'ignore_errors' => true,
            'follow_location' => 0, // A redirect could carry a token to another place.
        ]]));
        if (false === $stream) {
            throw new Refusal(0, 'does not answer');
        }
        $answer = (string) stream_get_contents($stream);
        $meta = stream_get_meta_data($stream);
        fclose($stream);
        $lines = $meta['wrapper_data'] ?? [];
        $status = (int) (explode(' ', $lines[0] ?? '')[1] ?? 0);
        $found = [];
        foreach (\array_slice($lines, 1) as $line) {
            [$name, $value] = explode(':', $line, 2) + [1 => ''];
            $found[strtolower($name)] = trim($value);
        }
        $data = json_decode($answer, true);
        if ($meta['timed_out'] || ('' !== $answer && !\is_array($data) && $status < 400)) {
            throw new Refusal(0, 'did not finish the answer');
        }
        if (($status >= 200 && $status < 300) || 304 === $status) {
            return new Answer($status, \is_array($data) ? $data : [], $found);
        }
        $detail = $data['detail'] ?? $data['errorMessages'][0] ?? $data['message'] ?? null;

        throw new Refusal($status, \is_string($detail) ? $detail : 'answered '.$status, self::wait($found), \is_string($data['code'] ?? null) ? $data['code'] : '');
    }

    /**
     * Writes an answer that may be large into a stream.
     *
     * @param list<string> $headers
     * @param resource     $into
     */
    public static function download(string $url, array $headers, $into): void
    {
        $stream = @fopen($url, 'r', false, stream_context_create(['http' => ['header' => [...$headers, 'User-Agent: Vatra-Importer'], 'timeout' => 60, 'ignore_errors' => true, 'follow_location' => 0]]));
        if (false === $stream) {
            throw new Refusal(0, 'does not answer');
        }
        $status = (int) (explode(' ', stream_get_meta_data($stream)['wrapper_data'][0] ?? '')[1] ?? 0);
        if (200 !== $status) {
            throw new Refusal($status, 'answered '.$status);
        }
        stream_copy_to_stream($stream, $into);
        if (stream_get_meta_data($stream)['timed_out']) {
            throw new Refusal(0, 'did not finish the answer');
        }
    }

    /** @param array<string, string> $headers */
    private static function wait(array $headers): int
    {
        if (isset($headers['retry-after'])) {
            return (int) $headers['retry-after'];
        }

        return '0' === ($headers['x-ratelimit-remaining'] ?? null) ? max(1, (int) ($headers['x-ratelimit-reset'] ?? 0) - time()) : 0;
    }
}

/**
 * An import takes long, and a short trouble on either side must not stop it.
 *
 * @param callable(): Answer $ask
 */
function patiently(string $who, callable $ask): Answer
{
    for ($failures = 0;; ++$failures) {
        try {
            return $ask();
        } catch (Refusal $refusal) {
            if (!$refusal->isTemporary() || $failures >= 8) {
                throw new Refusal($refusal->status, "$who: {$refusal->getMessage()}", $refusal->wait, $refusal->reason);
            }
            $wait = max($refusal->wait, min(60, 2 ** $failures));
            if ($wait > 5) {
                say("$who: {$refusal->getMessage()} ({$refusal->status}). Going on in $wait s.");
            }
            sleep($wait);
        }
    }
}
