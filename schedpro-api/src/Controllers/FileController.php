<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ClientSession;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Middleware\AdminAuthMiddleware;
use App\Services\BookingService;
use App\Services\FileStorageService;

final class FileController
{
    private const INLINE_TYPES = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'image/bmp', 'image/x-ms-bmp', 'image/x-bmp', 'image/avif',
    ];

    public function __construct(
        private readonly BookingService $bookings,
        private readonly FileStorageService $storage,
        private readonly AdminAuthMiddleware $adminAuth,
        private readonly ClientSession $clientSession
    ) {
    }

    public function download(Request $request): Response
    {
        $file = $this->authorizedFile($request);
        $contents = $this->storage->read((string)$file['stored_name']);
        if ($contents === null) {
            throw new NotFoundException('File not found.');
        }
        return Response::file($contents, (string)$file['mime_type'], (string)$file['original_name'], in_array($file['mime_type'], self::INLINE_TYPES, true));
    }

    public function preview(Request $request): Response
    {
        $file = $this->authorizedFile($request);
        if (strtolower(pathinfo((string)$file['original_name'], PATHINFO_EXTENSION)) !== 'docx') {
            throw new ValidationException('Text preview is only available for DOCX files.');
        }
        return Response::success(['text' => $this->storage->readDocxText((string)$file['stored_name'])]);
    }

    public function receipt(Request $request): Response
    {
        if (array_diff($request->queryKeys(), ['id']) !== []) {
            throw new ValidationException('Invalid receipt identifier.');
        }
        $id = filter_var($request->query('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ValidationException('A valid receipt identifier is required.');
        }
        $receipt = $this->bookings->receipt($id);
        $admin = $this->adminAuth->authenticatedAdminId() !== null;
        $client = !$admin && $this->clientSession->isAuthenticated();
        if (!$admin && (!$client || !$this->bookings->canClientAccessReceipt($id, $this->clientSession->clientId()))) {
            throw new ForbiddenException();
        }
        $contents = $this->storage->read((string)$receipt['stored_name']);
        if ($contents === null) {
            throw new NotFoundException('Receipt not found.');
        }
        return Response::file(
            $contents,
            (string)$receipt['mime_type'],
            (string)$receipt['original_name'],
            in_array($receipt['mime_type'], self::INLINE_TYPES, true)
        );
    }

    /** @return array<string, mixed> */
    private function authorizedFile(Request $request): array
    {
        if (array_diff($request->queryKeys(), ['id']) !== []) {
            throw new ValidationException('Invalid file identifier.');
        }
        $id = filter_var($request->query('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ValidationException('A valid file identifier is required.');
        }
        $file = $this->bookings->file($id);
        $admin = $this->adminAuth->authenticatedAdminId() !== null;
        $client = !$admin && $this->clientSession->isAuthenticated();
        if (!$admin && (!$client || !$this->bookings->canClientAccessFile($id, $this->clientSession->clientId()))) {
            throw new ForbiddenException();
        }
        return $file;
    }
}
