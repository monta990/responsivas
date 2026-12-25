<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/**
 * Validate release metadata, expected production layout, route contracts,
 * security-sensitive implementation guards, translations and image assets.
 */
$root = dirname(__DIR__);
$errors = [];
$checks = 0;

$read = static function (string $relative) use ($root): string {
    $path = $root . DIRECTORY_SEPARATOR . $relative;
    if (!is_file($path)) {
        throw new RuntimeException(sprintf('Required file not found: %s', $relative));
    }
    $content = file_get_contents($path);
    if (!is_string($content)) {
        throw new RuntimeException(sprintf('Unable to read file: %s', $relative));
    }
    return $content;
};

$expect = static function (bool $condition, string $message) use (&$errors, &$checks): void {
    $checks++;
    if (!$condition) {
        $errors[] = $message;
    }
};

$routeTest = static function () use ($expect): void {
    if (DIRECTORY_SEPARATOR === '\\' && getenv('RESPONSIVAS_PRIVATE_TEMP_DIR_ACL_VERIFIED') !== '1') {
        $expect(true, 'Windows route test skipped until the private PDF directory is provisioned.');
        return;
    }

    $controller = (new ReflectionClass(\GlpiPlugin\Responsivas\Controller\PdfController::class))
        ->newInstanceWithoutConstructor();
    $createdFiles = [];

    $makeManagedPdf = static function () use (&$createdFiles): string {
        $temporary = \GlpiPlugin\Responsivas\Service\PdfTempFileManager::createTemporaryPdf();
        $path = $temporary['path'];
        if (!\GlpiPlugin\Responsivas\Service\PdfTempFileManager::writeTemporaryPdf(
            $temporary['handle'],
            "%PDF-1.7\nroute integration test\n"
        )) {
            fclose($temporary['handle']);
            throw new RuntimeException('Could not write the route-test PDF fixture.');
        }
        fclose($temporary['handle']);
        $createdFiles[] = $path;
        return $path;
    };

    try {
        $expiredPath = $makeManagedPdf();
        $expiredToken = str_repeat('a', 64);
        $expiredFilename = 'expired-route-test.pdf';
        $_SESSION['plugin_responsivas_pdf_tokens'] = [
            $expiredToken => [
                'path' => $expiredPath,
                'filename' => $expiredFilename,
                'expires' => time() - 1,
            ],
        ];

        $expiredDenied = false;
        try {
            $controller->file($expiredToken, $expiredFilename);
        } catch (\Glpi\Exception\Http\AccessDeniedHttpException) {
            $expiredDenied = true;
        }
        $expect($expiredDenied, 'The PDF GET route must deny an expired ticket with a valid managed PDF.');
        $expect(!file_exists($expiredPath), 'The expired managed PDF must be removed from its verified private directory.');
        $expect(
            !isset($_SESSION['plugin_responsivas_pdf_tokens'][$expiredToken]),
            'A successfully retired expired managed ticket must be removed from the session.'
        );

        $activePath = $makeManagedPdf();
        $activeToken = str_repeat('b', 64);
        $activeFilename = 'active-route-test.pdf';
        $_SESSION['plugin_responsivas_pdf_tokens'] = [
            $activeToken => [
                'path' => $activePath,
                'filename' => $activeFilename,
                'expires' => time() + 300,
            ],
        ];
        $response = $controller->file($activeToken, $activeFilename);
        $expect(
            $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
                && $response->getFile() === $activePath,
            'The PDF GET route must serve the otherwise-identical unexpired managed ticket.'
        );
        $expect(
            $response->headers->get('Content-Type') === 'application/pdf',
            'The PDF GET route must retain its PDF content type.'
        );

        if (DIRECTORY_SEPARATOR !== '\\') {
            $legacyPath = tempnam(sys_get_temp_dir(), 'responsivas_');
            if (!is_string($legacyPath)) {
                throw new RuntimeException('Could not create a legacy 1.6.7 PDF fixture.');
            }
            $createdFiles[] = $legacyPath;
            file_put_contents($legacyPath, "%PDF-1.4\nlegacy route ticket\n");
            $legacyToken = str_repeat('c', 64);
            $_SESSION['plugin_responsivas_pdf_tokens'] = [
                $legacyToken => [
                    'path' => $legacyPath,
                    'filename' => 'legacy-route-test.pdf',
                    'expires' => time() - 1,
                ],
            ];
            $legacyDenied = false;
            try {
                $controller->file($legacyToken, 'legacy-route-test.pdf');
            } catch (\Glpi\Exception\Http\AccessDeniedHttpException) {
                $legacyDenied = true;
            }
            $expect($legacyDenied, 'Expired legacy 1.6.7 tickets must remain inaccessible.');
            $expect(!file_exists($legacyPath), 'A verified session-recorded legacy PDF must be retired.');
            $expect(
                !isset($_SESSION['plugin_responsivas_pdf_tokens'][$legacyToken]),
                'A successfully retired legacy ticket must be removed from the session.'
            );
        }
    } catch (\Throwable $error) {
        $expect(false, 'PDF route integration test failed: ' . $error->getMessage());
    } finally {
        foreach ($createdFiles as $path) {
            if (\GlpiPlugin\Responsivas\Service\PdfTempFileManager::isManagedTemporaryPdf($path)) {
                \GlpiPlugin\Responsivas\Service\PdfTempFileManager::deleteTemporaryPdf($path);
            } elseif (is_file($path) && !is_link($path)) {
                @unlink($path);
            }
        }
        $_SESSION['plugin_responsivas_pdf_tokens'] = [];
    }
};
$routeTest();

