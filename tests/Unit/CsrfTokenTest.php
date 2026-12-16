<?php

declare(strict_types=1);

use GlpiPlugin\Responsivas\Service\CsrfToken;
use PHPUnit\Framework\TestCase;

final class CsrfTokenTest extends TestCase
{
    public function testGlpi11GetsLegacyTokensAndPreservesStandaloneFlag(): void
    {
        $calls = [];
        $provider = static function (bool $standalone) use (&$calls): string {
            $calls[] = $standalone;
            return $standalone ? 'standalone-token' : 'shared-token';
        };

        self::assertSame('shared-token', CsrfToken::forVersion('11.0.14', $provider));
        self::assertSame('standalone-token', CsrfToken::forVersion('11.0.14', $provider, true));
        self::assertSame([false, true], $calls);
    }

    public function testGlpi12And13NeverInvokeTheLegacyTokenProvider(): void
    {
        $calls = 0;
        $provider = static function (bool $standalone) use (&$calls): string {
            $calls++;
            return 'must-not-be-generated';
        };

        foreach (['12.0.0', '12.99.9', '13.0.0', '13.99.9'] as $version) {
            self::assertSame('', CsrfToken::forVersion($version, $provider, true), $version);
        }

        self::assertSame(0, $calls, 'GLPI 12+ must rely on framework CSRF checks without creating legacy tokens.');
    }
}
