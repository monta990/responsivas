<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

use GlpiPlugin\Responsivas\Paths;
use GlpiPlugin\Responsivas\Twig;
use GlpiPlugin\Responsivas\Utils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class ConfigService
{
    /**
     * Normalize configurable PDF font sizes while preserving fractional points.
     * Values are restricted to 6–72 pt and rounded to one decimal place, which
     * matches the precision offered by the configuration inputs.
     *
     * @return int|float Keep whole-number sizes as integers for backward compatibility.
     */
    private static function normalizeFontSize(mixed $value, mixed $fallback): int|float
    {
        $default = (is_scalar($fallback) && is_numeric($fallback) && is_finite((float)$fallback))
            ? (float)$fallback
            : 10.0;

        $number = (is_scalar($value) && is_numeric($value) && is_finite((float)$value))
            ? (float)$value
            : $default;

        $number = round(max(6.0, min(72.0, $number)), 1);

        return floor($number) === $number ? (int)$number : $number;
    }

    /** @return list<string> */
    private static function exportableKeys(): array
    {
        return [
            'timezone', 'check_updates', 'show_employee_number', 'show_qr', 'pdf_compression',
            'pdf_protection', 'watermark_text', 'watermark_opacity',
            'company_name', 'currency', 'testigo_1', 'testigo_2',
            'representante', 'cellphone_type_id',
            'pc_font_size', 'pc_titulo', 'pc_intro', 'pc_cuerpo',
            'pc_vida_util_factura', 'pc_vida_util_sin', 'pc_show_comodato_sigs',
            'pri_font_size', 'pri_titulo', 'pri_intro', 'pri_cuerpo',
            'pri_show_comodato_sigs',
            'pho_font_size', 'pho_titulo', 'pho_apertura', 'pho_clausulas',
            'pho_testigos', 'pho_vida_util_factura', 'pho_vida_util_sin',
            'email_subject', 'email_body', 'email_footer',
            'pc_footer_left_1', 'pc_footer_right_1', 'pc_footer_left_2', 'pc_footer_right_2',
            'pri_footer_left_1', 'pri_footer_right_1', 'pri_footer_left_2', 'pri_footer_right_2',
            'pho_footer_left_1', 'pho_footer_right_1', 'pho_footer_left_2', 'pho_footer_right_2',            'pc_enable_visual_inspection', 'pc_enable_return_form',
            'pri_enable_visual_inspection', 'pri_enable_return_form',
            'pho_enable_visual_inspection', 'pho_enable_return_form',
            'pc_inspection_title', 'pc_inspection_instructions', 'pc_return_title', 'pc_return_instructions',
            'pri_inspection_title', 'pri_inspection_instructions', 'pri_return_title', 'pri_return_instructions',
            'pho_inspection_title', 'pho_inspection_instructions', 'pho_return_title', 'pho_return_instructions',
            'pc_inspection_footer_left_1', 'pc_inspection_footer_right_1', 'pc_inspection_footer_left_2', 'pc_inspection_footer_right_2', 'pc_return_footer_left_1', 'pc_return_footer_right_1', 'pc_return_footer_left_2', 'pc_return_footer_right_2', 'pri_inspection_footer_left_1', 'pri_inspection_footer_right_1', 'pri_inspection_footer_left_2', 'pri_inspection_footer_right_2', 'pri_return_footer_left_1', 'pri_return_footer_right_1', 'pri_return_footer_left_2', 'pri_return_footer_right_2', 'pho_inspection_footer_left_1', 'pho_inspection_footer_right_1', 'pho_inspection_footer_left_2', 'pho_inspection_footer_right_2', 'pho_return_footer_left_1', 'pho_return_footer_right_1', 'pho_return_footer_left_2', 'pho_return_footer_right_2',

        ];
    }

    /**
     * Configuration keys that older releases escaped before persisting them.
     *
     * @return list<string>
     */
    public static function legacyHtmlEscapedTextKeys(): array
    {
        $keys = [
            'timezone', 'watermark_text', 'company_name', 'currency',
            'pc_titulo', 'pri_titulo', 'pho_titulo',
            'pc_inspection_title', 'pc_return_title',
            'pri_inspection_title', 'pri_return_title',
            'pho_inspection_title', 'pho_return_title',
            'email_subject',
        ];
        foreach (['pc', 'pri', 'pho'] as $type) {
            foreach (['left_1', 'right_1', 'left_2', 'right_2'] as $position) {
                $keys[] = "{$type}_footer_{$position}";
            }
        }
        return $keys;
    }

    /**
     * Build per-field fingerprints for text values written in canonical form.
     * Older plugin versions do not update these fingerprints, allowing an
     * upgrade after rollback to identify exactly which fields were rewritten.
     *
     * @param array<string, mixed> $config
     * @return array<string, string>
     */
    public static function hashLegacyTextValues(array $config): array
    {
        $hashes = [];
        foreach (self::legacyHtmlEscapedTextKeys() as $key) {
            if (isset($config[$key]) && is_string($config[$key])) {
                $hashes[$key] = hash('sha256', $config[$key]);
            }
        }
        return $hashes;
    }


    /**
     * Open a stable lock file, including files created by a CLI user that the
     * web-server account may read but cannot open for writing.
     *
     * @return resource|false
     */
    private static function openConfigurationLockHandle(string $lockPath)
    {
        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            // flock() only needs a readable handle; the lock file itself is never written.
            $handle = @fopen($lockPath, 'r');
        }

        return $handle;
    }

    /**
     * Serialize plugin configuration read/modify/write operations.
     *
     * Prefer the shared plugin document directory so multiple GLPI web nodes
     * using shared storage coordinate through the same lock. Fall back to the
     * host temp directory when optional plugin storage is unavailable; this
     * keeps ordinary configuration writes independent of logo availability.
     *
     * @template TResult
     * @param callable(): TResult $callback
     * @return TResult
     */
    public static function withConfigurationWriteLock(callable $callback): mixed
    {
        $instanceRoot = defined('GLPI_ROOT')
            ? (realpath(GLPI_ROOT) ?: (string)GLPI_ROOT)
            : __DIR__;
        $lockName = 'responsivas-config-' . substr(hash('sha256', $instanceRoot), 0, 24) . '.lock';
        $directories = [];

        try {
            $sharedDirectory = Paths::filesDir();
            if (is_dir($sharedDirectory) && is_writable($sharedDirectory)) {
                $directories[] = $sharedDirectory;
            }
        } catch (\Throwable) {
            // The plugin document directory is optional for configuration writes.
        }

        $temporaryDirectory = sys_get_temp_dir();
        if (is_dir($temporaryDirectory) && is_writable($temporaryDirectory)) {
            $directories[] = $temporaryDirectory;
        }

        foreach (array_unique($directories) as $directory) {
            $lockPath = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $lockName;
            if (is_link($lockPath)) {
                continue;
            }

            $handle = self::openConfigurationLockHandle($lockPath);
            if ($handle === false) {
                continue;
            }
            if (!@flock($handle, LOCK_EX)) {
                fclose($handle);
                continue;
            }

            try {
                return $callback();
            } finally {
                @flock($handle, LOCK_UN);
                fclose($handle);
            }
        }

        throw new \RuntimeException('Could not acquire the Responsivas configuration write lock.');
    }

    /**
     * Return pending legacy text keys, restricted to fields escaped by older writers.
     *
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private static function pendingLegacyTextKeys(array $config): array
    {
        $value = $config['config_text_storage_pending_keys'] ?? [];
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $keys = is_array($decoded) ? $decoded : [];
        } elseif (is_array($value)) {
            $keys = $value;
        } else {
            $keys = [];
        }
        return self::keysWithEntities(array_values(array_intersect(
            array_unique(array_filter($keys, 'is_string')),
            self::legacyHtmlEscapedTextKeys()
        )), $config);
    }

    /**
     * Keep only fields whose value would change if decoded.
     *
     * @param list<string> $keys
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private static function keysWithEntities(array $keys, array $config): array
    {
        return array_values(array_filter(
            $keys,
            static fn(string $key): bool => is_string($config[$key] ?? null)
                && html_entity_decode($config[$key], ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $config[$key]
        ));
    }

    /**
     * Build migration metadata after a configuration save.
     *
     * A pending field becomes canonical only when the raw submitted value differs
     * from the stored value and the value that will actually be persisted differs
     * as well. This avoids treating trim()/validation-only changes as an edit.
     *
     * Fingerprints are per-field, so storage version 2 remains active even while
     * unrelated fields are still waiting for an administrator's decision.
     *
     * @param array<string, mixed> $current
     * @param array<string, mixed> $values Normalized values that will be persisted.
     * @param array<string, mixed> $submitted Original, unnormalized request values.
     * @return array<string, string>
     */
    private static function buildLegacyTextStorageMetadata(array $current, array $values, array $submitted): array
    {
        $pendingKeys = self::pendingLegacyTextKeys($current);

        foreach ($pendingKeys as $key) {
            if (!array_key_exists($key, $submitted) || !array_key_exists($key, $values)) {
                continue;
            }

            $submittedValue = $submitted[$key];
            $currentValue = $current[$key] ?? null;
            $persistedValue = $values[$key];
            if (!is_string($submittedValue) || !is_string($currentValue) || !is_string($persistedValue)) {
                continue;
            }

            // The document-title editor expands stored literal backslash-n
            // sequences to real newlines before displaying the textarea. Compare
            // that editor representation without decoding HTML entities.
            $normalizeEditorValue = static function (string $value) use ($key): string {
                if (in_array($key, ['pc_titulo', 'pri_titulo', 'pho_titulo'], true)) {
                    $value = str_replace('\\n', "\n", $value);
                }
                return str_replace(["\r\n", "\r"], "\n", $value);
            };

            // Both checks matter: the raw value proves the administrator changed
            // the field, while the persisted value proves the change survives
            // normalization and will replace the ambiguous legacy content.
            if ($normalizeEditorValue($submittedValue) !== $normalizeEditorValue($currentValue)
                && $normalizeEditorValue($persistedValue) !== $normalizeEditorValue($currentValue)) {
                $pendingKeys = array_values(array_diff($pendingKeys, [$key]));
            }
        }

        $mergedValues = array_merge($current, $values);
        $canonicalHashes = self::hashLegacyTextValues($mergedValues);
        foreach ($pendingKeys as $key) {
            unset($canonicalHashes[$key]);
        }

        return [
            'config_text_storage_version' => (string)max(2, (int)($current['config_text_storage_version'] ?? 0)),
            'config_text_storage_pending_keys' => json_encode($pendingKeys, JSON_THROW_ON_ERROR),
            'config_text_storage_hashes' => json_encode($canonicalHashes, JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * Convert only fields explicitly flagged for administrator-confirmed migration.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function normalizePendingLegacyTextValues(array $config): array
    {
        $pendingKeys = self::pendingLegacyTextKeys($config);
        if ($pendingKeys === []) {
            return $config;
        }
        foreach ($pendingKeys as $key) {
            if (isset($config[$key]) && is_string($config[$key])) {
                $config[$key] = html_entity_decode($config[$key], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        $config['config_text_storage_version'] = '2';
        $config['config_text_storage_pending_keys'] = '[]';
        $config['config_text_storage_hashes'] = json_encode(self::hashLegacyTextValues($config), JSON_THROW_ON_ERROR);
        return $config;
    }


    /**
     * Build a minimal update for an administrator-confirmed legacy conversion.
     * Never rewrite unrelated settings from the configuration snapshot.
     *
     * Callers must hold withConfigurationWriteLock() while reading the
     * configuration and applying this patch.
     *
     * @param array<string, mixed> $config
     * @param list<string> $pendingKeys
     * @return array<string, mixed>
     */
    private static function buildLegacyTextConversionPatch(array $config, array $pendingKeys): array
    {
        $normalizedConfig = self::normalizePendingLegacyTextValues($config);
        $patchKeys = array_merge($pendingKeys, [
            'config_text_storage_version',
            'config_text_storage_pending_keys',
            'config_text_storage_hashes',
        ]);

        return array_intersect_key($normalizedConfig, array_flip($patchKeys));
    }

    /**
     * Normalize a PNG into a temporary file and replace the configured logo
     * only after the encoded result satisfies the common size limit.
     */
    private static function writePngLogo(mixed $image, int $maxBytes): bool
    {
        $directory = Paths::filesDir();
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            return false;
        }

        try {
            return Paths::withLogoLock(static function () use ($image, $maxBytes, $directory): bool {
                // Resolve path only after acquiring the publication lock.
                $destination = Paths::logoPathWhileLocked();
                $temporary = tempnam($directory, 'responsivas_logo_');
                if ($temporary === false) {
                    return false;
                }

                $backup = null;
                $published = false;
                try {
                    if (!@imagepng($image, $temporary)) {
                        return false;
                    }
                    clearstatcache(true, $temporary);
                    $size = filesize($temporary);
                    if ($size === false || $size > $maxBytes) {
                        return false;
                    }

                    // Windows rename() cannot reliably replace an existing file.
                    // Keep the whole transition under the same lock as readers.
                    if (is_file($destination)) {
                        $backup = tempnam($directory, 'responsivas_logo_backup_');
                        if ($backup === false) {
                            return false;
                        }
                        @unlink($backup);
                        // Publish recovery metadata before the destructive move.
                        // If the process stops after this point, readers can restore
                        // the exact backup named by the manifest.
                        $manifestPath = $directory . '/responsivas_logo_recovery.json';
                        $manifestTmp = tempnam($directory, 'responsivas_recovery_');
                        if ($manifestTmp === false
                            || file_put_contents($manifestTmp, json_encode(['backup' => basename($backup)], JSON_THROW_ON_ERROR), LOCK_EX) === false
                            || !@rename($manifestTmp, $manifestPath)) {
                            if ($manifestTmp !== false && is_file($manifestTmp)) {
                                @unlink($manifestTmp);
                            }
                            $backup = null;
                            return false;
                        }
                        if (!@rename($destination, $backup)) {
                            @unlink($manifestPath);
                            $backup = null;
                            return false;
                        }
                    }

                    if (!@rename($temporary, $destination)) {
                        if ($backup !== null && is_file($backup) && !is_file($destination)) {
                            if (@rename($backup, $destination)) {
                                $backup = null;
                                @unlink($directory . '/responsivas_logo_recovery.json');
                            }
                        }
                        return false;
                    }

                    $published = true;
                    @chmod($destination, 0644);
                    if ($backup !== null && is_file($backup)) {
                        // The new file is fully published. This writer owns
                        // this backup and may retire it while still locked.
                        @unlink($backup);
                        $backup = null;
                        @unlink($directory . '/responsivas_logo_recovery.json');
                    }

                    return true;
                } finally {
                    if (is_file($temporary)) {
                        @unlink($temporary);
                    }

                    // Never delete a backup merely because a destination exists.
                    // If publication or restoration failed, leave the last known
                    // good logo for logoPath() to recover on the next request.
                    if (!$published && $backup !== null && is_file($backup) && !is_file($destination)) {
                        @rename($backup, $destination);
                    }
                }
            });
        } catch (\RuntimeException) {
            return false;
        }
    }

    public static function export(): Response
    {
        \Session::checkLoginUser();
        \Session::checkRight(\Config::$rightname, UPDATE);
        $config = \Config::getConfigurationValues('plugin_responsivas');
        $data = [
            'format' => 'responsivas-config',
            'format_version' => 1,
            'text_storage_version' => 2,
            'text_storage_pending_keys' => self::pendingLegacyTextKeys($config),
            'plugin_version' => plugin_version_responsivas()['version'] ?? PLUGIN_RESPONSIVAS_VERSION,
            'exported_at' => gmdate('c'),
            'configuration' => [],
        ];

        foreach (self::exportableKeys() as $key) {
            if (array_key_exists($key, $config)) {
                $data['configuration'][$key] = $config[$key];
            }
        }

        $data['references'] = [];
        foreach (['testigo_1', 'testigo_2', 'representante'] as $key) {
            $id = (int)($config[$key] ?? 0);
            if ($id > 0) {
                $user = new \User();
                if ($user->getFromDB($id)) {
                    $data['references'][$key] = [
                        'id' => $id,
                        'name' => (string)($user->fields['name'] ?? ''),
                    ];
                }
            }
        }
        $phoneTypeId = (int)($config['cellphone_type_id'] ?? 0);
        if ($phoneTypeId > 0) {
            $phoneType = new \PhoneType();
            if ($phoneType->getFromDB($phoneTypeId)) {
                $data['references']['cellphone_type_id'] = [
                    'id' => $phoneTypeId,
                    'name' => (string)($phoneType->fields['name'] ?? ''),
                ];
            }
        }

        $logo = Paths::withLogoFile(static function (string $logoPath): ?string {
            if (!is_file($logoPath) || !is_readable($logoPath)) {
                return null;
            }

            $contents = file_get_contents($logoPath);
            return $contents !== false && strlen($contents) <= (700 * 1024)
                ? $contents
                : null;
        });
        if ($logo !== null) {
            $data['logo'] = [
                'mime' => 'image/png',
                'data' => base64_encode($logo),
            ];
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException(__('Could not create the configuration export.', 'responsivas'));
        }

        $filename = 'responsivas-config-' . date('Y-m-d_H-i-s') . '.json';
        return new Response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param array<string, mixed> $file */
    private static function importConfiguration(array $file): Response
    {
        $self = Paths::routeUrl('config');

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(__('Could not read the configuration file.', 'responsivas'), false, ERROR);
            return new RedirectResponse($self);
        }
        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > (2 * 1024 * 1024)) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(__('The configuration file is invalid or exceeds the maximum size of 2 MB.', 'responsivas'), false, ERROR);
            return new RedirectResponse($self);
        }

        $raw = file_get_contents($file['tmp_name']);
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data)
            || ($data['format'] ?? '') !== 'responsivas-config'
            || (int)($data['format_version'] ?? 0) !== 1
            || !is_array($data['configuration'] ?? null)
        ) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(__('The selected file is not a valid Responsivas configuration export.', 'responsivas'), false, ERROR);
            return new RedirectResponse($self);
        }

        return self::withConfigurationWriteLock(static function () use ($data, $self): Response {
        $current = \Config::getConfigurationValues('plugin_responsivas');
        $allowed = array_flip(self::exportableKeys());
        $values = [];
        $skipped = [];

        foreach ($data['configuration'] as $key => $value) {
            if (!isset($allowed[$key])) continue;
            if (in_array($key, [
                'check_updates','show_employee_number','show_qr','pdf_compression','pdf_protection',
                'pc_show_comodato_sigs','pri_show_comodato_sigs',
                'pc_enable_visual_inspection','pc_enable_return_form',
                'pri_enable_visual_inspection','pri_enable_return_form',
                'pho_enable_visual_inspection','pho_enable_return_form',
            ], true)) {
                $values[$key] = (bool)$value ? 1 : 0;
            } elseif (in_array($key, [
                'testigo_1','testigo_2','representante','cellphone_type_id',
                'watermark_opacity',
            ], true)) {
                $values[$key] = (int)$value;
            } else {
                $values[$key] = is_scalar($value) ? (string)$value : '';
            }
        }

        // Normalize only backups that identify a pre-1.6.12 exporter.
        // Unversioned third-party/hand-authored JSON is ambiguous: decoding it
        // could destroy intentional literal entity text such as "&amp;".
        $backupPluginVersion = is_string($data['plugin_version'] ?? null)
            ? trim($data['plugin_version'])
            : '';
        $validBackupPluginVersion = preg_match(
            '/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/D',
            $backupPluginVersion
        ) === 1;
        $isKnownLegacyBackup = $validBackupPluginVersion
            && version_compare($backupPluginVersion, '1.6.12', '<');
        $legacyTextWasLeftUnchanged = (int)($data['text_storage_version'] ?? 0) < 1
            && !$isKnownLegacyBackup;

        if ((int)($data['text_storage_version'] ?? 0) < 1 && $isKnownLegacyBackup) {
            foreach (self::legacyHtmlEscapedTextKeys() as $key) {
                if (isset($values[$key]) && is_string($values[$key])) {
                    $values[$key] = html_entity_decode(
                        $values[$key],
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    );
                }
            }
        }

        $importedLegacyTextKeys = array_values(array_intersect(array_keys($values), self::legacyHtmlEscapedTextKeys()));
        $pendingTextKeys = array_values(array_diff(self::pendingLegacyTextKeys($current), $importedLegacyTextKeys));
        $backupPendingValue = $data['text_storage_pending_keys'] ?? [];
        $backupPendingKeys = is_array($backupPendingValue) ? $backupPendingValue : [];
        $backupPendingKeys = array_values(array_intersect(array_unique(array_filter($backupPendingKeys, 'is_string')), $importedLegacyTextKeys));
        if ((int)($data['text_storage_version'] ?? 0) >= 2) {
            $pendingTextKeys = array_merge($pendingTextKeys, $backupPendingKeys);
        } elseif (!$isKnownLegacyBackup) {
            $pendingTextKeys = array_merge($pendingTextKeys, $importedLegacyTextKeys);
        }
        $pendingTextKeys = array_values(array_unique($pendingTextKeys));
        $pendingTextKeys = self::keysWithEntities($pendingTextKeys, array_merge($current, $values));

        global $DB;
        foreach (['testigo_1','testigo_2','representante'] as $key) {
            if (!empty($values[$key])) {
                $u = new \User();
                if (!$u->getFromDB((int)$values[$key])) {
                    $name = (string)($data['references'][$key]['name'] ?? '');
                    $resolved = 0;
                    if ($name !== '') {
                        $row = $DB->request([
                            'FROM' => 'glpi_users',
                            'WHERE' => ['name' => $name],
                            'LIMIT' => 1,
                        ])->current();
                        $resolved = (int)($row['id'] ?? 0);
                    }
                    if ($resolved > 0) {
                        $values[$key] = $resolved;
                    } else {
                        $values[$key] = (int)($current[$key] ?? 0);
                        $skipped[] = $key;
                    }
                }
            }
        }

        if (!empty($values['cellphone_type_id'])) {
            $phoneType = new \PhoneType();
            if (!$phoneType->getFromDB((int)$values['cellphone_type_id'])) {
                $name = (string)($data['references']['cellphone_type_id']['name'] ?? '');
                $resolved = 0;
                if ($name !== '') {
                    $row = $DB->request([
                        'FROM' => 'glpi_phonetypes',
                        'WHERE' => ['name' => $name],
                        'LIMIT' => 1,
                    ])->current();
                    $resolved = (int)($row['id'] ?? 0);
                }
                if ($resolved > 0) {
                    $values['cellphone_type_id'] = $resolved;
                } else {
                    $values['cellphone_type_id'] = (int)($current['cellphone_type_id'] ?? 0);
                    $skipped[] = 'cellphone_type_id';
                }
            }
        }

        $values['pc_font_size'] = self::normalizeFontSize(
            $values['pc_font_size'] ?? ($current['pc_font_size'] ?? 10),
            $current['pc_font_size'] ?? 10
        );
        $values['pri_font_size'] = self::normalizeFontSize(
            $values['pri_font_size'] ?? ($current['pri_font_size'] ?? 10),
            $current['pri_font_size'] ?? 10
        );
        $values['pho_font_size'] = self::normalizeFontSize(
            $values['pho_font_size'] ?? ($current['pho_font_size'] ?? 9),
            $current['pho_font_size'] ?? 9
        );
        $values['watermark_opacity'] = max(5, min(100, (int)($values['watermark_opacity'] ?? ($current['watermark_opacity'] ?? 25))));

        if (isset($values['timezone']) && !in_array($values['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            $values['timezone'] = $current['timezone'] ?? 'America/Hermosillo';
            $skipped[] = 'timezone';
        }

        foreach (['company_name','currency','watermark_text','pc_titulo','email_subject'] as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = mb_substr(trim($values[$key]), 0, $key === 'watermark_text' ? 40 : 1000);
            }
        }
        foreach ([
            'pc_intro','pc_cuerpo','pc_vida_util_factura','pc_vida_util_sin',
            'pri_intro','pri_cuerpo','pho_apertura','pho_clausulas','pho_testigos',
            'pho_vida_util_factura','pho_vida_util_sin','email_body','email_footer',
        ] as $key) {
            if (array_key_exists($key, $values)) $values[$key] = trim($values[$key]);
        }
        foreach (['pc','pri','pho'] as $type) {
            foreach (['left_1','right_1','left_2','right_2'] as $pos) {
                $key = "{$type}_footer_{$pos}";
                if (array_key_exists($key, $values)) $values[$key] = trim($values[$key]);
            }
        }

        $mergedValues = array_merge($current, $values);
        $pendingTextKeys = self::keysWithEntities($pendingTextKeys, $mergedValues);
        $canonicalHashes = self::hashLegacyTextValues($mergedValues);
        foreach ($pendingTextKeys as $key) {
            unset($canonicalHashes[$key]);
        }
        // Version 2 describes per-field fingerprints, not an absence of pending fields.
        $values['config_text_storage_version'] = (string)max(2, (int)($current['config_text_storage_version'] ?? 0));
        $values['config_text_storage_pending_keys'] = json_encode($pendingTextKeys, JSON_THROW_ON_ERROR);
        $values['config_text_storage_hashes'] = json_encode($canonicalHashes, JSON_THROW_ON_ERROR);

        \Config::setConfigurationValues('plugin_responsivas', $values);

        $logoImported = false;
        if (is_array($data['logo'] ?? null) && isset($data['logo']['data'])) {
            $mime = (string)($data['logo']['mime'] ?? '');
            $decoded = base64_decode((string)$data['logo']['data'], true);
            if ($decoded !== false && $mime === 'image/png' && strlen($decoded) <= (700 * 1024)) {
                $img = @imagecreatefromstring($decoded);
                if ($img !== false) {
                    imagealphablending($img, false);
                    imagesavealpha($img, true);
                    $logoImported = self::writePngLogo($img, 700 * 1024);
                    unset($img);
                    if (!$logoImported) {
                        $skipped[] = 'logo';
                    }
                } else {
                    $skipped[] = 'logo';
                }
            } else {
                $skipped[] = 'logo';
            }
        }

        $message = __('Configuration imported successfully.', 'responsivas');
        if ($legacyTextWasLeftUnchanged) {
            $message .= ' ' . __('Some backup text fields have ambiguous encoding and were imported unchanged. Review the fields before generating documents; use the explicit legacy-text conversion only when you know they were saved by a pre-1.6.12 writer.', 'responsivas');
        }
        if ($logoImported) $message .= ' ' . __('Logo imported successfully.', 'responsivas');
        if ($skipped !== []) {
            $message .= ' ' . sprintf(
                __('Some values were skipped because they are not valid in this GLPI installation: %s.', 'responsivas'),
                implode(', ', array_unique($skipped))
            );
        }

        \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect($message, false, INFO);
        return new RedirectResponse($self);
        });
    }

    /** @param array<string, mixed> $config */
    private static function dropdownUser(string $name, array $config): void
    {
        \User::dropdown([
            'name' => $name,
            'value' => $config[$name] ?? 0,
            'right' => 'all',
            'active' => 1,
        ]);
    }

    public static function handle(): Response
    {
        \Session::checkLoginUser();
        \Session::checkRight(\Config::$rightname, UPDATE);

        $self = Paths::routeUrl('config');
        $config = \Config::getConfigurationValues('plugin_responsivas');

/* =====================================================
 * Runtime constants
 * ===================================================== */
$maxSize     = 500 * 1024;
$allowedMime = ['image/png', 'image/jpeg'];
$latestReleaseVersion = UpdateChecker::latest((int)($config['check_updates'] ?? 1) === 1);
$currentPluginVersion  = plugin_version_responsivas()['version'] ?? PLUGIN_RESPONSIVAS_VERSION;
$updateAvailable       = $latestReleaseVersion !== null && version_compare($latestReleaseVersion, $currentPluginVersion, '>');

/* =====================================================
 * POST: export/import configuration
 * ===================================================== */
if (isset($_POST['import_config'])) {
    return self::importConfiguration($_FILES['config_file'] ?? []);
}

/* =====================================================
 * POST: administrator-confirmed legacy text conversion
 * ===================================================== */
if (isset($_POST['normalize_legacy_text'])) {
    if (!isset($_POST['confirm_legacy_text_migration'])) {
        \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
            __('Confirm that these settings were saved by a pre-1.6.12 writer before converting legacy text.', 'responsivas'),
            false,
            ERROR
        );
        return new RedirectResponse($self);
    }
    return self::withConfigurationWriteLock(static function () use ($self): RedirectResponse {
        // Read and write under the same lock used by configuration saves/imports
        // so the fingerprints cannot be built from a stale concurrent snapshot.
        $currentConfig = \Config::getConfigurationValues('plugin_responsivas');
        $pendingTextKeys = self::pendingLegacyTextKeys($currentConfig);
        if ($pendingTextKeys === []) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
                __('There are no pending legacy text fields to convert.', 'responsivas'), false, INFO
            );
            return new RedirectResponse($self);
        }

        $conversionPatch = self::buildLegacyTextConversionPatch($currentConfig, $pendingTextKeys);
        \Config::setConfigurationValues('plugin_responsivas', $conversionPatch);
        \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
            sprintf(__('Converted %d legacy text field(s).', 'responsivas'), count($pendingTextKeys)),
            false,
            INFO
        );
        return new RedirectResponse($self);
    });
}

