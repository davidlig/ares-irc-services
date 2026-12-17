<?php

declare(strict_types=1);

namespace App\Irc\Adapter\Protocol\UnrealUdb\Reconciliation;

use function array_merge;
use function array_unique;
use function chmod;
use function glob;
use function is_dir;
use function is_file;
use function rmdir;
use function unlink;

use const DIRECTORY_SEPARATOR;

final class UdbSpoolCleaner
{
    /** @param list<string> $files */
    public static function remove(string $directory, array $files, bool $sweepDirectory = false): void
    {
        if ($sweepDirectory) {
            $files = array_merge($files, glob($directory . DIRECTORY_SEPARATOR . '*') ?: []);
        }
        foreach (array_unique($files) as $file) {
            if (is_file($file)) {
                // Windows refuses to unlink read-only spool files.
                chmod($file, 0o600);
                unlink($file);
            }
        }
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
