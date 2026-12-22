<?php
declare(strict_types=1);

namespace App\Tests;

use App\Exceptions\AppException;
use App\Exceptions\ValidationException;
use App\Models\Admin;
use App\Repositories\AdminRepositoryInterface;
use App\Repositories\AuditLogRepositoryInterface;
use App\Services\AdminAccountService;
use PHPUnit\Framework\TestCase;

final class AdminAccountServiceTest extends TestCase
{
    public function testCreatesDivisionHeadWithLocalCredentialsAndHashedPassword(): void
    {
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->expects(self::once())->method('usernameExists')->with('head01')->willReturn(false);
        $admins->expects(self::once())
            ->method('createDivisionHead')
            ->with(
                'head01',
                'Division Head',
                self::callback(static fn(string $hash): bool => password_verify('a-long-enough-password', $hash)),
                'career'
            )
            ->willReturn(7);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'admin.account.create', 7, '127.0.0.1');

        $id = (new AdminAccountService($admins, $audit))->create([
            'username' => 'head01',
            'fullName' => 'Division Head',
            'division' => 'career',
            'password' => 'a-long-enough-password',
        ], 1, '127.0.0.1');

        self::assertSame(7, $id);
    }

    public function testRejectsLegacyGoogleEmailInput(): void
    {
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->expects(self::never())->method('createDivisionHead');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::never())->method('record');

        $this->expectException(ValidationException::class);
        (new AdminAccountService($admins, $audit))->create([
            'username' => 'head01',
            'fullName' => 'Division Head',
            'division' => 'career',
            'googleEmail' => 'head@example.com',
            'password' => 'a-long-enough-password',
        ], 1, '127.0.0.1');
    }

    public function testRejectsUnsupportedDivision(): void
    {
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->expects(self::never())->method('createDivisionHead');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(ValidationException::class);
        (new AdminAccountService($admins, $audit))->create([
            'username' => 'head01',
            'fullName' => 'Division Head',
            'division' => 'operations',
            'password' => 'a-long-enough-password',
        ], 1, '127.0.0.1');
    }

    public function testReferencedDivisionHeadCanOnlyBeDeactivated(): void
    {
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->method('findById')->with(2)->willReturn(new Admin(
            2,
            'head01',
            password_hash('a-long-enough-password', PASSWORD_BCRYPT),
            'Division Head',
            'division_head'
        ));
        $admins->expects(self::once())->method('hasReferences')->with(2)->willReturn(true);
        $admins->expects(self::never())->method('deleteDivisionHead');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::never())->method('record');

        $this->expectException(AppException::class);
        (new AdminAccountService($admins, $audit))->delete(2, 1, '127.0.0.1');
    }
}
