<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase
{
    public function testIsVersion7AndSortsByTime(): void
    {
        $early = Uuid::generate(new \DateTimeImmutable('2026-12-25 10:00:00.001'));
        $late = Uuid::generate(new \DateTimeImmutable('2026-12-25 10:00:00.002'));

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $early->value);
        self::assertLessThan($late->value, $early->value);
        self::assertSame((new \DateTimeImmutable('2026-12-25 10:00:00.001'))->format('Uv'), (string) hexdec(substr(str_replace('-', '', $early->value), 0, 12)));
    }

    public function testGarbageIsRejected(): void
    {
        $this->expectException(DomainError::class);
        Uuid::fromString("01900000-0000-7000-8000-000000000001\n");
    }
}
