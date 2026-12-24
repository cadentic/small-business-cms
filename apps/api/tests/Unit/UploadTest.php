<?php

namespace Tests\Unit;

use App\Http\Controllers\Controller;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class UploadTest extends TestCase
{
    private function controller(): object
    {
        return new class extends Controller
        {
            public function store(UploadedFile $file, string $dir): string
            {
                return $this->storeUpload($file, $dir);
            }
        };
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('banners/test-uploads'));

        parent::tearDown();
    }

    public function test_images_are_stored_with_a_safe_name(): void
    {
        $name = $this->controller()->store(UploadedFile::fake()->image('My Photo (1).png'), 'banners/test-uploads');

        $this->assertMatchesRegularExpression('/^my_photo_1-[0-9a-f]{8}\.png$/', $name);
        $this->assertFileExists(public_path('banners/test-uploads/'.$name));
    }

    public function test_php_files_are_refused(): void
    {
        $this->expectException(HttpException::class);

        $this->controller()->store(UploadedFile::fake()->createWithContent('evil.php', '<?php echo 1;'), 'banners/test-uploads');
    }
}
