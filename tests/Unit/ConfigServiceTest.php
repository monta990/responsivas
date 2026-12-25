<?php
declare(strict_types=1);

use GlpiPlugin\Responsivas\Service\ConfigService;
use PHPUnit\Framework\TestCase;

final class ConfigServiceTest extends TestCase
{
    protected function setUp(): void
    {
        Config::$values = [];
        Session::$messages = [];
        $GLOBALS['CFG_GLPI'] = ['root_doc' => '/glpi'];
    }

    private function invokePrivate(string $method, array $arguments = []): mixed
    {
        $reflection = new ReflectionMethod(ConfigService::class, $method);
        return $reflection->invokeArgs(null, $arguments);
    }

    private function importJson(array $data, ?int $reportedSize = null): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'responsivas-config-test-');
        if ($path === false) {
            throw new RuntimeException('Could not create a temporary configuration fixture.');
        }

        try {
            $json = json_encode($data, JSON_THROW_ON_ERROR);
            file_put_contents($path, $json);

            return $this->invokePrivate('importConfiguration', [[
                'error' => UPLOAD_ERR_OK,
                'size' => $reportedSize ?? strlen($json),
                'tmp_name' => $path,
            ]]);
        } finally {
            @unlink($path);
        }
    }

    public function testFontSizeNormalizationPreservesFractionalPoints(): void
    {
        self::assertSame(9.6, $this->invokePrivate('normalizeFontSize', ['9.56', 10]));
        self::assertSame(8.5, $this->invokePrivate('normalizeFontSize', [8.54, 10]));
        self::assertSame(10, $this->invokePrivate('normalizeFontSize', ['10', 9]));
    }

    public function testFontSizeNormalizationClampsToSupportedRange(): void
    {
        self::assertSame(6, $this->invokePrivate('normalizeFontSize', [0, 10]));
        self::assertSame(72, $this->invokePrivate('normalizeFontSize', [120, 10]));
        self::assertSame(6, $this->invokePrivate('normalizeFontSize', [-5, 10]));
    }

    public function testFontSizeNormalizationUsesSafeFallbackForInvalidValues(): void
    {
        self::assertSame(9.5, $this->invokePrivate('normalizeFontSize', ['not-a-number', 9.5]));
        self::assertSame(10, $this->invokePrivate('normalizeFontSize', [NAN, 'invalid']));
        self::assertSame(10, $this->invokePrivate('normalizeFontSize', [INF, 10]));
    }

    public function testConfigurationExportUsesAnExplicitAllowList(): void
    {
        $keys = $this->invokePrivate('exportableKeys');

        self::assertContains('company_name', $keys);
        self::assertContains('pc_inspection_title', $keys);
        self::assertContains('pho_return_footer_left_2', $keys);
        self::assertContains('pho_enable_return_form', $keys);

        self::assertNotContains('config_schema_version', $keys);
        self::assertNotContains('admin_email', $keys);
        self::assertNotContains('mail_password', $keys);
        self::assertNotContains('filesystem_path', $keys);
    }

    public function testConfigurationImportRejectsAnInvalidFormatWithoutChangingSettings(): void
    {
        Config::$values = ['plugin_responsivas' => ['company_name' => 'Original']];
        $response = $this->importJson([
            'format' => 'not-responsivas',
            'format_version' => 1,
            'configuration' => ['company_name' => 'Injected'],
        ]);

        self::assertInstanceOf(\Symfony\Component\HttpFoundation\RedirectResponse::class, $response);
        self::assertSame('Original', Config::getConfigurationValues('plugin_responsivas')['company_name']);
    }

    public function testConfigurationImportEnforcesTheTwoMegabyteLimitBeforeReading(): void
    {
        Config::$values = ['plugin_responsivas' => ['company_name' => 'Original']];
        $response = $this->invokePrivate('importConfiguration', [[
            'error' => UPLOAD_ERR_OK,
            'size' => (2 * 1024 * 1024) + 1,
            'tmp_name' => '/path/that/must/not/be/read.json',
        ]]);

        self::assertInstanceOf(\Symfony\Component\HttpFoundation\RedirectResponse::class, $response);
        self::assertSame('Original', Config::getConfigurationValues('plugin_responsivas')['company_name']);
    }

    public function testPendingLegacyTextConversionOnlyDecodesExplicitlyFlaggedFields(): void
    {
        $config = [
            'company_name' => 'A &amp; B',
            'email_subject' => 'Literal &amp; subject',
            'config_text_storage_version' => '1',
            'config_text_storage_pending_keys' => json_encode(['company_name'], JSON_THROW_ON_ERROR),
        ];
        $normalized = ConfigService::normalizePendingLegacyTextValues($config);
        self::assertSame('A & B', $normalized['company_name']);
        self::assertSame('Literal &amp; subject', $normalized['email_subject']);
        self::assertSame('2', $normalized['config_text_storage_version']);
        self::assertSame('[]', $normalized['config_text_storage_pending_keys']);
        $hashes = json_decode($normalized['config_text_storage_hashes'], true);
        self::assertSame(hash('sha256', 'A & B'), $hashes['company_name']);
    }

    public function testConfigurationImportPreservesInvalidVersionProvenance(): void
    {
        $this->importJson([
            'format' => 'responsivas-config',
            'format_version' => 1,
            'plugin_version' => 'unknown-version',
            'configuration' => ['company_name' => 'A &amp; B'],
        ]);
        $values = Config::getConfigurationValues('plugin_responsivas');
        self::assertSame('A &amp; B', $values['company_name']);
        self::assertSame('2', $values['config_text_storage_version']);
        self::assertSame(['company_name'], json_decode($values['config_text_storage_pending_keys'], true));
        self::assertNotEmpty(Session::$messages);
    }


    public function testConfigurationSaveMetadataClearsOnlyFieldsActuallyEdited(): void
    {
        $current = [
            'company_name' => 'Old &amp; Company',
            'email_subject' => 'Legacy &quot;subject&quot;',
            'config_text_storage_version' => '1',
            'config_text_storage_pending_keys' => json_encode(
                ['company_name', 'email_subject'],
                JSON_THROW_ON_ERROR
            ),
        ];
        $values = [
            'company_name' => 'Literal &copy; Company',
            'email_subject' => 'Legacy &quot;subject&quot;',
        ];
        $submitted = [
            'company_name' => 'Literal &copy; Company',
            'email_subject' => 'Legacy &quot;subject&quot;',
        ];

        $metadata = $this->invokePrivate('buildLegacyTextStorageMetadata', [$current, $values, $submitted]);
        self::assertSame('2', $metadata['config_text_storage_version']);
        self::assertSame(['email_subject'], json_decode($metadata['config_text_storage_pending_keys'], true));

        $hashes = json_decode($metadata['config_text_storage_hashes'], true);
        self::assertSame(hash('sha256', 'Literal &copy; Company'), $hashes['company_name']);
        self::assertArrayNotHasKey('email_subject', $hashes);

        $saved = array_merge($current, $values, $metadata);
        $normalized = ConfigService::normalizePendingLegacyTextValues($saved);
        self::assertSame('Literal &copy; Company', $normalized['company_name']);
        self::assertSame('Legacy "subject"', $normalized['email_subject']);
    }

    public function testConfigurationSaveDoesNotTreatNormalizationAsAnAdministratorEdit(): void
    {
        $current = [
            'company_name' => ' Old &amp; Company ',
            'config_text_storage_version' => '1',
            'config_text_storage_pending_keys' => json_encode(['company_name'], JSON_THROW_ON_ERROR),
        ];
        $values = ['company_name' => 'Old &amp; Company'];
        $submitted = ['company_name' => ' Old &amp; Company '];

        $metadata = $this->invokePrivate('buildLegacyTextStorageMetadata', [$current, $values, $submitted]);

        self::assertSame(['company_name'], json_decode($metadata['config_text_storage_pending_keys'], true));
        self::assertSame('2', $metadata['config_text_storage_version']);
        self::assertArrayNotHasKey('company_name', json_decode($metadata['config_text_storage_hashes'], true));
    }

    public function testConfigurationSaveDoesNotTreatLineEndingChangesAsAdministratorEdits(): void
    {
        $lineEndingVariants = [
            ["First line\nSecond &amp; line", "First line\r\nSecond &amp; line"],
            ["First line\r\nSecond &amp; line", "First line\nSecond &amp; line"],
            ["First line\rSecond &amp; line", "First line\r\nSecond &amp; line"],
        ];

        foreach ($lineEndingVariants as [$currentValue, $submittedValue]) {
            $current = [
                'company_name' => $currentValue,
                'config_text_storage_version' => '1',
                'config_text_storage_pending_keys' => json_encode(['company_name'], JSON_THROW_ON_ERROR),
            ];
            $values = ['company_name' => $submittedValue];
            $submitted = ['company_name' => $submittedValue];

            $metadata = $this->invokePrivate('buildLegacyTextStorageMetadata', [$current, $values, $submitted]);

            self::assertSame(
                ['company_name'],
                json_decode($metadata['config_text_storage_pending_keys'], true),
                'Changing only LF/CRLF/CR representation must not clear the pending migration.'
            );
            self::assertArrayNotHasKey(
                'company_name',
                json_decode($metadata['config_text_storage_hashes'], true),
                'A field still pending migration must not receive a canonical fingerprint.'
            );
        }
    }

    public function testConfigurationSaveStillClearsPendingFieldWhenContentChangesAcrossLineEndings(): void
    {
        $current = [
            'company_name' => "First line\nOld &amp; text",
            'config_text_storage_version' => '1',
            'config_text_storage_pending_keys' => json_encode(['company_name'], JSON_THROW_ON_ERROR),
        ];
        $newValue = "First line\r\nUpdated &amp; text";
        $values = ['company_name' => $newValue];
        $submitted = ['company_name' => $newValue];

        $metadata = $this->invokePrivate('buildLegacyTextStorageMetadata', [$current, $values, $submitted]);

        self::assertSame([], json_decode($metadata['config_text_storage_pending_keys'], true));
        self::assertSame(
            hash('sha256', $newValue),
            json_decode($metadata['config_text_storage_hashes'], true)['company_name']
        );
    }

    public function testConfigurationSaveKeepsPendingTitlesWhenTheEditorExpandsLiteralNewlines(): void
    {
        $current = [
            'pc_titulo' => "Entrega &amp; A\\nB",
            'pri_titulo' => "Impresora &amp; B\\nSegunda línea",
            'pho_titulo' => "Teléfono &amp; C\\nCláusulas",
            'config_text_storage_version' => '2',
            'config_text_storage_pending_keys' => json_encode(
                ['pc_titulo', 'pri_titulo', 'pho_titulo'],
                JSON_THROW_ON_ERROR
            ),
        ];
        $editorValues = [
            'pc_titulo' => "Entrega &amp; A\nB",
            'pri_titulo' => "Impresora &amp; B\nSegunda línea",
            'pho_titulo' => "Teléfono &amp; C\nCláusulas",
        ];

        $metadata = $this->invokePrivate('buildLegacyTextStorageMetadata', [$current, $editorValues, $editorValues]);

        self::assertSame(
            ['pc_titulo', 'pri_titulo', 'pho_titulo'],
            json_decode($metadata['config_text_storage_pending_keys'], true),
            'The editor converting literal \\n separators to newlines must not clear pending title migration.'
        );
        $hashes = json_decode($metadata['config_text_storage_hashes'], true);
        foreach (['pc_titulo', 'pri_titulo', 'pho_titulo'] as $key) {
            self::assertArrayNotHasKey($key, $hashes);
        }

        $editedValues = $editorValues;
        $editedValues['pri_titulo'] = "Impresora &amp; modificada\nSegunda línea";
        $editedMetadata = $this->invokePrivate('buildLegacyTextStorageMetadata', [$current, $editedValues, $editedValues]);
        self::assertSame(
            ['pc_titulo', 'pho_titulo'],
            json_decode($editedMetadata['config_text_storage_pending_keys'], true),
            'A real title edit must still clear only the edited title from pending migration.'
        );
        self::assertArrayHasKey('pri_titulo', json_decode($editedMetadata['config_text_storage_hashes'], true));
    }

    public function testLegacyConversionPatchDoesNotRewriteUnrelatedConfiguration(): void
    {
        $config = [
            'pc_titulo' => 'Entrega &amp; Equipo',
            'company_name' => 'ACME',
            'check_updates' => 0,
            'config_text_storage_version' => '2',
            'config_text_storage_pending_keys' => json_encode(['pc_titulo'], JSON_THROW_ON_ERROR),
            'config_text_storage_hashes' => '{}',
        ];

        $patch = $this->invokePrivate('buildLegacyTextConversionPatch', [$config, ['pc_titulo']]);

        self::assertSame('Entrega & Equipo', $patch['pc_titulo']);
        self::assertSame('2', $patch['config_text_storage_version']);
        self::assertSame('[]', $patch['config_text_storage_pending_keys']);
        self::assertArrayHasKey('config_text_storage_hashes', $patch);
        self::assertArrayNotHasKey('company_name', $patch);
        self::assertArrayNotHasKey('check_updates', $patch);
    }

    public function testConfigurationWriteLockCanLockAnExistingReadOnlyFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'responsivas-config-lock-');
        if ($path === false) {
            self::fail('Could not create a temporary configuration lock fixture.');
        }

        try {
            if (!@chmod($path, 0444)) {
                self::markTestSkipped('The current filesystem does not support read-only file permissions.');
            }

            $writeHandle = @fopen($path, 'c');
            if ($writeHandle !== false) {
                fclose($writeHandle);
                self::markTestSkipped('The current test process can still open a read-only file for writing.');
            }

            $handle = $this->invokePrivate('openConfigurationLockHandle', [$path]);
            self::assertIsResource($handle);
            try {
                self::assertTrue(
                    flock($handle, LOCK_EX),
                    'A readable lock-file handle must still support an exclusive flock.'
                );
            } finally {
                @flock($handle, LOCK_UN);
                fclose($handle);
            }
        } finally {
            @chmod($path, 0600);
            @unlink($path);
        }
    }

    public function testConfigurationWriteLockReturnsTheCallbackResult(): void
    {
        self::assertSame(
            'locked configuration callback',
            ConfigService::withConfigurationWriteLock(static fn(): string => 'locked configuration callback')
        );
    }

    public function testPendingLegacyTextKeysIgnoreValuesWithoutHtmlEntities(): void
    {
        $config = [
            'company_name' => 'ACME',
            'currency' => '$',
            'pc_titulo' => 'Carta',
            'config_text_storage_pending_keys' => json_encode(
                ['company_name', 'currency', 'pc_titulo'],
                JSON_THROW_ON_ERROR
            ),
        ];
        self::assertSame([], $this->invokePrivate('pendingLegacyTextKeys', [$config]));
        $config['company_name'] = 'ACME &amp; Sons';
        self::assertSame(['company_name'], $this->invokePrivate('pendingLegacyTextKeys', [$config]));
    }

    public function testConfigurationImportNormalizesValuesAndIgnoresUnknownKeys(): void
    {
        $response = $this->importJson([
            'format' => 'responsivas-config',
            'format_version' => 1,
            // This fixture represents an export from the legacy escaped-text writer.
            'plugin_version' => '1.6.11',
            'configuration' => [
                'company_name' => '  A &amp; B  ',
                'email_subject' => 'Factura &amp; &quot;cotización&quot;',
                'timezone' => 'UTC',
                'watermark_opacity' => 150,
                'pc_font_size' => '8.56',
                'unknown_admin_setting' => 'must not be imported',
            ],
            'logo' => [
                'mime' => 'image/jpeg',
                'data' => base64_encode('not-a-png'),
            ],
        ]);

        self::assertInstanceOf(\Symfony\Component\HttpFoundation\RedirectResponse::class, $response);
        $values = Config::getConfigurationValues('plugin_responsivas');

        self::assertSame('A & B', $values['company_name']);
        self::assertSame('Factura & "cotización"', $values['email_subject']);
        self::assertSame('UTC', $values['timezone']);
        self::assertSame(100, $values['watermark_opacity']);
        self::assertSame(8.6, $values['pc_font_size']);
        self::assertArrayNotHasKey('unknown_admin_setting', $values);
        self::assertNotEmpty(Session::$messages);
    }

}
