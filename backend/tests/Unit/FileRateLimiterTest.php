<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Shared\Clock;
use App\Infrastructure\Limit\FileRateLimiter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class FileRateLimiterTest extends TestCase
{
    private string $directory;
    private Clock $clock;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/vatra-limits-'.bin2hex(random_bytes(4));
        $this->clock = new class implements Clock {
            public float $time = 1800000000.0;

            public function now(): \DateTimeImmutable
            {
                return \DateTimeImmutable::createFromFormat('U.u', \sprintf('%.6F', $this->time)) ?: throw new \LogicException();
            }
        };
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory.'/*') ?: []);
        @rmdir($this->directory);
    }

    public function testWholeMinuteAtOnceAndThenAtAnEvenPace(): void
    {
        $limiter = new FileRateLimiter($this->directory, $this->clock, new NullLogger());
        $allowed = fn (string $who, int $tries): int => \count(array_filter(range(1, $tries), static fn (): bool => 0 === $limiter->take($who, 60)));

        self::assertSame(60, $allowed('a', 100));
        self::assertSame(1, $limiter->take('a', 60), 'Refused requests are not counted, so waiting helps.');
        self::assertSame(60, $allowed('b', 100), 'Everyone has their own count.');
        $this->clock->time += 10;
        self::assertSame(10, $allowed('a', 100));
        $this->clock->time += 3600;
        self::assertSame(60, $allowed('a', 100), 'Silence adds up to one minute only.');
        self::assertSame(0, $limiter->take('a', 0), 'No limit.');
    }

    public function testBrokenCounterStopsNobody(): void
    {
        $limiter = new FileRateLimiter('/proc/nowhere', $this->clock, new NullLogger());
        self::assertSame(0, $limiter->take('a', 1));
        self::assertSame(0, $limiter->take('a', 1));
    }
}
