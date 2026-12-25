<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Layer boundaries are kept by a test, not by an agreement. */
final class LayersTest extends TestCase
{
    /** @param list<string> $allowed */
    #[DataProvider('layers')]
    public function testLayerDependsOnlyOnAllowed(string $layer, array $allowed): void
    {
        $checked = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2).'/src/'.$layer, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            ++$checked;
            foreach (\PhpToken::tokenize((string) file_get_contents($file->getPathname())) as $token) {
                if (!$token->is([\T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED])) {
                    continue;
                }
                $name = ltrim($token->text, '\\');
                if (!str_contains($name, '\\')) {
                    continue; // Built-in PHP classes and functions.
                }
                $ok = array_filter($allowed, static fn (string $prefix): bool => str_starts_with($name, $prefix));
                self::assertNotEmpty($ok, \sprintf('%s must not know about %s', $file->getFilename(), $name));
            }
        }
        self::assertGreaterThan(0, $checked);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function layers(): iterable
    {
        yield 'domain knows only itself' => ['Domain', ['App\Domain']];
        yield 'application knows the domain' => ['Application', ['App\Application', 'App\Domain']];
    }
}