$setup = $read('setup.php');
$hook = $read('hook.php');
$pluginXml = $read('plugin.xml');
$readme = $read('README.md');
$changelog = $read('CHANGELOG.md');

$expect(
    preg_match("/define\\('PLUGIN_RESPONSIVAS_VERSION',\\s*'([^']+)'\\);/", $setup, $versionMatch) === 1,
    'setup.php must declare PLUGIN_RESPONSIVAS_VERSION.'
);
$version = $versionMatch[1] ?? '';
$expect($version !== '', 'Plugin version must not be empty.');
$expect(
    preg_match("/'minphpversion'\\s*=>\\s*'([^']+)'/", $setup, $phpMatch) === 1
        && ($phpMatch[1] ?? '') === '8.2',
    'setup.php must keep PHP 8.2 as the minimum requirement.'
);
$expect(
    str_contains($setup, "version_compare(PHP_VERSION, '8.2', '<')"),
    'Plugin activation must enforce its declared PHP minimum.'
);
$expect(
    str_contains($setup, "PLUGIN_RESPONSIVAS_MIN_GLPI', '11.0'")
        && str_contains($setup, "PLUGIN_RESPONSIVAS_MAX_GLPI', '13.99'"),
    'setup.php must retain the published GLPI 11/12 compatibility range.'
);
$expect(
    preg_match('/<key>responsivas<\\/key>/', $pluginXml) === 1
        && preg_match('/<name>Responsivas<\\/name>/', $pluginXml) === 1,
    'plugin.xml must identify the published Responsivas plugin.'
);
$expect(
    str_contains($pluginXml, '<num>' . $version . '</num>')
        && str_contains($pluginXml, 'responsivas-' . $version . '.zip'),
    'plugin.xml version and download URL must match setup.php.'
);
$expect(
    str_contains($pluginXml, '<compatibility>~11.0</compatibility>')
        && str_contains($pluginXml, '<compatibility>~12.0</compatibility>'),
    'plugin.xml must advertise both GLPI 11 and GLPI 12 compatibility.'
);
$expect(substr_count($pluginXml, '<version>') === 1, 'plugin.xml must expose only the latest plugin version.');
$expect(
    str_contains($hook, "'company_name'         => ['default'=>''")
        && str_contains($hook, "'currency'             => ['default'=>''")
        && str_contains($hook, "'testigo_1'            => ['default'=>0")
        && !str_contains($hook, 'Sontechs')
        && !str_contains($hook, 'SIS-RESP-')
        && !str_contains($hook, '24 meses')
        && !str_contains($hook, '$400.00'),
    'Fresh-install document defaults must not embed vendor, user-ID, currency, document-code or fixed-liability assumptions.'
);
$expect(
    str_contains($readme, '11.x / 12.x')
        && str_contains($readme, '8.2+ on GLPI 11')
        && str_contains($readme, '8.3+ on GLPI 12'),
    'README requirements must match the plugin metadata.'
);
$expect(
    preg_match('/^##\\s+\\[' . preg_quote($version, '/') . '\\]/m', $changelog) === 1,
    'CHANGELOG.md must have an entry for the current published plugin version.'
);

