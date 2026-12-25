<?php

namespace App\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Optional Cloudflare Turnstile check on public forms. It is used only when
 * TURNSTILE_SECRET_KEY is set; the Nuxt side shows the widget when
 * NUXT_PUBLIC_TURNSTILE_SITE_KEY is set.
 */
final class Turnstile
{
    public static function enabled(): bool
    {
        return filled(config('services.turnstile.secret'));
    }

    public static function passes(Request $request): bool
    {
        if (! self::enabled()) {
            return true;
        }

        $token = (string) $request->input('cf-turnstile-response', $request->input('turnstile_token', ''));
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $result = Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret'),
                'response' => $token,
                'remoteip' => $request->ip(),
            ])->json();
        } catch (\Throwable $e) {
            Log::warning('Turnstile check could not run: '.$e->getMessage());

            return false;
        }

        return (bool) ($result['success'] ?? false);
    }
}
