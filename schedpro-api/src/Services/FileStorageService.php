<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Exceptions\ValidationException;

final class FileStorageService implements BookingFileStorageInterface
{
    private const MAX_SIZE = 5242880;
    private const MAX_COUNT = 5;
    private const TYPES = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/gif' => ['gif'],
        'image/webp' => ['webp'],
        'image/bmp' => ['bmp'],
        'image/x-ms-bmp' => ['bmp'],
        'image/x-bmp' => ['bmp'],
        'image/tiff' => ['tif', 'tiff'],
        'image/x-tiff' => ['tif', 'tiff'],
        'image/avif' => ['avif'],
        'image/heic' => ['heic'],
        'image/heif' => ['heif'],
        'image/heic-sequence' => ['heic'],
        'image/heif-sequence' => ['heif'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
    ];
    private const RECEIPT_EXTENSIONS = [
        'pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'avif', 'heic', 'heif',
    ];
    private const RECEIPT_MIME_TYPES = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'image/bmp', 'image/x-ms-bmp', 'image/x-bmp', 'image/tiff', 'image/x-tiff',
        'image/avif', 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence',
    ];

    private readonly string $directory;

    public function __construct(Config $config)
    {
        $this->directory = rtrim($config->getOr('SCHEDPRO_UPLOAD_DIR', 'C:/xampp/schedpro-uploads'), '\\/');
    }

    /** @param array<string, mixed>|null $upload @return list<array<string, int|string>> */
    public function store(?array $upload): array
    {
        if ($upload === null || !isset($upload['name'])) {
            return [];
        }
        $names = is_array($upload['name']) ? $upload['name'] : [$upload['name']];
        $tmpNames = is_array($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : [$upload['tmp_name'] ?? ''];
        $sizes = is_array($upload['size'] ?? null) ? $upload['size'] : [$upload['size'] ?? 0];
        $errors = is_array($upload['error'] ?? null) ? $upload['error'] : [$upload['error'] ?? UPLOAD_ERR_NO_FILE];
        $count = count(array_filter($errors, static fn($error): bool => (int)$error !== UPLOAD_ERR_NO_FILE));
        if ($count > self::MAX_COUNT) {
            throw new ValidationException('You can upload up to five files.');
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Secure file storage is unavailable.');
        }
        $stored = [];
        try {
            foreach ($names as $index => $name) {
                $error = (int)($errors[$index] ?? UPLOAD_ERR_NO_FILE);
                if ($error === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($error !== UPLOAD_ERR_OK || !is_string($name) || !is_string($tmpNames[$index] ?? null)) {
                    throw new ValidationException('One of the uploaded files could not be received.');
                }
                $size = (int)($sizes[$index] ?? 0);
                if ($size <= 0 || $size > self::MAX_SIZE) {
                    throw new ValidationException('Each file must be no larger than 5 MB.');
                }
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($tmpNames[$index]);
                $validType = is_string($mime) && isset(self::TYPES[$mime]) && in_array($extension, self::TYPES[$mime], true);
                if (in_array($extension, ['docx', 'xlsx'], true)) {
                    $openXmlMime = $extension === 'docx'
                        ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                        : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
                    $packagePart = $extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
                    $validType = is_string($mime)
                        && in_array($mime, ['application/zip', $openXmlMime], true)
                        && $this->isOpenXmlPackage($tmpNames[$index], $packagePart);
                } elseif ($extension === 'xls') {
                    $validType = is_string($mime)
                        && in_array($mime, ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/octet-stream'], true)
                        && $this->hasCompoundFileSignature($tmpNames[$index]);
                }
                if (!$validType) {
                    throw new ValidationException('Only PDF, DOCX, XLS, XLSX, and supported image files are allowed.');
                }
                $storedName = bin2hex(random_bytes(32));
                $destination = $this->directory . DIRECTORY_SEPARATOR . $storedName . '.upload';
                if (!is_uploaded_file($tmpNames[$index]) || !move_uploaded_file($tmpNames[$index], $destination)) {
                    throw new ValidationException('An uploaded file could not be securely stored.');
                }
                $stored[] = [
                    'original_name' => mb_substr(basename($name), 0, 255),
                    'stored_name' => $storedName,
                    'mime_type' => $mime,
                    'size_bytes' => $size,
                    'path' => $destination,
                ];
            }
            return $stored;
        } catch (\Throwable $error) {
            $this->deleteStored($stored);
            throw $error;
        }
    }

    /** @param array<string, mixed>|null $upload @return list<array<string, int|string>> */
    public function storeReceipt(?array $upload): array
    {
        if ($upload === null || !isset($upload['name'])) {
            return [];
        }
        $errors = is_array($upload['error'] ?? null) ? $upload['error'] : [$upload['error'] ?? UPLOAD_ERR_NO_FILE];
        $count = count(array_filter($errors, static fn($error): bool => (int)$error !== UPLOAD_ERR_NO_FILE));
        if ($count === 0) {
            return [];
        }
        if ($count !== 1) {
            throw new ValidationException('Attach one receipt file at a time.');
        }
        $names = is_array($upload['name']) ? $upload['name'] : [$upload['name']];
        foreach ($errors as $index => $error) {
            if ((int)$error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = $names[$index] ?? null;
            if (!is_string($name) || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::RECEIPT_EXTENSIONS, true)) {
                throw new ValidationException('Receipts must be a PDF or supported image file.');
            }
        }

        $stored = $this->store($upload);
        foreach ($stored as $receipt) {
            if (!in_array($receipt['mime_type'], self::RECEIPT_MIME_TYPES, true)) {
                $this->deleteStored($stored);
                throw new ValidationException('Receipts must be a PDF or supported image file.');
            }
        }
        return $stored;
    }

    public function read(string $storedName): ?string
    {
        if (preg_match('/^[a-f0-9]{64}$/', $storedName) !== 1) {
            return null;
        }
        $path = $this->directory . DIRECTORY_SEPARATOR . $storedName . '.upload';
        return is_file($path) && is_readable($path) ? file_get_contents($path) : null;
    }

    public function readDocxText(string $storedName): string
    {
        if (preg_match('/^[a-f0-9]{64}$/', $storedName) !== 1) {
            throw new \RuntimeException('Stored document identifier is invalid.');
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('DOCX preview is unavailable. Enable PHP ZIP support.');
        }

        $archive = new \ZipArchive();
        $path = $this->directory . DIRECTORY_SEPARATOR . $storedName . '.upload';
        if ($archive->open($path) !== true) {
            throw new \RuntimeException('Uploaded DOCX document could not be opened.');
        }
        try {
            $entry = $archive->statName('word/document.xml');
            if (!is_array($entry) || $entry['size'] > 20971520) {
                throw new \RuntimeException('Uploaded DOCX document is too large to preview.');
            }
            $xml = $archive->getFromName('word/document.xml');
            if (!is_string($xml) || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml) === 1) {
                throw new \RuntimeException('Uploaded DOCX document has invalid content.');
            }
        } finally {
            $archive->close();
        }

        $document = new \DOMDocument();
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            if (!$document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new \RuntimeException('Uploaded DOCX document has invalid content.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $paragraphs = $document->getElementsByTagNameNS($namespace, 'p');
        $lines = [];
        foreach ($paragraphs as $paragraph) {
            $parts = [];
            foreach ($paragraph->getElementsByTagNameNS($namespace, 't') as $textNode) {
                $parts[] = $textNode->textContent;
            }
            $lines[] = implode('', $parts);
        }
        return mb_substr(implode("\n", $lines), 0, 50000);
    }

    /** @param list<array<string, mixed>> $files */
    public function deleteStored(array $files): void
    {
        foreach ($files as $file) {
            if (isset($file['path']) && is_string($file['path']) && str_starts_with($file['path'], $this->directory . DIRECTORY_SEPARATOR)
                && is_file($file['path'])) {
                unlink($file['path']);
            }
        }
    }

    private function isOpenXmlPackage(string $path, string $documentPart): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Office document validation is unavailable. Enable PHP ZIP support.');
        }
        $archive = new \ZipArchive();
        if ($archive->open($path) !== true) {
            return false;
        }
        try {
            $contentTypes = $archive->statName('[Content_Types].xml');
            return $archive->locateName($documentPart) !== false
                && is_array($contentTypes)
                && $contentTypes['size'] <= 65536;
        } finally {
            $archive->close();
        }
    }

    private function hasCompoundFileSignature(string $path): bool
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        try {
            return fread($handle, 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
        } finally {
            fclose($handle);
        }
    }
}
