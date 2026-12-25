<?php

namespace App\Support;

use App\Security\PromptGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Support tickets from email, next to the support form on the site. When it is switched on
 * (CMS_SUPPORT_MAIL_ENABLED), mail reaches it from the support mailbox (IMAP, checked by the
 * scheduler) or from a mail service's inbound webhook, or both.
 *
 * A new mail opens a ticket; a reply (with "[Ticket #123456789]" in the subject, or answering
 * one of our emails) from the ticket's own address is added to that ticket. Mail is untrusted:
 * auto-replies, mailing lists, mail marked as spam or failing sender checks, mail from the
 * site itself and floods from one sender are dropped, attachments pass the same checks as
 * the support form, and nothing in a mail makes the app do anything but file it.
 *
 * A mail is an array: from_email, from_name, subject, text, html, message_id, in_reply_to,
 * references, headers (lowercase name => value) and attachments ([name, type, content]).
 */
final class SupportMail
{
    private const SEEN_KEEP = 5000;

    public static function enabled(): bool
    {
        return (bool) config('cms.support_mail.enabled', false);
    }

    /** The support mailbox's address, used as Reply-To on ticket emails so answers come back. */
    public static function address(): ?string
    {
        $address = (string) config('cms.support_mail.address');

        return filter_var($address, FILTER_VALIDATE_EMAIL) ? strtolower($address) : null;
    }

