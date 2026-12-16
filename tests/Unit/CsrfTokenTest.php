<?php
declare(strict_types=1);

use GlpiPlugin\Responsivas\Service\CsrfToken;
use PHPUnit\Framework\TestCase;

final class CsrfTokenTest extends TestCase
{
    public function testGlpi11UsesTheLegacyTokenProvider(): void
    {
        $calls = 0;

        $token = CsrfToken::forVersion('11.0.15', static function () use (&$calls): string {
            $calls++;
            return 'legacy-token';
        });

        self::assertSame('legacy-token', $token);
        self::assertSame(1, $calls);
    }

    public function testGlpi12NeverCallsTheDeprecatedLegacyTokenProvider(): void
    {
        $calls = 0;

        $token = CsrfToken::forVersion('12.0.4', static function () use (&$calls): string {
            $calls++;
            return 'must-not-be-requested';
        });

        self::assertSame('', $token);
        self::assertSame(0, $calls);
    }

    public function testGlpi13NeverCallsTheRemovedLegacyTokenProvider(): void
    {
        $calls = 0;

        $token = CsrfToken::forVersion('13.0.0-dev', static function () use (&$calls): string {
            $calls++;
            return 'must-not-be-requested';
        });

        self::assertSame('', $token);
        self::assertSame(0, $calls);
    }
}
