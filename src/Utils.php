<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas;

final class Utils
{
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Escape a flash message before passing it to GLPI's HTML message renderer.
     *
     * @psalm-taint-escape html
     */
    public static function addMessageAfterRedirect(string $message, bool $force = false, int $type = 0): void
    {
        \Session::addMessageAfterRedirect(
            htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
            $force,
            $type
        );
    }

    public static function dateToText(mixed $fecha, ?string $timezone = null): string
    {
        if (empty($fecha) || $fecha === '0000-00-00') {
            return __('N/A', 'responsivas');
        }

        try {
            global $CFG_GLPI;
            $tzname = $timezone ?: ($_SESSION['glpi_tz'] ?? date_default_timezone_get());
            $tz = new \DateTimeZone($tzname);
            $dt = is_numeric($fecha)
                ? (new \DateTime('@' . $fecha))->setTimezone($tz)
                : new \DateTime($fecha, $tz);

            $locale = $_SESSION['glpilanguage'] ?? ($CFG_GLPI['language'] ?? 'en_GB');
            if (!class_exists('IntlDateFormatter')) {
                return __('N/A', 'responsivas');
            }

            $fmt = new \IntlDateFormatter(
                $locale,
                \IntlDateFormatter::LONG,
                \IntlDateFormatter::NONE,
                $tz->getName(),
                \IntlDateFormatter::GREGORIAN
            );
            return (string)$fmt->format($dt);
        } catch (\Throwable) {
            return __('N/A', 'responsivas');
        }
    }

    public static function dropdownName(?int $id, string $table, string $default = 'N/A'): string
    {
        static $cache = [];
        if (!$id) {
            return $default;
        }
        if (!isset($cache[$table][$id])) {
            $cache[$table][$id] = \Dropdown::getDropdownName($table, $id);
        }
        return $cache[$table][$id];
    }

    public static function userName(int $uid): ?string
    {
        if ($uid <= 0) {
            return null;
        }
        $name = \User::getFriendlyNameById($uid);
        return $name !== '' ? self::escape($name) : null;
    }

    /**
     * @param list<string> $paragraph
     * @return array{string, list<string>, bool}
     */
    private static function flushTemplateChunk(
        array $paragraph,
        bool $inList,
        bool $keepParagraphsTogether
    ): array {
        $html = '';
        if ($inList) {
            $html .= '</ol>';
            $inList = false;
        }

        if ($paragraph !== []) {
            $content = implode('<br>', $paragraph);
            if ($keepParagraphsTogether) {
                // Preserve the historical layout for computer and printer
                // responsibilities: each prose paragraph stays on one page.
                $html .= '<table nobr="true" width="100%"><tr><td style="text-align:justify;line-height:1.2;padding-bottom:3pt;">'
                    . $content
                    . '</td></tr></table>';
            } else {
                // Phone loan clauses may contain longer editable text. Let
                // TCPDF flow these paragraphs naturally instead of moving
                // an entire paragraph to the next page and leaving a large
                // unused band above the footer.
                $html .= '<p style="text-align:justify;line-height:1.2;margin-top:0;margin-bottom:3pt;">'
                    . $content
                    . '</p>';
            }
        }

        return [$html, [], $inList];
    }

    public static function renderTemplate(string $escapedText, bool $keepParagraphsTogether = true): string
    {
        $escapedText = str_replace('\\n', "\n", $escapedText);
        $lines = explode("\n", str_replace("\r\n", "\n", $escapedText));
        $html = '';
        $inList = false;
        $lastListNumber = 0;
        /** @var list<string> $paragraph */
        $paragraph = [];

        foreach ($lines as $line) {
            $line = rtrim($line);
            if (preg_match('/^(\d+)\.\s+(.+)$/', $line, $matches)) {
                if ($paragraph !== []) {
                    [$chunk, $paragraph, $inList] = self::flushTemplateChunk(
                        $paragraph,
                        $inList,
                        $keepParagraphsTogether
                    );
                    $html .= $chunk;
                    if (!$inList) {
                        $lastListNumber = 0;
                    }
                }

                $number = max(1, (int)$matches[1]);
                if ($inList && $number !== ($lastListNumber + 1)) {
                    $html .= '</ol>';
                    $inList = false;
                }
                if (!$inList) {
                    $html .= '<ol start="' . $number . '" style="padding-left:18px;text-align:justify;line-height:1.2;">';
                    $inList = true;
                }
                $html .= '<li>' . $matches[2] . '</li>';
                $lastListNumber = $number;
                continue;
            }

            if ($line === '') {
                [$chunk, $paragraph, $inList] = self::flushTemplateChunk(
                    $paragraph,
                    $inList,
                    $keepParagraphsTogether
                );
                $html .= $chunk;
                $lastListNumber = 0;
                continue;
            }

            if ($inList) {
                [$chunk, $paragraph, $inList] = self::flushTemplateChunk(
                    $paragraph,
                    $inList,
                    $keepParagraphsTogether
                );
                $html .= $chunk;
                $lastListNumber = 0;
            }
            $paragraph[] = $line;
        }

        [$chunk] = self::flushTemplateChunk($paragraph, $inList, $keepParagraphsTogether);
        $html .= $chunk;
        return $html;
    }