/* =====================================================
 * POST: delete logo
 * ===================================================== */
if (isset($_POST['delete_logo'])) {

    if (!\Session::haveRight(\Config::$rightname, UPDATE)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }

    if (!Paths::deleteLogo()) {
        \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
            __('Could not delete the logo.', 'responsivas'),
            false,
            ERROR
        );
        return new \Symfony\Component\HttpFoundation\RedirectResponse($self);
    }

    \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
        __('Logo deleted successfully.', 'responsivas'),
        false,
        INFO
    );
    return new \Symfony\Component\HttpFoundation\RedirectResponse($self);
}

/* =====================================================
 * POST: save configuration
 * ===================================================== */
if (isset($_POST['update'])) {

    $values = [
        'timezone'             => (function () {
            $tz = trim((string)($_POST['timezone'] ?? ''));
            return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'America/Hermosillo';
        })(),
        'check_updates'        => isset($_POST['check_updates']) ? 1 : 0,
        'show_employee_number' => isset($_POST['show_employee_number']),
        'show_qr'              => isset($_POST['show_qr']),
        'pdf_compression'      => isset($_POST['pdf_compression'])      ? 1 : 0,
        'pdf_protection'       => isset($_POST['pdf_protection'])       ? 1 : 0,
        'watermark_text'       => mb_substr(trim($_POST['watermark_text'] ?? ''), 0, 40),
        'watermark_opacity'    => max(5, min(100, (int)($_POST['watermark_opacity'] ?? 25))),
        'company_name'         => trim($_POST['company_name'] ?? ''),
        'currency'             => trim($_POST['currency']      ?? ''),
        'testigo_1'            => (int)($_POST['testigo_1']       ?? 0),
        'testigo_2'            => (int)($_POST['testigo_2']       ?? 0),
        'representante'        => (int)($_POST['representante']   ?? 0),
        'cellphone_type_id'    => (int)($_POST['cellphone_type_id'] ?? 0),

        'pc_font_size'          => self::normalizeFontSize($_POST['pc_font_size'] ?? ($config['pc_font_size'] ?? 10), $config['pc_font_size'] ?? 10),
        'pc_titulo'             => trim($_POST['pc_titulo']  ?? ''),
        'pc_intro'              => trim($_POST['pc_intro']   ?? ''),
        'pc_cuerpo'             => trim($_POST['pc_cuerpo']  ?? ''),
        'pc_vida_util_factura'  => trim($_POST['pc_vida_util_factura'] ?? ''),
        'pc_vida_util_sin'      => trim($_POST['pc_vida_util_sin'] ?? ''),
        'pc_show_comodato_sigs' => isset($_POST['pc_show_comodato_sigs']) ? 1 : 0,

        'pri_font_size'          => self::normalizeFontSize($_POST['pri_font_size'] ?? ($config['pri_font_size'] ?? 10), $config['pri_font_size'] ?? 10),
        'pri_titulo'             => trim($_POST['pri_titulo']  ?? ''),
        'pri_intro'              => trim($_POST['pri_intro']   ?? ''),
        'pri_cuerpo'             => trim($_POST['pri_cuerpo']  ?? ''),
        'pri_show_comodato_sigs' => isset($_POST['pri_show_comodato_sigs']) ? 1 : 0,

        'pho_font_size'           => self::normalizeFontSize($_POST['pho_font_size'] ?? ($config['pho_font_size'] ?? 9), $config['pho_font_size'] ?? 9),
        'pho_titulo'              => trim($_POST['pho_titulo']           ?? ''),
        'pho_apertura'            => trim($_POST['pho_apertura']          ?? ''),
        'pho_clausulas'           => trim($_POST['pho_clausulas']         ?? ''),
        'pho_testigos'            => trim($_POST['pho_testigos']          ?? ''),
        'pho_vida_util_factura'   => trim($_POST['pho_vida_util_factura'] ?? ''),
        'pho_vida_util_sin'       => trim($_POST['pho_vida_util_sin']     ?? ''),
        'pc_enable_visual_inspection'  => isset($_POST['pc_enable_visual_inspection']) ? 1 : 0,
        'pc_enable_return_form'        => isset($_POST['pc_enable_return_form']) ? 1 : 0,
        'pri_enable_visual_inspection' => isset($_POST['pri_enable_visual_inspection']) ? 1 : 0,
        'pri_enable_return_form'       => isset($_POST['pri_enable_return_form']) ? 1 : 0,
        'pho_enable_visual_inspection' => isset($_POST['pho_enable_visual_inspection']) ? 1 : 0,
        'pho_enable_return_form'       => isset($_POST['pho_enable_return_form']) ? 1 : 0,
        'pc_inspection_title'        => trim($_POST['pc_inspection_title'] ?? ''),
        'pc_inspection_instructions' => trim($_POST['pc_inspection_instructions'] ?? ''),
        'pc_return_title'            => trim($_POST['pc_return_title'] ?? ''),
        'pc_return_instructions'     => trim($_POST['pc_return_instructions'] ?? ''),
        'pri_inspection_title'        => trim($_POST['pri_inspection_title'] ?? ''),
        'pri_inspection_instructions' => trim($_POST['pri_inspection_instructions'] ?? ''),
        'pri_return_title'            => trim($_POST['pri_return_title'] ?? ''),
        'pri_return_instructions'     => trim($_POST['pri_return_instructions'] ?? ''),
        'pho_inspection_title'        => trim($_POST['pho_inspection_title'] ?? ''),
        'pho_inspection_instructions' => trim($_POST['pho_inspection_instructions'] ?? ''),
        'pho_return_title'            => trim($_POST['pho_return_title'] ?? ''),
        'pho_return_instructions'     => trim($_POST['pho_return_instructions'] ?? ''),
        'pc_inspection_footer_left_1' => trim($_POST['pc_inspection_footer_left_1'] ?? ''),
        'pc_inspection_footer_right_1' => trim($_POST['pc_inspection_footer_right_1'] ?? ''),
        'pc_inspection_footer_left_2' => trim($_POST['pc_inspection_footer_left_2'] ?? ''),
        'pc_inspection_footer_right_2' => trim($_POST['pc_inspection_footer_right_2'] ?? ''),
        'pc_return_footer_left_1' => trim($_POST['pc_return_footer_left_1'] ?? ''),
        'pc_return_footer_right_1' => trim($_POST['pc_return_footer_right_1'] ?? ''),
        'pc_return_footer_left_2' => trim($_POST['pc_return_footer_left_2'] ?? ''),
        'pc_return_footer_right_2' => trim($_POST['pc_return_footer_right_2'] ?? ''),
        'pri_inspection_footer_left_1' => trim($_POST['pri_inspection_footer_left_1'] ?? ''),
        'pri_inspection_footer_right_1' => trim($_POST['pri_inspection_footer_right_1'] ?? ''),
        'pri_inspection_footer_left_2' => trim($_POST['pri_inspection_footer_left_2'] ?? ''),
        'pri_inspection_footer_right_2' => trim($_POST['pri_inspection_footer_right_2'] ?? ''),
        'pri_return_footer_left_1' => trim($_POST['pri_return_footer_left_1'] ?? ''),
        'pri_return_footer_right_1' => trim($_POST['pri_return_footer_right_1'] ?? ''),
        'pri_return_footer_left_2' => trim($_POST['pri_return_footer_left_2'] ?? ''),
        'pri_return_footer_right_2' => trim($_POST['pri_return_footer_right_2'] ?? ''),
        'pho_inspection_footer_left_1' => trim($_POST['pho_inspection_footer_left_1'] ?? ''),
        'pho_inspection_footer_right_1' => trim($_POST['pho_inspection_footer_right_1'] ?? ''),
        'pho_inspection_footer_left_2' => trim($_POST['pho_inspection_footer_left_2'] ?? ''),
        'pho_inspection_footer_right_2' => trim($_POST['pho_inspection_footer_right_2'] ?? ''),
        'pho_return_footer_left_1' => trim($_POST['pho_return_footer_left_1'] ?? ''),
        'pho_return_footer_right_1' => trim($_POST['pho_return_footer_right_1'] ?? ''),
        'pho_return_footer_left_2' => trim($_POST['pho_return_footer_left_2'] ?? ''),
        'pho_return_footer_right_2' => trim($_POST['pho_return_footer_right_2'] ?? ''),



        'email_subject' => trim($_POST['email_subject'] ?? ''),
        'email_body'    => trim($_POST['email_body']   ?? ''),
        'email_footer'  => trim($_POST['email_footer'] ?? ''),
    ];

    foreach (['pc', 'pri', 'pho'] as $type) {
        foreach (['left_1', 'right_1', 'left_2', 'right_2'] as $pos) {
            $key = "{$type}_footer_{$pos}";
            $values[$key] = (string)($_POST[$key] ?? '');
        }
    }

    self::withConfigurationWriteLock(static function () use ($values): void {
        $existingConfig = \Config::getConfigurationValues('plugin_responsivas');
        $valuesWithMetadata = array_merge(
            $values,
            self::buildLegacyTextStorageMetadata($existingConfig, $values, $_POST)
        );

        \Config::setConfigurationValues('plugin_responsivas', $valuesWithMetadata);
    });
    $logo_uploaded = false;

    if (isset($_FILES['logo']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {

        $tmpFile = $_FILES['logo']['tmp_name'];
        $size    = $_FILES['logo']['size'];
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($tmpFile);

        if ($size > $maxSize) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
                __('The file exceeds the maximum allowed size (500 KB).', 'responsivas'),
                false, ERROR
            );
        } elseif (!in_array($mime, $allowedMime, true)) {
            \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
                __('Format not allowed. PNG or JPG only.', 'responsivas'),
                false, ERROR
            );
        } else {
            $imageInfo = @getimagesize($tmpFile);
            $maxDimension = 4096;
            $maxPixels = 12_000_000;
            $validDimensions = is_array($imageInfo)
                
                && (int)$imageInfo[0] <= $maxDimension
                && (int)$imageInfo[1] <= $maxDimension
                && ((int)$imageInfo[0] * (int)$imageInfo[1]) <= $maxPixels;

            if (!$validDimensions) {
                \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
                    __('The image dimensions exceed the allowed limit (4096 × 4096 pixels and 12 megapixels).', 'responsivas'),
                    false, ERROR
                );
            } else {
            $imageWritten = false;
            if ($mime === 'image/jpeg') {
                $img = @imagecreatefromjpeg($tmpFile);
                $errorMessage = __('Error processing JPG image', 'responsivas');
            } else {
                $img = @imagecreatefrompng($tmpFile);
                $errorMessage = __('Error processing PNG image', 'responsivas');
                // Preserve the alpha channel from transparent PNG logos.
                if ($img !== false) {
                    imagealphablending($img, false);
                    imagesavealpha($img, true);
                }
            }

            // Normalize uploads to PNG and retain the same 700 KB persisted-file limit.
            if ($img !== false && self::writePngLogo($img, 700 * 1024)) {
                unset($img);
                $imageWritten = true;
            } else {
                if ($img !== false) {
                    unset($img);
                }
                \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect($errorMessage, false, ERROR);
            }
            if ($imageWritten) {
                \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
                    __('Logo updated successfully.', 'responsivas'), false, INFO
                );
                $logo_uploaded = true;
            }
            }
        }
    }

    if (!$logo_uploaded) {
        \GlpiPlugin\Responsivas\Utils::addMessageAfterRedirect(
            __('Configuration saved successfully.', 'responsivas'), false, INFO
        );
    }

    return new \Symfony\Component\HttpFoundation\RedirectResponse($self);
}

