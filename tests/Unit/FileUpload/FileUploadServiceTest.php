<?php

namespace Doppar\Ripple\Tests\Unit\FileUpload;

use Doppar\Ripple\FileUpload\FileUploadService;
use Doppar\Ripple\Tests\Support\AppHarness;
use Doppar\Ripple\Tests\TestCase;

final class FileUploadServiceTest extends TestCase
{
    private AppHarness $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = new AppHarness(sys_get_temp_dir() . '/ripple-fu-' . bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        $this->app->destroy();
        parent::tearDown();
    }

    public function test_store_move_and_delete_temporary(): void
    {
        $service = new FileUploadService();
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, 'hello-ripple');

        $file = new class ($tmp) {
            public function __construct(private string $path)
            {
            }

            public function getClientOriginalName(): string
            {
                return 'note.txt';
            }

            public function getRealPath(): string
            {
                return $this->path;
            }
        };

        $id = $service->storeTemporary($file, 'comp-1');
        $this->assertNotSame('', $id);
        $this->assertSame('note.txt', $service->getTemporaryFileOriginalName($id));
        $rel = $service->getTemporaryPath($id);
        $this->assertNotNull($rel);
        $this->assertFileExists(storage_path('app/' . $rel));

        $moved = $service->moveToPermanent($id, 'ripple/permanent/out.txt');
        $this->assertSame('ripple/permanent/out.txt', $moved);
        $this->assertFileExists(storage_path('app/ripple/permanent/out.txt'));
        $this->assertNull($service->getTemporaryPath($id));

