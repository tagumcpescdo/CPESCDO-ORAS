<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Exceptions\ValidationException;
use App\Services\FileStorageService;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class FileStorageServiceTest extends TestCase
{
    private string $storageDirectory;
    /** @var list<string> */
    private array $temporaryFiles = [];
    private FileStorageService $storage;

    protected function setUp(): void
    {
        $this->storageDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'schedpro-upload-test-' . bin2hex(random_bytes(6));
        $this->storage = new FileStorageService(new Config(['SCHEDPRO_UPLOAD_DIR' => $this->storageDirectory]));
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        if (is_dir($this->storageDirectory)) {
            rmdir($this->storageDirectory);
        }
    }

    public function testAcceptsXlsxPackageStructure(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('PHP ZIP support is required for Office Open XML validation.');
        }

        $upload = $this->createZipUpload('request.xlsx', [
            '[Content_Types].xml' => '<Types/>',
            'xl/workbook.xml' => '<workbook/>',
        ]);
        $this->assertPassesTypeValidation($upload);
    }

    public function testPreservesDocxPackageSupport(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('PHP ZIP support is required for Office Open XML validation.');
        }

        $upload = $this->createZipUpload('request.docx', [
            '[Content_Types].xml' => '<Types/>',
            'word/document.xml' => '<document/>',
        ]);
        $this->assertPassesTypeValidation($upload);
    }

    public function testRejectsZipRenamedAsXlsxWithoutWorkbook(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('PHP ZIP support is required for Office Open XML validation.');
        }

        $upload = $this->createZipUpload('request.xlsx', [
            '[Content_Types].xml' => '<Types/>',
            'word/document.xml' => '<document/>',
        ]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('supported image files are allowed');
        $this->storage->store($upload);
    }

    public function testAcceptsLegacyXlsCompoundFileSignature(): void
    {
        $upload = $this->createUpload('legacy.xls', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 32));
        $this->assertPassesTypeValidation($upload);
    }

    public function testAcceptsGifImageDocuments(): void
    {
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true);
        self::assertIsString($gif);
        $upload = $this->createUpload('image.gif', $gif);
        $this->assertPassesTypeValidation($upload);
    }

    /**
     * @param array<string, string> $entries
     * @return array{name:string,tmp_name:string,size:int,error:int}
     */
    private function createZipUpload(string $name, array $entries): array
    {
        $path = tempnam(sys_get_temp_dir(), 'schedpro-upload-');
        self::assertNotFalse($path);
        $this->temporaryFiles[] = $path;

        $archive = new ZipArchive();
        self::assertSame(true, $archive->open($path, ZipArchive::OVERWRITE));
        foreach ($entries as $entry => $contents) {
            self::assertTrue($archive->addFromString($entry, $contents));
        }
        self::assertTrue($archive->close());

        return [
            'name' => $name,
            'tmp_name' => $path,
            'size' => (int)filesize($path),
            'error' => UPLOAD_ERR_OK,
        ];
    }

    /** @return array{name:string,tmp_name:string,size:int,error:int} */
    private function createUpload(string $name, string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'schedpro-upload-');
        self::assertNotFalse($path);
        $this->temporaryFiles[] = $path;
        self::assertSame(strlen($contents), file_put_contents($path, $contents));

        return [
            'name' => $name,
            'tmp_name' => $path,
            'size' => strlen($contents),
            'error' => UPLOAD_ERR_OK,
        ];
    }

    /** @param array<string, mixed> $upload */
    private function assertPassesTypeValidation(array $upload): void
    {
        try {
            $this->storage->store($upload);
            self::fail('Expected the non-HTTP test file to fail secure upload handling.');
        } catch (ValidationException $error) {
            self::assertSame('An uploaded file could not be securely stored.', $error->getMessage());
        }
    }
}
