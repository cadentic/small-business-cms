<?php

namespace App\Security;

use App\Mail\DemoEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Email codes (one-time passwords) that prove a visitor can read the address they typed.
 *
 * A six-digit code is mailed, kept hashed in the visitor's own session, and allows five
 * tries for ten minutes. Each address can be sent only a few codes an hour, whoever asks,
 * so the form can't be used to flood someone's inbox. Once confirmed, the address stays
 * confirmed in that session for a while (CMS_EMAIL_CODE_KEEP_MINUTES), for every public
 * form: sign-up, enquiries and support tickets.
 */
final class EmailCode
{
    private const TRIES = 5;

    public static function minutes(): int
    {
        return max(1, (int) config('cms.forms.code_minutes', 10));
    }

    /** Sends a new code. Returns false (and sends nothing) when the address has had too many. */
    public static function send(Request $request, string $email): bool
    {
        $email = self::normalise($email);
        $key = 'email-code:'.hash('sha256', $email);
        $limit = max(1, (int) config('cms.forms.codes_per_email_hour', 5));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            Log::notice('Email code refused: too many codes for one address.', ['email_hash' => substr(hash('sha256', $email), 0, 12), 'ip' => $request->ip()]);

            return false;
        }
        RateLimiter::hit($key, 3600);

        $code = (string) random_int(100000, 999999);

        $request->session()->put('email_otp', [
            'email' => $email,
            'hash' => Hash::make($code),
            'expires' => now()->addMinutes(self::minutes())->timestamp,
            'attempts' => 0,
        ]);

        Mail::to($email)->send(new DemoEmail('The OTP is '.$code));

        return true;
    }

    /** Checks a code typed by the visitor. On success the address counts as confirmed. */
    public static function check(Request $request, string $code): bool
    {
        $session = $request->session();
        $pending = $session->get('email_otp');

        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp || ($pending['attempts'] ?? 0) >= self::TRIES) {
            $session->forget('email_otp');

            return false;
        }

        if (preg_match('/^[0-9]{4,8}$/', $code) && Hash::check($code, (string) $pending['hash'])) {
            $session->forget('email_otp');
            self::markVerified($request, (string) $pending['email']);

            return true;
        }

        $pending['attempts'] = ($pending['attempts'] ?? 0) + 1;
        $session->put('email_otp', $pending);

        return false;
    }

    public static function markVerified(Request $request, string $email): void
    {
        $email = self::normalise($email);
        $keep = max(5, (int) config('cms.forms.verified_minutes', 60));
        $list = array_filter((array) $request->session()->get('verified_emails', []), fn ($until) => (int) $until > now()->timestamp);
        $list[$email] = now()->addMinutes($keep)->timestamp;

        $request->session()->put('verified_emails', $list);
        // Older screens and checks read the last confirmed address from here.
        $request->session()->put('verified_email', $email);
    }

    /** True when this session confirmed the address with a code, recently enough. */
    public static function isVerified(Request $request, ?string $email): bool
    {
        if (! $request->hasSession() || ! is_string($email) || trim($email) === '') {
            return false;
        }

        $email = self::normalise($email);
        $until = (int) ($request->session()->get('verified_emails', [])[$email] ?? 0);

        if ($until > now()->timestamp) {
            return true;
        }

        // Sessions from before the list existed (and tests) carry only the last address.
        return ! $request->session()->has('verified_emails')
            && strcasecmp((string) $request->session()->get('verified_email'), $email) === 0;
    }

    public static function normalise(string $email): string
    {
        return strtolower(trim($email));
    }
}
