<?php

namespace App\Security;

use Illuminate\Validation\ValidationException;

/**
 * Checks section content before it is saved. Page content is rendered for every visitor
 * and inside the staff screens, so a link such as "javascript:..." saved by one editor
 * could run in an admin's browser. Such links are refused wherever they appear, and
 * section content has a size and depth limit.
 */
final class ContentGuard
{
    private const MAX_BYTES = 512 * 1024;

    private const MAX_DEPTH = 12;

    /** Schemes that run code or load something other than a page when opened. */
    private const BAD_SCHEME = '/^\s*(javascript|vbscript|livescript|file|blob|filesystem)\s*:/i';

    public static function assertSafe(mixed $props, string $what = 'section'): void
    {
        if (strlen((string) json_encode($props)) > self::MAX_BYTES) {
            throw ValidationException::withMessages([$what => 'This content is too large to save (512 KB at most).']);
        }

        self::walk($props, $what, 0, '');
    }

    private static function walk(mixed $value, string $what, int $depth, string $key): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw ValidationException::withMessages([$what => 'This content is nested too deeply.']);
        }

        if (is_string($value)) {
            // Decode entities and strip spaces and control characters people use to hide a scheme.
            $plain = preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5));

            // The old CMS used "javascript:void(0)" as an empty link; it runs nothing.
            if (preg_match('/^javascript:(void\(0\);?|;)?$/i', (string) $plain)) {
                return;
            }

            if (preg_match(self::BAD_SCHEME, (string) $plain)
                || (preg_match('/^data:/i', (string) $plain) && ! preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', (string) $plain))) {
                throw ValidationException::withMessages([$what => "The field \"{$key}\" holds a link that is not allowed (javascript:, data: and similar addresses can run code)."]);
            }

            return;
        }

        if (is_array($value)) {
            foreach ($value as $k => $v) {
                self::walk($v, $what, $depth + 1, (string) $k);
            }
        }
    }
}
