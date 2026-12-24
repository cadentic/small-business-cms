<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The CMS keeps everything in JSON files that are read and written as whole
 * arrays. These tests check that each kind of file still round-trips.
 */
class JsonStorageTest extends TestCase
{
    /** @var array<string, string|null> public files to put back after each test */
    private array $backups = [];

    private function backup(string $path): void
    {
        $this->backups[$path] = is_file($path) ? file_get_contents($path) : null;
    }

    protected function tearDown(): void
    {
        foreach ($this->backups as $path => $content) {
            $content === null ? File::delete($path) : file_put_contents($path, $content);
        }

        parent::tearDown();
    }
}
