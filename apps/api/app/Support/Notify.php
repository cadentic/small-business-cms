<?php

namespace App\Support;

use App\Access\Accounts;
use App\Mail\Notice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends notices. Staff notices go to the address set for that kind of notice in
 * config/cms.php (from .env) and to every staff account holding the permission, so
 * nothing depends on an address written into the code.
 */
final class Notify
{
    /** @param string[] $lines */
    public static function staff(string $permission, string $title, array $lines, ?string $link = null, ?string $linkText = null): void
    {
        $to = collect(Accounts::staffWith($permission))->pluck('email')
            ->push(config("cms.notify.{$permission}"))
            ->filter(fn ($e) => is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()->values()->all();

        if ($to === []) {
            Log::warning("No one to tell about: {$title} (no staff with {$permission} and no address set).");

            return;
        }

        self::send($to, new Notice($title, $lines, $linkText, $link));
    }

    /** @param string[] $lines */
    public static function person(?string $email, string $title, array $lines, ?string $link = null, ?string $linkText = null, ?string $attach = null, ?string $attachName = null): void
    {
        if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::send([$email], new Notice($title, $lines, $linkText, $link, $attach, $attachName));
        }
    }

    /** Sends a ready-made notice to one person. */
    public static function notice(?string $email, Notice $notice): void
    {
        if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::send([$email], $notice);
        }
    }

    /** The front end's address for a path, for links in emails. */
    public static function url(string $path): string
    {
        return rtrim((string) (config('cms.site_url') ?: config('app.url')), '/').'/'.ltrim($path, '/');
    }

    private static function send(array $to, Notice $notice): void
    {
        try {
            Mail::to($to)->send($notice);
        } catch (\Throwable $e) {
            // A mail server problem must not lose the ticket, enquiry or sign-up that was just saved.
            Log::error('Could not send "'.$notice->title.'": '.$e->getMessage());
        }
    }
}