        @unlink($tmp);
    }

    public function test_delete_temporary_and_cleanup(): void
    {
        $service = new FileUploadService();
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, 'x');

        $file = new class ($tmp) {
            public function __construct(private string $path)
            {
            }

            public function getClientOriginalName(): string
            {
                return 'a.txt';
            }

            public function getRealPath(): string
            {
                return $this->path;
            }
        };

        $id = $service->storeTemporary($file, 'c2');
        $path = $service->getTemporaryPath($id);
        $this->assertNotNull($path);

        $meta = storage_path('app/ripple/meta/' . $id . '.json');
        $data = json_decode((string) file_get_contents($meta), true);
        $data['created'] = time() - 86400 * 48;
        file_put_contents($meta, json_encode($data));

        $deleted = $service->cleanupOldFiles();
        $this->assertGreaterThanOrEqual(1, $deleted);
        $this->assertNull($service->getTemporaryPath($id));

        @unlink($tmp);
    }

    public function test_unknown_identifier_returns_null(): void
    {
        $service = new FileUploadService();
        $this->assertNull($service->getTemporaryPath('missing'));
        $this->assertNull($service->moveToPermanent('missing', 'x'));
        $this->assertTrue($service->deleteTemporary('missing'));
    }

    public function test_component_id_with_path_traversal_is_rejected(): void
    {
        $service = new FileUploadService();
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, 'evil');

        $file = new class ($tmp) {
            public function __construct(private string $path)
            {
            }

            public function getClientOriginalName(): string
            {
                return 'note.txt';
            }

            public function getRealPath(): string
            {
                return $this->path;
            }
        };

        $this->assertFalse($service->isSafeComponentId('../../../public/x'));
        $this->assertFalse($service->isSafeComponentId('a/b'));
        $this->assertFalse($service->isSafeComponentId(''));
        $this->assertTrue($service->isSafeComponentId('3f9a1c0b7d2e4a68'));

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Invalid upload component id.');
            $service->storeTemporary($file, '../../../public/x');
        } finally {
            $this->assertDirectoryDoesNotExist(storage_path('public/x'));
            @unlink($tmp);
        }
    }

    public function test_default_allowlist_rejects_unlisted_extensions(): void
    {
        $service = new FileUploadService();

        foreach (['page.html', 'logo.svg', 'tool.exe', 'upload.bin', 'README'] as $name) {
            $this->assertFalse($service->isAllowedFilename($name), $name);
        }
    }

    public function test_allowlist_is_configurable(): void
    {
        $service = new FileUploadService();

        $this->setRippleConfig('ripple.file_upload.allowed_extensions', ' .SVG, csv ');
        $this->assertTrue($service->isAllowedFilename('logo.svg'));
        $this->assertTrue($service->isAllowedFilename('data.csv'));
        $this->assertFalse($service->isAllowedFilename('avatar.jpg'));

        $this->setRippleConfig('ripple.file_upload.allowed_extensions', ['jpg']);
        $this->assertTrue($service->isAllowedFilename('avatar.jpg'));
        $this->assertFalse($service->isAllowedFilename('data.csv'));
    }

    public function test_executable_extensions_are_rejected_even_when_allowed(): void
    {
        $service = new FileUploadService();

        $this->setRippleConfig('ripple.file_upload.allowed_extensions', ['php', 'phar', 'jpg']);
        $this->assertFalse($service->isAllowedFilename('shell.php'));
        $this->assertFalse($service->isAllowedFilename('x.phar'));
        $this->assertFalse($service->isAllowedFilename('shell.php.jpg'));
    }

    public function test_executable_extensions_are_rejected(): void
    {
        $service = new FileUploadService();

        foreach (['shell.php', 'SHELL.PHP', 'x.phtml', 'x.phar', '.htaccess', '.user.ini', 'shell.php.jpg'] as $name) {
            $this->assertFalse($service->isAllowedFilename($name), $name);
        }
        foreach (['avatar.jpg', 'AVATAR.JPG', 'report.pdf', 'data.csv'] as $name) {
            $this->assertTrue($service->isAllowedFilename($name), $name);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'up');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, '<?php echo 1;');

        $file = new class ($tmp) {
            public function __construct(private string $path)
            {
            }

            public function getClientOriginalName(): string
            {
                return 'shell.php';
            }

            public function getRealPath(): string
            {
                return $this->path;
            }
        };

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Upload file type is not allowed.');
            $service->storeTemporary($file, 'comp-1');
        } finally {
            @unlink($tmp);
        }
    }

    public function test_meta_id_with_path_traversal_is_rejected(): void
    {
        $service = new FileUploadService();
        $this->assertNull($service->getTemporaryPath('../etc/passwd'));
        $this->assertNull($service->getTemporaryAbsolutePath('abcd/../efgh'));
        $this->assertNull($service->getTemporaryFileOriginalName('..'));
    }

    public function test_use_original_name_rejects_path_traversal(): void
    {
        $service = new FileUploadService();
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, 'evil');

        $file = new class ($tmp) {
            public function __construct(private string $path)
            {
            }

            public function getClientOriginalName(): string
            {
                return 'safe.txt';
            }

            public function getRealPath(): string
            {
                return $this->path;
            }
        };

        $id = $service->storeTemporary($file, 'comp-evil');
        $metaPath = storage_path('app/ripple/meta/' . $id . '.json');
        $meta = json_decode((string) file_get_contents($metaPath), true);
        $meta['original'] = '../../../public/shell.php';
        file_put_contents($metaPath, json_encode($meta));

        $outside = storage_path('app/public/shell.php');
        @unlink($outside);

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessageIsOrContains('Invalid upload filename');
            $service->moveToPermanent($id, 'ripple/permanent/out.txt', useOriginalName: true);
        } finally {
            $this->assertFileDoesNotExist($outside);
            @unlink($tmp);
        }
    }

    public function test_use_original_name_with_safe_basename(): void
    {
        $service = new FileUploadService();
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, 'ok');

        $file = new class ($tmp) {
            public function __construct(private string $path)
            {
            }

            public function getClientOriginalName(): string
            {
                return 'report.pdf';
            }

            public function getRealPath(): string
            {
                return $this->path;
            }
        };

        $id = $service->storeTemporary($file, 'comp-ok');
        $moved = $service->moveToPermanent($id, 'ripple/permanent/placeholder.bin', useOriginalName: true);

        $this->assertSame('ripple/permanent/report.pdf', $moved);
        $this->assertFileExists(storage_path('app/ripple/permanent/report.pdf'));

        @unlink($tmp);
    }

    public function test_original_name_is_stored_without_characters_windows_rejects(): void
    {
        $service = new FileUploadService();
        $id = $this->storeNamed($service, 'photo 10:30 "final"?.txt');

        $moved = $service->moveToPermanent($id, 'ripple/permanent/placeholder.bin', useOriginalName: true);

        $this->assertSame('ripple/permanent/photo 10-30 -final--.txt', $moved);
        $this->assertFileExists(storage_path('app/' . $moved));
    }

    public function test_failed_move_returns_null_and_keeps_the_upload(): void
    {
        $service = new FileUploadService();
        $id = $this->storeNamed($service, 'note.txt');
        mkdir(storage_path('app/ripple/permanent/taken'), 0775, true);

        $this->assertNull($service->moveToPermanent($id, 'ripple/permanent/taken'));
        $this->assertNotNull($service->getTemporaryAbsolutePath($id));
    }

    private function storeNamed(FileUploadService $service, string $name): string
    {
        $tmp = storage_path('app/source.txt');
        if (! is_dir(dirname($tmp))) {
            mkdir(dirname($tmp), 0775, true);
        }
        file_put_contents($tmp, 'x');

        return $service->storeTemporary(new class ($tmp, $name) {
            public function __construct(private string $path, private string $name)
            {
            }

            public function getClientOriginalName(): string
            {
                return $this->name;
            }

            public function getRealPath(): string
            {
                return $this->path;
            }
        }, 'comp-1');
    }
}
