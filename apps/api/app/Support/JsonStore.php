<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The JSON files this app uses as its data store.
 *
 * Public files (read by the front end) live in public/json. Private files (accounts,
 * registrations, tickets, invoices, enquiries) live in the private data folder, which is
 * storage/app/private unless CMS_DATA_PATH points it at a persistent volume.
 *
 * Every change goes through update(): it holds an exclusive lock on the file for the whole
 * read, change and write, and writes to a temporary file that is renamed into place, so two
 * requests at the same moment can't lose each other's changes and a crash can't leave half
 * a file behind.
 */
final class JsonStore
{
    public static function publicPath(string $relative = ''): string
    {
        return public_path('json/'.ltrim($relative, '/'));
    }

    public static function privatePath(string $relative = ''): string
    {
        $root = rtrim((string) (config('cms.data_path') ?: storage_path('app/private')), '/');

        return $root.($relative === '' ? '' : '/'.ltrim($relative, '/'));
    }

    public static function read(string $path, mixed $default = []): mixed
    {
        if (! is_file($path)) {
            return $default;
        }

        $data = json_decode((string) file_get_contents($path));

        return $data ?? $default;
    }

    /** Reads the file as PHP arrays (not objects). */
    public static function readArray(string $path, array $default = []): array
    {
        if (! is_file($path)) {
            return $default;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : $default;
    }

    public static function readRaw(string $path, string $default = '[]'): string
    {
        return is_file($path) ? (string) file_get_contents($path) : $default;
    }

    /**
     * Read, change and write one file under an exclusive lock. The callback gets the current
     * data as arrays and returns the new data; update() returns what the callback returned.
     * Return [$data, $result] from the callback with $returnPair = true to hand back something else.
     */
    public static function update(string $path, callable $change, array $default = [], bool $pretty = false, bool $returnPair = false): mixed
    {
        return self::locked($path, function () use ($path, $change, $default, $pretty, $returnPair) {
            $result = $change(self::readArray($path, $default));
            [$data, $answer] = $returnPair ? $result : [$result, $result];
            self::put($path, $data, $pretty);

            return $answer;
        });
    }

    /** Adds one record to a list file and returns it, with an "id" one above the highest so far. */
    public static function append(string $path, array $record, string $field = 'id', int $start = 1): array
    {
        return self::update($path, function (array $list) use ($record, $field, $start) {
            if (! array_key_exists($field, $record)) {
                $ids = array_filter(array_map(fn ($r) => is_array($r) ? ($r[$field] ?? null) : null, $list), 'is_numeric');
                $record = [$field => $ids ? max($ids) + 1 : $start] + $record;
            }
            $list[] = $record;

            return [$list, $record];
        }, returnPair: true);
    }

    public static function write(string $path, mixed $data): void
    {
        self::locked($path, fn () => self::put($path, $data, false));
    }

    /** Same as write(), but indented and without escaped slashes, for files people read and edit. */
    public static function writePretty(string $path, mixed $data): void
    {
        self::locked($path, fn () => self::put($path, $data, true));
    }

    /** A random, unguessable id (lowercase ULID). */
    public static function id(): string
    {
        return strtolower((string) Str::ulid());
    }

    /**
     * Next numeric id for a JSON list of objects that carry an "id" field.
     * Only safe inside update(); prefer append().
     */
    public static function nextId(mixed $list, string $field = 'id', int $start = 1): int
    {
        if (empty($list) || ! is_array($list)) {
            return $start;
        }

        $ids = array_filter(array_map(fn ($r) => is_object($r) ? ($r->{$field} ?? null) : (is_array($r) ? ($r[$field] ?? null) : null), $list), 'is_numeric');

        return $ids ? (int) max($ids) + 1 : $start;
    }

    private static function locked(string $path, callable $callback): mixed
    {
        File::ensureDirectoryExists(dirname($path));
        $lock = fopen($path.'.lock', 'c');

        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException("Could not lock {$path}.");
        }

        try {
            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function put(string $path, mixed $data, bool $pretty): void
    {
        $json = is_string($data) ? $data : json_encode(
            $data,
            ($pretty ? JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE : 0) | JSON_THROW_ON_ERROR,
        ).($pretty ? "\n" : '');

        $tmp = $path.'.'.bin2hex(random_bytes(6)).'.tmp';

        if (file_put_contents($tmp, $json) === false || ! rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Could not save {$path}.");
        }
    }
}
