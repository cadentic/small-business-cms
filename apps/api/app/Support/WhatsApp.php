<?php

namespace App\Support;

/**
 * WhatsApp choices, kept in one private list (whatsapp.json): who agreed to WhatsApp
 * messages and who said no, with when, how and from where, so consent can be shown later.
 */
final class WhatsApp
{
    public static function path(): string
    {
        return JsonStore::privatePath('whatsapp.json');
    }

    /** Digits only, with the country code, so "+91 77602 71610" and "917760271610" are the same number. */
    public static function normalise(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    public static function find(string $phone): ?array
    {
        $phone = self::normalise($phone);

        return collect(JsonStore::readArray(self::path()))->firstWhere('phone', $phone);
    }

    public static function all(): array
    {
        return collect(JsonStore::readArray(self::path()))->sortByDesc('updated_at')->values()->all();
    }

    /** Records a yes or a no for a number, keeping earlier choices in its history. */
    public static function choose(string $phone, bool $optedIn, string $source, ?string $ip = null, ?string $account = null): array
    {
        $phone = self::normalise($phone);
        $now = now()->toIso8601String();

        return JsonStore::update(self::path(), function (array $list) use ($phone, $optedIn, $source, $ip, $account, $now) {
            $index = collect($list)->search(fn ($r) => ($r['phone'] ?? null) === $phone);
            $entry = ['opted_in' => $optedIn, 'at' => $now, 'source' => $source, 'ip' => $ip, 'account' => $account];

            $record = $index === false ? ['phone' => $phone, 'history' => []] : $list[$index];
            $record['history'] = array_slice(array_merge($record['history'] ?? [], [$entry]), -20);
            $record = ['opted_in' => $optedIn, 'updated_at' => $now, 'source' => $source, 'account' => $account ?? ($record['account'] ?? null)] + $record;

            if ($index === false) {
                $list[] = $record;
            } else {
                $list[$index] = $record;
            }

            return [array_values($list), $record];
        }, returnPair: true);
    }
}
