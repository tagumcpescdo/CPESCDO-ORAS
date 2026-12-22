<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Session;
use App\Models\Admin;
use App\Repositories\AdminRepositoryInterface;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\LoginAttemptRepositoryInterface;
use App\Services\AuthService;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testInvalidCredentialsRecordFailureAndReturnGenericFailure(): void
    {
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->expects(self::once())->method('findByUsername')->with('unknown')->willReturn(null);
        $attempts = $this->createMock(LoginAttemptRepositoryInterface::class);
        $attempts->expects(self::once())->method('isLocked')->with('unknown', '127.0.0.1')->willReturn(false);
        $attempts->expects(self::once())->method('recordFailure')->with('unknown', '127.0.0.1');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(null, 'login.failure', null, '127.0.0.1');
        $service = new AuthService($admins, $attempts, $audit, new Session());

        self::assertFalse($service->login('unknown', 'incorrect-password', '127.0.0.1'));
    }

    public function testLocalCredentialsAuthenticateAndCreateAdminSession(): void
    {
        $password = 'a-long-enough-password';
        $algorithm = defined('PASSWORD_ARGON2ID') ? constant('PASSWORD_ARGON2ID') : PASSWORD_BCRYPT;
        $options = $algorithm === PASSWORD_BCRYPT ? ['cost' => 12] : [];
        $admin = new Admin(
            3,
            'head',
            password_hash($password, $algorithm, $options),
            'Division Head',
            'division_head'
        );
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->expects(self::once())->method('findByUsername')->with('head')->willReturn($admin);
        $admins->expects(self::never())->method('updatePasswordHash');
        $attempts = $this->createMock(LoginAttemptRepositoryInterface::class);
        $attempts->expects(self::once())->method('isLocked')->with('head', '127.0.0.1')->willReturn(false);
        $attempts->expects(self::once())->method('clear')->with('head', '127.0.0.1');
        $attempts->expects(self::never())->method('recordFailure');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(3, 'login.success', null, '127.0.0.1');
        $session = new Session();
        $service = new AuthService($admins, $attempts, $audit, $session);

        self::assertTrue($service->login('head', $password, '127.0.0.1'));
        self::assertSame('division_head', $session->role());
        $session->destroy();
    }

    public function testLockedCredentialsDoNotResetTheirLockout(): void
    {
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->method('findByUsername')->willReturn(new Admin(1, 'admin', password_hash('correct-password', PASSWORD_BCRYPT)));
        $attempts = $this->createMock(LoginAttemptRepositoryInterface::class);
        $attempts->expects(self::once())->method('isLocked')->with('admin', '127.0.0.1')->willReturn(true);
        $attempts->expects(self::never())->method('recordFailure');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'login.failure', null, '127.0.0.1');
        $service = new AuthService($admins, $attempts, $audit, new Session());

        self::assertFalse($service->login('admin', 'correct-password', '127.0.0.1'));
    }
}
