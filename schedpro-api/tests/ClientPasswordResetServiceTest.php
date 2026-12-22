<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Exceptions\ValidationException;
use App\Models\Client;
use App\Repositories\ClientPasswordResetRepositoryInterface;
use App\Repositories\ClientRepositoryInterface;
use App\Services\ClientPasswordResetService;
use PHPUnit\Framework\TestCase;

final class ClientPasswordResetServiceTest extends TestCase
{
    public function testUnknownSignupEmailDoesNotCreateVerificationCode(): void
    {
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findByEmail')->with('unknown@example.com')->willReturn(null);
        $resets = $this->createMock(ClientPasswordResetRepositoryInterface::class);
        $resets->expects(self::never())->method('create');
        $service = new ClientPasswordResetService($clients, $resets, new Config(['MAIL_FROM' => 'no-reply@example.com']));

        $service->request('unknown@example.com', '203.0.113.1');
    }

    public function testCompletionUpdatesPasswordUsingClientAndSubmittedCode(): void
    {
        $code = '123456';
        $client = new Client(7, 'Test Client', 'client@example.com', '09123456789', 'unused');
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findByEmail')->with('client@example.com')->willReturn($client);
        $resets = $this->createMock(ClientPasswordResetRepositoryInterface::class);
        $resets->expects(self::once())->method('updatePassword')
            ->with(7, $code, self::callback(static function (string $hash): bool {
                return str_contains($hash, 'argon2id') && password_verify('a-new-password-long-enough', $hash);
            }))
            ->willReturn(true);
        $service = new ClientPasswordResetService($clients, $resets, new Config([]));

        $service->complete('client@example.com', $code, 'a-new-password-long-enough', '203.0.113.1');
    }

    public function testUnknownOrExpiredCodeIsRejected(): void
    {
        $client = new Client(7, 'Test Client', 'client@example.com', '09123456789', 'unused');
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findByEmail')->with('client@example.com')->willReturn($client);
        $resets = $this->createMock(ClientPasswordResetRepositoryInterface::class);
        $resets->expects(self::once())->method('updatePassword')->willReturn(false);
        $service = new ClientPasswordResetService($clients, $resets, new Config([]));

        $this->expectException(ValidationException::class);
        $service->complete('client@example.com', '654321', 'a-new-password-long-enough', '203.0.113.1');
    }

    public function testLocalTestModeIsRestrictedToDevelopmentAndLoopback(): void
    {
        $service = new ClientPasswordResetService(
            $this->createMock(ClientRepositoryInterface::class),
            $this->createMock(ClientPasswordResetRepositoryInterface::class),
            new Config(['APP_ENV' => 'development'])
        );

        self::assertTrue($service->isLocalTestMode('127.0.0.1'));
        self::assertTrue($service->isLocalTestMode('::1'));
        self::assertFalse($service->isLocalTestMode('192.168.1.20'));
    }

    public function testLocalDevelopmentCanResetExistingAccountWithoutEmailOrCode(): void
    {
        $client = new Client(7, 'Test Client', 'client@example.com', '09123456789', 'unused');
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->expects(self::once())->method('findByEmail')->with('client@example.com')->willReturn($client);
        $resets = $this->createMock(ClientPasswordResetRepositoryInterface::class);
        $resets->expects(self::once())->method('updatePasswordWithoutCode')
            ->with(7, self::callback(static function (string $hash): bool {
                return str_contains($hash, 'argon2id') && password_verify('a-new-password-long-enough', $hash);
            }));
        $resets->expects(self::never())->method('updatePassword');
        $service = new ClientPasswordResetService($clients, $resets, new Config(['APP_ENV' => 'development']));

        self::assertTrue($service->request('client@example.com', '127.0.0.1'));
        $service->complete('client@example.com', '', 'a-new-password-long-enough', '127.0.0.1');
    }
}
