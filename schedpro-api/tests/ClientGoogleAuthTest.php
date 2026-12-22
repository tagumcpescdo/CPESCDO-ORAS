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

final class ClientGoogleAuthTest extends TestCase
{
    public function testNewGoogleAccountRequiresPhoneAndPrivacyConsent(): void
    {
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findByFirebaseUid')->with('firebase-uid')->willReturn(null);
        $clients->expects(self::once())->method('findByEmail')->with('client@example.com')->willReturn(null);
        $clients->expects(self::never())->method('createGoogleAccount');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::never())->method('record');
        $service = new ClientAuthService(
            $clients,
            $this->createMock(LoginAttemptRepositoryInterface::class),
            $audit,
            new ClientSession()
        );

        self::assertNull($service->loginWithGoogle(
            'firebase-uid',
            'client@example.com',
            'Test Client',
            '',
            false,
            '127.0.0.1'
        ));
    }

    public function testFirebaseUidLookupReturnsTheExistingClient(): void
    {
        $client = new Client(7, 'Test Client', 'client@example.com', '09123456789', 'unused');
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findByFirebaseUid')->with('firebase-uid')->willReturn($client);
        $clients->expects(self::never())->method('findByEmail');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $service = new ClientAuthService(
            $clients,
            $this->createMock(LoginAttemptRepositoryInterface::class),
            $audit,
            new ClientSession()
        );

        self::assertSame($client, $service->loginWithGoogle(
            'firebase-uid',
            'client@example.com',
            'Test Client',
            '',
            false,
            '127.0.0.1'
        ));
    }

    public function testVerifiedGoogleEmailCanRelinkClientFromPreviousFirebaseProject(): void
    {
        $client = new Client(7, 'Test Client', 'client@example.com', '09123456789', 'unused');
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::exactly(2))
            ->method('findByFirebaseUid')
            ->with('new-firebase-uid')
            ->willReturnOnConsecutiveCalls(null, null);
        $clients->expects(self::once())->method('findByEmail')->with('client@example.com')->willReturn($client);
        $clients->expects(self::once())->method('attachFirebaseUid')->with(7, 'new-firebase-uid')->willReturn(false);
        $clients->expects(self::once())
            ->method('replaceFirebaseUidAfterEmailVerification')
            ->with(7, 'client@example.com', 'new-firebase-uid')
            ->willReturn(true);
        $clients->expects(self::once())->method('markEmailVerified')->with(7);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $service = new ClientAuthService(
            $clients,
            $this->createMock(LoginAttemptRepositoryInterface::class),
            $audit,
            new ClientSession()
        );

        self::assertSame($client, $service->loginWithGoogle(
            'new-firebase-uid',
            'client@example.com',
            'Test Client',
            '',
            false,
            '127.0.0.1'
        ));
    }

    public function testGoogleUidLinkedToAnotherClientCannotBeRelinked(): void
    {
        $client = new Client(7, 'Test Client', 'client@example.com', '09123456789', 'unused');
        $otherClient = new Client(8, 'Other Client', 'other@example.com', '09123456780', 'unused');
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::exactly(2))
            ->method('findByFirebaseUid')
            ->with('new-firebase-uid')
            ->willReturnOnConsecutiveCalls(null, $otherClient);
        $clients->expects(self::once())->method('findByEmail')->with('client@example.com')->willReturn($client);
        $clients->expects(self::once())->method('attachFirebaseUid')->with(7, 'new-firebase-uid')->willReturn(false);
        $clients->expects(self::never())->method('replaceFirebaseUidAfterEmailVerification');
        $service = new ClientAuthService(
            $clients,
            $this->createMock(LoginAttemptRepositoryInterface::class),
            $this->createMock(AuditLogRepositoryInterface::class),
            new ClientSession()
        );

        $this->expectException(\App\Exceptions\ConflictException::class);
        $this->expectExceptionMessage('This account is already linked to another Google identity.');
        $service->loginWithGoogle(
            'new-firebase-uid',
            'client@example.com',
            'Test Client',
            '',
            false,
            '127.0.0.1'
        );
    }
}
