<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Actor\Actor;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActorTest extends TestCase
{
    public function testNameIsTrimmedAndEmptyLabelIsUnknown(): void
    {
        $actor = $this->actor('  Łucja ', '  ');

        self::assertSame('Łucja', $actor->name());
        self::assertNull($actor->label());
        self::assertTrue($actor->isActive());
    }

    #[DataProvider('badNames')]
    public function testBadNameIsRejected(string $name): void
    {
        $this->expectException(DomainError::class);
        $this->actor($name, null);
    }

    /** @return iterable<string, array{string}> */
    public static function badNames(): iterable
    {
        yield 'empty' => ['   '];
        yield 'too long' => [str_repeat('ł', 121)];
    }

    private function actor(string $name, ?string $label): Actor
    {
        $now = new \DateTimeImmutable();

        return new Actor(Uuid::generate($now), $name, $label, $now);
    }
}
