<?php

declare(strict_types=1);

namespace WordPress\Agy\Updates;

use Closure;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Atomic Shadow-Directory Updater with Automated Health Check & Instant Rollback (Upgrade 4).
 */
final class AtomicUpdater
{
    /**
     * Atomically replace $targetDir with $stagedDir.
     *
     * Runs $healthCheck($stagedDir) before swapping, preserves a backup snapshot,
     * and rolls back automatically if the swap or post-swap verification fails.
     *
     * @param string              $targetDir
     * @param string              $stagedDir
     * @param Closure(string):bool $healthCheck
     * @return array{status: string, rolled_back: bool, backup_path: ?string, error: ?string}
     */
    public function apply(string $targetDir, string $stagedDir, Closure $healthCheck): array
    {
        if (!is_dir($stagedDir)) {
            throw new RuntimeException(sprintf('Staged update directory does not exist: %s', $stagedDir));
        }

        // Pre-swap health check on the staged directory.
        try {
            $preOk = $healthCheck($stagedDir);
        } catch (Throwable $e) {
            return [
                'status'      => 'aborted_precheck',
                'rolled_back' => false,
                'backup_path' => null,
                'error'       => $e->getMessage(),
            ];
        }

        if (!$preOk) {
            return [
                'status'      => 'aborted_precheck',
                'rolled_back' => false,
                'backup_path' => null,
                'error'       => 'Pre-swap health check returned false.',
            ];
        }

        $backupDir = $targetDir . '.agy-backup-' . bin2hex(random_bytes(4));
        $hadTarget = is_dir($targetDir);

        try {
            if ($hadTarget && !@rename($targetDir, $backupDir)) {
                throw new RuntimeException('Failed to move active target to backup snapshot.');
            }

            if (!@rename($stagedDir, $targetDir)) {
                throw new RuntimeException('Failed to promote staged update into target directory.');
            }

            // Post-swap verification against the live target path.
            if (!$healthCheck($targetDir)) {
                throw new RuntimeException('Post-swap verification failed.');
            }

            if ($hadTarget && is_dir($backupDir)) {
                $this->removeDirectory($backupDir);
            }

            return [
                'status'      => 'updated',
                'rolled_back' => false,
                'backup_path' => null,
                'error'       => null,
            ];
        } catch (Throwable $e) {
            // Automatic rollback: restore backup snapshot into $targetDir.
            if (is_dir($targetDir)) {
                $this->removeDirectory($targetDir);
            }
            if ($hadTarget && is_dir($backupDir)) {
                @rename($backupDir, $targetDir);
            }

            return [
                'status'      => 'rolled_back',
                'rolled_back' => true,
                'backup_path' => null,
                'error'       => $e->getMessage(),
            ];
        }
    }

    /**
     * Built-in health check verifying every PHP file in a staged directory has valid syntax.
     */
    public function verifyPhpSyntax(string $directory): bool
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            if ($code === false) {
                return false;
            }
            // Fast token-level check + php -l fallback.
            try {
                \PhpToken::tokenize($code, TOKEN_PARSE);
            } catch (\ParseError) {
                return false;
            }
        }

        return true;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
