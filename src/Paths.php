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
     * Open the persistent logo lock, including files created by another account.
     *
     * @return resource|false
     */
    private static function openLogoLockHandle(string $lockPath)
    {
        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            // A CLI install may create this file as root; flock() only needs read access.
            $handle = @fopen($lockPath, 'r');
        }

        return $handle;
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

        $handle = self::openLogoLockHandle($lockPath);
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
            throw new \RuntimeException('The Responsivas logo path must not be a symbolic link.');
        }
        $manifest = $directory . '/responsivas_logo_recovery.json';
        if (is_file($path)) {
            // A manifest with a still-published destination means publication
            // completed and cleanup was interrupted. Retire only its named backup.
            if (is_file($manifest) && !is_link($manifest)) {
                $raw = @file_get_contents($manifest);
                $metadata = is_string($raw) ? json_decode($raw, true) : null;
                $backupName = is_array($metadata) && is_string($metadata['backup'] ?? null)
                    ? $metadata['backup']
                    : '';
                if ($backupName !== '' && basename($backupName) === $backupName
                    && str_starts_with($backupName, 'responsivas_logo_backup_')) {
                    $backup = $directory . '/' . $backupName;
                    if (is_file($backup) && !is_link($backup)) {
                        @unlink($backup);
                    }
                }
                @unlink($manifest);
            }
            return $path;
        }

        // Recover only the backup explicitly recorded by the interrupted writer.
        // Orphaned backups are never selected by timestamps.
        if (is_file($manifest) && !is_link($manifest)) {
            $raw = @file_get_contents($manifest);
            $metadata = is_string($raw) ? json_decode($raw, true) : null;
            $backupName = is_array($metadata) && is_string($metadata['backup'] ?? null)
                ? $metadata['backup']
                : '';
            if ($backupName !== '' && basename($backupName) === $backupName
                && str_starts_with($backupName, 'responsivas_logo_backup_')) {
                $backup = $directory . '/' . $backupName;
                if (is_file($backup) && !is_link($backup) && !@rename($backup, $path)) {
                    throw new \RuntimeException('The previous Responsivas logo could not be recovered.');
                }
            }
            @unlink($manifest);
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

    /** Resolve path for a caller that already owns the logo lock. */
    public static function logoPathWhileLocked(): string
    {
        return self::resolveLogoPathWhileLocked();
    }

    /** Delete the current logo and recovery state under the shared lock. */
    public static function deleteLogo(): bool
    {
        return self::withLogoLock(static function (): bool {
            $directory = self::filesDir();
            $path = $directory . '/logo.png';
            $manifest = $directory . '/responsivas_logo_recovery.json';
            if (is_link($path) || is_link($manifest)) {
                throw new \RuntimeException('Responsivas logo paths must not be symbolic links.');
            }
            if (is_file($path) && !@unlink($path)) {
                return false;
            }
            if (is_file($manifest) && !@unlink($manifest)) {
                return false;
            }
            foreach (glob($directory . '/responsivas_logo_backup_*') ?: [] as $backup) {
                if (is_file($backup) && !is_link($backup) && !@unlink($backup)) {
                    return false;
                }
            }
            return true;
        });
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
