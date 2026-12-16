<?php

declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

use Glpi\Security\ContentSecurityPolicy\CspState;
use Glpi\Security\ContentSecurityPolicy\NonceContext;

/**
 * Resolve the GLPI request CSP nonce across core API generations.
 *
 * GLPI 11/12 expose CspState to indicate whether CSP is enabled. GLPI 13
 * removed CspState and always builds the response policy around NonceContext.
 */
final class CspNonce
{
    /**
     * Resolve the nonce through an injectable provider for regression tests.
     *
     * A null CSP state means the core no longer exposes CspState (GLPI 13+).
     *
     * @param callable(): string $nonceProvider Current-request nonce provider.
     */
    public static function resolve(
        bool $nonceContextAvailable,
        ?bool $cspEnabled,
        callable $nonceProvider,
    ): string {
        if (!$nonceContextAvailable || $cspEnabled === false) {
            return '';
        }

        return (string) $nonceProvider();
    }

    public static function get(): string
    {
        $nonceContextAvailable = class_exists(NonceContext::class);
        if (!$nonceContextAvailable) {
            return '';
        }

        // GLPI 13 removed CspState; a missing state class means the current
        // response nonce is required by the framework's CSP listener.
        $cspEnabled = class_exists(CspState::class)
            ? (bool) call_user_func([CspState::class, 'isEnabled'])
            : null;

        return self::resolve(
            true,
            $cspEnabled,
            static fn(): string => NonceContext::getServiceInstance()->getNonce(),
        );
    }
}
