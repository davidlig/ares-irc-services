<?php

declare(strict_types=1);

namespace App\Tests\Irc\Adapter\Protocol\UnrealUdb;

use App\Irc\Adapter\Protocol\UnrealUdb\Model\UdbBlock;
use App\Irc\Adapter\Protocol\UnrealUdb\Model\UdbDatasetCheckpoint;
use App\Irc\Adapter\Protocol\UnrealUdb\Model\UdbStreamOrigin;
use App\Irc\Adapter\Protocol\UnrealUdb\Reconciliation\UdbCapturedSnapshot;
use App\Irc\Adapter\Protocol\UnrealUdb\Reconciliation\UdbSnapshotProvider;
use App\Irc\Adapter\Protocol\UnrealUdb\Reconciliation\UdbSpoolCleaner;
use App\Irc\Adapter\Protocol\UnrealUdb\Wire\UdbUnsignedDecimal;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_count_values;
use function bin2hex;
use function class_exists;
use function count;
use function file_put_contents;
use function is_int;
use function mkdir;
use function random_bytes;
use function restore_error_handler;
use function set_error_handler;
use function str_starts_with;
use function stream_wrapper_register;
use function stream_wrapper_restore;
use function stream_wrapper_unregister;
use function sys_get_temp_dir;
use function trigger_error;

use const E_USER_WARNING;
use const E_WARNING;
use const STREAM_META_ACCESS;

#[CoversClass(UdbSpoolCleaner::class)]
#[CoversClass(UdbCapturedSnapshot::class)]
#[CoversClass(UdbSnapshotProvider::class)]
final class UdbSpoolCleanerTest extends TestCase
{
    #[Test]
    public function removesUnlistedFilesOnlyWhenSweepingAndToleratesMissingPaths(): void
    {
        $directory = sys_get_temp_dir() . '/udb-cleaner-' . bin2hex(random_bytes(8));
        $listed = $directory . '/listed.rows';
        $unlisted = $directory . '/unlisted.rows';
        $missing = $directory . '/missing.rows';
        self::assertTrue(mkdir($directory, 0o700));
        foreach ([$listed, $unlisted] as $file) {
            self::assertSame(1, file_put_contents($file, 'x'));
        }

        $checkpoint = new UdbDatasetCheckpoint(new UdbStreamOrigin('001', '1111111111111111'), UdbUnsignedDecimal::fromInt(0));
        $snapshot = new UdbCapturedSnapshot($directory, ['N' => $listed, 'C' => $listed, 'I' => $missing], [], [], $checkpoint);
        set_error_handler(static fn (int $severity, string $message): bool => str_starts_with($message, 'rmdir('), E_WARNING);
        try {
            $snapshot->close();
            self::assertFileDoesNotExist($listed);
            self::assertFileExists($unlisted);
            self::assertDirectoryExists($directory);
        } finally {
            restore_error_handler();
            UdbSpoolCleaner::remove($directory, [], true);
        }

        $snapshot->close();
        self::assertFileDoesNotExist($unlisted);
        self::assertDirectoryDoesNotExist($directory);
    }

    #[Test]
    public function captureFailureUnlinksSealedSpoolsAndPreservesTheOriginalErrorWhenRollbackThrows(): void
    {
        $failure = new \RuntimeException('Capture commit failed.');
        $sealed = [];
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new SQLitePlatform());
        $connection->method('fetchAssociative')->willReturn(['dataset_sid' => '001', 'dataset_epoch' => '1111111111111111', 'dataset_watermark' => '0']);
        $connection->method('fetchAllAssociative')->willReturn([]);
        $connection->method('commit')->willReturnCallback(static function () use ($failure, &$sealed): never {
            $sealed = array_count_values(UdbReadOnlySpoolStream::$modes);

            throw $failure;
        });
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('rollBack')->willThrowException(new \RuntimeException('Rollback failed.'));
        $provider = new UdbSnapshotProvider($connection);

