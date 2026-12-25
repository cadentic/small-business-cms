<?php

namespace App\Mcp;

use App\Support\JsonStore;
use Illuminate\Support\Facades\File;

/**
 * A record of every MCP tool call: when, which key, which tool, and whether it worked.
 * Arguments and results are not kept, since they can hold customers' details. One file
 * per month in mcp-audit/ in the private data folder; the API keys screen shows the latest.
 */
final class Audit
{
    public static function write(array $key, string $tool, bool $ok, ?string $error = null, bool $flagged = false): void
    {
        $line = json_encode(array_filter([
            'at' => now()->toIso8601String(),
            'key' => $key['id'] ?? null,
            'key_name' => $key['name'] ?? null,
            'tool' => $tool,
            'ok' => $ok,
            'error' => $error,
            'injection_warning' => $flagged ?: null,
            'ip' => request()->ip(),
        ], fn ($v) => $v !== null), JSON_UNESCAPED_SLASHES);

        $path = JsonStore::privatePath('mcp-audit/'.now()->format('Y-m').'.jsonl');
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $line."\n", FILE_APPEND | LOCK_EX);
    }

    /** The latest calls, newest first. */
    public static function latest(int $count = 100, ?string $keyId = null): array
    {
        $files = glob(JsonStore::privatePath('mcp-audit/*.jsonl')) ?: [];
        rsort($files);
        $out = [];

        foreach ($files as $file) {
            $lines = array_reverse(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
            foreach ($lines as $line) {
                $row = json_decode($line, true);
                if (is_array($row) && ($keyId === null || ($row['key'] ?? null) === $keyId)) {
                    $out[] = $row;
                }
                if (count($out) >= $count) {
                    return $out;
                }
            }
        }

        return $out;
    }
}
