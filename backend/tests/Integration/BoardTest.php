<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class BoardTest extends ApiTestCase
{
    public function testPageIsOpenToAllAndRunsOnlyOurScripts(): void
    {
        $response = $this->request('GET', '/');
        $page = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString("default-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
        self::assertStringNotContainsString('unsafe', (string) $response->headers->get('Content-Security-Policy'));
        self::assertSame(0, preg_match('#<script(?![^>]*\bsrc=)#', $page), 'A script inside the page would be blocked.');
        preg_match_all('#(?:src|href)="/(app/[^"]+)"#', $page, $files);
        self::assertNotEmpty($files[1]);
        foreach ($files[1] as $file) {
            self::assertFileExists(\dirname(__DIR__, 2).'/public/'.$file, 'The board has to be built again.');
        }
    }
}