$requiredFiles = [
    'CHANGELOG.md',
    'LICENSE',
    'README.md',
    'config.png',
    'hook.php',
    'logo.png',
    'plugin.xml',
    'setup.php',
    'user.png',
    'src/Paths.php',
    'src/Generator.php',
    'src/Pdf/PDF.php',
    'src/Pdf/PdfBuilder.php',
    'src/Twig.php',
    'src/UserTab.php',
    'src/Utils.php',
    'src/Controller/ConfigController.php',
    'src/Controller/InspectionController.php',
    'src/Controller/MailController.php',
    'src/Controller/ManualFormController.php',
    'src/Controller/PdfController.php',
    'src/Controller/PreviewController.php',
    'src/Controller/ResourceController.php',
    'src/Controller/ReturnController.php',
    'src/Service/ConfigService.php',
    'src/Service/CsrfToken.php',
    'src/Service/CspNonce.php',
    'src/Service/MailService.php',
    'src/Service/PdfTempFileManager.php',
    'src/Service/UpdateChecker.php',
    'locales/responsivas.pot',
    'locales/es_MX.po',
    'locales/es_MX.mo',
    'locales/fr_FR.po',
    'locales/fr_FR.mo',
    'locales/de_DE.po',
    'locales/de_DE.mo',
    'locales/it_IT.po',
    'locales/it_IT.mo',
    'templates/config/page.html.twig',
    'templates/config/tab_email.html.twig',
    'templates/config/tab_general.html.twig',
    'templates/config/tab_pc.html.twig',
    'templates/config/tab_pri.html.twig',
    'templates/config/tab_pho.html.twig',
    'templates/partials/footer_fields.html.twig',
    'templates/partials/format_toolbar.html.twig',
    'templates/partials/ribbon_header.html.twig',
    'templates/partials/template_editor.html.twig',
    'templates/partials/variable_hints.html.twig',
    'templates/user/tab.html.twig',
    'public/js/user-tab.js',
    'assets/schematics/computer_general.png',
    'assets/schematics/printer_general.png',
    'assets/schematics/phone_general.png',
    'assets/schematics/damage_icons/scratch.png',
    'assets/schematics/damage_icons/impact.png',
    'assets/schematics/damage_icons/wear.png',
    'assets/schematics/damage_icons/missing.png',
];

foreach ($requiredFiles as $relative) {
    $expect(
        is_file($root . DIRECTORY_SEPARATOR . $relative),
        sprintf('Published plugin file is missing: %s', $relative)
    );
}

foreach (['src/Controller', 'src/Service', 'src/Pdf', 'templates/config', 'templates/partials', 'templates/user', 'public/js', 'locales', 'assets/schematics'] as $relative) {
    $expect(is_dir($root . '/' . $relative), sprintf('Published directory is missing: %s', $relative));
}

foreach (['composer.json', 'composer.lock', 'vendor', 'front', 'ajax'] as $forbidden) {
    $expect(!file_exists($root . '/' . $forbidden), sprintf('Unexpected runtime/development path found at plugin root: %s', $forbidden));
}