/* =====================================================
 * Render page
 * ===================================================== */
ob_start();
\Html::header(
    __('Responsivas', 'responsivas'),
    Paths::routeUrl('config'),
    'config',
    'plugins',
    'responsivas'
);

try {
    [$hasLogo, $logoSizeKB, $logoWidth, $logoHeight] = Paths::withLogoFile(
        static function (string $path): array {
            if (!is_file($path) || !is_readable($path)) {
                return [false, 0.0, 0, 0];
            }
            $size = filesize($path);
            $dimensions = @getimagesize($path);
            if ($size === false || $dimensions === false) {
                return [false, 0.0, 0, 0];
            }
            return [true, round($size / 1024, 2), (int)$dimensions[0], (int)$dimensions[1]];
        }
    );
} catch (\RuntimeException $e) {
    // The logo is optional. A read-only files directory must not block settings.
    \Toolbox::logInFile('responsivas', '[config-logo] ' . $e->getMessage() . "\n");
    [$hasLogo, $logoSizeKB, $logoWidth, $logoHeight] = [false, 0.0, 0, 0];
}

ob_start(); self::dropdownUser('testigo_1',    $config); $widget_testigo1      = ob_get_clean();
ob_start(); self::dropdownUser('testigo_2',    $config); $widget_testigo2      = ob_get_clean();
ob_start(); self::dropdownUser('representante',$config); $widget_representante = ob_get_clean();

