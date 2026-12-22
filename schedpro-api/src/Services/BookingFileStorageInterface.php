<?php
declare(strict_types=1);

namespace App\Services;

interface BookingFileStorageInterface
{
    /** @param array<string, mixed>|null $upload @return list<array<string, int|string>> */
    public function store(?array $upload): array;

    /** @param array<string, mixed>|null $upload @return list<array<string, int|string>> */
    public function storeReceipt(?array $upload): array;

    /** @param list<array<string, mixed>> $files */
    public function deleteStored(array $files): void;
}
