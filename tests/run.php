<?php
declare(strict_types=1);

use GlpiPlugin\Responsivas\Paths;
use GlpiPlugin\Responsivas\Pdf\PdfBuilder;
use GlpiPlugin\Responsivas\Service\PdfTempFileManager;
use GlpiPlugin\Responsivas\Service\ConfigService;
use GlpiPlugin\Responsivas\Service\UpdateChecker;
use GlpiPlugin\Responsivas\UserTab;
use GlpiPlugin\Responsivas\Utils;

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . PHP_EOL
            . 'Expected: ' . var_export($expected, true) . PHP_EOL
            . 'Actual:   ' . var_export($actual, true)
        );
    }
};

$assertTrue = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assertFalse = static function (bool $condition, string $message): void {
    if ($condition) {
        throw new RuntimeException($message);
    }
};

$assertThrows = static function (callable $callback, string $class, string $message): void {
    try {
        $callback();
    } catch (Throwable $error) {
        if ($error instanceof $class) {
            return;
        }
        throw new RuntimeException($message . ' Unexpected exception: ' . $error::class, 0, $error);
    }

    throw new RuntimeException($message . ' No exception was thrown.');
};

$private = static function (string $class, string $method, array $arguments = []): mixed {
    return (new ReflectionMethod($class, $method))->invokeArgs(null, $arguments);
};

