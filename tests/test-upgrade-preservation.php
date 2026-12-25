<?php
declare(strict_types=1);

/**
 * Regression test for plugin_responsivas_install()/update() configuration
 * migration and the external logo/Twig-cache lifecycle.
 */
require_once __DIR__ . '/fixtures/glpi-stubs.php';
require_once dirname(__DIR__) . '/src/Paths.php';
require_once dirname(__DIR__) . '/src/Service/ConfigService.php';

$root = dirname(__DIR__);
$testRoot = sys_get_temp_dir() . '/responsivas-upgrade-' . bin2hex(random_bytes(6));
$pluginDocs = $testRoot . '/plugin-docs';
$cacheRoot = $testRoot . '/cache';

if (!mkdir($pluginDocs, 0750, true) || !mkdir($cacheRoot, 0750, true)) {
    throw new RuntimeException('Could not create isolated upgrade-test directories.');
}

define('GLPI_ROOT', $root);
define('GLPI_PLUGIN_DOC_DIR', $pluginDocs);
define('GLPI_CACHE_DIR', $cacheRoot);

require $root . '/hook.php';

$removeDirectory = static function (string $directory) use (&$removeDirectory): void {
    if (!is_dir($directory)) {
        return;
    }
    foreach (scandir($directory) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        if (is_dir($path)) {
            $removeDirectory($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($directory);
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    // Fresh installs receive neutral templates and no organization-specific IDs.
    Config::$values = [];
    $assert(plugin_responsivas_install() === true, 'Fresh plugin installation should succeed.');
    $fresh = Config::getConfigurationValues('plugin_responsivas');
    $assert(($fresh['company_name'] ?? null) === '', 'Fresh install must not assume a company name.');
    $assert(($fresh['config_text_storage_version'] ?? null) === '2', 'Fresh install must initialize the text-storage migration marker and field fingerprints.');
    $assert(($fresh['config_text_storage_pending_keys'] ?? null) === '[]', 'Fresh install must not queue canonical defaults for legacy conversion.');
    $freshHashes = json_decode((string)($fresh['config_text_storage_hashes'] ?? ''), true);
    $assert(is_array($freshHashes) && isset($freshHashes['pc_titulo']), 'Fresh install must fingerprint the canonical document title.');
    $assert(($fresh['testigo_1'] ?? null) === 0 && ($fresh['testigo_2'] ?? null) === 0, 'Fresh install must not assume user IDs for witnesses.');
    $assert(($fresh['representante'] ?? null) === 0, 'Fresh install must not assume a representative user ID.');
    $assert(($fresh['currency'] ?? null) === '', 'Fresh install must not assume a currency symbol.');
    $assert(!str_contains((string)($fresh['pc_cuerpo'] ?? ''), 'Capital Humano'), 'Fresh computer template must not contain organization-specific departments.');
    $assert(!str_contains((string)($fresh['pho_clausulas'] ?? ''), '$400.00'), 'Fresh phone template must not impose a preset replacement amount.');
    $assert(!str_contains(implode(' ', array_map('strval', $fresh)), 'Sontechs'), 'Fresh configuration must not contain prior vendor branding.');
    $assert(!str_contains(implode(' ', array_map('strval', $fresh)), 'SIS-RESP-'), 'Fresh configuration must not contain organization-specific document codes.');

    Config::$values = [
        'plugin_responsivas' => [
            'company_name' => 'Customer &amp; Company',
            'currency' => 'USD',
            'testigo_1' => 41,
            'testigo_2' => 42,
            'representante' => 43,
            'cellphone_type_id' => 44,
            'pc_titulo' => 'Customer &amp; responsibility title',
            'pho_clausulas' => 'Customer-approved phone agreement',
            'pc_footer_left_2' => 'CUSTOM-COMPUTER-CODE',
            'pc_enable_visual_inspection' => 0,
            'config_schema_version' => PLUGIN_RESPONSIVAS_SCHEMA_VERSION,
        ],
    ];

    // Initial install fills absent keys but must retain an administrator's
    // existing values. The default logo is copied only if no custom logo exists.
    $assert(plugin_responsivas_install() === true, 'Plugin installation hook should succeed.');

    $config = Config::getConfigurationValues('plugin_responsivas');
    $assert(($config['company_name'] ?? null) === 'Customer &amp; Company', 'Ambiguous legacy company text must remain unchanged until confirmed.');
    $assert(($config['pc_titulo'] ?? null) === 'Customer &amp; responsibility title', 'Ambiguous legacy titles must remain unchanged until confirmed.');
    $pendingTextKeys = json_decode((string)($config['config_text_storage_pending_keys'] ?? '[]'), true);
    $assert(is_array($pendingTextKeys) && in_array('company_name', $pendingTextKeys, true), 'Legacy text migration must expose the company field for administrator review.');
    $config = \GlpiPlugin\Responsivas\Service\ConfigService::normalizePendingLegacyTextValues($config);
    Config::$values['plugin_responsivas'] = $config;
    $assert(($config['company_name'] ?? null) === 'Customer & Company', 'Explicit legacy-text confirmation did not normalize the company name.');
    $assert(($config['pc_titulo'] ?? null) === 'Customer & responsibility title', 'Explicit legacy-text confirmation did not normalize the document title.');
    $assert(($config['currency'] ?? null) === 'USD', 'A non-escaped canonical value must remain unchanged during migration.');
    $assert(($config['currency'] ?? null) === 'USD', 'Currency was overwritten during install.');
    $assert(($config['testigo_1'] ?? null) === 41 && ($config['testigo_2'] ?? null) === 42, 'Witness references were overwritten during install.');
    $assert(($config['representante'] ?? null) === 43, 'Representative reference was overwritten during install.');
    $assert(($config['cellphone_type_id'] ?? null) === 44, 'Phone type reference was overwritten during install.');
    $assert(($config['pc_titulo'] ?? null) === 'Customer & responsibility title', 'Document template was overwritten during install.');
    $assert(($config['pho_clausulas'] ?? null) === 'Customer-approved phone agreement', 'Phone agreement template was overwritten during install.');
    $assert(($config['pc_footer_left_2'] ?? null) === 'CUSTOM-COMPUTER-CODE', 'Custom footer code was overwritten during install.');
    $assert(($config['pc_enable_visual_inspection'] ?? null) === 0, 'Disabled manual form setting was not preserved.');
    $assert(isset($config['pho_return_title']), 'New manual-form defaults were not created.');

    $logoPath = $pluginDocs . '/responsivas/logo.png';
    $assert(is_file($logoPath), 'The default institutional logo was not initialized.');
    $customLogo = "custom-logo-content\n";
    file_put_contents($logoPath, $customLogo);

    // A process interruption during Windows-compatible logo replacement
    // can leave the previous logo under its recovery name. logoPath() restores it.
    $interruptedLogo = $pluginDocs . '/responsivas/responsivas_logo_backup_interrupted';
    if (is_file($logoPath)) {
        @unlink($logoPath);
    }
    file_put_contents($interruptedLogo, $customLogo);
    file_put_contents($pluginDocs . '/responsivas/responsivas_logo_recovery.json', json_encode(['backup' => basename($interruptedLogo)], JSON_THROW_ON_ERROR));
    $assert(\GlpiPlugin\Responsivas\Paths::logoPath() === $logoPath, 'Logo recovery must return the published path.');
    $assert(file_get_contents($logoPath) === $customLogo, 'An interrupted replacement must recover the previous logo.');

    // When publication completed but cleanup was interrupted, keep the
    // published logo and retire only the backup named by its manifest.
    $staleBackup = $pluginDocs . '/responsivas/responsivas_logo_backup_stale';
    file_put_contents($staleBackup, 'older-logo');
    file_put_contents($pluginDocs . '/responsivas/responsivas_logo_recovery.json', json_encode(['backup' => basename($staleBackup)], JSON_THROW_ON_ERROR));
    $assert(\GlpiPlugin\Responsivas\Paths::logoPath() === $logoPath, 'A published logo must not be replaced by a stale recovery backup.');
    $assert(!is_file($staleBackup), 'Completed publication must retire its owned backup.');
    $assert(!is_file($pluginDocs . '/responsivas/responsivas_logo_recovery.json'), 'Completed publication cleanup must clear the manifest.');

    $logoReadWhileLocked = \GlpiPlugin\Responsivas\Paths::withLogoFile(
        static fn(string $path): string|false => file_get_contents($path)
    );
    $assert($logoReadWhileLocked === $customLogo, 'Logo consumers must read the file inside the shared lock callback.');

    // A reader must never delete a backup that may still belong to a writer.
    $retainedBackup = $pluginDocs . '/responsivas/responsivas_logo_backup_owned';
    file_put_contents($retainedBackup, 'writer-owned-backup');
    \GlpiPlugin\Responsivas\Paths::logoPath();
    $assert(is_file($retainedBackup), 'A logo read must not delete a backup it does not own.');
    @unlink($retainedBackup);

    file_put_contents($logoPath, 'published-logo');
    file_put_contents($retainedBackup, 'old-logo');
    file_put_contents($pluginDocs . '/responsivas/responsivas_logo_recovery.json', json_encode(['backup' => basename($retainedBackup)], JSON_THROW_ON_ERROR));
    $assert(\GlpiPlugin\Responsivas\Paths::deleteLogo(), 'Explicit logo deletion should succeed.');
    $assert(!is_file($logoPath) && !is_file($retainedBackup), 'Logo deletion must remove published and recovery copies.');
    $assert(!is_file($pluginDocs . '/responsivas/responsivas_logo_recovery.json'), 'Logo deletion must clear recovery metadata.');

    file_put_contents($logoPath, $customLogo); // Restore the fixture after the explicit delete-logo test.


    // An update with the current schema must not reset settings or replace the
    // custom logo. It must add only missing schema keys.
    $assert(plugin_responsivas_update('1.6.7', '1.6.8') === true, 'Plugin update hook should succeed.');
    $config = Config::getConfigurationValues('plugin_responsivas');
    $assert(($config['company_name'] ?? null) === 'Customer & Company', 'Update overwrote the company name.');
    $assert(($config['currency'] ?? null) === 'USD', 'Update overwrote the currency.');
    $assert(($config['testigo_1'] ?? null) === 41 && ($config['testigo_2'] ?? null) === 42, 'Update overwrote witness references.');
    $assert(($config['representante'] ?? null) === 43, 'Update overwrote the representative reference.');
    $assert(($config['cellphone_type_id'] ?? null) === 44, 'Update overwrote the phone type reference.');
    $assert(($config['pc_titulo'] ?? null) === 'Customer & responsibility title', 'Update overwrote a migrated custom document template.');
    $assert(($config['pho_clausulas'] ?? null) === 'Customer-approved phone agreement', 'Update overwrote the phone agreement template.');
    $assert(($config['pc_footer_left_2'] ?? null) === 'CUSTOM-COMPUTER-CODE', 'Update overwrote a custom document footer code.');
    $assert(($config['pc_enable_visual_inspection'] ?? null) === 0, 'Update re-enabled a disabled manual form.');
    $assert(file_get_contents($logoPath) === $customLogo, 'Update overwrote the administrator logo.');
    file_put_contents($logoPath, $customLogo); // Restore the fixture after the explicit delete-logo test.

    // Simulate an older writer after rollback: it re-escapes fields but
    // leaves the canonical per-field fingerprints untouched. The install
    // lifecycle can repair only the changed fields without double-decoding
    // untouched text.
    $rollbackConfig = Config::getConfigurationValues('plugin_responsivas');
    $rollbackConfig['company_name'] = 'Rollback &amp;amp; Company';
    $rollbackConfig['pc_titulo'] = 'Model &lt;Laptop&gt;';
    Config::$values['plugin_responsivas'] = $rollbackConfig;
    $assert(plugin_responsivas_install() === true, 'Install lifecycle should repair fields rewritten by a rolled-back writer.');
    $config = Config::getConfigurationValues('plugin_responsivas');
    $assert(($config['company_name'] ?? null) === 'Rollback &amp;amp; Company', 'Upgrade must preserve ambiguous values changed during rollback.');
    $assert(($config['pc_titulo'] ?? null) === 'Model &lt;Laptop&gt;', 'Upgrade must not infer escaping from changed fingerprints.');
    $rollbackPending = json_decode((string)($config['config_text_storage_pending_keys'] ?? '[]'), true);
    $assert(is_array($rollbackPending) && in_array('company_name', $rollbackPending, true), 'A changed post-rollback fingerprint must be queued for review.');
    $config = \GlpiPlugin\Responsivas\Service\ConfigService::normalizePendingLegacyTextValues($config);
    Config::$values['plugin_responsivas'] = $config;
    $assert(($config['company_name'] ?? null) === 'Rollback &amp; Company', 'Explicit conversion must decode exactly one legacy entity layer.');

    // A later update must not decode a canonical literal entity again when
    // its fingerprint matches the saved value.
    $config['company_name'] = 'Literal &amp; Company';
    $config['config_text_storage_hashes'] = json_encode(\GlpiPlugin\Responsivas\Service\ConfigService::hashLegacyTextValues($config), JSON_THROW_ON_ERROR);
    Config::$values['plugin_responsivas'] = $config;
    $assert(plugin_responsivas_update('1.6.11', '1.6.12') === true, 'Upgrade with a current field fingerprint should succeed.');
    $config = Config::getConfigurationValues('plugin_responsivas');
    $assert(($config['company_name'] ?? null) === 'Literal &amp; Company', 'Upgrade must preserve canonical literal entity text when its fingerprint matches.');

    // Simulate an older schema. Keep-fields survive; reset-fields return to
    // their declared default, exactly as the lifecycle contract documents.
    Config::$values['plugin_responsivas'] = [
        'company_name' => 'Preserve &amp; this company',
        'currency' => 'EUR',
        'testigo_1' => 51,
        'representante' => 53,
        'pc_footer_left_2' => 'PRESERVE-THIS-CODE',
        'pc_titulo' => 'Old schema custom title',
        'pc_enable_visual_inspection' => 0,
        'config_schema_version' => '0',
    ];

    plugin_responsivas_migrateConfig(Config::getConfigurationValues('plugin_responsivas'));
    $config = Config::getConfigurationValues('plugin_responsivas');
    $defaults = plugin_responsivas_getDefaults();

    $assert(($config['company_name'] ?? null) === 'Preserve &amp; this company', 'Schema migration must not guess the encoding of legacy keep-field values.');
    $schemaPending = json_decode((string)($config['config_text_storage_pending_keys'] ?? '[]'), true);
    $assert(is_array($schemaPending) && in_array('company_name', $schemaPending, true), 'Schema migration must preserve ambiguous values for administrator review.');
    $config = \GlpiPlugin\Responsivas\Service\ConfigService::normalizePendingLegacyTextValues($config);
    Config::$values['plugin_responsivas'] = $config;
    $assert(($config['company_name'] ?? null) === 'Preserve & this company', 'Explicit schema-text conversion did not normalize the selected value.');
    $assert(($config['currency'] ?? null) === 'EUR', 'Schema migration overwrote the configured currency.');
    $assert(($config['testigo_1'] ?? null) === 51 && ($config['representante'] ?? null) === 53, 'Schema migration overwrote user/reference IDs.');
    $assert(($config['pc_footer_left_2'] ?? null) === 'PRESERVE-THIS-CODE', 'Schema migration overwrote a custom footer code.');
    $assert(($config['pc_enable_visual_inspection'] ?? null) === 0, 'Schema migration overwrote a keep-field manual-form switch.');
    $assert(($config['pc_titulo'] ?? null) === ($defaults['pc_titulo'] ?? null), 'Schema migration did not reset the field marked reset.');
    $assert(($config['config_schema_version'] ?? null) === PLUGIN_RESPONSIVAS_SCHEMA_VERSION, 'Schema version did not advance.');

    // A matching per-field fingerprint remains authoritative even when an older
    // partial migration left the global marker at version 1.
    $partiallyReviewed = [
        'company_name' => 'Administrator literal &copy; Company',
        'currency' => 'Legacy &amp; currency',
        'config_text_storage_version' => '1',
        'config_text_storage_pending_keys' => json_encode(['currency'], JSON_THROW_ON_ERROR),
        'config_schema_version' => PLUGIN_RESPONSIVAS_SCHEMA_VERSION,
    ];
    $partialHashes = \GlpiPlugin\Responsivas\Service\ConfigService::hashLegacyTextValues($partiallyReviewed);
    unset($partialHashes['currency']);
    $partiallyReviewed['config_text_storage_hashes'] = json_encode($partialHashes, JSON_THROW_ON_ERROR);
    Config::$values['plugin_responsivas'] = $partiallyReviewed;
    plugin_responsivas_migrateConfig(Config::getConfigurationValues('plugin_responsivas'));
    $config = Config::getConfigurationValues('plugin_responsivas');
    $partialPending = json_decode((string)($config['config_text_storage_pending_keys'] ?? '[]'), true);
    $assert(($config['config_text_storage_version'] ?? null) === '2', 'Partial legacy review must still activate per-field fingerprints.');
    $assert(!in_array('company_name', $partialPending, true), 'A matching administrator-canonical fingerprint must not be queued again.');
    $assert(in_array('currency', $partialPending, true), 'An unrelated ambiguous field must remain pending.');

    // Values without HTML entities should not need legacy review.
    Config::$values['plugin_responsivas'] = [
        'company_name' => 'ACME',
        'currency' => '$',
        'pc_titulo' => 'Carta',
        'config_schema_version' => PLUGIN_RESPONSIVAS_SCHEMA_VERSION,
    ];
    plugin_responsivas_migrateConfig(Config::getConfigurationValues('plugin_responsivas'));
    $config = Config::getConfigurationValues('plugin_responsivas');
    $assert(($config['config_text_storage_pending_keys'] ?? null) === '[]', 'Plain values must not require a legacy text review.');

    // Cache cleanup is scoped to Responsivas Twig cache only.
    $twigCache = $cacheRoot . '/responsivas_twig/nested';
    mkdir($twigCache, 0750, true);
    file_put_contents($twigCache . '/compiled.php', 'stale twig cache');
    file_put_contents($cacheRoot . '/keep.marker', 'unrelated cache');

    plugin_responsivas_clearCaches();

    $assert(!is_file($twigCache . '/compiled.php'), 'Responsivas Twig cache was not invalidated.');
    $assert(is_file($cacheRoot . '/keep.marker'), 'Cache cleanup removed an unrelated file.');

    fwrite(STDOUT, "Upgrade preservation test passed: schema keep/reset policy, logo persistence and cache isolation are valid.\n");
} finally {
    $removeDirectory($testRoot);
}
