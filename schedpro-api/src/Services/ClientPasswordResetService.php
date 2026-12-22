<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Exceptions\AppException;
use App\Exceptions\ValidationException;
use App\Repositories\ClientPasswordResetRepositoryInterface;
use App\Repositories\ClientRepositoryInterface;

final class ClientPasswordResetService
{
    public function __construct(
        private readonly ClientRepositoryInterface $clients,
        private readonly ClientPasswordResetRepositoryInterface $resets,
        private readonly Config $config
    ) {
    }

    public function isLocalTestMode(string $ip): bool
    {
        return $this->config->getOr('APP_ENV', 'production') === 'development'
            && in_array($ip, ['127.0.0.1', '::1'], true);
    }

    public function request(string $email, string $ip): bool
    {
        if ($this->isLocalTestMode($ip)) {
            return true;
        }

        $from = $this->config->getOr('MAIL_FROM', '');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new AppException('Password recovery email is not configured. Please contact support.', 503);
        }
        $client = $this->clients->findByEmail($email);
        if ($client === null) {
            return false;
        }

        $code = (string)random_int(100000, 999999);
        $codeHash = password_hash($code, PASSWORD_ARGON2ID);
        if (!is_string($codeHash)) {
            throw new \RuntimeException('Verification code could not be secured.');
        }
        $this->resets->create($client->id(), $codeHash);
        $subject = 'Your CPESCDO ORAS password verification code';
        $body = "We received a request to change the password for your CPESCDO ORAS account.\n\n"
            . "Your 6-digit verification code is: {$code}\n\n"
            . "It expires in 10 minutes and can only be tried 5 times. If you did not request this, you can ignore this email.";
        $headers = [
            'From' => 'CPESCDO ORAS <' . $from . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if (!mail($client->email(), $subject, $body, $headers)) {
            throw new AppException('Password recovery email could not be sent. Please try again later.', 503);
        }
        return false;
    }

    public function complete(string $email, string $code, string $password, string $ip): void
    {
        $client = $this->clients->findByEmail($email);
        if ($client === null) {
            throw new ValidationException('The email or verification code is invalid or expired.');
        }
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
        if (!is_string($passwordHash)) {
            throw new \RuntimeException('Password could not be secured.');
        }
        if ($this->isLocalTestMode($ip)) {
            $this->resets->updatePasswordWithoutCode($client->id(), $passwordHash);
            return;
        }
        if (!$this->resets->updatePassword($client->id(), $code, $passwordHash)) {
            throw new ValidationException('The email or verification code is invalid or expired.');
        }
    }
}
