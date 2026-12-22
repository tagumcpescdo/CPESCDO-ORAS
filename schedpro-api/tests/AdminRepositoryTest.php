<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Repositories\AdminRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class AdminRepositoryTest extends TestCase
{
    public function testAdminAccountIdentityAndLifecyclePersistence(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            full_name TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL,
            division TEXT,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        $pdo->exec('CREATE TABLE audit_logs (admin_id INTEGER)');
        $pdo->exec('CREATE TABLE bookings (reviewed_by INTEGER)');
        $pdo->exec('CREATE TABLE booking_receipts (uploaded_by INTEGER)');
        $pdo->exec('CREATE TABLE notifications (recipient_type TEXT, recipient_id INTEGER)');
        $repository = new AdminRepository(new Database($pdo));

        $superadminId = $repository->create('root', password_hash('admin-password', PASSWORD_BCRYPT));
        $headId = $repository->createDivisionHead(
            'head01',
            'Division Head',
            password_hash('head-password', PASSWORD_BCRYPT),
            'career'
        );
        $head = $repository->findById($headId);

        self::assertSame('superadmin', $repository->findById($superadminId)?->role());
        self::assertSame('Division Head', $head?->fullName());
        self::assertSame('division_head', $head?->role());
        self::assertSame('career', $head?->division());
        self::assertTrue($head?->isActive());
        self::assertFalse($repository->hasReferences($headId));

        $repository->updateAccount($headId, 'head01', 'Division Head', null, false, 'career');
        $updated = $repository->findById($headId);
        self::assertFalse($updated?->isActive());

        $pdo->exec('INSERT INTO audit_logs (admin_id) VALUES (' . $headId . ')');
        self::assertTrue($repository->hasReferences($headId));
        self::assertFalse($repository->deleteDivisionHead($headId));
        $unusedId = $repository->createDivisionHead(
            'head02',
            'Unused Head',
            password_hash('head-password', PASSWORD_BCRYPT),
            'planning'
        );
        self::assertTrue($repository->deleteDivisionHead($unusedId));
        self::assertFalse($repository->deleteDivisionHead($superadminId));
    }

}
