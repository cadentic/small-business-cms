<?php

namespace App\Security;

use App\Access\Accounts;
use App\Access\Roles;
use App\Support\JsonStore;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * API keys for programs: the MCP connector (/api/mcp) and forms sent without a browser.
 *
 * Staff with "api_keys.manage" issue keys on the API keys screen. The key itself is shown
 * once and only its SHA-256 hash is kept, in api-keys.json in the private data folder.
 * Every key belongs to the staff account that made it and carries a list of scopes; a key
 * can never do more than its owner can do right now, so taking a role away from a person
 * also takes it from their keys. Keys can expire and can be revoked at once.
 */
final class ApiKeys
{
    public const PREFIX = 'sbcms_';

    /**
     * What a key may be allowed to do (scope => plain words). Reading published pages,
     * menus and site settings needs no scope. Managing people, roles, money, uploads and
     * approvals is never given to a key.
     */
    public const SCOPES = [
        'pages.edit' => 'Change the working copy of pages (never live until published)',
        'pages.publish' => 'Publish pages',
        'menus.edit' => 'Change menus',
        'tickets.view' => 'Read support tickets',
        'tickets.reply' => 'Reply to support tickets (emails the customer)',
        'enquiries.view' => 'Read enquiries',
        'enquiries.reply' => 'Reply to enquiries (emails the sender)',
        'registrations.view' => 'See sign-ups',
        'invoices.view' => 'Read invoices',
        'forms.submit' => 'Send the public forms (enquiry, support ticket) without an email code',
    ];

    public static function path(): string
    {
        return JsonStore::privatePath('api-keys.json');
    }

    /** Keys as the management screen shows them (never the hash). */
    public static function all(): array
    {
        return array_map(fn ($k) => self::visible($k), JsonStore::readArray(self::path()));
    }

    /**
     * Makes a key for the owner. Returns the stored record and the key itself, which is
     * shown once and can't be read again.
     *
     * @param  string[]  $scopes
     * @return array{key: string, record: array}
     */
    public static function issue(array $owner, string $name, array $scopes, ?int $days): array
    {
        $scopes = array_values(array_unique($scopes));
        $unknown = array_diff($scopes, array_keys(self::SCOPES));
        if ($unknown) {
            throw ValidationException::withMessages(['scopes' => 'Unknown scope: '.implode(', ', $unknown)]);
        }

        $held = Roles::permissionsOf($owner['roles'] ?? []);
        $notHeld = array_values(array_filter($scopes, fn ($s) => $s !== 'forms.submit' && ! in_array($s, $held, true)));
        if ($notHeld) {
            throw ValidationException::withMessages(['scopes' => 'You can only give a key what you can do yourself. Not allowed: '.implode(', ', $notHeld)]);
        }

        $key = self::PREFIX.Str::random(40);
        $record = [
            'id' => JsonStore::id(),
            'name' => Str::limit(trim($name), 80, ''),
            'prefix' => substr($key, 0, 12),
            'hash' => hash('sha256', $key),
            'owner' => $owner['ref'] ?? null,
            'scopes' => $scopes,
            'created_at' => now()->toIso8601String(),
            'expires_at' => $days ? now()->addDays($days)->toIso8601String() : null,
            'last_used_at' => null,
            'revoked_at' => null,
        ];

        JsonStore::update(self::path(), function (array $list) use ($record) {
            $list[] = $record;

            return $list;
        });

        return ['key' => $key, 'record' => self::visible($record)];
    }

    public static function revoke(string $id): bool
    {
        return (bool) JsonStore::update(self::path(), function (array $list) use ($id) {
            $found = false;
            foreach ($list as $i => $k) {
                if (($k['id'] ?? null) === $id && empty($k['revoked_at'])) {
                    $list[$i]['revoked_at'] = now()->toIso8601String();
                    $found = true;
                }
            }

            return [$list, $found];
        }, returnPair: true);
    }

    /** The key a request carries (Authorization: Bearer ..., or X-Api-Key), if it is valid. */
    public static function fromRequest(Request $request): ?array
    {
        if ($request->attributes->has('sbcms.api_key')) {
            return $request->attributes->get('sbcms.api_key');
        }

        $raw = (string) ($request->bearerToken() ?: $request->header('X-Api-Key', ''));
        $key = str_starts_with($raw, self::PREFIX) ? self::find($raw) : null;
        $request->attributes->set('sbcms.api_key', $key);

        return $key;
    }

    /** True when the request carries something that looks like a key, valid or not. */
    public static function presented(Request $request): bool
    {
        return str_starts_with((string) ($request->bearerToken() ?: $request->header('X-Api-Key', '')), self::PREFIX);
    }

    /** A usable key for the raw key text, or null when it is unknown, revoked, expired or its owner is gone. */
    public static function find(string $raw): ?array
    {
        if (strlen($raw) > 200) {
            return null;
        }

        $hash = hash('sha256', $raw);
        $record = null;
        foreach (JsonStore::readArray(self::path()) as $k) {
            if (hash_equals((string) ($k['hash'] ?? ''), $hash)) {
                $record = $k;
            }
        }

        if (! $record || ! empty($record['revoked_at'])) {
            return null;
        }
        if (! empty($record['expires_at']) && now()->greaterThan($record['expires_at'])) {
            return null;
        }

        $owner = Accounts::find($record['owner'] ?? null);
        if (! $owner || $owner['kind'] !== 'staff') {
            return null;
        }

        self::touch($record);

        return $record + ['permissions' => self::effective($record, $owner)];
    }

    public static function allows(array $key, string $scope): bool
    {
        return in_array($scope, $key['permissions'] ?? [], true);
    }

    /** The key's scopes that its owner still holds. */
    private static function effective(array $record, array $owner): array
    {
        $held = Roles::permissionsOf($owner['roles'] ?? []);

        return array_values(array_filter((array) ($record['scopes'] ?? []), fn ($s) => $s === 'forms.submit' || in_array($s, $held, true)));
    }

    /** Notes when a key was last used, at most every five minutes. */
    private static function touch(array $record): void
    {
        $last = $record['last_used_at'] ?? null;
        if ($last && now()->diffInMinutes($last, true) < 5) {
            return;
        }

        JsonStore::update(self::path(), function (array $list) use ($record) {
            foreach ($list as $i => $k) {
                if (($k['id'] ?? null) === $record['id']) {
                    $list[$i]['last_used_at'] = now()->toIso8601String();
                }
            }

            return $list;
        });
    }

    private static function visible(array $k): array
    {
        $status = ! empty($k['revoked_at']) ? 'revoked'
            : ((! empty($k['expires_at']) && now()->greaterThan($k['expires_at'])) ? 'expired' : 'active');

        return collect($k)->except(['hash', 'permissions'])->all() + ['status' => $status];
    }
}
