<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas;

final class Paths
{
    public static function pluginDir(): string
    {
        if (defined('GLPI_PLUGINS_DIRECTORIES')) {
            foreach (GLPI_PLUGINS_DIRECTORIES as $dir) {
                $path = rtrim($dir, '/\\') . '/responsivas';
                if (is_dir($path)) {
                    return $path;
                }
            }
        }

        return dirname(__DIR__);
    }

    public static function webDir(): string
    {
        global $CFG_GLPI;
        return rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/plugins/responsivas';
    }

    public static function routeUrl(string $route = ''): string
    {
        $base = self::webDir();
        return $base . ($route !== '' ? '/' . ltrim($route, '/') : '');
    }

    /**
     * Return a language-aware URL slug for manual PDF forms.
     * The localized path also gives browser PDF tabs a translated fallback
     * title, because browsers may display the URL path rather than PDF metadata.
     */
    public static function manualFormSlug(string $form): string
    {
        if (!in_array($form, ['inspection', 'return'], true)) {
            throw new \InvalidArgumentException('Invalid manual form route.');
        }

        $language = strtolower(substr((string)($_SESSION['glpilanguage'] ?? ''), 0, 2));
        $slugs = [
            'inspection' => [
                'en' => 'inspection',
                'es' => 'inspeccion-visual',
                'fr' => 'inspection-visuelle',
                'de' => 'sichtpruefung',
                'it' => 'ispezione-visiva',
            ],
            'return' => [
                'en' => 'return',
                'es' => 'devolucion',
                'fr' => 'restitution',
                'de' => 'rueckgabe',
                'it' => 'restituzione',
            ],
        ];

        return $slugs[$form][$language] ?? $slugs[$form]['en'];
    }

    public static function filesDir(): string
    {
        if (defined('GLPI_PLUGIN_DOC_DIR')) {
            return rtrim(GLPI_PLUGIN_DOC_DIR, '/\\') . '/responsivas';
        }
        return GLPI_ROOT . '/files/_plugins/responsivas';
    }

    /**
     * Serialize logo publication and recovery across requests.
     *
     * The lock file is intentionally persistent: deleting it after unlock
     * would allow concurrent requests to lock different inodes.
     */
    public static function withLogoLock(callable $callback): mixed
    {
        $directory = self::filesDir();
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create the Responsivas logo directory.');
        }

        $lockPath = $directory . '/responsivas_logo.lock';
        if (is_link($lockPath)) {
            throw new \RuntimeException('The Responsivas logo lock must not be a symbolic link.');
        }

        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            throw new \RuntimeException('Could not open the Responsivas logo lock.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Could not acquire the Responsivas logo lock.');
            }

            return $callback();
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Resolve the published logo while the caller owns the shared logo lock.
     * This method must never be called outside withLogoLock()/withLogoFile().
     */
    private static function resolveLogoPathWhileLocked(): string
    {
        $directory = self::filesDir();
        $path = $directory . '/logo.png';

        if (is_link($path)) {
            throw new \\RuntimeException('The Responsivas logo path must not be a symbolic link.');
        }
        if (is_file($path)) {
            return $path;
        }

        // A crash may occur after moving the previous logo aside but
        // before publishing the replacement. Recover only while locked.
        $backups = glob($directory . '/responsivas_logo_backup_*') ?: [];
        $backups = array_values(array_filter(
            $backups,
            static fn(string $candidate): bool => is_file($candidate) && !is_link($candidate)
        ));
        usort(
            $backups,
            static fn(string $left, string $right): int => (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0)
        );

        if (isset($backups[0]) && !@rename($backups[0], $path)) {
            // Preserve the only recovery copy and report that the logo is
            // unavailable instead of allowing a resource/PDF request to 404.
            throw new \\RuntimeException('The previous Responsivas logo could not be recovered.');
        }

        return $path;
    }

    /**
     * Run a file operation while the logo lock remains held.
     *
     * The callback must finish opening/reading/processing the file before it
     * returns. Returning the path for use after the callback would reintroduce
     * the race with a concurrent logo replacement.
     *
     * @template TResult
     * @param callable(string): TResult $callback
     * @return TResult
     */
    public static function withLogoFile(callable $callback): mixed
    {
        return self::withLogoLock(static function () use ($callback): mixed {
            return $callback(self::resolveLogoPathWhileLocked());
        });
    }

    public static function logoPath(): string
    {
        return self::withLogoLock(
            static fn(): string => self::resolveLogoPathWhileLocked()
        );
    }

    public static function assetPath(string $file): string
    {
        $allowed = [
            'computer_general.png',
            'phone_general.png',
            'printer_general.png',
            'damage_icons/scratch.png',
            'damage_icons/impact.png',
            'damage_icons/wear.png',
            'damage_icons/missing.png',
        ];

        if (!in_array($file, $allowed, true)) {
            throw new \InvalidArgumentException(__('Invalid Responsivas asset.', 'responsivas'));
        }

        return self::pluginDir() . '/assets/schematics/' . $file;
    }

    public static function logoUrl(): string
    {
        return self::routeUrl('resource/logo');
    }
}
