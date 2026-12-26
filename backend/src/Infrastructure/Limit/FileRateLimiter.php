<?php

declare(strict_types=1);

namespace App\Infrastructure\Limit;

use App\Application\Shared\Clock;
use App\Application\Shared\RateLimiter;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * One small file for each participant with one number in it: the moment up to which their requests are already counted.
 * Not in the database, because there every reading would become a writing. With several servers each counts on its own.
 */
final readonly class FileRateLimiter implements RateLimiter
{
    private const int MINUTE = 60;

    public function __construct(
        #[Autowire('%kernel.cache_dir%/limits')] private string $directory,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function take(string $who, int $perMinute): int
    {
        if (0 === $perMinute) {
            return 0;
        }
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0o770, true);
        }
        $file = @fopen($this->directory.'/'.hash('sha256', $who), 'c+');
        if (false === $file || !flock($file, \LOCK_EX)) {
            // A broken counter must not stop everyone's work.
            $this->logger->error('Requests are not limited: cannot write to {directory}.', ['directory' => $this->directory]);

            return 0;
        }

        $now = (float) $this->clock->now()->format('U.u');
        $counted = max($now, (float) stream_get_contents($file)) + self::MINUTE / $perMinute;
        $over = $counted - $now - self::MINUTE;
        if ($over <= 0.000001) {
            ftruncate($file, 0);
            rewind($file);
            fwrite($file, \sprintf('%.6F', $counted));
        }
        fclose($file); // Also releases the lock.

        return $over <= 0.000001 ? 0 : (int) ceil($over);
    }
}
