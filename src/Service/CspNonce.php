<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

use Glpi\Security\ContentSecurityPolicy\NonceContext;

/**
 * Resolve the current GLPI CSP nonce across the legacy and current core APIs.
 *
 * GLPI 11/12 expose CspState to indicate whether CSP is enabled. GLPI 13 no
 * longer exposes that class: the core response listener always builds its
 * policy from NonceContext. Capability detection avoids depending on a class
 * removed from GLPI 13 while keeping older CSP-disabled instances unchanged.
 */
final class CspNonce
{
    /**
     * Resolve the nonce with injectable core capabilities for regression tests.
     *
     * @param bool     $hasLegacyCspState Whether CspState exists in the core.
     * @param callable $legacyCspEnabled  Returns the legacy CSP enabled state.
     * @param callable $nonceProvider     Returns the nonce from NonceContext.
     */
    public static function forCapabilities(
        bool $hasLegacyCspState,
        callable $legacyCspEnabled,
        callable $nonceProvider
    ): string {
        if ($hasLegacyCspState && !$legacyCspEnabled()) {
            return '';
        }

        $nonce = $nonceProvider();

        return is_string($nonce) ? $nonce : '';
    }

    /**
     * Get the current request nonce from the installed GLPI core.
     */
    public static function get(): string
    {
        if (!class_exists(NonceContext::class)) {
            return '';
        }

        // GLPI 13 removed this legacy API. Resolve it dynamically so static
        // analysis against GLPI 13 does not depend on a missing core class.
        $legacyCspStateClass = 'Glpi\\Security\\ContentSecurityPolicy\\CspState';
        $hasLegacyCspState = class_exists($legacyCspStateClass);

        return self::forCapabilities(
            $hasLegacyCspState,
            static fn(): bool => (bool) call_user_func([$legacyCspStateClass, 'isEnabled']),
            static fn(): string => NonceContext::getServiceInstance()->getNonce()
        );
    }
}
