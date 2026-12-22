<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\ClientSession;
use App\Models\Client;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\ClientRepositoryInterface;
use App\Repositories\LoginAttemptRepositoryInterface;
use App\Services\ClientAuthService;
use PHPUnit\Framework\TestCase;

final class ClientAuthServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
        session_id(bin2hex(random_bytes(16)));
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
        parent::tearDown();
    }

    public function testValidPasswordDoesNotCreateSessionBeforeEmailCode(): void
    {
        $client = new Client(
            7,
            'Test Client',
            'client@example.com',
            '09123456789',
            password_hash('Strong-password-123!', PASSWORD_ARGON2ID)
        );
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findByEmail')->with('client@example.com')->willReturn($client);
        $attempts = $this->createMock(LoginAttemptRepositoryInterface::class);
        $attempts->expects(self::once())->method('isLocked')->with('client@example.com', '127.0.0.1', 'client')->willReturn(false);
        $attempts->expects(self::never())->method('clear');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::never())->method('record');
        $session = new ClientSession();
        $service = new ClientAuthService($clients, $attempts, $audit, $session);

        self::assertSame($client, $service->verifyCredentials('client@example.com', 'Strong-password-123!', '127.0.0.1'));
        self::assertFalse($session->isAuthenticated());
    }

    public function testEmailCodeCompletionCreatesTheClientSession(): void
    {
        $client = new Client(7, 'Test Client', 'client@example.com', '09123456789', 'unused');
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findById')->with(7)->willReturn($client);
        $attempts = $this->createMock(LoginAttemptRepositoryInterface::class);
        $attempts->expects(self::once())->method('clear')->with('client@example.com', '127.0.0.1', 'client');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(null, 'client.login.success', 7, '127.0.0.1', 'client', 7);
        $session = new ClientSession();
        $service = new ClientAuthService($clients, $attempts, $audit, $session);

        self::assertSame($client, $service->completePasswordLogin(7, '127.0.0.1'));
        self::assertTrue($session->isAuthenticated());
    }

    public function testSessionsCreatedBeforeEmailVerificationAreNoLongerAuthenticated(): void
    {
        $session = new ClientSession();
        $session->start();
        $_SESSION = [
            'client_id' => 7,
            'client_email' => 'client@example.com',
            'created_at' => time(),
            'last_activity' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
        ];

        self::assertFalse($session->isAuthenticated());
    }
}