ob_start();
\Dropdown::show('PhoneType', [
    'name'  => 'cellphone_type_id',
    'value' => (int)($config['cellphone_type_id'] ?? 0),
    'width' => '100%',
]);
$widget_phone_type = ob_get_clean();

$markdown = static function (string $v): string {
    $v = str_replace('\\n', "\n", $v);
    $v = preg_replace('/<strong>(.*?)<\/strong>/i', '**$1**', $v);
    $v = preg_replace('/<em>(.*?)<\/em>/i', '*$1*', $v);
    $v = preg_replace('/<u>(.*?)<\/u>/i', '__$1__', $v);
    $v = preg_replace('/<span\s+style=["\']font-weight\s*:\s*bold["\']>(.*?)<\/span>/i', '**$1**', $v);
    $v = preg_replace('/<span\s+style=["\']font-style\s*:\s*italic["\']>(.*?)<\/span>/i', '*$1*', $v);
    $v = preg_replace('/<span\s+style=["\']text-decoration\s*:\s*underline["\']>(.*?)<\/span>/i', '__$1__', $v);
    return $v;
};
$nv = static fn (string $v): string => strip_tags($markdown($v));

$core_cfg         = \Config::getConfigurationValues('core');
$mail_ok          = ($core_cfg['use_notifications'] ?? 0) == 1 && ($core_cfg['notifications_mailing'] ?? 0) == 1;
$has_email_config = !empty(trim($config['email_subject'] ?? '')) && !empty(trim($config['email_body'] ?? ''));
$web              = Paths::webDir();

