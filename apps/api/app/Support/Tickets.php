<?php

namespace App\Support;

use App\Mail\Notice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Support tickets, one private JSON file each (tickets/{number}.json). Numbers are random,
 * and a guest who opened a ticket without an account reads it with its secret token.
 */
final class Tickets
{
    public const STATUSES = ['open', 'answered', 'customer replied', 'closed'];

    /** Files a ticket message may carry: pictures, PDFs, office documents, text and zip, never web pages or scripts. */
    public const FILE_TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'pdf' => 'application/pdf', 'txt' => 'text/plain', 'csv' => 'text/csv', 'log' => 'text/plain',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'zip' => 'application/zip',
    ];

    public const MAX_FILES = 5;

    public const MAX_KB = 10240;

    /** Validation rules for a message's "files[]" uploads. */
    public static function fileRules(): array
    {
        return [
            'files' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'max:'.self::MAX_KB, 'extensions:'.implode(',', array_keys(self::FILE_TYPES))],
        ];
    }

    /**
     * Stores uploaded files for a ticket in its private folder and returns what the
     * message records about them. Names are random; the original name is kept for display.
     *
     * @param  UploadedFile[]  $files
     */
    public static function storeFiles(string $number, array $files): array
    {
        $dir = self::dir()."/files/{$number}";
        File::ensureDirectoryExists($dir);

        return array_map(function (UploadedFile $file) use ($dir) {
            $extension = strtolower($file->getClientOriginalExtension());
            if (! isset(self::FILE_TYPES[$extension])) {
                throw ValidationException::withMessages(['files' => 'That kind of file can\'t be attached.']);
            }

            $id = JsonStore::id();
            $file->move($dir, "{$id}.{$extension}");
            $original = Str::limit(preg_replace('/[^\pL\pN ._()-]+/u', '_', $file->getClientOriginalName()) ?: "file.{$extension}", 120, '');

            return ['id' => $id, 'name' => $original, 'size' => filesize("{$dir}/{$id}.{$extension}"), 'type' => self::FILE_TYPES[$extension], 'ext' => $extension];
        }, array_values($files));
    }

    /** The file of a message on this ticket, or null. */
    public static function file(array $ticket, string $id): ?array
    {
        foreach ($ticket['messages'] ?? [] as $message) {
            foreach ($message['files'] ?? [] as $file) {
                if (($file['id'] ?? null) === $id) {
                    $path = self::dir()."/files/{$ticket['number']}/{$id}.{$file['ext']}";

                    return is_file($path) ? $file + ['path' => $path] : null;
                }
            }
        }

        return null;
    }

    public static function dir(): string
    {
        return JsonStore::privatePath('tickets');
    }

    public static function path(string $number): string
    {
        return self::dir()."/{$number}.json";
    }

    public static function find(string $number): ?array
    {
        if (! preg_match('/^\d{6,12}$/', $number) || ! is_file(self::path($number))) {
            return null;
        }

        return JsonStore::readArray(self::path($number)) ?: null;
    }

    /** Every ticket, newest first, without messages or tokens. */
    public static function all(): array
    {
        return collect(File::isDirectory(self::dir()) ? File::glob(self::dir().'/*.json') : [])
            ->map(fn ($f) => JsonStore::readArray($f))
            ->filter()
            ->map(fn ($t) => self::summary($t))
            ->sortByDesc('updated_at')
            ->values()
            ->all();
    }

    public static function create(array $ticket, array $firstMessage): array
    {
        $number = self::newNumber();
        $token = Str::random(40);
        $now = now()->toIso8601String();

        $ticket = [
            'number' => $number,
            'token_hash' => hash('sha256', $token),
            // Kept encrypted so later emails can carry the guest's link again.
            'token_enc' => Crypt::encryptString($token),
            'status' => 'open',
            'created_at' => $now,
            'updated_at' => $now,
            'closed_at' => null,
            'messages' => [self::message('customer', $ticket['name'] ?? '', $firstMessage)],
        ] + $ticket;

        JsonStore::writePretty(self::path($number), $ticket);

        return ['ticket' => $ticket, 'token' => $token];
    }

    /**
     * Opens a ticket, attaches its files and tells staff and the customer (with the
     * customer's secret link). Returns the ticket, its token and the link.
     *
     * @return array{ticket: array, token: string, link: string}
     */
    public static function open(array $fields, array $firstMessage, array $files = []): array
    {
        $fields = array_filter($fields, fn ($v) => $v !== null);
        ['ticket' => $ticket, 'token' => $token] = self::create($fields, $firstMessage);

        if ($files) {
            $ticket = self::attachToFirst($ticket['number'], self::storeFiles($ticket['number'], $files));
        }

        $link = self::link($ticket);

        Notify::staff('tickets.reply', "New support ticket {$ticket['number']}", array_filter([
            "From: {$ticket['name']} <{$ticket['email']}>",
            "Subject: {$ticket['subject']}",
            isset($fields['via']) ? "Sent with the API key \"{$fields['via']}\"" : null,
        ]), Notify::url("/builder/tickets?open={$ticket['number']}"), 'Open the ticket');

        self::tellCustomer($ticket, 'We received your ticket', [
            "Subject: {$ticket['subject']}",
            SupportMail::enabled() && SupportMail::address()
                ? 'Keep this email: you can answer it to add to your ticket, or use the link below to read our answers and reply.'
                : 'Keep this email: the link below lets you read our answers and reply.',
        ], 'View your ticket');

        return ['ticket' => $ticket, 'token' => $token, 'link' => $link];
    }

    /**
     * Emails the customer about their ticket, with "[Ticket #N]" in the subject and, when the
     * support mailbox is on, its address to reply to, so an answer by email joins the ticket.
     *
     * @param  string[]  $lines
     */
    public static function tellCustomer(array $ticket, string $title, array $lines, string $linkText = 'View the ticket'): void
    {
        $replyTo = SupportMail::enabled() ? SupportMail::address() : null;

        Notify::notice($ticket['email'] ?? null, new Notice(
            "{$title} [Ticket #{$ticket['number']}]",
            $lines,
            $linkText,
            self::link($ticket),
            replyToAddress: $replyTo,
            threadId: "ticket-{$ticket['number']}",
        ));
    }

    /** Adds a message (and an optional status) to a ticket under its lock. */
    public static function addMessage(string $number, string $from, string $author, array $message, ?string $status = null): array
    {
        return JsonStore::update(self::path($number), function (array $t) use ($from, $author, $message, $status) {
            $t['messages'][] = self::message($from, $author, $message);
            $t['updated_at'] = now()->toIso8601String();
            $t['status'] = $status ?? ($from === 'staff' ? 'answered' : 'customer replied');
            $t['closed_at'] = $t['status'] === 'closed' ? $t['updated_at'] : null;

            return $t;
        }, pretty: true);
    }

    /** Adds files to the ticket's first message (files sent with a new ticket). */
    public static function attachToFirst(string $number, array $files): array
    {
        return JsonStore::update(self::path($number), function (array $t) use ($files) {
            $t['messages'][0]['files'] = array_merge($t['messages'][0]['files'] ?? [], $files);

            return $t;
        }, pretty: true);
    }

    public static function setStatus(string $number, string $status): array
    {
        return JsonStore::update(self::path($number), function (array $t) use ($status) {
            $t['status'] = $status;
            $t['updated_at'] = now()->toIso8601String();
            $t['closed_at'] = $status === 'closed' ? $t['updated_at'] : null;

            return $t;
        }, pretty: true);
    }

    public static function tokenMatches(array $ticket, ?string $token): bool
    {
        return is_string($token) && $token !== '' && isset($ticket['token_hash']) && hash_equals($ticket['token_hash'], hash('sha256', $token));
    }

    /** The ticket as shown to people: no token, and each file with the address it is downloaded from. */
    public static function visible(array $ticket): array
    {
        unset($ticket['token_hash'], $ticket['token_enc']);

        foreach ($ticket['messages'] ?? [] as $i => $message) {
            foreach ($message['files'] ?? [] as $j => $file) {
                $ticket['messages'][$i]['files'][$j] = collect($file)->only(['id', 'name', 'size', 'type'])->all()
                    + ['url' => "/api/tickets/{$ticket['number']}/files/{$file['id']}"];
            }
        }

        return $ticket;
    }

    /** The customer's link to the ticket, with its secret token when it has one. */
    public static function link(array $ticket): string
    {
        try {
            $token = isset($ticket['token_enc']) ? Crypt::decryptString($ticket['token_enc']) : null;
        } catch (\Throwable) {
            $token = null;
        }

        return Notify::url("/contact/{$ticket['number']}".($token ? "?token={$token}" : ''));
    }

    public static function summary(array $t): array
    {
        return [
            'number' => $t['number'] ?? '',
            'subject' => $t['subject'] ?? '',
            'status' => $t['status'] ?? 'open',
            'name' => $t['name'] ?? '',
            'email' => $t['email'] ?? '',
            'owner' => $t['owner'] ?? null,
            'source' => $t['source'] ?? 'web',
            'created_at' => $t['created_at'] ?? null,
            'updated_at' => $t['updated_at'] ?? null,
            'closed_at' => $t['closed_at'] ?? null,
            'messages' => count($t['messages'] ?? []),
        ];
    }

    private static function message(string $from, string $author, array $fields): array
    {
        return [
            'id' => JsonStore::id(),
            'from' => $from,
            'author' => $author,
            'at' => now()->toIso8601String(),
        ] + $fields;
    }

    private static function newNumber(): string
    {
        do {
            $number = (string) random_int(100000000, 999999999);
        } while (is_file(self::path($number)));

        return $number;
    }
}
