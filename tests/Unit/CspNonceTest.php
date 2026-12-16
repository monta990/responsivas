<?php

declare(strict_types=1);

use GlpiPlugin\Responsivas\Service\CspNonce;
use PHPUnit\Framework\TestCase;

final class CspNonceTest extends TestCase
{
    public function testMissingNonceContextReturnsEmptyWithoutCallingProvider(): void
    {
        $called = false;

        $nonce = CspNonce::resolve(false, null, static function () use (&$called): string {
            $called = true;
            return 'unexpected';
        });

        self::assertSame('', $nonce);
        self::assertFalse($called);
    }

    public function testGlpi11And12RespectDisabledCspState(): void
    {
        $called = false;

        $nonce = CspNonce::resolve(true, false, static function () use (&$called): string {
            $called = true;
            return 'unexpected';
        });

        self::assertSame('', $nonce);
        self::assertFalse($called);
    }

    public function testEnabledCspStateUsesCurrentRequestNonce(): void
    {
        self::assertSame(
            'request-nonce',
            CspNonce::resolve(true, true, static fn(): string => 'request-nonce'),
        );
    }

    public function testGlpi13WithoutCspStateStillUsesCurrentRequestNonce(): void
    {
        self::assertSame(
            'glpi13-request-nonce',
            CspNonce::resolve(true, null, static fn(): string => 'glpi13-request-nonce'),
        );
    }
}
