<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

use GlpiPlugin\Responsivas\Paths;

final class UpdateChecker
{
    private const RELEASES_URL = 'https://api.github.com/repos/monta990/responsivas/releases';
    private const CACHE_TTL = 21600;
    private const RELEASES_PER_PAGE = 100;
    private const MAX_RELEASE_PAGES = 10;

    public static function latest(bool $enabled = true): ?string
    {
        if (!$enabled) {
            return null;
        }

        $cacheDir = Paths::filesDir();
        $cache = $cacheDir . '/release_cache.json';
        $staleVersion = self::readCachedVersion($cache);

        if ($staleVersion !== null) {
            $cached = json_decode((string)@file_get_contents($cache), true);
            if (is_array($cached)
                && isset($cached['checked_at'])
                && (time() - (int)$cached['checked_at']) >= 0
                && (time() - (int)$cached['checked_at']) < self::CACHE_TTL
            ) {
                return $staleVersion;
            }
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: application/vnd.github+json\r\nUser-Agent: Responsivas-GLPI-Plugin\r\nX-GitHub-Api-Version: 2022-11-28\r\n",
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ]);

        $allReleases = [];
        $version = null;

        // GitHub sorts this collection newest first. Continue through pages while
        // newer entries are only drafts/prereleases so a stable release is not
        // hidden behind more than the first page of tags.
        for ($page = 1; $page <= self::MAX_RELEASE_PAGES; $page++) {
            $url = self::RELEASES_URL
                . '?per_page=' . self::RELEASES_PER_PAGE
                . '&page=' . $page;
            unset($http_response_header);
            $json = @file_get_contents($url, false, $context, 0, 524288);

            // The HTTP wrapper only populates this local variable after response
            // headers arrive. A DNS/TLS/connection failure can leave it undefined.
            $localVariables = get_defined_vars();
            $responseHeaders = $localVariables['http_response_header'] ?? [];
            $status = self::responseStatus(is_array($responseHeaders) ? $responseHeaders : []);

            if (!is_string($json) || $status !== 200) {
                return $staleVersion;
            }

            $pageReleases = json_decode($json, true);
            if (!is_array($pageReleases) || !array_is_list($pageReleases)) {
                return $staleVersion;
            }

            $allReleases = array_merge($allReleases, $pageReleases);

            if (count($pageReleases) < self::RELEASES_PER_PAGE) {
                break;
            }
        }

        // Release order follows publication time, not semantic version order.
        // Select only after scanning all available pages (or reaching the cap).
        $version = self::selectLatestStableVersion($allReleases);
        if ($version === null) {
            return $staleVersion;
        }

        self::writeCache($cacheDir, $cache, $version);
        return $version;
    }

    private static function selectLatestStableVersion(array $releases): ?string
    {
        $versions = [];
        foreach ($releases as $release) {
            if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
                continue;
            }

            $tag = trim((string)($release['tag_name'] ?? ''));
            $version = preg_replace('/^[vV]/', '', $tag);
            if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+$/D', $version) !== 1) {
                continue;
            }

            $versions[] = $version;
        }

        if ($versions === []) {
            return null;
        }

        usort($versions, 'version_compare');
        return $versions[count($versions) - 1];
    }

    private static function responseStatus(array $headers): int
    {
        $status = 0;
        foreach ($headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', (string)$header, $matches) === 1) {
                $status = (int)$matches[1];
            }
        }

        return $status;
    }

    private static function readCachedVersion(string $cache): ?string
    {
        if (!is_file($cache) || !is_readable($cache)) {
            return null;
        }

        $cached = json_decode((string)@file_get_contents($cache), true);
        if (!is_array($cached)) {
            return null;
        }

        $candidate = (string)($cached['version'] ?? '');
        return preg_match('/^\d+\.\d+\.\d+$/D', $candidate) === 1 ? $candidate : null;
    }

    private static function writeCache(string $cacheDir, string $cache, string $version): void
    {
        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0750, true) && !is_dir($cacheDir)) {
            return;
        }

        $payload = json_encode(
            ['checked_at' => time(), 'version' => $version],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if (!is_string($payload)) {
            return;
        }

        try {
            $tmp = $cache . '.' . bin2hex(random_bytes(6)) . '.tmp';
        } catch (\Throwable) {
            return;
        }

        if (@file_put_contents($tmp, $payload, LOCK_EX) !== false) {
            @chmod($tmp, 0640);
            if (!@rename($tmp, $cache)) {
                @unlink($tmp);
            }
        }
    }
}