$inspectionRoutes = [
    '/inspection',
    '/inspeccion-visual',
    '/inspection-visuelle',
    '/sichtpruefung',
    '/ispezione-visiva',
];
$returnRoutes = [
    '/return',
    '/devolucion',
    '/restitution',
    '/rueckgabe',
    '/restituzione',
];

$inspectionSource = $read('src/Controller/InspectionController.php');
$returnSource = $read('src/Controller/ReturnController.php');
foreach ($inspectionRoutes as $route) {
    $expect(str_contains($inspectionSource, "#[Route('" . $route . "'"), 'Published inspection route disappeared: ' . $route);
}
foreach ($returnRoutes as $route) {
    $expect(str_contains($returnSource, "#[Route('" . $route . "'"), 'Published return route disappeared: ' . $route);
}

$previewSource = $read('src/Controller/PreviewController.php');
foreach ([
    'manual_pc_inspection',
    'manual_pc_return',
    'manual_pri_inspection',
    'manual_pri_return',
    'manual_pho_inspection',
    'manual_pho_return',
] as $preview) {
    $expect(str_contains($previewSource, "'" . $preview . "'"), 'Manual PDF preview type disappeared: ' . $preview);
}

$manualSource = $read('src/Controller/ManualFormController.php');
$pdfSource = $read('src/Controller/PdfController.php');
$mailController = $read('src/Controller/MailController.php');
$resourceSource = $read('src/Controller/ResourceController.php');
$configSource = $read('src/Service/ConfigService.php');
$pdfBuilder = $read('src/Pdf/PdfBuilder.php');
$pdfBase = $read('src/Pdf/PDF.php');

$expect(
    str_contains($resourceSource, 'Paths::withLogoFile')
        && str_contains($pdfBase, 'Paths::withLogoFile')
        && str_contains($configSource, 'Paths::withLogoFile'),
    'All logo readers must hold the shared lock through the actual file access.'
);
$expect(
    substr_count($pdfBuilder, 'Utils::applyTemplatePreservingLiteralTags($config[') >= 6,
    'Standard and demo computer, printer and phone PDF titles must preserve literal tag-shaped text.'
);

