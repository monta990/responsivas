<?php

declare(strict_types=1);

namespace GlpiPlugin\Responsivas;

use Glpi\Security\ContentSecurityPolicy\CspState;
use Glpi\Security\ContentSecurityPolicy\NonceContext;

class Twig
{
    private static ?\Twig\Environment $env = null;

    public static function env(): \Twig\Environment
    {
        if (self::$env !== null) {
            return self::$env;
        }

        $tplDir   = Paths::pluginDir() . '/templates';
        $cacheDir = (defined('GLPI_CACHE_DIR') ? GLPI_CACHE_DIR : sys_get_temp_dir())
                  . '/responsivas_twig';

        $loader = new \Twig\Loader\FilesystemLoader($tplDir);

        self::$env = new \Twig\Environment($loader, [
            'cache'       => $cacheDir,
            'auto_reload' => true,
        ]);

        self::$env->addFunction(
            new \Twig\TwigFunction('trans', static fn(string $key, string $domain = 'responsivas') => __($key, $domain))
        );

        // Responsivas owns a separate Twig environment. Reuse the same request
        // nonce context as GLPI's Html::scriptBlock() when CSP is available.
        // The classes do not exist on older supported GLPI releases.
        self::$env->addFunction(new \Twig\TwigFunction('csp_nonce', static function (): string {
            if (!class_exists(CspState::class) || !class_exists(NonceContext::class)) {
                return '';
            }

            return CspState::isEnabled()
                ? NonceContext::getServiceInstance()->getNonce()
                : '';
        }));

        self::$env->addFilter(
            new \Twig\TwigFilter('trans', static fn(string $key, string $domain = 'responsivas') => __($key, $domain))
        );

        return self::$env;
    }
}