$tests = [
    'PDF filenames remove path and control characters' => static function () use ($assertTrue): void {
        $name = PdfBuilder::makeFilename('computer', '../Jane Doe / IT');
        $assertTrue(
            preg_match('/^computer_Jane_Doe_IT_\d{4}-\d{2}-\d{2}\.pdf$/', $name) === 1,
            'Generated filename must be a safe PDF basename.'
        );
    },

    'PDF address escapes apostrophes and preserves the literal number sign' => static function () use ($assertSame, $private): void {
        $result = $private(
            PdfBuilder::class,
            'escapePdfAddress',
            ["Calle O'Hara #57 <script>alert(1)</script>"]
        );
        $assertSame(
            'Calle O&#039;Hara <span>#</span>57 &lt;script&gt;alert(1)&lt;/script&gt;',
            $result,
            'Address must be safe for TCPDF HTML rendering.'
        );
    },

    'Target-user authorization uses per-record READ permission' => static function () use ($assertTrue, $assertFalse): void {
        CommonDBTM::$records = [
            70 => ['fields' => ['id' => 70, 'entities_id' => 1], 'viewable' => true, 'can_read' => true],
            71 => ['fields' => ['id' => 71, 'entities_id' => 2], 'viewable' => true, 'can_read' => false],
        ];
        $visibleUser = new User();
        $hiddenUser = new User();
        $assertTrue($visibleUser->getFromDB(70) && $visibleUser->can(70, READ), 'A target user with per-record READ must be accepted.');
        $assertTrue($hiddenUser->getFromDB(71) && $hiddenUser->canView(), 'The fixture models a class-level canView() success.');
        $assertFalse($hiddenUser->can(71, READ), 'A target user outside the viewer scope must be rejected by can($id, READ).');
    },

    'PDF preview production entry point rejects a target user without per-record READ' => static function () use ($assertSame, $assertTrue): void {
        CommonDBTM::$records = [
            71 => ['fields' => ['id' => 71, 'entities_id' => 2], 'viewable' => true, 'can_read' => false],
        ];
        User::$canCalls = [];

        $failure = null;
        try {
            PdfBuilder::buildPreview('pc', 71, []);
        } catch (RuntimeException $error) {
            $failure = $error;
        }

        $assertTrue(
            $failure instanceof RuntimeException && $failure->getMessage() === 'User not found.',
            'The production preview entry point must reject a denied target user with its authorization error.'
        );
        $assertSame(
            [[71, READ]],
            User::$canCalls,
            'PdfBuilder::buildPreview() must request READ permission for the exact target user ID.'
        );
    },

    'Phone preview eligibility excludes template phones' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [
            891 => ['fields' => ['id' => 891, 'users_id' => 989, 'phonetypes_id' => 5, 'is_deleted' => 0, 'is_template' => 1], 'viewable' => true, 'can_read' => true],
        ];
        $assertSame(false, $private(PdfBuilder::class, 'userHasPhones', [989, ['cellphone_type_id' => 5]]), 'A template phone alone must not make the production preview treat inventory as assigned.');
    },

    'Manual responsibility forms exclude template assets' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [
            892 => ['fields' => ['id' => 892, 'users_id' => 989, 'is_deleted' => 0, 'is_template' => 1], 'viewable' => true, 'can_read' => true],
            893 => ['fields' => ['id' => 893, 'users_id' => 989, 'is_deleted' => 0, 'is_template' => 0], 'viewable' => true, 'can_read' => true],
        ];
        $assets = $private(PdfBuilder::class, 'getManualAssets', ['Computer', 989]);
        $assertSame([893], array_map(static fn(array $asset): int => (int)$asset['id'], $assets), 'Manual forms must include only assigned non-template assets.');
    },

    'User-tab badge counts use item READ rights, retain recursive access, and omit templates' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [
            81 => ['fields' => ['id' => 81, 'users_id' => 99, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 1], 'viewable' => true, 'can_read' => true],
            82 => ['fields' => ['id' => 82, 'users_id' => 99, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 2], 'viewable' => true, 'can_read' => false],
            83 => ['fields' => ['id' => 83, 'users_id' => 99, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 1], 'viewable' => false, 'can_read' => false],
            84 => ['fields' => ['id' => 84, 'users_id' => 100, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 1], 'viewable' => true, 'can_read' => true],
            85 => ['fields' => ['id' => 85, 'users_id' => 99, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 0], 'viewable' => true, 'can_read' => false],
            87 => ['fields' => ['id' => 87, 'users_id' => 99, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 2, 'is_recursive' => 1], 'viewable' => true, 'can_read' => true],
            88 => ['fields' => ['id' => 88, 'users_id' => 99, 'is_deleted' => 0, 'is_template' => 1, 'entities_id' => 1], 'viewable' => true, 'can_read' => true],
        ];
        Session::$allowedEntities = [1];
        $count = $private(UserTab::class, 'countViewableItems', [\Computer::class, ['users_id' => 99, 'is_deleted' => 0, 'is_template' => 0]]);
        $assertSame(2, $count, 'The badge must include recursive item READ and omit denied records and templates.');
    },

    'User-tab getCounts applies production template filters' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [
            901 => ['fields' => ['id' => 901, 'users_id' => 990, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 1], 'viewable' => true, 'can_read' => true],
            902 => ['fields' => ['id' => 902, 'users_id' => 990, 'is_deleted' => 0, 'is_template' => 1, 'entities_id' => 1], 'viewable' => true, 'can_read' => true],
            903 => ['fields' => ['id' => 903, 'users_id' => 990, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 1], 'viewable' => true, 'can_read' => true],
        ];
        Config::$values['plugin_responsivas'] = ['cellphone_type_id' => 0];
        $cache = new \ReflectionProperty(UserTab::class, 'cache');
        $cache->setAccessible(true);
        $cache->setValue(null, []);
        $getCounts = new \ReflectionMethod(UserTab::class, 'getCounts');
        $getCounts->setAccessible(true);

        $counts = $getCounts->invoke(null, 990);
        $assertSame(2, $counts['computers'], 'Production computer badge query must exclude templates.');
        $assertSame(2, $counts['printers'], 'Production printer badge query must exclude templates.');
        $assertSame(0, $counts['phones'], 'Phone badge remains disabled without a configured type.');
        $assertSame(4, $counts['total'], 'Badge total must sum only eligible non-template assets.');
    },

    'User-tab badge counts respect allowed and denied root entity access' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [
            86 => ['fields' => ['id' => 86, 'users_id' => 99, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => 0], 'viewable' => true, 'can_read' => false],
        ];

        Session::$allowedEntities = [1];
        $deniedRootCount = $private(UserTab::class, 'countViewableItems', [\Computer::class, ['users_id' => 99, 'is_deleted' => 0, 'is_template' => 0]]);
        $assertSame(0, $deniedRootCount, 'GLPI item READ must deny the root-entity asset.');

        Session::$allowedEntities = [0];
        CommonDBTM::$records[86]['can_read'] = true;
        $allowedRootCount = $private(UserTab::class, 'countViewableItems', [\Computer::class, ['users_id' => 99, 'is_deleted' => 0, 'is_template' => 0]]);
        $assertSame(1, $allowedRootCount, 'GLPI item READ must allow the root-entity asset when granted.');
    },

    'Update checker respects the administrator opt-out' => static function () use ($assertSame): void {
        $assertSame(null, UpdateChecker::latest(false), 'Disabled release checks must not contact GitHub or return a version.');
    },

    'Update checker selects the highest stable published semantic version' => static function () use ($assertSame, $private): void {
        $releases = [
            ['tag_name' => '1.6.9', 'draft' => false, 'prerelease' => false],
            ['tag_name' => '1.6.10', 'draft' => false, 'prerelease' => false],
            ['tag_name' => '1.6.11', 'draft' => false, 'prerelease' => false],
            ['tag_name' => '1.7.0-beta.1', 'draft' => false, 'prerelease' => true],
            ['tag_name' => '9.9.9', 'draft' => true, 'prerelease' => false],
            ['tag_name' => 'not-a-version', 'draft' => false, 'prerelease' => false],
        ];
        $assertSame(
            '1.6.11',
            $private(UpdateChecker::class, 'selectLatestStableVersion', [$releases]),
            'The checker must compare semantic versions and ignore drafts, prereleases and malformed tags.'
        );
    },

    'Update checker strips an optional v prefix from release tags' => static function () use ($assertSame, $private): void {
        $releases = [
            ['tag_name' => 'v1.6.8', 'draft' => false, 'prerelease' => false],
            ['tag_name' => 'V1.6.9', 'draft' => false, 'prerelease' => false],
        ];
        $assertSame(
            '1.6.9',
            $private(UpdateChecker::class, 'selectLatestStableVersion', [$releases]),
            'A v/V prefix must be removed before comparing stable versions.'
        );
    },

    'Update checker compares stable versions across publication-ordered pages' => static function () use ($assertSame, $private): void {
        $firstPage = [
            ['tag_name' => '1.6.9', 'draft' => false, 'prerelease' => false],
        ];
        $secondPage = [
            ['tag_name' => '1.6.10', 'draft' => false, 'prerelease' => false],
        ];

        $assertSame(
            '1.6.10',
            $private(UpdateChecker::class, 'selectLatestStableVersion', [array_merge($firstPage, $secondPage)]),
            'The highest semantic version must win even when it appears on a later publication-ordered page.'
        );
    },

    'Update checker handles a response with no HTTP headers' => static function () use ($assertSame, $private): void {
        $assertSame(
            0,
            $private(UpdateChecker::class, 'responseStatus', [[]]),
            'Missing HTTP response headers must be treated as an empty list.'
        );
    },

    'Configuration import preserves ambiguous unversioned text and normalizes known legacy exports' => static function () use ($assertSame): void {
        $import = static function (array $payload): void {
            $path = tempnam(sys_get_temp_dir(), 'responsivas-config-import-');
            if ($path === false) {
                throw new RuntimeException('Could not create configuration import fixture.');
            }
            try {
                $json = json_encode($payload, JSON_THROW_ON_ERROR);
                file_put_contents($path, $json);
                $method = new ReflectionMethod(ConfigService::class, 'importConfiguration');
                $method->setAccessible(true);
                $method->invoke(null, [
                    'error' => UPLOAD_ERR_OK,
                    'size' => strlen($json),
                    'tmp_name' => $path,
                ]);
            } finally {
                @unlink($path);
            }
        };

        Config::$values = ['plugin_responsivas' => []];
        $import([
            'format' => 'responsivas-config',
            'format_version' => 1,
            'configuration' => [
                'company_name' => 'Acme &amp; Co',
                'pc_titulo' => 'Model <Laptop>',
            ],
        ]);
        $values = Config::getConfigurationValues('plugin_responsivas');
        $assertSame('Acme &amp; Co', $values['company_name'], 'An unversioned backup must preserve literal entity text.');
        $assertSame('Model <Laptop>', $values['pc_titulo'], 'An unversioned backup must preserve literal tag-shaped text.');

        $import([
            'format' => 'responsivas-config',
            'format_version' => 1,
            'plugin_version' => '1.6.11',
            'configuration' => [
                'company_name' => 'Acme &amp; Co',
                'pc_titulo' => 'Model &lt;Laptop&gt;',
            ],
        ]);
        $values = Config::getConfigurationValues('plugin_responsivas');
        $assertSame('Acme & Co', $values['company_name'], 'A known pre-1.6.12 backup must decode legacy escaped company text.');
        $assertSame('Model <Laptop>', $values['pc_titulo'], 'A known pre-1.6.12 backup must decode legacy escaped titles.');
    },

    'PDF builders skip empty inventory before validating unused templates' => static function () use ($assertThrows): void {
        CommonDBTM::$records = [
            990 => [
                'fields' => ['id' => 990, 'name' => 'Test User'],
                'viewable' => true,
                'can_read' => true,
            ],
        ];
        Config::$values['plugin_responsivas'] = ['cellphone_type_id' => 5];

        $assertThrows(
            static fn() => PdfBuilder::buildComputerPdf(990),
            \DomainException::class,
            'Computer generation with no assigned computers must skip template validation and report no inventory.'
        );
        $assertThrows(
            static fn() => PdfBuilder::buildPrinterPdf(990),
            \DomainException::class,
            'Printer generation with no assigned printers must skip template validation and report no inventory.'
        );
        $assertThrows(
            static fn() => PdfBuilder::buildPhonePdf(990),
            \DomainException::class,
            'Phone generation with no assigned phones must skip template validation and report no inventory.'
        );
    },

    'PDF object authorization rejects missing records and invalid IDs' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [];
        Session::$allowedEntities = [1];
        $assertSame(null, $private(PdfBuilder::class, 'loadViewableItem', [new CommonDBTM(), 0]), 'Zero ID must be rejected.');
        $assertSame(null, $private(PdfBuilder::class, 'loadViewableItem', [new CommonDBTM(), 123]), 'Missing asset must be rejected.');
    },

    'PDF object authorization rejects records without read permission' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [
            10 => ['fields' => ['entities_id' => 1], 'viewable' => false],
        ];
        $assertSame(null, $private(PdfBuilder::class, 'loadViewableItem', [new CommonDBTM(), 10]), 'Non-viewable asset must be rejected.');
    },

    'PDF object authorization enforces GLPI entity access' => static function () use ($assertSame, $assertTrue, $private): void {
        CommonDBTM::$records = [
            20 => ['fields' => ['entities_id' => 2, 'name' => 'Laptop'], 'viewable' => true, 'can_read' => false],
        ];
        Session::$allowedEntities = [1];
        $assertSame(null, $private(PdfBuilder::class, 'loadViewableItem', [new CommonDBTM(), 20]), 'Cross-entity asset must be rejected.');

        Session::$allowedEntities = [1, 2];
        CommonDBTM::$records[20]['can_read'] = true;
        $item = $private(PdfBuilder::class, 'loadViewableItem', [new CommonDBTM(), 20]);
        $assertTrue($item instanceof CommonDBTM, 'Viewable asset in an accessible entity must be accepted.');
    },

    'PDF batch filtering excludes unauthorized assets' => static function () use ($assertSame, $private): void {
        CommonDBTM::$records = [
            31 => ['fields' => ['id' => 31, 'name' => 'Visible'], 'viewable' => true],
            32 => ['fields' => ['id' => 32, 'name' => 'Denied'], 'viewable' => false],
        ];
        Session::$allowedEntities = [1];
        $rows = $private(
            PdfBuilder::class,
            'filterViewableRows',
            [\Computer::class, [['id' => 31], ['id' => 32], ['id' => 999]]]
        );
        $assertSame([['id' => 31, 'name' => 'Visible']], $rows, 'Only authorized rows should enter generated documents.');
    },

    'PDF entity location requires city and state while country remains optional' => static function () use ($assertSame, $assertThrows, $private): void {
        Entity::$records = [
            1 => ['fields' => ['town' => 'Hermosillo', 'state' => 'Sonora', 'country' => ''], 'viewable' => true],
        ];
        Session::$activeEntity = 1;
        $data = $private(PdfBuilder::class, 'getActiveEntityLocationData');
        $assertSame(['Hermosillo', 'Sonora'], $data['parts'], 'Configured city and state must be retained.');
        $assertSame([], $data['missing'], 'Country must remain optional.');
        $assertSame('Hermosillo, Sonora', $private(PdfBuilder::class, 'getActiveEntityLocation'), 'Location string should be stable.');

        Entity::$records[1]['fields']['town'] = '';
        $assertSame(['City'], $private(PdfBuilder::class, 'getActiveEntityLocationData')['missing'], 'Missing city must be reported.');
        $assertThrows(
            static fn() => PdfBuilder::validateActiveEntityLocation(),
            \GlpiPlugin\Responsivas\Exception\MissingEntityLocationException::class,
            'Incomplete entity location must prevent PDF generation.'
        );
    },

    'PDF builder reports a missing active entity' => static function () use ($assertThrows, $private): void {
        Entity::$records = [];
        $assertThrows(
            static fn() => $private(PdfBuilder::class, 'getActiveEntityLocationData'),
            RuntimeException::class,
            'An unknown active entity must be rejected.'
        );
    },

    'PDF configuration font sizes are normalized and clamped' => static function () use ($assertSame, $private): void {
        $assertSame(9.6, $private(ConfigService::class, 'normalizeFontSize', ['9.56', 10]), 'Fractional point precision must be retained.');
        $assertSame(6, $private(ConfigService::class, 'normalizeFontSize', [0, 10]), 'Font size lower bound must be 6 pt.');
        $assertSame(72, $private(ConfigService::class, 'normalizeFontSize', [120, 10]), 'Font size upper bound must be 72 pt.');
        $assertSame(9.5, $private(ConfigService::class, 'normalizeFontSize', ['invalid', 9.5]), 'Invalid values must use a safe fallback.');
    },

    'Configuration export is restricted to an explicit allow-list' => static function () use ($assertTrue, $assertFalse, $private): void {
        $keys = $private(ConfigService::class, 'exportableKeys');
        $assertTrue(in_array('pc_inspection_title', $keys, true), 'Manual inspection configuration must be exportable.');
        $assertTrue(in_array('pho_return_footer_left_2', $keys, true), 'Manual return footer configuration must be exportable.');
        $assertTrue(in_array('check_updates', $keys, true), 'The automatic update-check preference must be included in configuration backups.');
        $assertFalse(in_array('config_schema_version', $keys, true), 'Internal schema state must not be exportable.');
        $assertFalse(in_array('mail_password', $keys, true), 'Secrets must never enter the export allow-list.');
    },

    'Localized manual routes preserve every published language slug' => static function () use ($assertSame): void {
        $expected = [
            'en_GB' => ['inspection', 'return'],
            'es_MX' => ['inspeccion-visual', 'devolucion'],
            'fr_FR' => ['inspection-visuelle', 'restitution'],
            'de_DE' => ['sichtpruefung', 'rueckgabe'],
            'it_IT' => ['ispezione-visiva', 'restituzione'],
        ];
        foreach ($expected as $language => [$inspection, $return]) {
            $_SESSION['glpilanguage'] = $language;
            $assertSame($inspection, Paths::manualFormSlug('inspection'), 'Inspection slug changed for ' . $language);
            $assertSame($return, Paths::manualFormSlug('return'), 'Return slug changed for ' . $language);
        }
    },

    'Manual route rejects unrecognized forms and asset traversal' => static function () use ($assertThrows): void {
        $assertThrows(
            static fn() => Paths::manualFormSlug('../inspection'),
            InvalidArgumentException::class,
            'Invalid manual route must be rejected.'
        );
        $assertThrows(
            static fn() => Paths::assetPath('../../etc/passwd'),
            InvalidArgumentException::class,
            'Path traversal must be rejected.'
        );
    },

    'Template rendering preserves paragraphs and ordered clauses' => static function () use ($assertTrue): void {
        $html = Utils::renderTemplate("Clause one\n\n1. First\n2. Second\n\nFinal paragraph");
        $assertTrue(str_contains($html, '<ol'), 'Numbered clauses must become an ordered list.');
        $assertTrue(str_contains($html, '<li>First</li>'), 'First numbered clause must be rendered.');
        $assertTrue(str_contains($html, '<li>Second</li>'), 'Second numbered clause must be rendered.');
        $assertTrue(str_contains($html, 'Final paragraph'), 'The final paragraph must remain in the document.');
    },

    'Template rendering can opt out of keeping prose paragraphs together' => static function () use ($assertTrue, $assertFalse): void {
        $template = "Opening paragraph with editable text.\n\n1. First clause\n2. Second clause\n\nFinal witness paragraph";
        $legacyHtml = Utils::renderTemplate($template);
        $flowingHtml = Utils::renderTemplate($template, false);

        $assertTrue(str_contains($legacyHtml, '<table nobr="true"'), 'The default renderer must preserve the historical indivisible paragraph layout.');
        $assertFalse(str_contains($flowingHtml, '<table nobr="true"'), 'Flowing mode must not wrap prose paragraphs in indivisible tables.');
        $assertTrue(str_contains($flowingHtml, '<p style="text-align:justify;line-height:1.2;'), 'Flowing mode must render prose as normal paragraphs.');
        $assertTrue(str_contains($flowingHtml, '<li>First clause</li>'), 'Flowing mode must preserve ordered clauses.');
        $assertTrue(str_contains($flowingHtml, '<li>Second clause</li>'), 'Flowing mode must preserve all ordered clauses.');
    },

    'Phone invoice fallback uses purchase-record labels rather than duration wording' => static function () use ($assertSame, $assertFalse, $assertTrue, $private): void {
        $fallback = $private(
            PdfBuilder::class,
            'buildPhoneInvoiceUsefulLifeFallback',
            ['2026-11-20', 'INV-42', 'Proveedor Acme']
        );

        $assertSame(
            'Registro de compra: 2026-11-20. Documento de referencia: INV-42, proveedor: Proveedor Acme. La vida útil se determinará conforme a la política interna aplicable.',
            $fallback,
            'The fallback must identify the purchase date, invoice and supplier separately.'
        );
        $assertFalse(str_contains($fallback, 'contados'), 'Purchase-record wording must not leave a duration fragment.');

        $withoutDate = $private(
            PdfBuilder::class,
            'buildPhoneInvoiceUsefulLifeFallback',
            ['N/A', 'INV-42', 'Proveedor Acme']
        );
        $assertTrue(str_contains($withoutDate, 'Registro de compra: no indicada.'), 'Missing purchase date must be labelled explicitly.');

        $escaped = $private(
            PdfBuilder::class,
            'buildPhoneInvoiceUsefulLifeFallback',
            ['2026-11-20', 'INV-42', '<script>alert(1)</script>']
        );
        $assertFalse(str_contains($escaped, '<script>'), 'Supplier text must remain HTML-escaped.');
    },

    'Configuration import submitter bypasses company-name browser validation' => static function () use ($assertTrue): void {
        $template = file_get_contents(dirname(__DIR__) . '/templates/config/tab_general.html.twig');
        $assertTrue(is_string($template), 'Configuration template must be readable.');
        $assertTrue(
            preg_match('/<button\\b(?=[^>]*name="import_config")(?=[^>]*formnovalidate)[^>]*>/s', $template) === 1,
            'Only the import submitter must bypass browser-side required-field validation.'
        );
    },

    'Phone contract prose renderer does not bundle signatures into an HTML no-break table' => static function () use ($assertTrue, $assertFalse, $private): void {
        $html = $private(
            PdfBuilder::class,
            'renderPhoPage',
            ['CONTRATO DE COMODATO', 'Opening paragraph', '<ol><li>Clause</li></ol>', 'Witness paragraph']
        );

        $assertTrue(str_contains($html, 'Opening paragraph'), 'Phone contract opening paragraph must be rendered.');
        $assertTrue(str_contains($html, '<li>Clause</li>'), 'Phone contract clauses must be rendered.');
        $assertTrue(str_contains($html, 'Witness paragraph'), 'Phone contract witness paragraph must be rendered.');
        $assertFalse(str_contains($html, 'nobr="true"'), 'Phone contract prose must be allowed to flow naturally.');
        $assertFalse(str_contains($html, 'BORROWER'), 'The HTML prose renderer must not own the signature grid.');
    },

    'Template formatting escapes markup before adding supported emphasis' => static function () use ($assertTrue, $assertFalse): void {
        $html = Utils::applyTemplate('<script>alert(1)</script> **Bold**', []);
        $assertFalse(str_contains($html, '<script>'), 'User template markup must not inject a script element.');
        $assertTrue(str_contains($html, 'alert(1)'), 'Text between unsafe tags must remain readable after tags are stripped.');
        $assertTrue(str_contains($html, '<span style="font-weight:bold">Bold</span>'), 'Supported bold formatting must remain available.');
    },


    'Temporary PDF files use a private directory, exclusive descriptor and unguessable names' => static function () use ($assertTrue, $assertSame): void {
        $temporary = PdfTempFileManager::createTemporaryPdf();
        $path = $temporary['path'];
        $handle = $temporary['handle'];
        $directory = dirname($path);
        $content = "%PDF-1.7\nResponsivas temporary file test\n";

        try {
            $assertTrue(is_resource($handle), 'Temporary PDF must remain open for descriptor-based writing.');
            $assertTrue(PdfTempFileManager::writeTemporaryPdf($handle, $content), 'PDF content must be written through the original exclusive descriptor.');
            $closed = fclose($handle);
            $handle = null;
            $assertTrue($closed, 'Temporary PDF descriptor must close successfully.');

            $resolvedDirectory = realpath($directory);
            $resolvedStorageRoot = realpath(dirname($directory));
            $assertTrue(is_file($path), 'Temporary PDF must exist after its descriptor is closed.');
            $assertTrue(
                $resolvedDirectory !== false
                && $resolvedStorageRoot !== false
                && dirname($resolvedDirectory) === $resolvedStorageRoot,
                'Temporary PDF must be stored in a dedicated directory below the verified account-scoped temp root.'
            );
            $assertTrue(
                preg_match('/^responsivas_pdf_[a-f0-9]{32}\.pdf$/D', basename($path)) === 1,
                'Temporary PDF name must contain a 128-bit random identifier.'
            );
            $assertTrue(PdfTempFileManager::isManagedTemporaryPdf($path), 'Only a verified file in the private directory may be served.');
            $assertSame($content, file_get_contents($path), 'Descriptor-based writing must persist the complete PDF bytes.');

            if (DIRECTORY_SEPARATOR !== '\\') {
                $directoryPermissions = fileperms($directory);
                $filePermissions = fileperms($path);
                $assertTrue(
                    $directoryPermissions !== false && ($directoryPermissions & 0777) === 0700,
                    'Temporary PDF directory must have private permissions.'
                );
                $assertTrue(
                    $filePermissions !== false && ($filePermissions & 0777) === 0600,
                    'Temporary PDF file must have private permissions.'
                );
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            PdfTempFileManager::deleteTemporaryPdf($path);
            @rmdir($directory);
        }
    },

    'Temporary PDF storage rejects symlink and non-private directory candidates' => static function () use ($assertFalse, $assertTrue, $private): void {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }

        $temporaryRoot = realpath(sys_get_temp_dir());
        if ($temporaryRoot === false) {
            throw new RuntimeException('Could not resolve the system temporary directory.');
        }

        $target = $temporaryRoot . '/responsivas-security-target-' . bin2hex(random_bytes(5));
        $link = $temporaryRoot . '/responsivas-security-link-' . bin2hex(random_bytes(5));
        $unsafeMode = $temporaryRoot . '/responsivas-security-mode-' . bin2hex(random_bytes(5));
        $replaceable = $temporaryRoot . '/responsivas-security-replaceable-' . bin2hex(random_bytes(5));

        if (!mkdir($target, 0700) || !mkdir($unsafeMode, 0755) || !mkdir($replaceable, 0777)) {
            throw new RuntimeException('Could not create temporary security-test directories.');
        }
        if (!@chmod($unsafeMode, 0755) || !@chmod($replaceable, 0777)) {
            @rmdir($target);
            @rmdir($unsafeMode);
            @rmdir($replaceable);
            throw new RuntimeException('Could not set the unsafe permission fixtures.');
        }

        try {
            if (!symlink($target, $link)) {
                throw new RuntimeException('Could not create the temporary symlink security fixture.');
            }

            $assertFalse(
                $private(PdfTempFileManager::class, 'isPrivateDirectorySafe', [$link]),
                'A pre-created symbolic-link directory must never be accepted as private storage.'
            );
            $assertFalse(
                $private(PdfTempFileManager::class, 'isPrivateDirectorySafe', [$unsafeMode]),
                'A directory with permissions broader than 0700 must never be accepted as private storage.'
            );
            $assertFalse(
                $private(PdfTempFileManager::class, 'isTrustedPosixDirectoryChain', [$replaceable]),
                'A group/world-writable non-sticky directory must be rejected as a temporary root.'
            );
            $assertTrue(
                $private(PdfTempFileManager::class, 'isTrustedPosixDirectoryChain', [$temporaryRoot]),
                'A root-owned sticky system temporary directory must remain supported.'
            );
        } finally {
            if (is_link($link)) {
                unlink($link);
            }
            @rmdir($target);
            @rmdir($unsafeMode);
            @rmdir($replaceable);
        }
    },

    'Orphaned PDF cleanup removes only owned stale PDFs in directories with glob metacharacters' => static function () use ($assertSame, $assertTrue, $assertFalse): void {
        $directory = sys_get_temp_dir() . '/responsivas-cleanup-[prod]-' . bin2hex(random_bytes(5));
        if (!mkdir($directory, 0700, true)) {
            throw new RuntimeException('Could not create temporary cleanup test directory.');
        }

        try {
            $now = time();
            $stale = $directory . '/responsivas_pdf_' . str_repeat('a', 32) . '.pdf';
            $fresh = $directory . '/responsivas_pdf_' . str_repeat('b', 32) . '.pdf';
            $foreignPrefix = $directory . '/responsivas_export.csv';
            $lookalike = $directory . '/responsivas_pdf_export.pdf';
            $foreignPlugin = $directory . '/other-plugin_oldpdf';
            $subdirectory = $directory . '/responsivas_pdf_' . str_repeat('c', 32) . '.pdf';
            $outside = $directory . '-outside-file';
            $symlink = $directory . '/responsivas_pdf_' . str_repeat('d', 32) . '.pdf';

            file_put_contents($stale, 'expired PDF');
            file_put_contents($fresh, 'active PDF');
            file_put_contents($foreignPrefix, 'unrelated export');
            file_put_contents($lookalike, 'unrelated PDF-like name');
            file_put_contents($foreignPlugin, 'unrelated file');
            file_put_contents($outside, 'outside target');
            mkdir($subdirectory);

            touch($stale, $now - 3601);
            touch($fresh, $now - 3599);
            touch($foreignPrefix, $now - 7200);
            touch($lookalike, $now - 7200);
            touch($foreignPlugin, $now - 7200);
            touch($subdirectory, $now - 7200);

            $hasSymlink = @symlink($outside, $symlink);
            if ($hasSymlink) {
                touch($symlink, $now - 7200);
            }

            $assertSame(1, PdfTempFileManager::cleanupStaleFiles($directory, $now), 'Only the one stale, correctly named regular PDF should be deleted.');
            $assertFalse(is_file($stale), 'Expired Responsivas PDF should be removed.');
            $assertTrue(is_file($fresh), 'A file inside the one-hour grace period must be retained.');
            $assertTrue(is_file($foreignPrefix), 'Unrelated files with the broad Responsivas prefix must be preserved.');
            $assertTrue(is_file($lookalike), 'Files that do not match the full random PDF name must be preserved.');
            $assertTrue(is_file($foreignPlugin), 'Files from other applications must never be removed.');
            $assertTrue(is_dir($subdirectory), 'Directories must never be removed.');
            if ($hasSymlink) {
                $assertTrue(is_link($symlink), 'Symlinks must never be removed by the cleanup pass.');
                $assertTrue(is_file($outside), 'The target of a symlink must remain untouched.');
            }
        } finally {
            foreach ([
                $directory . '/responsivas_pdf_' . str_repeat('a', 32) . '.pdf',
                $directory . '/responsivas_pdf_' . str_repeat('b', 32) . '.pdf',
                $directory . '/responsivas_export.csv',
                $directory . '/responsivas_pdf_export.pdf',
                $directory . '/other-plugin_oldpdf',
                $directory . '/responsivas_pdf_' . str_repeat('d', 32) . '.pdf',
                $directory . '-outside-file',
            ] as $file) {
                if (is_file($file) || is_link($file)) {
                    unlink($file);
                }
            }
            $subdirectory = $directory . '/responsivas_pdf_' . str_repeat('c', 32) . '.pdf';
            if (is_dir($subdirectory)) {
                rmdir($subdirectory);
            }
            rmdir($directory);
        }
    },

    'Legacy 1.6.7 PDF ticket deletion is restricted to verified tempnam files' => static function () use ($assertTrue, $assertFalse): void {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }

        $legacyPath = tempnam(sys_get_temp_dir(), 'responsivas_');
        if (!is_string($legacyPath)) {
            throw new RuntimeException('Could not create a legacy PDF cleanup fixture.');
        }

        $foreignPath = sys_get_temp_dir() . '/responsivas-not-tempnam-' . bin2hex(random_bytes(5));
        try {
            file_put_contents($legacyPath, "%PDF-1.4\nlegacy ticket fixture\n");
            file_put_contents($foreignPath, "%PDF-1.4\nunverified path fixture\n");

            $assertTrue(
                PdfTempFileManager::deleteTicketFile($legacyPath),
                'A recorded legacy tempnam PDF with verified owner, mode, path and signature should be removable.'
            );
            $assertFalse(is_file($legacyPath), 'The verified legacy PDF should be removed.');

            $assertFalse(
                PdfTempFileManager::deleteTicketFile($foreignPath),
                'An unverified filename must not be removed through the legacy cleanup path.'
            );
            $assertTrue(is_file($foreignPath), 'Unverified files must be preserved.');
        } finally {
            if (is_file($legacyPath)) {
                unlink($legacyPath);
            }
            if (is_file($foreignPath)) {
                unlink($foreignPath);
            }
        }
    },

    'Date formatting has a safe fallback for invalid input' => static function () use ($assertSame, $assertTrue): void {
        $assertSame('N/A', Utils::dateToText(null, 'UTC'), 'Missing date should use the documented fallback.');
        $assertSame('N/A', Utils::dateToText('not-a-date', 'UTC'), 'Invalid date should use the documented fallback.');
        $valid = Utils::dateToText('2024-01-02 12:00:00', 'UTC');
        if (class_exists('IntlDateFormatter')) {
            $assertTrue($valid !== '' && $valid !== 'N/A', 'A valid date should be localized when PHP intl is available.');
        } else {
            $assertSame('N/A', $valid, 'A valid date should use the documented safe fallback when PHP intl is unavailable.');
        }
    },
];

foreach ($tests as $name => $test) {
    try {
        $test();
        $passed++;
        fwrite(STDOUT, "[PASS] {$name}\n");
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
    }
}

fwrite(
    $failed === 0 ? STDOUT : STDERR,
    sprintf("\n%d/%d CLI business tests passed.\n", $passed, count($tests))
);

exit($failed === 0 ? 0 : 1);
