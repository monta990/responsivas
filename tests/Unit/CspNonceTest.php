<?php
declare(strict_types=1);

use GlpiPlugin\Responsivas\Service\CspNonce;
use PHPUnit\Framework\TestCase;

final class CspNonceTest extends TestCase
{
    public function testGlpi11And12UseNonceContextWhenLegacyCspIsEnabled(): void
    {
        foreach (['11.0.15', '12.0.4'] as $glpiVersion) {
            $legacyStateCalls = 0;
            $nonceCalls = 0;

            $nonce = CspNonce::forCapabilities(
                true,
                static function () use (&$legacyStateCalls): bool {
                    $legacyStateCalls++;
                    return true;
                },
                static function () use (&$nonceCalls): string {
                    $nonceCalls++;
                    return 'request-nonce';
                }
            );

            self::assertSame('request-nonce', $nonce, 'GLPI ' . $glpiVersion);
            self::assertSame(1, $legacyStateCalls, 'GLPI ' . $glpiVersion);
            self::assertSame(1, $nonceCalls, 'GLPI ' . $glpiVersion);
        }
    }

    public function testLegacyCspDisabledReturnsNoNonce(): void
    {
        $nonceCalls = 0;

        $nonce = CspNonce::forCapabilities(
            true,
            static fn(): bool => false,
            static function () use (&$nonceCalls): string {
                $nonceCalls++;
                return 'must-not-be-requested';
            }
        );

        self::assertSame('', $nonce);
        self::assertSame(0, $nonceCalls);
    }

    public function testGlpi13UsesNonceContextWithoutCallingRemovedCspState(): void
    {
        $legacyStateCalls = 0;
        $nonceCalls = 0;

        // GLPI 13 removed CspState but retains NonceContext. The legacy state
        // callback must not run when that capability is absent.
        $nonce = CspNonce::forCapabilities(
            false,
            static function () use (&$legacyStateCalls): bool {
                $legacyStateCalls++;
                throw new LogicException('CspState must not be called on GLPI 13.');
            },
            static function () use (&$nonceCalls): string {
                $nonceCalls++;
                return 'glpi-13-request-nonce';
            }
        );

        self::assertSame('glpi-13-request-nonce', $nonce);
        self::assertSame(0, $legacyStateCalls);
        self::assertSame(1, $nonceCalls);
    }
}
