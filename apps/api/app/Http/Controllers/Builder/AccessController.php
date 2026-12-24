<?php

namespace App\Http\Controllers\Builder;

use App\Access\Access;
use App\Access\Accounts;
use App\Access\Permissions;
use App\Access\Roles;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Roles, their permissions, and who has which role. */
class AccessController extends Controller
{
    /** Who is signed in, their roles and permissions (the front end shows and hides screens by these). */
    public function me(Request $request)
    {
        $account = Access::account($request);

        return response()->json([
            // "role" stays for older screens: "admin" for any staff account.
            'role' => $account ? ($account['kind'] === 'staff' || Access::isStaff($request) ? 'admin' : $account['kind']) : null,
            'name' => $account['name'] ?? null,
            'email' => $account['email'] ?? null,
            'kind' => $account['kind'] ?? null,
            'roles' => $account['roles'] ?? [],
            'permissions' => Access::permissions($request),
            'staff' => Access::isStaff($request),
        ]);
    }

    public function roles()
    {
        return response()->json(['roles' => Roles::all(), 'permissions' => Permissions::ALL]);
    }

    public function saveRole(Request $request, string $role)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'staff' => ['boolean'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(Permissions::ALL))],
        ]);

        return response()->json(Roles::save($role, $data));
    }

    public function deleteRole(string $role)
    {
        Roles::delete($role);

        return response()->noContent();
    }

    public function users()
    {
        return response()->json(collect(Accounts::all())->map(fn ($a) => collect($a)->only(['ref', 'kind', 'id', 'email', 'name', 'roles', 'status', 'mobile', 'date', 'created_at'])->all())->values());
    }

    public function setRoles(Request $request)
    {
        $data = $request->validate([
            'ref' => ['required', 'string'],
            'roles' => ['present', 'array'],
            'roles.*' => ['string', Rule::in(array_keys(Roles::all()))],
        ]);

        // Only a super admin can make (or unmake) another super admin.
        $target = Accounts::find($data['ref']);
        abort_unless($target, 404);
        $touchesSuper = in_array('super_admin', $data['roles'], true) !== in_array('super_admin', $target['roles'], true);
        abort_if($touchesSuper && ! in_array('super_admin', Access::account()['roles'] ?? [], true), 403, 'Only a super admin can change who is a super admin.');

        return response()->json(Accounts::setRoles($data['ref'], $data['roles']));
    }

    public function createStaff(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:10', 'max:255'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(array_keys(Roles::all()))],
        ]);

        abort_if(in_array('super_admin', $data['roles'], true) && ! in_array('super_admin', Access::account()['roles'] ?? [], true), 403, 'Only a super admin can add a super admin.');

        return response()->json(Accounts::createStaff($data['email'], $data['name'], $data['password'], $data['roles']), 201);
    }

    public function removeStaff(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        abort_if(strcasecmp($data['email'], (string) (Access::account()['email'] ?? '')) === 0, 422, 'You can\'t remove your own account.');

        Accounts::removeStaff($data['email']);

        return response()->noContent();
    }
}