echo Twig::env()->render('config/page.html.twig', [
    'self'                 => $self,
    'export_action'        => Paths::routeUrl('config/export'),
    'config'               => $config,
    'legacy_text_migration_pending' => self::pendingLegacyTextKeys($config) !== [],
    'legacy_text_migration_pending_count' => count(self::pendingLegacyTextKeys($config)),
    'legacy_text_migration_pending_fields' => self::pendingLegacyTextKeys($config),
    'currentPluginVersion' => $currentPluginVersion,
    'latestReleaseVersion' => $latestReleaseVersion,
    'updateAvailable'      => $updateAvailable,
    'updateChecksEnabled'  => (int)($config['check_updates'] ?? 1) === 1,
    'has_logo'             => $hasLogo,
    'logo_url'             => Paths::logoUrl(),
    'logo_url_cached'      => Paths::logoUrl() . '?t=' . time(),
    'logo_width'           => $logoWidth,
    'logo_height'          => $logoHeight,
    'logo_size_kb'         => $logoSizeKB,
    'timezone_list'        => \DateTimeZone::listIdentifiers(),
    // TCPDF 6.x in GLPI 11 exposes a compression toggle; tc-lib-pdf in GLPI 12
    // compresses internally and does not support disabling it.
    'pdf_compression_supported' => version_compare((string) GLPI_VERSION, '12.0.0', '<'),
    'pdf_font'             => \Config::getConfigurationValue('core', 'pdffont'),
    'mail_ok'              => $mail_ok,
    'has_email_config'     => $has_email_config,
    'csrf_token'           => CsrfToken::get(),
    'test_action'          => Paths::routeUrl('mail'),
    'test_csrf_token'      => CsrfToken::get(),
    'widget_testigo1'      => $widget_testigo1,
    'widget_testigo2'      => $widget_testigo2,
    'widget_representante' => $widget_representante,
    'widget_phone_type'    => $widget_phone_type,
    'preview_pc'           => Paths::routeUrl('preview?type=pc'),
    'preview_pc_inspection'       => Paths::routeUrl('preview?type=manual_pc_inspection'),
    'preview_pc_return'           => Paths::routeUrl('preview?type=manual_pc_return'),
    'preview_pri_inspection'      => Paths::routeUrl('preview?type=manual_pri_inspection'),
    'preview_pri_return'          => Paths::routeUrl('preview?type=manual_pri_return'),
    'preview_pho_inspection'      => Paths::routeUrl('preview?type=manual_pho_inspection'),
    'preview_pho_return'          => Paths::routeUrl('preview?type=manual_pho_return'),

    'preview_pri'          => Paths::routeUrl('preview?type=pri'),
    'preview_pho'          => Paths::routeUrl('preview?type=pho'),
    'pc_titulo_v'             => $markdown($config['pc_titulo']            ?? 'CARTA RESPONSIVA DE ACTIVO ASIGNADO'),
    'pc_intro_v'              => $nv($config['pc_intro']             ?? ''),
    'pc_cuerpo_v'             => $nv($config['pc_cuerpo']            ?? ''),
    'pc_vida_util_factura_v'  => $nv($config['pc_vida_util_factura'] ?? ''),
    'pc_vida_util_sin_v'      => $nv($config['pc_vida_util_sin']     ?? ''),
    'pri_titulo_v'            => $markdown($config['pri_titulo']           ?? 'CARTA RESPONSIVA DE ACTIVO ASIGNADO'),
    'pri_intro_v'             => $nv($config['pri_intro']            ?? ''),
    'pri_cuerpo_v'            => $nv($config['pri_cuerpo']           ?? ''),
    'pho_titulo_v'            => $markdown($config['pho_titulo']           ?? 'CONTRATO DE COMODATO'),
    'pho_apertura_v'          => $nv($config['pho_apertura']         ?? ''),
    'pho_clausulas_v'         => $nv($config['pho_clausulas']        ?? ''),
    'pho_testigos_v'          => $nv($config['pho_testigos']         ?? ''),
    'pho_vida_util_factura_v' => $nv($config['pho_vida_util_factura'] ?? ''),
    'pho_vida_util_sin_v'     => $nv($config['pho_vida_util_sin']    ?? ''),
]);

\Html::footer();
        return new \Symfony\Component\HttpFoundation\Response(ob_get_clean());

    }
}
