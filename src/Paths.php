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

    public static function logoPath(): string
    {
        $directory = self::filesDir();
        $path = $directory . '/logo.png';
        $backups = glob($directory . '/responsivas_logo_backup_*') ?: [];

        // Recover a logo if the process stopped after moving the old file
        // aside but before installing the replacement.
        if (!is_file($path)) {
            $backups = array_values(array_filter(
                $backups,
                static fn(string $candidate): bool => is_file($candidate) && !is_link($candidate)
            ));
            usort(
                $backups,
                static fn(string $left, string $right): int => (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0)
            );
            if (isset($backups[0])) {
                if (!@rename($backups[0], $path) && @copy($backups[0], $path)) {
                    @unlink($backups[0]);
                }
            }
        }

        // A valid published logo takes precedence over stale recovery copies
        // left behind if the process stopped after installing the new file.
        if (is_file($path)) {
            foreach ($backups as $backup) {
                if (is_file($backup) && !is_link($backup)) {
                    @unlink($backup);
                }
            }
        }

        return $path;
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
