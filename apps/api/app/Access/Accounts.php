<?php

namespace App\Access;

use App\Support\JsonStore;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Every account in one place: staff (admin.json), employees and businesses (their user.json
 * files). Each account is named by a ref such as "staff:ana@example.com", "employee:3" or
 * "business:7". Emails are unique across all three.
 */
final class Accounts
{
    public const FILES = [
        'staff' => 'admin.json',
        'employee' => 'employeeregistration/user.json',
        'business' => 'businessregistration/user.json',
    ];

    public const FOLDERS = [
        'employee' => 'employeeregistration',
        'business' => 'businessregistration',
    ];

    /** All accounts without passwords or signatures. */
    public static function all(): array
    {
        $out = [];
        foreach (array_keys(self::FILES) as $kind) {
            foreach (self::raw($kind) as $record) {
                $out[] = self::public($kind, $record);
            }
        }

        return $out;
    }

    public static function find(?string $ref): ?array
    {
        [$kind, $key] = self::split($ref);
        $record = $kind ? self::rawFind($kind, $key) : null;

        return $record ? self::public($kind, $record) : null;
    }

    /** The stored record (with its password hash) and its kind, for signing in. */
    public static function byEmail(string $email): ?array
    {
        foreach (array_keys(self::FILES) as $kind) {
            foreach (self::raw($kind) as $record) {
                if (strcasecmp((string) ($record['email'] ?? ''), $email) === 0) {
                    return ['kind' => $kind, 'record' => $record, 'account' => self::public($kind, $record)];
                }
            }
        }

        return null;
    }

    public static function emailTaken(string $email): bool
    {
        return self::byEmail($email) !== null;
    }

    public static function withRole(string $role): array
    {
        return array_values(array_filter(self::all(), fn ($a) => in_array($role, $a['roles'], true)));
    }

    /** Staff who hold a permission, for notices (new sign-ups, tickets, enquiries). */
    public static function staffWith(string $permission): array
    {
        return array_values(array_filter(self::all(), fn ($a) => $a['kind'] === 'staff' && in_array($permission, Roles::permissionsOf($a['roles']), true)));
    }

    public static function setRoles(string $ref, array $roles): array
    {
        $known = Roles::all();
        $roles = array_values(array_unique(array_filter($roles, fn ($r) => isset($known[$r]))));
        [$kind, $key] = self::split($ref);
        abort_if(! $kind || ! self::rawFind($kind, $key), 404, 'Account not found.');

        if ($kind === 'staff' && ! in_array('super_admin', $roles, true) && self::isLastSuperAdmin($key)) {
            throw ValidationException::withMessages(['roles' => 'At least one account must stay a super admin.']);
        }

        self::change($kind, $key, fn ($r) => ['roles' => $roles] + $r);

        return self::find($ref);
    }

    public static function createStaff(string $email, string $name, string $password, array $roles): array
    {
        if (self::emailTaken($email)) {
            throw ValidationException::withMessages(['email' => 'This email already has an account.']);
        }

        JsonStore::update(JsonStore::privatePath(self::FILES['staff']), function (array $list) use ($email, $name, $password, $roles) {
            $list[] = ['email' => $email, 'name' => $name, 'password' => Hash::make($password), 'role' => 'admin', 'roles' => array_values($roles), 'created_at' => now()->toIso8601String()];

            return $list;
        });

        return self::setRoles("staff:{$email}", $roles);
    }

    public static function removeStaff(string $email): void
    {
        if (self::isLastSuperAdmin($email)) {
            throw ValidationException::withMessages(['email' => 'At least one account must stay a super admin.']);
        }

        JsonStore::update(JsonStore::privatePath(self::FILES['staff']), fn (array $list) => array_values(array_filter($list, fn ($r) => strcasecmp((string) ($r['email'] ?? ''), $email) !== 0)));
    }

    /** Changes one stored record; the callback gets and returns the record array. */
    public static function change(string $kind, string $key, callable $fn): void
    {
        JsonStore::update(JsonStore::privatePath(self::FILES[$kind]), function (array $list) use ($kind, $key, $fn) {
            foreach ($list as $i => $record) {
                if (self::matches($kind, $record, $key)) {
                    $list[$i] = $fn($record);
                }
            }

            return $list;
        });
    }

    public static function roles(string $kind, array $record): array
    {
        if (isset($record['roles']) && is_array($record['roles'])) {
            return array_values($record['roles']);
        }

        // Accounts made before roles existed: admins become super admins.
        return match ($kind) {
            'staff' => [($record['role'] ?? 'admin') === 'admin' ? 'super_admin' : (string) $record['role']],
            default => [$kind],
        };
    }

    public static function status(string $kind, array $record): string
    {
        if ($kind === 'staff') {
            return 'approved';
        }

        return match (true) {
            ($record['validated'] ?? false) === true => 'approved',
            ($record['declined'] ?? false) === true => 'declined',
            default => 'pending',
        };
    }

    public static function split(?string $ref): array
    {
        if (! is_string($ref) || ! preg_match('/^(staff|employee|business):(.+)$/', $ref, $m)) {
            return [null, null];
        }

        return [$m[1], $m[2]];
    }

    public static function ref(string $kind, array $record): string
    {
        return $kind.':'.($kind === 'staff' ? strtolower((string) $record['email']) : (string) ($record['id'] ?? ''));
    }

    private static function public(string $kind, array $record): array
    {
        $out = array_diff_key($record, array_flip(['password', 'signature']));

        return [
            'ref' => self::ref($kind, $record),
            'kind' => $kind,
            'id' => $kind === 'staff' ? null : (int) ($record['id'] ?? 0),
            'email' => (string) ($record['email'] ?? ''),
            'name' => (string) ($record['name'] ?? ''),
            'roles' => self::roles($kind, $record),
            'status' => self::status($kind, $record),
        ] + $out;
    }

    private static function raw(string $kind): array
    {
        return array_values(array_filter(JsonStore::readArray(JsonStore::privatePath(self::FILES[$kind])), 'is_array'));
    }

    private static function rawFind(string $kind, string $key): ?array
    {
        foreach (self::raw($kind) as $record) {
            if (self::matches($kind, $record, $key)) {
                return $record;
            }
        }

        return null;
    }

    private static function matches(string $kind, array $record, string $key): bool
    {
        return $kind === 'staff'
            ? strcasecmp((string) ($record['email'] ?? ''), $key) === 0
            : (string) ($record['id'] ?? '') === $key;
    }

    private static function isLastSuperAdmin(string $email): bool
    {
        $supers = array_filter(self::raw('staff'), fn ($r) => in_array('super_admin', self::roles('staff', $r), true));

        return count($supers) === 1 && strcasecmp((string) (reset($supers)['email'] ?? ''), $email) === 0;
    }
}
