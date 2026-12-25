<?php

namespace GlpiPlugin\Responsivas\Pdf;

use GlpiPlugin\Responsivas\Paths;

/**
 * Clase base para generación de PDFs de responsivas.
 *
 * Centraliza Header, Footer y QR para evitar duplicación en
 * computer.php, printer.php y phone.php.
 *
 * Uso:
 *   $pdf = new PDF('P', 'mm', 'LETTER');
 *   $pdf->setDocumentType('pc_font_size', 'pc');
 */
class PDF extends \TCPDF {

    /**
     * Extend TCPDF 7's local image/font allowlist with Responsivas paths.
     *
     * GLPI 12 ships TCPDF 7, whose facade delegates local file access to
     * tc-lib-file. Paths outside the engine defaults are rejected unless they
     * are explicitly trusted. Responsivas stores its bundled schematics in
     * the plugin directory and the configured logo in the GLPI plugin files
     * directory, so both locations must be allowed for PDF rendering.
     *
     * This override is harmless on older TCPDF versions that do not consume
     * this method, and avoids changing global GLPI/TCPDF security settings.
     *
     * @return array<int, string>
     */
    protected function fileAllowedPaths(): array
    {
        // TCPDF 7 (used by GLPI 12) introduced the local file allowlist.
        // TCPDF 6.x (used by GLPI 11) has no such parent method; keep the
        // override inert there so the legacy image-loading behavior is
        // completely unchanged.
        $parentClass = get_parent_class($this);
        if (!is_string($parentClass) || !method_exists($parentClass, 'fileAllowedPaths')) {
            return [];
        }

        // PHPStan's GLPI 11 stubs use TCPDF 6, which lacks the TCPDF 7 method.
        // Runtime method_exists above keeps this parent call GLPI 12-only.
        $paths = parent::fileAllowedPaths();

        foreach ([Paths::pluginDir(), Paths::filesDir()] as $path) {
            $real = realpath($path);
            if ($real !== false) {
                $paths[] = $real;
            }
        }

        return array_values(array_unique($paths));
    }

    public string $fecha_header  = '';
    public string $location      = '';
    public bool   $show_watermark = false;
    public string $watermark_text = 'PREVIEW';
    public int    $watermark_opacity = 25;

    /** Set before creating a PDF instance to enable watermark on all pages */
    public static bool $global_watermark = false;
    public static string $global_watermark_text = 'PREVIEW';

    /** @var array<int, string> */
    protected array $qr_per_page = [];
    protected ?string $qr_default_url = null;
    protected string $font_size_key = 'pc_font_size';
    protected string $footer_prefix = 'pc';

    /**
     * Configura el tipo de documento: qué clave de fuente y qué prefijo
     * de footer usar ('pc', 'pri' o 'pho').
     */
    public function setDocumentType(string $font_size_key, string $footer_prefix): void {
        $this->font_size_key = $font_size_key;
        $this->footer_prefix = $footer_prefix;
    }

    public function setQrForPage(int $page, string $url): void {
        $this->qr_per_page[$page] = $url;
    }

    /**
     * Set the QR URL used as a fallback while TCPDF automatically creates pages.
     * Explicit per-page URLs take precedence over this document-wide default.
     */
    public function setQrForAllPages(string $url): void
    {
        $this->qr_default_url = $url;
    }

    /**
     * Resolve the QR URL before a page footer is rendered.
     */
    protected function getQrUrlForPage(int $page): ?string
    {
        return $this->qr_per_page[$page] ?? $this->qr_default_url;
    }


    /**
     * Dibuja la marca de agua diagonal en una posición concreta de la página.
     * Se utiliza para las vistas previas de los formatos manuales, donde la
     * marca debe quedar sobre el esquema visual, pero no sobre el resto del
     * contenido que se renderiza después.
     */
    public function drawWatermarkAt(float $x, float $y): void
    {
        // Support both instance flag and static class flag
        if (!$this->show_watermark && !static::$global_watermark) {
            return;
        }
        $text    = $this->show_watermark ? $this->watermark_text : static::$global_watermark_text;
        $opacity = $this->watermark_opacity > 0 ? $this->watermark_opacity / 100 : 0.25; // stored as 5-100
        $this->StartTransform();
        $this->SetFont('helvetica', 'B', 52);
        $this->SetTextColor(200, 200, 200);
        $this->SetAlpha($opacity);

        $this->Rotate(45, $x, $y);
        $this->Text($x - 55, $y, $text);
        $this->Rotate(0);

        $this->SetAlpha(1);
        $this->SetTextColor(0, 0, 0);
        $this->StopTransform();
        $this->SetFont(
            \Config::getConfigurationValue('core', 'pdffont'),
            '',
            (float)(\Config::getConfigurationValues('plugin_responsivas')[$this->font_size_key] ?? 10)
        );
    }

    /**
     * Dibuja la marca de agua diagonal centrada en la página actual.
     * Se conserva para las responsivas estándar.
     */
    protected function drawWatermark(): void
    {
        $this->drawWatermarkAt(
            $this->getPageWidth() / 2,
            $this->getPageHeight() / 2
        );
    }

