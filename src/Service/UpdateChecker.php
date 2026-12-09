<?php
declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

use GlpiPlugin\Responsivas\Paths;

final class UpdateChecker
{
    private const RELEASES_URL = 'https://api.github.com/repos/monta990/responsivas/releases?per_page=30';
    private const CACHE_TTL = 21600;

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

        $json = @file_get_contents(self::RELEASES_URL, false, $context, 0, 262144);
        $status = self::responseStatus($http_response_header ?? []);
        if (!is_string($json) || $status !== 200) {
            return $staleVersion;
        }

        $releases = json_decode($json, true);
        if (!is_array($releases) || !array_is_list($releases)) {
            return $staleVersion;
        }

        $version = self::selectLatestStableVersion($releases);
        if ($version === null) {
            return $staleVersion;
        }

        self::writeCache($cacheDir, $cache, $version);
        return $version;
    }

    /**
     * @param mixed $releases
     */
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

    /**
     * @param mixed $headers
     */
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
