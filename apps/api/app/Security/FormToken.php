<?php

namespace App\Security;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A sealed timestamp handed to a form when it is shown. Bots that post straight to the
 * form address, or fill it in faster than a person can, are turned away.
 */
final class FormToken
{
    public static function issue(): string
    {
        return Crypt::encryptString(json_encode(['t' => now()->timestamp, 'n' => bin2hex(random_bytes(6))]));
    }

    /** null when the token is fine, otherwise the reason it isn't. */
    public static function problem(?string $token): ?string
    {
        $min = (int) config('cms.forms.min_seconds', 3);
        if ($min <= 0) {
            return null;
        }

        if (! is_string($token) || $token === '') {
            return 'missing';
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return 'invalid';
        }

        $age = now()->timestamp - (int) ($data['t'] ?? 0);

        if ($age < $min) {
            return 'too fast';
        }

        return $age > 6 * 3600 ? 'expired' : null;
    }
}