        public function Header(): void {
        try {
            Paths::withLogoFile(function (string $img_file): void {
                if (is_file($img_file) && is_readable($img_file)) {
                    // TCPDF reads the image before returning; keep the lock until
                    // that read completes so an upload cannot move the path away.
                    $this->Image($img_file, 20, 10, 80, 0, '', '', '', true, 300);
                }
            });
        } catch (\RuntimeException $e) {
            // Branding is optional; log lock/recovery failures and continue.
            \Toolbox::logInFile('responsivas', '[pdf-logo] ' . $e->getMessage() . "\n");
        }

        $cfg = \Config::getConfigurationValues('plugin_responsivas');
        $this->SetFont(
            \Config::getConfigurationValue('core', 'pdffont'),
            '',
            (float)($cfg[$this->font_size_key] ?? 10)
        );
        $this->SetY(15);
        $this->Cell(0, 5, $this->location . ' a ' . $this->fecha_header, 0, 1, 'R');
    }

    /**
     * Convierte marcadores **bold**, *italic*, __underline__ a HTML inline.
     * Mismo orden que responsivasApplyTemplate para resultados consistentes.
     */
    private static function fmtCell(string $text): string {
        // Footer values come from administrator configuration. Escape the raw
        // text before adding the small, supported formatting tags so arbitrary
        // HTML (including external resource URLs) cannot reach writeHTMLCell().
        $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = preg_replace_callback('/\*\*(.+?)\*\*/s', static fn($m) => '<b>'  . $m[1] . '</b>', $text);
        $text = preg_replace_callback('/\*(.+?)\*/s',       static fn($m) => '<i>'  . $m[1] . '</i>', $text);
        $text = preg_replace_callback(
            '/(?<!_)__(?!_)(.+?)(?<!_)__(?!_)/s',
            static function (array $matches): string {
                // Signature rules made only of underscores are not formatting.
                // Spaces surrounding actual text are valid underline content.
                if (preg_match('/[^\\s_]/u', $matches[1]) !== 1) {
                    return $matches[0];
                }
                return '<u>' . $matches[1] . '</u>';
            },
            $text
        );
        return $text;
    }

    public function Footer(): void
    {
        // TCPDF 7.0.7 / tc-lib-pdf 8.68.5 defers Header/Footer rendering.
        // Flowing HTML written below the automatic page-break margin can
        // otherwise be moved to another page (or create an extra final page).
        // Disable page breaks only while drawing this fixed footer, then
        // restore the exact state and margin for the document/page.
        $autoPageBreak = $this->getAutoPageBreak();
        $breakMargin = $this->getBreakMargin();
        $this->setAutoPageBreak(false, $breakMargin);

        try {
            $this->SetY(-20);

            $cfg = \Config::getConfigurationValues('plugin_responsivas');
            $p   = $this->footer_prefix;
            $fs  = (float)($cfg[$this->font_size_key] ?? 10);

            $this->SetFont(\Config::getConfigurationValue('core', 'pdffont'), '', $fs);

            $pageW = $this->getPageWidth() - $this->getMargins()['left'] - $this->getMargins()['right'];
            $half  = $pageW / 2;
            $h     = 5;
            $x     = $this->getMargins()['left'];

            // Fila 1: capturar Y antes de escribir para que ambas celdas queden en la misma línea.
            $y1 = $this->GetY();
            $this->writeHTMLCell($half, $h, $x,         $y1, self::fmtCell($cfg["{$p}_footer_left_1"]  ?? ''), 0, 0, false, true, 'L');
            $this->writeHTMLCell($half, $h, $x + $half, $y1, self::fmtCell($cfg["{$p}_footer_right_1"] ?? ''), 0, 1, false, true, 'R');

            // Fila 2: inferior izquierda | inferior derecha.
            $y2 = $this->GetY();
            $this->writeHTMLCell($half, $h, $x,         $y2, self::fmtCell($cfg["{$p}_footer_left_2"]  ?? ''), 0, 0, false, true, 'L');
            $this->writeHTMLCell($half, $h, $x + $half, $y2, self::fmtCell($cfg["{$p}_footer_right_2"] ?? ''), 0, 0, false, true, 'R');

            $page = $this->getPage();
            $qrUrl = $this->getQrUrlForPage($page);
            if (
                $page > 0
                && ((int)($cfg['show_qr'] ?? 0) === 1)
                && $qrUrl !== null
            ) {
                $qr_size = 18;
                $x = ($this->getPageWidth() - $qr_size) / 2;
                $y = $this->getPageHeight() - 25;

                $this->write2DBarcode(
                    $qrUrl,
                    'QRCODE,M',
                    $x, $y,
                    $qr_size, $qr_size,
                    ['border' => 0, 'padding' => 1, 'fgcolor' => [0, 0, 0], 'bgcolor' => false],
                    'N'
                );

                // Both TCPDF 6.11.3 and 7.0.7 accept six arguments.
                // The previous seventh tooltip argument was silently ignored.
                $this->Link(
                    $x, $y,
                    $qr_size, $qr_size,
                    $qrUrl,
                    0
                );
            }

            // Standard responsibility previews keep the watermark in the footer
            // layer. Manual previews place it explicitly over their visual map.
            if (
                !str_ends_with($this->footer_prefix, '_inspection')
                && !str_ends_with($this->footer_prefix, '_return')
            ) {
                $this->drawWatermark();
            }
        } finally {
            $this->setAutoPageBreak($autoPageBreak, $breakMargin);
        }
    }
}
