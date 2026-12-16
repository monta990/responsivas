<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

use Session;

/**
 * Provides legacy CSRF form tokens only for GLPI versions that still require them.
 *
 * GLPI 12+ protects state-changing controller requests in the framework using
 * request-origin signals. The legacy token API is deprecated in GLPI 12 and
 * removed in GLPI 13, so it must never be invoked on either version.
 */
final class CsrfToken
{
    /**
     * Resolve the token for a GLPI version using an injectable legacy provider.
     *
     * @param string   $glpiVersion          Installed GLPI version.
     * @param callable $legacyTokenProvider Provider for the GLPI 11 token API.
     */
    public static function forVersion(string $glpiVersion, callable $legacyTokenProvider): string
    {
        if (version_compare($glpiVersion, '12.0.0', '>=')) {
            return '';
        }

        $token = $legacyTokenProvider();

        return is_string($token) ? $token : '';
    }

    /**
     * Return a legacy token only when the installed GLPI version requires it.
     *
     * @param bool $rotate Generate a standalone token instead of reusing the
     *                     current request token. GLPI 11 User-tab forms need
     *                     one distinct token for each independently submitted form.
     */
    public static function get(bool $rotate = false): string
    {
        if (!defined('GLPI_VERSION')) {
            return '';
        }

        return self::forVersion(
            (string) GLPI_VERSION,
            static function () use ($rotate): string {
                $legacyTokenFactory = [Session::class, 'getNewCSRFToken'];
                if (!is_callable($legacyTokenFactory)) {
                    return '';
                }

                $token = call_user_func($legacyTokenFactory, $rotate);

                return is_string($token) ? $token : '';
            }
        );
    }
}
