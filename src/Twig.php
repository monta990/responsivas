<?php

declare(strict_types=1);

namespace GlpiPlugin\Responsivas;

use GlpiPlugin\Responsivas\Service\CspNonce;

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

        // Responsivas owns a separate Twig environment. Resolve the nonce
        // through the adapter shared by GLPI 11, 12 and the GLPI 13 API.
        self::$env->addFunction(
            new \Twig\TwigFunction('csp_nonce', static fn(): string => CspNonce::get())
        );

        self::$env->addFilter(
            new \Twig\TwigFilter('trans', static fn(string $key, string $domain = 'responsivas') => __($key, $domain))
        );

        return self::$env;
    }
}
