<?php

namespace App\Support;

/**
 * Enquiries from the enquiry form, the pages' contact forms and API keys. Staff are told
 * by email, can answer (the answer is emailed and kept) and set a status.
 */
final class Enquiries
{
    public const STATUSES = ['new', 'replied', 'closed'];

    public static function path(): string
    {
        return JsonStore::privatePath('enquiry.json');
    }

    /** @param array{name: string, email: string, message: string, topic?: ?string} $data */
    public static function create(array $data, ?string $via = null): array
    {
        $enquiry = JsonStore::append(self::path(), array_filter([
            'id' => JsonStore::id(),
            'name' => $data['name'],
            'email' => $data['email'],
            'message' => $data['message'],
            'topic' => $data['topic'] ?? null,
            'status' => 'new',
            'date' => now()->format('Y-m-d H:i:s'),
            'replies' => [],
            'via' => $via,
        ], fn ($v) => $v !== null));

        Notify::staff('enquiries.reply', 'New enquiry from '.$data['name'], array_filter([
            "From: {$data['name']} <{$data['email']}>",
            ($data['topic'] ?? null) ? "Topic: {$data['topic']}" : null,
            $via ? "Sent with the API key \"{$via}\"" : null,
            $data['message'],
        ]), Notify::url('/builder/enquiries'), 'Open enquiries');

        return $enquiry;
    }

    /** Every enquiry, newest first. Enquiries saved before ids existed get "legacy-N". */
    public static function all(): array
    {
        return collect(JsonStore::readArray(self::path()))
            ->map(fn ($e, $i) => $e + ['id' => "legacy-{$i}", 'status' => 'new', 'replies' => []])
            ->sortByDesc('date')->values()->all();
    }

    public static function find(string $id): ?array
    {
        return collect(self::all())->firstWhere('id', $id);
    }

    public static function reply(string $id, string $message, string $author): array
    {
        $enquiry = self::change($id, function (array $e) use ($message, $author) {
            $e['replies'][] = ['id' => JsonStore::id(), 'author' => $author, 'body' => $message, 'at' => now()->toIso8601String()];
            $e['status'] = 'replied';

            return $e;
        });

        Notify::person($enquiry['email'] ?? null, 'Re: your enquiry', [
            'Hello '.($enquiry['name'] ?? '').',',
            $message,
            'Your message: '.($enquiry['message'] ?? ''),
        ]);

        return $enquiry;
    }

    public static function setStatus(string $id, string $status): array
    {
        return self::change($id, fn (array $e) => ['status' => $status] + $e);
    }

    private static function change(string $id, callable $fn): array
    {
        $found = JsonStore::update(self::path(), function (array $list) use ($id, $fn) {
            $found = null;
            foreach ($list as $i => $e) {
                if ((string) ($e['id'] ?? "legacy-{$i}") === $id) {
                    $list[$i] = $found = $fn($e + ['id' => $id, 'replies' => []]);
                }
            }

            return [$list, $found];
        }, returnPair: true);

        abort_unless($found, 404);

        return $found;
    }
}
