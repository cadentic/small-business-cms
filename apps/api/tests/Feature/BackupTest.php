<?php

namespace Tests\Feature;

use App\Builder\PageBuilder;
use App\Support\Backup;
use App\Support\JsonStore;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    public function test_a_backup_holds_the_data_and_content_folders(): void
    {
        config(['cms.backup_path' => $this->privateRoot.'/backups']);
        JsonStore::write(JsonStore::privatePath('admin.json'), [['email' => 'a@example.com']]);
        JsonStore::writePretty(app(PageBuilder::class)->root('pages/inner/about.json'), ['title' => 'About']);

        $this->assertSame(0, Artisan::call('app:backup'));
        $files = Backup::all();
        $this->assertCount(1, $files);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($files[0]));
        $this->assertNotFalse($zip->locateName('data/admin.json'));
        $this->assertNotFalse($zip->locateName('content/builder/pages/inner/about.json'));
        $this->assertFalse($zip->locateName('data/admin.json.lock'));
        $this->assertSame('[{"email":"a@example.com"}]', $zip->getFromName('data/admin.json'));
        $zip->close();
    }

    public function test_only_the_newest_backups_are_kept(): void
    {
        config(['cms.backup_path' => $this->privateRoot.'/backups', 'cms.backup_keep' => 2]);

        foreach (range(1, 3) as $i) {
            Backup::make();
            usleep(1100000);
        }

        $this->assertCount(2, Backup::all());
    }

    public function test_the_backup_runs_every_day(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('app:backup')->assertSuccessful();
    }
}
