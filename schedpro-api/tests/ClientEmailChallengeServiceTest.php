<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\ClientSession;
use App\Core\Config;
use App\Exceptions\AppException;
use App\Exceptions\ValidationException;
use App\Services\ClientEmailChallengeService;
use PHPUnit\Framework\TestCase;

final class ClientEmailChallengeServiceTest extends TestCase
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

    public function testCorrectCodeCompletesTheMatchingChallengeOnce(): void
    {
        $sent = [];
        $service = new ClientEmailChallengeService(
            new Config([]),
            new ClientSession(),
            static function (string $email, string $subject, string $body) use (&$sent): bool {
                $sent = ['email' => $email, 'subject' => $subject, 'body' => $body];
                return true;
            }
        );
        $payload = ['client_id' => 17];

        $service->issue('Client@example.com', 'login', $payload);
        self::assertSame('client@example.com', $sent['email']);
        self::assertSame('Your CPESCDO ORAS security code', $sent['subject']);
        self::assertSame(1, preg_match('/\b([0-9]{6})\b/', $sent['body'], $matches));

        self::assertSame([
            'purpose' => 'login',
            'email' => 'client@example.com',
            'payload' => $payload,
        ], $service->verify($matches[1]));

        $this->expectException(ValidationException::class);
        $service->verify($matches[1]);
    }

    public function testFiveIncorrectCodesInvalidateTheChallenge(): void
    {
        $actualCode = '';
        $service = new ClientEmailChallengeService(
            new Config([]),
            new ClientSession(),
            static function (string $email, string $subject, string $body) use (&$actualCode): bool {
                preg_match('/\b([0-9]{6})\b/', $body, $matches);
                $actualCode = $matches[1] ?? '';
                return true;
            }
        );
        $service->issue('client@example.com', 'signup', ['email' => 'client@example.com']);
        self::assertSame(6, strlen($actualCode));
        $wrongCode = $actualCode === '000000' ? '000001' : '000000';

        $rejectedAttempts = 0;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                $service->verify($wrongCode);
            } catch (ValidationException) {
                $rejectedAttempts++;
            }
        }
        self::assertSame(5, $rejectedAttempts);

        $this->expectException(ValidationException::class);
        $service->verify($actualCode);
    }

    public function testMailFailureDoesNotLeaveAUsableChallenge(): void
    {
        $service = new ClientEmailChallengeService(
            new Config([]),
            new ClientSession(),
            static fn(string $email, string $subject, string $body): bool => false
        );

        try {
            $service->issue('client@example.com', 'signup', ['email' => 'client@example.com']);
            self::fail('Mail failure must prevent issuing a usable challenge.');
        } catch (AppException $error) {
            self::assertSame(503, $error->httpStatus());
        }

        $this->expectException(ValidationException::class);
        $service->verify('123456');
    }

    public function testMissingSmtpConfigurationFailsClosed(): void
    {
        $service = new ClientEmailChallengeService(new Config([]), new ClientSession());

        try {
            $service->issue('client@example.com', 'login', ['client_id' => 7]);
            self::fail('Email verification must not be bypassed when SMTP is unavailable.');
        } catch (AppException $error) {
            self::assertSame(503, $error->httpStatus());
            self::assertStringContainsString('SMTP mail settings', $error->getMessage());
        }

        $this->expectException(ValidationException::class);
        $service->verify('123456');
    }
}