    /** @param array<string, string> $vars */
    public static function applyTemplate(string $template, array $vars): string
    {
        $template = str_replace('\\n', "\n", $template);
        $template = preg_replace('/<strong>(.*?)<\/strong>/is', '**$1**', $template);
        $template = preg_replace('/<em>(.*?)<\/em>/is', '*$1*', $template);
        $template = preg_replace('/<u>(.*?)<\/u>/is', '__$1__', $template);
        $template = preg_replace('/<span\s+style=["\']font-weight\s*:\s*bold["\']>(.*?)<\/span>/is', '**$1**', $template);
        $template = preg_replace('/<span\s+style=["\']font-style\s*:\s*italic["\']>(.*?)<\/span>/is', '*$1*', $template);
        $template = preg_replace('/<span\s+style=["\']text-decoration\s*:\s*underline["\']>(.*?)<\/span>/is', '__$1__', $template);
        $template = strip_tags($template);
        $template = self::escape($template);

        $template = preg_replace_callback('/\*\*(.+?)\*\*/s', static fn($m) => '<span style="font-weight:bold">' . $m[1] . '</span>', $template);
        $template = preg_replace_callback('/\*(.+?)\*/s', static fn($m) => '<span style="font-style:italic">' . $m[1] . '</span>', $template);
        $template = preg_replace_callback(
            '/(?<!_)__(?!_)(.+?)(?<!_)__(?!_)/s',
            static function (array $matches): string {
                // Keep underscore-only signature rules literal, but allow spaces
                // around real text selected by the formatting toolbar.
                if (preg_match('/[^\\s_]/u', $matches[1]) !== 1) {
                    return $matches[0];
                }
                return '<span style="text-decoration:underline">' . $matches[1] . '</span>';
            },
            $template
        );
        return strtr($template, $vars);
    }

    /**
     * Render document titles without dropping literal tag-shaped text.
     *
     * Supported formatting tags are still interpreted by applyTemplate().
     * Other tag-shaped sequences are protected as escaped text before the
     * regular HTML sanitization step, so values such as "Model <A>" survive.
     *
     * @param array<string, string> $vars
     */
    public static function applyTemplatePreservingLiteralTags(string $template, array $vars): string
    {
        $literalTags = [];
        $template = preg_replace_callback(
            '~</?[a-z][a-z0-9:-]*(?:\\s+[^<>]*?)?/?>|</?[a-z][^<>]*>|</?[^\\s<>]+>~i',
            static function (array $match) use (&$literalTags): string {
                $tag = $match[0];
                $isSupportedTag = preg_match('~^</?(?:strong|em|u)\\s*/?>$~i', $tag) === 1
                    || preg_match('~^</span\\s*>$~i', $tag) === 1
                    || preg_match('~^<span\s+style="(?:font-weight\s*:\s*bold|font-style\s*:\s*italic|text-decoration\s*:\s*underline)"\s*>$~i', $tag) === 1
                    || preg_match("~^<span\\s+style='(?:font-weight\\s*:\\s*bold|font-style\\s*:\\s*italic|text-decoration\\s*:\\s*underline)'\\s*>$~i", $tag) === 1;

                if ($isSupportedTag) {
                    return $tag;
                }

                $token = 'RESPONSIVAS_LITERAL_TAG_' . count($literalTags) . '_TOKEN';
                $literalTags[$token] = htmlspecialchars($tag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                return $token;
            },
            $template
        );

        // Callers pass HTML-escaped values (same contract as applyTemplate()),
        // so protected fragments must not escape them a second time.
        foreach ($literalTags as $token => $literal) {
            $literalTags[$token] = strtr($literal, $vars);
        }

        $rendered = self::applyTemplate($template, $vars);
        return strtr($rendered, $literalTags);
    }

    /**
     * Render a template as plain text (for mail headers such as Subject).
     * Escape values through the HTML renderer first, then decode entities only
     * after markup is removed. This keeps user text readable without leaving
     * HTML entities in mail headers.
     *
     * @param array<string, string> $vars
     */
    public static function applyPlainTemplate(string $template, array $vars): string
    {
        $escapedVars = [];
        foreach ($vars as $key => $value) {
            $escapedVars[$key] = self::escape($value);
        }

        // Escape the template before interpolation so literal angle-bracket
        // text (for example "Entrega <Laptop>") remains visible as plain text.
        // applyTemplate() strips tags before interpolation and would delete it.
        $template = str_replace('\\n', "\n", $template);
        $text = strtr(self::escape($template), $escapedVars);

        return html_entity_decode(
            $text,
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
    }

    public static function templateEditor(string $label, string $name, string $value, string $hint, int $rows = 5): void
    {
        $value = str_replace('\\n', "\n", $value);
        $value = preg_replace('/<strong>(.*?)<\/strong>/i', '**$1**', $value);
        $value = preg_replace('/<em>(.*?)<\/em>/i', '*$1*', $value);
        $value = preg_replace('/<u>(.*?)<\/u>/i', '__$1__', $value);
        $value = preg_replace('/<span style=["\']font-weight:bold["\']>(.*?)<\/span>/i', '**$1**', $value);
        $value = preg_replace('/<span style=["\']font-style:italic["\']>(.*?)<\/span>/i', '*$1*', $value);
        $value = preg_replace('/<span style=["\']text-decoration:underline["\']>(.*?)<\/span>/i', '__$1__', $value);
        $value = strip_tags($value);

        echo Twig::env()->render('partials/template_editor.html.twig', [
            'label' => $label,
            'name' => $name,
            'value' => $value,
            'hint' => $hint,
            'rows' => $rows,
        ]);
    }

    /** @param array<string, mixed> $vars */
    public static function variableHints(array $vars): void
    {
        echo Twig::env()->render('partials/variable_hints.html.twig', ['vars' => $vars]);
    }

}