$expect(str_contains($manualSource, 'Session::haveRight(\\User::$rightname, READ)'), 'Manual PDF endpoint must check GLPI user read permission.');
$expect(str_contains($manualSource, '$targetUser->can($userId, READ)'), 'Manual PDF endpoint must authorize the target user.');
$expect(str_contains($previewSource, 'Session::haveRight(\\Config::$rightname, UPDATE)'), 'Configuration previews must require config update rights.');
$expect(str_contains($mailController, "\$request->isMethod('POST')"), 'Mail endpoint must reject non-POST requests.');
$expect(str_contains($resourceSource, 'Session::checkRight(\\Config::$rightname, UPDATE)'), 'Institutional logo resource must be protected by config permissions.');
$expect(
    str_contains($pdfBuilder, '$item->can($id, READ)')
        && !str_contains($pdfBuilder, '$item->canView()')
        && str_contains($pdfBuilder, "'is_template' => 0"),
    'PDF asset queries must use item-level READ authorization and exclude templates.'
);
$mailServiceSource = $read('src/Service/MailService.php');
$expect(
    substr_count($pdfBuilder, '$user->can($user_id, READ)') >= 3
        && str_contains($pdfSource, '$user->can($userId, READ)')
        && str_contains($mailServiceSource, '$user->can($user_id, READ)'),
    'Every PDF builder, the PDF controller and email handler must authorize the loaded target user with per-record READ.'
);
$expect(
    str_contains($pdfSource, 'catch (\\DomainException|\\RuntimeException $e)'),
    'The individual PDF controller must handle the explicit no-assigned-assets exception as a user-facing error.'
);
$expect(str_contains($pdfSource, 'random_bytes(32)'), 'PDF download tickets must use cryptographically strong tokens.');
$expect(
    str_contains($pdfSource, 'expires')
    && str_contains($pdfSource, 'PdfTempFileManager::isManagedTemporaryPdf($path)'),
    'PDF tickets must be time-limited and serve only verified managed temporary files.'
);
$expect(str_contains($pdfSource, 'X-Content-Type-Options'), 'PDF responses must set nosniff.');
$expect(
    str_contains($pdfSource, 'createTemporaryPdf()')
        && str_contains($pdfSource, 'addMessageAfterRedirect($e->getMessage(), false, ERROR)'),
    'Temporary directory validation errors must be converted into an actionable flash message and redirect.'
);
$expect(str_contains($setup, "'csp_compliant' => true"), 'The plugin must strictly declare CSP compatibility after migrating owned scripts and handlers.');
$csrfTokenSource = $read('src/Service/CsrfToken.php');
$cspNonceSource = $read('src/Service/CspNonce.php');
$utilsSource = $read('src/Utils.php');
$userTabSource = $read('src/UserTab.php');
$expect(
    str_contains($csrfTokenSource, "version_compare(\$glpiVersion, '12.0.0', '>=')")
        && str_contains($csrfTokenSource, 'Session::getNewCSRFToken')
        && !str_contains($utilsSource, 'getNewCSRFToken')
        && !str_contains($userTabSource, 'Utils::csrfToken'),
    'The legacy GLPI 11 CSRF token API must be isolated in the version-aware provider.'
);
$expect(
    str_contains($cspNonceSource, 'class_exists(CspState::class)')
        && str_contains($cspNonceSource, 'class_exists(NonceContext::class)')
        && str_contains($cspNonceSource, 'NonceContext::getServiceInstance()->getNonce()'),
    'CSP nonce resolution must support GLPI 13 without CspState and preserve GLPI 11/12 state checks.'
);
$twigSource = $read('src/Twig.php');
$expect(str_contains($twigSource, "TwigFunction('csp_nonce'") && str_contains($twigSource, 'CspNonce::get()'), 'The plugin-owned Twig environment must expose GLPI request nonces.');
$expect(str_contains($pdfSource, 'PdfTempFileManager::cleanupStaleFiles()'), 'PDF generation must clean orphaned files created by the plugin.');
$tempFileManagerSource = $read('src/Service/PdfTempFileManager.php');
$expect(
    str_contains($tempFileManagerSource, "private const FILE_PREFIX = 'responsivas_pdf_'")
    && str_contains($tempFileManagerSource, 'responsivas_pdf_[a-f0-9]{32}'),
    'Temporary PDF cleanup must use the strict plugin-owned random PDF filename pattern.'
);
$expect(
    str_contains($tempFileManagerSource, 'createTemporaryPdf()')
    && str_contains($tempFileManagerSource, 'isPrivateDirectorySafe')
    && str_contains($tempFileManagerSource, 'isTrustedPosixDirectoryChain')
    && str_contains($tempFileManagerSource, '$processOwnerId')
    && str_contains($tempFileManagerSource, '$isProcessOwned')
    && str_contains($tempFileManagerSource, 'configuredWindowsPrivateRoot')
    && str_contains($tempFileManagerSource, 'RESPONSIVAS_PRIVATE_TEMP_DIR_ACL_VERIFIED')
    && str_contains($tempFileManagerSource, '0700'),
    'PDF generation must validate protected POSIX ancestors and require an explicitly provisioned Windows ACL.'
);
$expect(
    str_contains($tempFileManagerSource, 'LEGACY_FILE_PATTERN')
    && str_contains($tempFileManagerSource, 'isLegacyTemporaryPdf')
    && str_contains($pdfSource, 'PdfTempFileManager::deleteTicketFile($path)'),
    'Expired session tickets must retire only individually verified legacy 1.6.7 PDF paths.'
);
$expect(
    str_contains($tempFileManagerSource, "fopen(\$path, 'x+b')")
    && str_contains($tempFileManagerSource, 'writeTemporaryPdf')
    && str_contains($tempFileManagerSource, '@fstat($handle)'),
    'Temporary PDFs must be created exclusively and written through the original verified file descriptor.'
);
$expect(
    str_contains($pdfSource, 'PdfTempFileManager::writeTemporaryPdf($tempHandle, $content)')
    && str_contains($pdfSource, 'PdfTempFileManager::isManagedTemporaryPdf($path)'),
    'PDF generation and serving must use the verified temporary-file manager.'
);
$expect(str_contains($configSource, 'exportableKeys()'), 'Configuration export/import must use an explicit allow-list.');
$expect(str_contains($configSource, 'base64_decode((string)$data[\'logo\'][\'data\'], true)'), 'Logo imports must use strict Base64 decoding.');
$expect(str_contains($configSource, "=== 'image/png'") && str_contains($configSource, '500 * 1024'), 'Logo imports must validate MIME and size.');
$expect(str_contains($pdfBase, 'getAutoPageBreak()') && str_contains($pdfBase, 'getBreakMargin()') && str_contains($pdfBase, 'finally'), 'PDF footer must restore TCPDF page-break state.');
$expect(str_contains($pdfSource, 'Output($filename, \'S\')'), 'PDF generation must use in-memory output for GLPI 11/12 compatibility.');
$pcPreviewStart = strpos($pdfBuilder, 'if ($type === \'pc\') {');
$pcPreviewCurrency = $pcPreviewStart === false ? false : strpos($pdfBuilder, '$currency = !empty($config[\'currency\'])', $pcPreviewStart);
$pcVarsStart = $pcPreviewStart === false ? false : strpos($pdfBuilder, '$pc_vars = [', $pcPreviewStart);
$pcPriceStart = $pcVarsStart === false ? false : strpos($pdfBuilder, "'{precio}' =>", $pcVarsStart);
$pcInvoiceVarsStart = $pcVarsStart === false ? false : strpos($pdfBuilder, '$pc_vu_demo_vars = [', $pcVarsStart);
$pcInvoicePriceStart = $pcInvoiceVarsStart === false ? false : strpos($pdfBuilder, "'{precio}'       =>", $pcInvoiceVarsStart);
$expect(
    $pcPreviewCurrency !== false
        && $pcVarsStart !== false
        && $pcPriceStart !== false
        && $pcInvoicePriceStart !== false
        && $pcPreviewCurrency < $pcVarsStart
        && $pcPreviewCurrency < $pcPriceStart
        && $pcPreviewCurrency < $pcInvoicePriceStart,
    'Computer preview must initialize currency before both price substitutions.'
);
$pcPreviewPriceEscaped = str_contains($pdfBuilder, "'{precio}' => Utils::escape(trim(\$currency . ' 15,000.00'))");
$pcInvoicePriceEscaped = str_contains($pdfBuilder, "'{precio}'       => Utils::escape(trim(\$currency . ' 15,000.00'))");
$phonePreviewPriceEscaped = str_contains($pdfBuilder, "'{precio}'        => Utils::escape(trim(\$currency . ' 7,500.00'))");
$expect(
    $pcPreviewPriceEscaped && $pcInvoicePriceEscaped && $phonePreviewPriceEscaped,
    'Each Computer, Computer invoice-clause and Phone demo price substitution must escape currency before PDF HTML rendering.'
);
$expect(str_contains($read('src/Service/PdfTempFileManager.php'), 'STALE_AFTER_SECONDS = 3600'), 'Orphaned PDF cleanup must retain its documented one-hour grace period.');

