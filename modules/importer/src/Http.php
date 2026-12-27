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
     * @param array<string, mixed>|null $body
     */
    public static function send(string $method, string $url, array $headers, ?array $body = null): Answer
    {
        $stream = @fopen($url, 'r', false, stream_context_create(['http' => [
            'method' => $method,
            'header' => [...$headers, 'Content-Type: application/json', 'User-Agent: Vatra-Importer'],
            'content' => null === $body ? '' : json_encode((object) $body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'timeout' => 30,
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
