<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * A record of each cookie choice made in the banner, as proof of consent: a random id the
 * browser keeps in its consent cookie, the choices, the cookie policy version shown, the
 * time, and a keyed hash of the address (not the address itself). One file per month in
 * consents/ in the private data folder.
 */
final class Consent
{
    public const CATEGORIES = ['media', 'security'];

    public static function record(string $id, array $choices, ?int $policyVersion, ?string $ip, ?string $userAgent): array
    {
        $row = [
            'id' => $id,
            'at' => now()->toIso8601String(),
            'choices' => ['necessary' => true] + array_map('boolval', array_intersect_key($choices, array_flip(self::CATEGORIES))),
            'policy_version' => $policyVersion,
            'ip_hash' => $ip ? substr(hash_hmac('sha256', $ip, (string) config('app.key')), 0, 32) : null,
            'user_agent' => $userAgent ? substr($userAgent, 0, 200) : null,
        ];

        $path = JsonStore::privatePath('consents/'.now()->format('Y-m').'.jsonl');
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, json_encode($row, JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);

        return $row;
    }
}