$pageTemplate = $read('templates/config/page.html.twig');
$userTemplate = $read('templates/user/tab.html.twig');
$expect(str_contains($pageTemplate, 'name="_glpi_csrf_token"'), 'Configuration form must include the GLPI CSRF token.');
$expect(str_contains($pageTemplate, 'responsivasTabs'), 'Configuration page must preserve the published tab navigation.');
$firstSubmitterAt = strpos($pageTemplate, '<button type="submit"');
$defaultSaveAt = strpos($pageTemplate, '<button type="submit" name="update" value="1"');
$expect(
    $defaultSaveAt !== false && $defaultSaveAt === $firstSubmitterAt,
    'Configuration form must make Save the default submitter when Enter is pressed.'
);
$pdfBuilder = $read('src/Pdf/PdfBuilder.php');
$utilsSource = $read('src/Utils.php');
$expectedPhoneFlow = <<<'PHONE_FLOW'
Utils::renderTemplate(
            Utils::applyTemplate($config['pho_clausulas'] ?? '', $pho_vars),
            false
         )
PHONE_FLOW;
$expect(
    str_contains($utilsSource, 'bool $keepParagraphsTogether = true')
        && str_contains($pdfBuilder, $expectedPhoneFlow),
    'Phone-only flowing clause rendering must be opt-in and leave the default template behavior intact.'
);
$expect(
    str_contains($pdfBuilder, 'private static function renderPhoneSignatureBlock(')
        && str_contains($pdfBuilder, '$pdf->getBreakMargin()')
        && str_contains($pdfBuilder, '$pdf->GetY() + $topGap'),
    'Phone contract signatures must use the current PDF cursor and footer-safe page boundary.'
);
$expect(
    str_contains($pdfBuilder, 'setQrForPage($contentPage, $asset_url)')
        && str_contains($pdfBuilder, 'setQrForPage($previewPage, $CFG_GLPI'),
    'Every real and preview continuation page must retain its QR code.'
);

