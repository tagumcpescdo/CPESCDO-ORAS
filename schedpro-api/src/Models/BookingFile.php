<?php
declare(strict_types=1);

namespace App\Models;

final class BookingFile
{
    public function __construct(
        private readonly int $id,
        private readonly string $originalName,
        private readonly string $mimeType,
        private readonly int $sizeBytes
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self((int)$row['id'], (string)$row['original_name'], (string)$row['mime_type'], (int)$row['size_bytes']);
    }

    public function id(): int { return $this->id; }

    /** @return array{id:int,original_name:string,mime_type:string,size_bytes:int} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'original_name' => $this->originalName, 'mime_type' => $this->mimeType, 'size_bytes' => $this->sizeBytes];
    }
}
