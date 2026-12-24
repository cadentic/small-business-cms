<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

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
        config(['view.compiled' => $this->privateRoot.'/framework/views']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->privateRoot);

        parent::tearDown();
    }

    protected function asAdmin(): static
    {
        return $this->withSession(['role' => 'admin', 'name' => 'Admin', 'email' => 'admin@example.com']);
    }
}