foreach (['tab_email', 'tab_general', 'tab_pc', 'tab_pri', 'tab_pho'] as $template) {
    $expect(is_file($root . '/templates/config/' . $template . '.html.twig'), 'Configuration tab template is missing: ' . $template);
}
$expect(str_contains($userTemplate, 'name="_glpi_csrf_token"'), 'User actions must include CSRF tokens.');
$expect(str_contains($userTemplate, 'data-resp-pdf-form'), 'PDF generation form contract disappeared from the user tab.');
$pageTemplate = $read('templates/config/page.html.twig');
$variableHints = $read('templates/partials/variable_hints.html.twig');
$generalTemplate = $read('templates/config/tab_general.html.twig');
$userTabScript = $read('public/js/user-tab.js');
$expect(str_contains($pageTemplate, '<script nonce="{{ csp_nonce() }}">'), 'Inline scripts in the Configuration view must carry a request-specific CSP nonce.');
$expect(!str_contains($userTemplate, '<script'), 'The AJAX-loaded User tab must not include inline scripts whose nonce belongs to the fragment response.');
$expect(
    str_contains($setup, 'Hooks::ADD_JAVASCRIPT')
        && str_contains($setup, 'user.form.php')
        && str_contains($setup, "'js/user-tab.js'"),
    'The User-tab behavior must load through GLPI on the parent User form page so it receives the document CSP nonce.'
);
$expect(
    str_contains($userTemplate, 'data-resp-send="1"')
        && str_contains($userTabScript, "document.addEventListener('click'")
        && str_contains($userTabScript, "document.addEventListener('submit'"),
    'The AJAX-loaded User tab must use page-level delegated email, PDF and form-submit handlers.'
);
$expect(str_contains($variableHints, 'data-resp-var=') && !str_contains($variableHints, 'onclick'), 'Variable insertion must use data attributes rather than inline onclick handlers.');
$expect(str_contains($generalTemplate, 'name="check_updates"'), 'The General configuration tab must expose the update-check opt-out.');
$expect(
    preg_match('/<button\\b(?=[^>]*name="normalize_legacy_text")(?=[^>]*formnovalidate)[^>]*>/s', $generalTemplate) === 1,
    'Legacy-text conversion must bypass unrelated browser required-field validation.'
);
$expect(
    !str_contains($configSource, 'Paths::logoPath()')
        && str_contains($configSource, 'private static function writePngLogo(mixed $image, int $maxBytes)'),
    'The optional logo lock must not be acquired before the guarded configuration-page logo read.'
);
$expect(
    str_contains($configSource, 'buildLegacyTextConversionPatch')
        && str_contains($configSource, 'withConfigurationWriteLock')
        && str_contains($hook, 'withConfigurationWriteLock'),
    'Configuration conversion and lifecycle writes must use a shared lock and persist only the conversion patch.'
);

