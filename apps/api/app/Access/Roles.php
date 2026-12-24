<?php

namespace App\Access;

use App\Support\JsonStore;
use Illuminate\Validation\ValidationException;

/** The roles in roles.json: {id: {name, staff, locked?, permissions: [...]}}. */
final class Roles
{
    public static function path(): string
    {
        return JsonStore::privatePath('roles.json');
    }

    public static function all(): array
    {
        $saved = JsonStore::readArray(self::path());

        // Roles added to the defaults later still show up; the locked super admin can't be weakened.
        $roles = $saved + Permissions::DEFAULT_ROLES;
        $roles['super_admin'] = Permissions::DEFAULT_ROLES['super_admin'];

        return $roles;
    }

    /** @return string[] */
    public static function permissionsOf(array $roleIds): array
    {
        $roles = self::all();
        $out = [];

        foreach ($roleIds as $id) {
            foreach ($roles[$id]['permissions'] ?? [] as $permission) {
                if ($permission === '*') {
                    return array_keys(Permissions::ALL);
                }
                $out[$permission] = true;
            }
        }

        return array_keys($out);
    }

    public static function save(string $id, array $role): array
    {
        if (! preg_match('/^[a-z][a-z0-9_]{1,39}$/', $id)) {
            throw ValidationException::withMessages(['id' => 'Use lower-case letters, digits and "_" for the role id.']);
        }
        if ($id === 'super_admin') {
            throw ValidationException::withMessages(['id' => 'The super admin role always has every permission.']);
        }

        $unknown = array_diff($role['permissions'] ?? [], array_keys(Permissions::ALL));
        if ($unknown) {
            throw ValidationException::withMessages(['permissions' => 'Unknown permissions: '.implode(', ', $unknown)]);
        }

        $clean = [
            'name' => trim((string) ($role['name'] ?? $id)) ?: $id,
            'staff' => (bool) ($role['staff'] ?? true),
            'permissions' => array_values(array_unique($role['permissions'] ?? [])),
        ];

        JsonStore::update(self::path(), fn (array $roles) => array_merge($roles ?: Permissions::DEFAULT_ROLES, [$id => $clean]), pretty: true);

        return $clean;
    }

    public static function delete(string $id): void
    {
        if (in_array($id, ['super_admin', 'employee', 'business'], true)) {
            throw ValidationException::withMessages(['id' => 'This role is built in and can\'t be deleted.']);
        }
        if (Accounts::withRole($id) !== []) {
            throw ValidationException::withMessages(['id' => 'Take this role off everyone who has it first.']);
        }

        JsonStore::update(self::path(), function (array $roles) use ($id) {
            $roles = $roles ?: Permissions::DEFAULT_ROLES;
            unset($roles[$id]);

            return $roles;
        }, pretty: true);
    }
}
