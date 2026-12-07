<?php

declare(strict_types=1);

namespace GlpiPlugin\Responsivas\Service;

/**
 * Removes stale temporary PDF files created by Responsivas.
 *
 * PDF tickets expire after five minutes. A one-hour grace period prevents a
 * cleanup pass from racing with slow downloads while bounding orphan retention.
 */
final class PdfTempFileManager
{
    private const FILE_PREFIX = 'responsivas_';
    private const STALE_AFTER_SECONDS = 3600;

    /**
     * @return int Number of files successfully removed.
     */
    public static function cleanupStaleFiles(?string $directory = null, ?int $now = null): int
    {
        $directory = $directory ?? sys_get_temp_dir();
        $resolvedDirectory = realpath($directory);
        if ($resolvedDirectory === false || !is_dir($resolvedDirectory) || !is_readable($resolvedDirectory)) {
            return 0;
        }

        $cutoff = ($now ?? time()) - self::STALE_AFTER_SECONDS;
        $entries = @scandir($resolvedDirectory);
        if ($entries === false) {
            return 0;
        }

        $removed = 0;
        foreach ($entries as $entry) {
            if (!str_starts_with($entry, self::FILE_PREFIX)) {
                continue;
            }

            $candidate = $resolvedDirectory . DIRECTORY_SEPARATOR . $entry;
            if (is_link($candidate) || !is_file($candidate)) {
                continue;
            }

            $resolvedFile = realpath($candidate);
            if ($resolvedFile === false || dirname($resolvedFile) !== $resolvedDirectory) {
                continue;
            }

            $basename = basename($resolvedFile);
            if (!str_starts_with($basename, self::FILE_PREFIX)) {
                continue;
            }

            $modifiedAt = filemtime($resolvedFile);
            if ($modifiedAt === false || $modifiedAt > $cutoff) {
                continue;
            }

            if (@unlink($resolvedFile)) {
                $removed++;
            }
        }

        return $removed;
    }
}