$cspScanRoots = ['src', 'templates', 'public'];
foreach ($cspScanRoots as $scanRoot) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $scanRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || !in_array($fileInfo->getExtension(), ['php', 'twig', 'js'], true)) {
            continue;
        }
        $source = file_get_contents($fileInfo->getPathname());
        if (!is_string($source)) {
            $expect(false, 'Unable to read CSP scan file: ' . $fileInfo->getPathname());
            continue;
        }
        $relative = substr($fileInfo->getPathname(), strlen($root) + 1);
        $expect(!preg_match('/\\bon[a-z]+\\s*=/i', $source), $relative . ' must not contain inline event-handler attributes.');
        $expect(!preg_match('/javascript\\s*:/i', $source), $relative . ' must not contain javascript: URLs.');
        $expect(!preg_match('/setAttribute\\s*\\(\\s*[\'\"]on[a-z]+/i', $source), $relative . ' must not generate inline handlers through setAttribute().');
        $expect(!preg_match('/\\.attr\\s*\\(\\s*[\'\"]on[a-z]+/i', $source), $relative . ' must not generate inline handlers through attr().');
        if ($fileInfo->getExtension() === 'twig') {
            $expect(!preg_match('/<script\\b(?![^>]*\\bnonce\\s*=)[^>]*>/i', $source), $relative . ' contains a script tag without a CSP nonce.');
        } else {
            $expect(!preg_match('/<script\\b(?![^>]*\\bnonce\\s*=)[^>]*>/i', $source), $relative . ' must not emit a script tag without a CSP nonce.');
        }
    }
}
$expect(str_contains($hook, 'migrateConfig') && str_contains($hook, "'migrate'=>'keep'"), 'Configuration lifecycle must preserve the schema migration policy.');
$expect(str_contains($hook, "'check_updates'") && str_contains($configSource, "'check_updates'"), 'The GitHub update opt-out must be persisted and migrated for existing installations.');
$releaseWorkflow = $read('.github/workflows/release.yml');
$expect(str_contains($releaseWorkflow, 'gh release upload') && str_contains($releaseWorkflow, 'sha256sum'), 'Published releases must receive the direct install ZIP and its checksum.');

$expectedLocales = [
    'es_MX' => 'es_MX',
    'fr_FR' => 'fr_FR',
    'de_DE' => 'de_DE',
    'it_IT' => 'it_IT',
];
foreach ($expectedLocales as $locale => $language) {
    $po = $read('locales/' . $locale . '.po');
    $moPath = $root . '/locales/' . $locale . '.mo';
    $expect(str_contains($po, '"Language: ' . $language . '\\n"'), $locale . ' PO catalog has an incorrect language header.');
    $expect(is_file($moPath) && filesize($moPath) > 0, $locale . ' compiled MO catalog is missing or empty.');
}

$schematics = [
    'assets/schematics/computer_general.png',
    'assets/schematics/printer_general.png',
    'assets/schematics/phone_general.png',
    'assets/schematics/damage_icons/scratch.png',
    'assets/schematics/damage_icons/impact.png',
    'assets/schematics/damage_icons/wear.png',
    'assets/schematics/damage_icons/missing.png',
    'logo.png',
    'config.png',
    'user.png',
];
foreach ($schematics as $relative) {
    $image = @getimagesize($root . '/' . $relative);
    $expect(
        is_array($image) && ($image['mime'] ?? '') === 'image/png',
        sprintf('Expected a valid PNG image: %s', $relative)
    );
}

if ($errors !== []) {
    fwrite(STDERR, "Responsivas release validation failed:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}

fwrite(STDOUT, sprintf(
    "Responsivas %s release metadata, security contracts, UI resources and layout are valid (%d checks).\n",
    $version,
    $checks
));
