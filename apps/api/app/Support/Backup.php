<?php

namespace App\Support;

use App\Builder\PageBuilder;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Zips the private data folder (accounts, registrations, tickets, invoices, enquiries)
 * and the builder content folder (pages, history, sections, templates, menus) into one
 * dated file, and keeps the newest few.
 */
final class Backup
{
    public static function folder(): string
    {
        return rtrim((string) (config('cms.backup_path') ?: storage_path('app/backups')), '/');
    }

    /** @return string the path of the new backup */
    public static function make(): string
    {
        $dir = self::folder();
        File::ensureDirectoryExists($dir);
        $path = $dir.'/backup-'.now()->format('Ymd-His').'-'.substr(bin2hex(random_bytes(3)), 0, 6).'.zip';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException("Could not create {$path}.");
        }

        $sources = [
            'data' => JsonStore::privatePath(),
            'content' => dirname(app(PageBuilder::class)->root()),
        ];

        foreach ($sources as $prefix => $root) {
            if (! is_dir($root)) {
                continue;
            }

            foreach (File::allFiles($root, true) as $file) {
                $full = $file->getPathname();
                // Lock files are empty markers, and a backup inside the data folder must not copy itself.
                if (str_ends_with($full, '.lock') || str_starts_with($full, $dir.'/')) {
                    continue;
                }
                $zip->addFile($full, $prefix.'/'.str_replace('\\', '/', $file->getRelativePathname()));
            }
        }

        // Also makes sure the file is written when both folders are still empty.
        $zip->addFromString('backup.json', json_encode(['made_at' => now()->toIso8601String(), 'app' => config('app.name'), 'folders' => array_keys($sources)], JSON_PRETTY_PRINT));
        $zip->close();

        self::prune();

        return $path;
    }

    /** Backups, newest first. */
    public static function all(): array
    {
        $files = File::glob(self::folder().'/backup-*.zip');
        rsort($files);

        return $files;
    }

    private static function prune(): void
    {
        foreach (array_slice(self::all(), max(1, (int) config('cms.backup_keep', 14))) as $old) {
            File::delete($old);
        }
    }
}