    /**
     * Files one mail. Returns what happened: created (a new ticket), replied (added to a
     * ticket) or skipped, with the ticket number or the reason.
     *
     * @return array{action: string, number?: string, reason?: string}
     */
    public static function ingest(array $mail, string $source): array
    {
        $from = strtolower(trim((string) ($mail['from_email'] ?? '')));
        $headers = array_change_key_case(array_map(fn ($v) => is_array($v) ? implode(' ', $v) : (string) $v, (array) ($mail['headers'] ?? [])));
        $messageId = trim((string) ($mail['message_id'] ?? ''), " <>\t\n");

        if (! filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return self::skip('no valid sender', $source);
        }
        if ($messageId !== '' && self::seen($messageId)) {
            return self::skip('already filed', $source);
        }
        if ($reason = self::unwanted($from, $headers)) {
            return self::skip($reason, $source, $from);
        }

        $key = 'support-mail:'.hash('sha256', $from);
        if (RateLimiter::tooManyAttempts($key, max(1, (int) config('cms.support_mail.per_sender_hour', 10)))) {
            return self::skip('too many mails from one sender', $source, $from);
        }
        RateLimiter::hit($key, 3600);

        if ($messageId !== '') {
            self::remember($messageId);
        }

        $subject = Str::limit(trim(PromptGuard::clean((string) ($mail['subject'] ?? ''))) ?: '(no subject)', 250, '');
        $body = self::body($mail);
        $name = Str::limit(trim(PromptGuard::clean((string) ($mail['from_name'] ?? ''))), 200, '');
        [$files, $refused, $tmp] = self::attachments((array) ($mail['attachments'] ?? []));

        try {
            return self::file($mail, $source, $from, $subject, $body, $name, $files, $refused);
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /** @param UploadedFile[] $files */
    private static function file(array $mail, string $source, string $from, string $subject, string $body, string $name, array $files, int $refused): array
    {
        if ($refused) {
            $body .= "\n\n(".$refused.' attached '.Str::plural('file', $refused).' could not be kept: only pictures, PDF, Word, Excel, text and zip files up to 10 MB, five at most.)';
        }

        $ticket = self::ticketFor($subject, $mail);

        if ($ticket && strcasecmp((string) ($ticket['email'] ?? ''), $from) === 0) {
            $number = $ticket['number'];
            $stored = $files ? Tickets::storeFiles($number, $files) : [];
            $ticket = Tickets::addMessage($number, 'customer', $ticket['name'] ?? $name, array_filter(['body' => self::withoutQuote($body), 'files' => $stored, 'via' => 'email']) + ['body' => '']);

            Notify::staff('tickets.reply', "Ticket {$number} has a new message (by email)", ["Subject: {$ticket['subject']}"], Notify::url("/builder/tickets?open={$number}"), 'Open the ticket');

            return ['action' => 'replied', 'number' => $number];
        }

        $opened = Tickets::open([
            'subject' => $subject,
            'name' => $name,
            'email' => $from,
            'via' => $source === 'imap' ? 'email (mailbox)' : 'email (webhook)',
            'source' => 'email',
        ], ['body' => $body, 'via' => 'email'], $files);

        return ['action' => 'created', 'number' => $opened['ticket']['number']];
    }

    /** Why a mail shouldn't become a ticket, or null when it may. */
    private static function unwanted(string $from, array $headers): ?string
    {
        $own = array_filter([self::address(), strtolower((string) config('mail.from.address'))]);
        if (in_array($from, $own, true)) {
            return 'sent by this site';
        }
        if (preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounce[s]?)@/i', $from)) {
            return 'automatic sender';
        }

        $auto = strtolower($headers['auto-submitted'] ?? 'no');
        if ($auto !== '' && $auto !== 'no') {
            return 'automatic reply';
        }
        if (preg_match('/\b(bulk|junk|list|auto_reply)\b/i', $headers['precedence'] ?? '')
            || isset($headers['x-autoreply']) || isset($headers['x-autorespond']) || isset($headers['list-id']) || isset($headers['list-unsubscribe'])) {
            return 'automatic or mailing-list mail';
        }
        if (preg_match('/^\s*yes/i', $headers['x-spam-flag'] ?? '') || preg_match('/^\s*yes/i', $headers['x-spam-status'] ?? '')) {
            return 'marked as spam';
        }

        // When the receiving server checked the sender, a failed check means the From may be forged.
        $auth = strtolower($headers['authentication-results'] ?? '');
        if ($auth !== '' && (str_contains($auth, 'dmarc=fail') || (preg_match('/spf=(fail|softfail)/', $auth) && ! str_contains($auth, 'dkim=pass')))) {
            return 'sender checks failed';
        }

        return null;
    }

    /** The mail's text: the plain part, or the HTML part as text. Hidden characters removed. */
    private static function body(array $mail): string
    {
        $text = (string) ($mail['text'] ?? '');

        if (trim($text) === '' && ($html = (string) ($mail['html'] ?? '')) !== '') {
            $html = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
            $html = preg_replace('#<br\s*/?>|</(p|div|li|tr|h[1-6])>#i', "\n", $html) ?? '';
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        }

        $text = preg_replace("/\r\n?/", "\n", PromptGuard::clean($text)) ?? '';
        $text = preg_replace("/\n{3,}/", "\n\n", trim($text)) ?? '';

        return Str::limit($text, 10000) ?: '(no text)';
    }

    /** A reply without the earlier mail quoted under it. */
    private static function withoutQuote(string $body): string
    {
        $lines = explode("\n", $body);
        $out = [];

        foreach ($lines as $line) {
            if (preg_match('/^On .{5,200} wrote:\s*$/i', trim($line)) || preg_match('/^-{2,}\s*Original Message\s*-{2,}/i', trim($line)) || preg_match('/^From: .+/i', trim($line)) && $out !== []) {
                break;
            }
            if (! str_starts_with(ltrim($line), '>')) {
                $out[] = $line;
            }
        }

        return trim(implode("\n", $out)) ?: $body;
    }

    /** The ticket a mail answers: a "[Ticket #N]" subject, or a reply to one of our ticket emails. */
    private static function ticketFor(string $subject, array $mail): ?array
    {
        $refs = ($mail['in_reply_to'] ?? '').' '.(is_array($mail['references'] ?? null) ? implode(' ', $mail['references']) : ($mail['references'] ?? ''));

        if (preg_match('/\[Ticket #?([0-9]{6,12})\]/i', $subject, $m) || preg_match('/<ticket-([0-9]{6,12})[.-]/i', $refs, $m)) {
            return Tickets::find($m[1]);
        }

        return null;
    }

    /**
     * Attachments that pass the support form's rules, as uploaded files, and how many didn't.
     *
     * @return array{0: UploadedFile[], 1: int, 2: string}
     */
    private static function attachments(array $attachments): array
    {
        $files = [];
        $refused = 0;
        $dir = storage_path('app/tmp-mail/'.Str::random(12));

        foreach ($attachments as $a) {
            $name = basename(str_replace('\\', '/', (string) ($a['name'] ?? '')));
            $content = (string) ($a['content'] ?? '');
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if ($name === '' || $content === '' || ! isset(Tickets::FILE_TYPES[$extension])
                || strlen($content) > Tickets::MAX_KB * 1024 || count($files) >= Tickets::MAX_FILES) {
                $refused++;

                continue;
            }

            File::ensureDirectoryExists($dir);
            $path = $dir.'/'.Str::random(16).'.'.$extension;
            file_put_contents($path, $content);
            $files[] = new UploadedFile($path, $name, Tickets::FILE_TYPES[$extension], null, true);
        }

        return [$files, $refused, $dir];
    }

    private static function seenPath(): string
    {
        return JsonStore::privatePath('support-mail/seen.json');
    }

    private static function seen(string $messageId): bool
    {
        return array_key_exists(hash('sha256', $messageId), JsonStore::readArray(self::seenPath()));
    }

    private static function remember(string $messageId): void
    {
        JsonStore::update(self::seenPath(), function (array $seen) use ($messageId) {
            $seen[hash('sha256', $messageId)] = now()->timestamp;

            return array_slice($seen, -self::SEEN_KEEP, null, true);
        });
    }

    private static function skip(string $reason, string $source, ?string $from = null): array
    {
        Log::notice("Support mail not filed: {$reason}", ['source' => $source, 'from_hash' => $from ? substr(hash('sha256', $from), 0, 12) : null]);

        return ['action' => 'skipped', 'reason' => $reason];
    }
}
