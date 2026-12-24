<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Support tickets, one private JSON file each (tickets/{number}.json). Numbers are random,
 * and a guest who opened a ticket without an account reads it with its secret token.
 */
final class Tickets
{
    public const STATUSES = ['open', 'answered', 'customer replied', 'closed'];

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

    /** The ticket as shown to people: no token. */
    public static function visible(array $ticket): array
    {
        unset($ticket['token_hash'], $ticket['token_enc']);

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
