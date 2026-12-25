<?php

namespace App\Access;

use Illuminate\Http\Request;

/**
 * Who is signed in and what they may do. The session holds only the account's ref; roles
 * and permissions are read fresh from the account and roles files on each request, so a
 * change of role applies at once.
 */
final class Access
{
    public static function account(?Request $request = null): ?array
    {
        $request ??= request();

        // Set for this request already (or by the MCP connector, which has no session).
        if ($request->attributes->has('sbcms.account')) {
            return $request->attributes->get('sbcms.account');
        }

        if (! $request->hasSession()) {
            return null;
        }

        $session = $request->session();
        $account = Accounts::find($session->get('account_ref'));

        // Sessions from before roles existed carry only "role".
        if (! $account && ($role = $session->get('role'))) {
            $account = [
                'ref' => null,
                'kind' => $role === 'admin' ? 'staff' : ($role === 'business' ? 'business' : 'employee'),
                'id' => $session->get('id'),
                'email' => (string) $session->get('email'),
                'name' => (string) $session->get('name'),
                'roles' => [$role === 'admin' ? 'super_admin' : $role],
                'status' => 'approved',
            ];
        }

        // Customers who are not approved, or whose account was declined, get no permissions.
        if ($account && $account['kind'] !== 'staff' && $account['status'] !== 'approved') {
            $account['roles'] = [];
        }

        $request->attributes->set('sbcms.account', $account);

        return $account;
    }

    /** @return string[] */
    public static function permissions(?Request $request = null): array
    {
        $account = self::account($request);

        return $account ? Roles::permissionsOf($account['roles']) : [];
    }

    public static function can(string $permission, ?Request $request = null): bool
    {
        return in_array($permission, self::permissions($request), true);
    }

    public static function isStaff(?Request $request = null): bool
    {
        $roles = Roles::all();

        return collect(self::account($request)['roles'] ?? [])->contains(fn ($r) => $roles[$r]['staff'] ?? false);
    }

    /** True when the record belongs to the signed-in customer ({"owner": "business:7"}). */
    public static function owns(array $record, ?Request $request = null): bool
    {
        $account = self::account($request);
        $ref = $account['ref'] ?? ($account ? "{$account['kind']}:{$account['id']}" : null);

        return $ref !== null && ($record['owner'] ?? null) === $ref;
    }
}