        // Composer cannot autoload these classes while the native file wrapper is replaced.
        self::assertTrue(class_exists(UdbBlock::class));
        self::assertTrue(class_exists(UdbDatasetCheckpoint::class));
        self::assertTrue(class_exists(UdbStreamOrigin::class));
        self::assertTrue(class_exists(UdbUnsignedDecimal::class));
        self::assertTrue(class_exists(UdbSpoolCleaner::class));
        UdbReadOnlySpoolStream::$modes = [];
        UdbReadOnlySpoolStream::$unlinkAttempts = 0;
        self::assertTrue(stream_wrapper_unregister('file'));
        try {
            self::assertTrue(stream_wrapper_register('file', UdbReadOnlySpoolStream::class));
            try {
                $provider->capture();
                self::fail('A failed commit must not publish a snapshot.');
            } catch (\RuntimeException $error) {
                self::assertSame($failure, $error);
            }
        } finally {
            stream_wrapper_restore('file');
        }

        $blockCount = count(UdbBlock::all());
        self::assertSame($blockCount, $sealed[0o100400] ?? 0);
        self::assertSame($blockCount, UdbReadOnlySpoolStream::$unlinkAttempts);
        self::assertSame([], UdbReadOnlySpoolStream::$modes);
    }

    #[Test]
    public function closeMakesTheSpoolWritableBeforeUnlinkingIt(): void
    {
        $directory = 'udbreadonly://spool';
        $file = $directory . '/N.rows';
        UdbReadOnlySpoolStream::$modes = [$directory => 0o40700, $file => 0o100400];
        UdbReadOnlySpoolStream::$unlinkAttempts = 0;
        self::assertTrue(stream_wrapper_register('udbreadonly', UdbReadOnlySpoolStream::class));
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_WARNING | E_USER_WARNING);
        try {
            $checkpoint = new UdbDatasetCheckpoint(new UdbStreamOrigin('001', '1111111111111111'), UdbUnsignedDecimal::fromInt(0));
            $snapshot = new UdbCapturedSnapshot($directory, ['N' => $file, 'C' => $file], [], [], $checkpoint);
            $snapshot->close();
            $snapshot->close();
            unset($snapshot);
        } finally {
            restore_error_handler();
            stream_wrapper_unregister('udbreadonly');
        }

        self::assertSame([], $warnings);
        self::assertSame(1, UdbReadOnlySpoolStream::$unlinkAttempts);
        self::assertSame([], UdbReadOnlySpoolStream::$modes);
    }
}

/** Models the Windows rule that a read-only file cannot be unlinked. */
final class UdbReadOnlySpoolStream
{
    public mixed $context;

    /** @var array<string, int> */
    public static array $modes = [];

    public static int $unlinkAttempts = 0;

    public function mkdir(string $path, int $mode, int $options): bool
    {
        self::$modes[$path] = 0o40000 | $mode;

        return true;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool // dresscode:ignore naming.method -- PHP stream wrapper callback
    {
        self::$modes[$path] = 0o100600;

        return true;
    }

    public function stream_close(): void {} // dresscode:ignore naming.method -- PHP stream wrapper callback

    /** @return array{mode: int}|false */
    public function url_stat(string $path, int $flags): array|false // dresscode:ignore naming.method -- PHP stream wrapper callback
    {
        return isset(self::$modes[$path]) ? ['mode' => self::$modes[$path]] : false;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool // dresscode:ignore naming.method -- PHP stream wrapper callback
    {
        if (STREAM_META_ACCESS !== $option || !is_int($value) || !isset(self::$modes[$path])) {
            return false;
        }
        self::$modes[$path] = (self::$modes[$path] & 0o170000) | $value;

        return true;
    }

    public function unlink(string $path): bool
    {
        ++self::$unlinkAttempts;
        if (0 === ((self::$modes[$path] ?? 0) & 0o200)) {
            trigger_error('Cannot unlink a read-only spool file.', E_USER_WARNING);

            return false;
        }
        unset(self::$modes[$path]);

        return true;
    }

    public function rmdir(string $path, int $options): bool
    {
        if (1 < count(self::$modes)) {
            trigger_error('Cannot remove a non-empty spool directory.', E_USER_WARNING);

            return false;
        }
        unset(self::$modes[$path]);

        return true;
    }
}
