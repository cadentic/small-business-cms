<?php

namespace Tests;

use App\Support\JsonStore;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    protected string $privateRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep the private JSON store of each test in a throw-away folder.
        $this->privateRoot = sys_get_temp_dir().'/sbcms-test-'.uniqid();
        File::ensureDirectoryExists($this->privateRoot.'/app/private');
        File::ensureDirectoryExists($this->privateRoot.'/framework/views');
        $this->app->useStoragePath($this->privateRoot);
        config(['view.compiled' => $this->privateRoot.'/framework/views', 'cms.data_path' => null, 'cms.content_path' => $this->privateRoot.'/content']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->privateRoot);

        parent::tearDown();
    }

    /** Copies the content shipped in the repo (pages, sections, templates, menus) into the test's own folder. */
    protected function useShippedContent(): void
    {
        File::copyDirectory(base_path('content'), $this->privateRoot.'/content');
    }

    /** A visitor who confirmed these addresses with an email code in this session. */
    protected function withVerifiedEmail(string ...$emails): static
    {
        return $this->withSession(['verified_emails' => array_fill_keys(array_map('strtolower', $emails), now()->addHour()->timestamp)]);
    }

    /** A signed-in super admin, as sessions from before roles carried it. */
    protected function asAdmin(): static
    {
        return $this->withSession(['role' => 'admin', 'name' => 'Admin', 'email' => 'admin@example.com']);
    }

    /** A staff account with the given roles, signed in. */
    protected function asStaff(string ...$roles): static
    {
        $email = implode('-', $roles).'@example.com';
        JsonStore::update(JsonStore::privatePath('admin.json'), function (array $list) use ($email, $roles) {
            $list = array_values(array_filter($list, fn ($a) => $a['email'] !== $email));
            $list[] = ['email' => $email, 'name' => ucfirst($roles[0]), 'password' => Hash::make('secret-pass-1'), 'role' => 'admin', 'roles' => $roles];

            return $list;
        });

        return $this->withSession(['account_ref' => "staff:{$email}", 'role' => 'admin', 'name' => ucfirst($roles[0]), 'email' => $email]);
    }

    /** An approved employee or business account, signed in. */
    protected function asCustomer(string $kind = 'business', int $id = 1, string $email = 'customer@example.com'): static
    {
        $folder = $kind === 'business' ? 'businessregistration' : 'employeeregistration';
        JsonStore::update(JsonStore::privatePath("{$folder}/user.json"), function (array $list) use ($id, $email, $kind) {
            $list = array_values(array_filter($list, fn ($u) => (int) $u['id'] !== $id));
            $list[] = ['id' => $id, 'name' => "Customer {$id}", 'email' => $email, 'password' => Hash::make('secret-pass-1'), 'role' => $kind, 'validated' => true];

            return $list;
        });

        return $this->withSession(['account_ref' => "{$kind}:{$id}", 'role' => $kind, 'id' => $id, 'folder' => $folder, 'email' => $email, 'name' => "Customer {$id}"]);
    }
}
