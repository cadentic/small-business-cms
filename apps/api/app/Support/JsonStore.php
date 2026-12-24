<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Small helper around the JSON files this app uses as its data store.
 *
 * Public files (read by the front end) live in public/json, private files
 * (accounts, registrations, invoices, enquiries) live in storage/app/private
 * so the web server never serves them.
 */
final class JsonStore
{
    public static function publicPath(string $relative): string
    {
        return public_path('json/'.ltrim($relative, '/'));
    }

    public static function privatePath(string $relative = ''): string
    {
        return storage_path('app/private/'.ltrim($relative, '/'));
    }

    public static function read(string $path, mixed $default = []): mixed
    {
        if (! is_file($path)) {
            return $default;
        }

        $data = json_decode((string) file_get_contents($path));

        return $data ?? $default;
    }

    public static function readRaw(string $path, string $default = '[]'): string
    {
        return is_file($path) ? (string) file_get_contents($path) : $default;
    }

    public static function write(string $path, mixed $data): void
    {
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, is_string($data) ? $data : json_encode($data), LOCK_EX);
    }

    /** Same as write(), but indented and without escaped slashes, for files people read and edit. */
    public static function writePretty(string $path, mixed $data): void
    {
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n", LOCK_EX);
    }

    /**
     * Next numeric id for a JSON list of objects that carry an "id" field.
     */
    public static function nextId(mixed $list, string $field = 'id', int $start = 1): int
    {
        if (empty($list) || ! is_array($list)) {
            return $start;
        }

        $last = end($list);

        return ((int) ($last->{$field} ?? $start - 1)) + 1;
    }
}
