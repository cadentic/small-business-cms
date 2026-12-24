<?php

namespace Tests\Feature;

use App\Access\Permissions;
use App\Access\Roles;
use App\Support\Agreement;
use App\Support\JsonStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RbacTest extends TestCase
{
    /** [role, url, method, allowed] for each staff role against each area. */
    public static function staffRoutes(): array
    {
        $cases = [];
        $areas = [
            'dashboard' => ['GET', '/api/builder/dashboard', ['super_admin', 'admin', 'editor', 'support', 'finance']],
            'page edit' => ['POST', '/api/builder/sections', ['super_admin', 'admin', 'editor']],
            'menus' => ['POST', '/api/builder/menus/main/move', ['super_admin', 'admin', 'editor']],
            'media' => ['GET', '/api/builder/media', ['super_admin', 'admin', 'editor']],
            'site' => ['PUT', '/api/builder/site', ['super_admin', 'admin', 'editor']],
            'tickets' => ['GET', '/api/tickets', ['super_admin', 'admin', 'support']],
            'enquiries' => ['GET', '/api/builder/enquiries', ['super_admin', 'admin', 'support']],
            'registrations' => ['GET', '/api/builder/registrations', ['super_admin', 'admin', 'support']],
            'approve' => ['POST', '/api/builder/registrations/employee/1/approve', ['super_admin', 'admin']],
            'products' => ['GET', '/api/products', ['super_admin', 'admin', 'finance']],
            'invoice create' => ['POST', '/api/invoices', ['super_admin', 'admin', 'finance']],
            'billing' => ['GET', '/api/billing', ['super_admin', 'admin', 'finance']],
            'transactions' => ['GET', '/api/builder/transactions', ['super_admin', 'admin', 'finance']],
            'users' => ['GET', '/api/builder/users', ['super_admin', 'admin']],
            'roles edit' => ['PUT', '/api/builder/roles/editor', ['super_admin']],
        ];

        foreach (['super_admin', 'admin', 'editor', 'support', 'finance'] as $role) {
            foreach ($areas as $area => [$method, $url, $allowed]) {
                $cases["{$role} {$area}"] = [$role, $method, $url, in_array($role, $allowed, true)];
            }
        }

        return $cases;
    }

    #[DataProvider('staffRoutes')]
    public function test_each_staff_role_reaches_only_its_own_areas(string $role, string $method, string $url, bool $allowed): void
    {
        $status = $this->asStaff($role)->json($method, $url, [])->status();

        if ($allowed) {
            $this->assertNotSame(403, $status, "{$role} should reach {$method} {$url}");
        } else {
            $this->assertSame(403, $status, "{$role} should not reach {$method} {$url}");
        }
    }

    public function test_customers_and_guests_get_no_staff_areas(): void
    {
        foreach (['/api/builder/dashboard', '/api/builder/users', '/api/builder/enquiries', '/api/builder/registrations'] as $url) {
            $this->getJson($url)->assertForbidden();
            $this->asCustomer()->getJson($url)->assertForbidden();
        }
    }

    public function test_me_lists_the_roles_and_permissions(): void
    {
        $this->asStaff('editor')->getJson('/api/builder/me')
            ->assertJsonPath('roles', ['editor'])
            ->assertJsonPath('staff', true)
            ->assertJsonPath('role', 'admin')
            ->assertJsonFragment(['pages.edit'])
            ->assertJsonMissing(['invoices.manage']);

        $this->asCustomer()->getJson('/api/builder/me')
            ->assertJsonPath('kind', 'business')
            ->assertJsonPath('staff', false)
            ->assertJsonPath('permissions', ['own.account', 'own.invoices', 'own.tickets']);
    }

    public function test_a_role_change_applies_at_once(): void
    {
        $this->asStaff('support')->getJson('/api/builder/media')->assertForbidden();

        $this->asStaff('super_admin')->putJson('/api/builder/users/roles', ['ref' => 'staff:support@example.com', 'roles' => ['support', 'editor']])->assertOk();

        $this->withSession(['account_ref' => 'staff:support@example.com'])->getJson('/api/builder/media')->assertOk();
    }

    public function test_roles_can_be_changed_but_super_admin_stays_whole(): void
    {
        $this->asStaff('super_admin')->putJson('/api/builder/roles/support', ['name' => 'Support', 'staff' => true, 'permissions' => ['tickets.view']])->assertOk();
        $this->assertSame(['tickets.view'], Roles::all()['support']['permissions']);

        $this->asStaff('super_admin')->putJson('/api/builder/roles/super_admin', ['name' => 'x', 'permissions' => []])->assertStatus(422);
        $this->asStaff('super_admin')->putJson('/api/builder/roles/support', ['name' => 'x', 'permissions' => ['make.coffee']])->assertStatus(422);
        $this->assertSame(array_keys(Permissions::ALL), Roles::permissionsOf(['super_admin']));
    }

    public function test_new_roles_can_be_added_and_deleted_when_unused(): void
    {
        $this->asStaff('editor');
        $admin = $this->asStaff('super_admin');
        $admin->putJson('/api/builder/roles/blog_writer', ['name' => 'Blog writer', 'staff' => true, 'permissions' => ['pages.edit']])->assertOk();
        $admin->putJson('/api/builder/users/roles', ['ref' => 'staff:editor@example.com', 'roles' => ['blog_writer']])->assertOk();

        $admin->deleteJson('/api/builder/roles/blog_writer')->assertStatus(422);
        $admin->putJson('/api/builder/users/roles', ['ref' => 'staff:editor@example.com', 'roles' => ['editor']])->assertOk();
        $admin->deleteJson('/api/builder/roles/blog_writer')->assertNoContent();
    }

    public function test_only_a_super_admin_makes_super_admins_and_one_always_stays(): void
    {
        $this->asStaff('editor');
        $this->asStaff('admin')->putJson('/api/builder/users/roles', ['ref' => 'staff:editor@example.com', 'roles' => ['super_admin']])->assertForbidden();
        $this->asStaff('admin')->postJson('/api/builder/users', ['email' => 'new@example.com', 'name' => 'N', 'password' => 'long-enough-pass', 'roles' => ['super_admin']])->assertForbidden();

        // The only super admin can't drop the role.
        $this->asStaff('super_admin')->putJson('/api/builder/users/roles', ['ref' => 'staff:super_admin@example.com', 'roles' => ['admin']])->assertStatus(422);
    }

    public function test_staff_are_added_signed_in_and_removed(): void
    {
        $this->asStaff('admin')->postJson('/api/builder/users', ['email' => 'writer@example.com', 'name' => 'Writer', 'password' => 'long-enough-pass', 'roles' => ['editor']])->assertCreated();
        $this->asStaff('admin')->postJson('/api/builder/users', ['email' => 'writer@example.com', 'name' => 'Again', 'password' => 'long-enough-pass', 'roles' => ['editor']])->assertStatus(422);

        $this->flushSession();
        $this->postJson('/login', ['email' => 'writer@example.com', 'password' => 'long-enough-pass'])->assertOk()->assertSeeText('admin');
        $this->getJson('/api/builder/me')->assertJsonPath('roles', ['editor']);
        $this->getJson('/api/builder/users')->assertForbidden();

        $this->flushSession();
        $this->asStaff('admin')->deleteJson('/api/builder/users', ['email' => 'writer@example.com'])->assertNoContent();
        $this->assertNull(collect(JsonStore::readArray(JsonStore::privatePath('admin.json')))->firstWhere('email', 'writer@example.com'));
    }

    public function test_the_users_list_has_no_passwords(): void
    {
        $this->asCustomer();
        $this->asStaff('admin')->getJson('/api/builder/users')
            ->assertOk()
            ->assertJsonFragment(['ref' => 'business:1', 'roles' => ['business'], 'status' => 'approved'])
            ->assertJsonMissingPath('0.password');
    }

    public function test_an_email_can_only_have_one_account(): void
    {
        $this->asStaff('admin');
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

        $this->flushSession();
        $this->withSession(['verified_email' => 'admin@example.com'])->postJson('/businessregistration', [
            'firstName' => 'A', 'email' => 'admin@example.com', 'password' => 'long-enough', 'mobile' => '99', 'signature' => $png,
            'agree' => true, 'agreement_version' => Agreement::version(),
        ])->assertStatus(422)->assertJson(['message' => 'This email is already registered.']);
    }
}
