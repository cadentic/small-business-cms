<?php

namespace App\Security;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\VerifySolutionOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The "not a robot" check on public forms (CMS_CAPTCHA).
 *
 * - "altcha" (the default): ALTCHA proof of work. The browser solves a small puzzle the
 *   server signed; it runs on this site alone, sets no cookies and asks nothing of people.
 * - "turnstile": Cloudflare Turnstile, for visitors who allowed third-party security
 *   checks in the cookie banner. Visitors who didn't still pass with ALTCHA.
 * - "none": no check (email codes and the other spam checks still apply).
 *
 * Every solved ALTCHA puzzle and every Turnstile answer is accepted once.
 */
final class Captcha
{
    public static function provider(): string
    {
        $provider = (string) config('cms.captcha.provider', 'altcha');

        if ($provider === 'turnstile' && ! Turnstile::enabled()) {
            return 'altcha';
        }

        return in_array($provider, ['altcha', 'turnstile', 'none'], true) ? $provider : 'altcha';
    }

    /** What a form needs to show its check: the provider and a fresh ALTCHA puzzle. */
    public static function forForm(): array
    {
        $provider = self::provider();

        return [
            'provider' => $provider,
            'altcha' => $provider === 'none' ? null : self::challenge(),
        ];
    }

    /** A new ALTCHA puzzle, signed with a key made from APP_KEY, good for ten minutes. */
    public static function challenge(): array
    {
        $min = max(1, (int) config('cms.captcha.altcha_min', 300));
        $max = max($min, (int) config('cms.captcha.altcha_max', 1500));

        return self::altcha()->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2,
            cost: max(1, (int) config('cms.captcha.altcha_cost', 1000)),
            counter: random_int($min, $max),
            expiresAt: now()->addMinutes(10)->timestamp,
        ))->toArray();
    }

    public static function passes(Request $request): bool
    {
        $provider = self::provider();
        if ($provider === 'none') {
            return true;
        }

        if ($provider === 'turnstile' && $request->filled('cf-turnstile-response')) {
            return Turnstile::passes($request);
        }

        $payload = $request->input('altcha');
        if (! is_string($payload) || $payload === '' || strlen($payload) > 4096) {
            return false;
        }

        try {
            $result = self::altcha()->verifySolution(new VerifySolutionOptions(algorithm: new Pbkdf2, payload: $payload));
        } catch (\Throwable $e) {
            Log::notice('ALTCHA answer could not be read: '.$e->getMessage());

            return false;
        }

        if (! $result->verified) {
            return false;
        }

        // Each solved puzzle counts once, for as long as it could still be used.
        $signature = (string) (json_decode((string) base64_decode($payload, true), true)['challenge']['signature'] ?? '');

        return $signature !== '' && Cache::add('altcha-used:'.hash('sha256', $signature), true, now()->addMinutes(11));
    }

    private static function altcha(): Altcha
    {
        return new Altcha(hmacSignatureSecret: hash_hmac('sha256', 'altcha-challenges', (string) config('app.key')));
    }
}
