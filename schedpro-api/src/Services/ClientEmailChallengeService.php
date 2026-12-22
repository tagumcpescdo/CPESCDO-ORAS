<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClientSession;
use App\Core\Config;
use App\Exceptions\AppException;
use App\Exceptions\ValidationException;
use Closure;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

final class ClientEmailChallengeService
{
    private const LIFETIME_SECONDS = 600;
    private const MAX_ATTEMPTS = 5;
    private const PURPOSES = ['signup', 'login', 'google'];

    /**
     * The optional mail callback keeps challenge tests independent from SMTP.
     * @param null|Closure(string, string, string): bool $mailer
     */
    public function __construct(
        private readonly Config $config,
        private readonly ClientSession $session,
        private readonly ?Closure $mailer = null
    ) {
    }

    /** @param array<string, mixed> $payload */
    public function issue(string $email, string $purpose, array $payload): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
            || !in_array($purpose, self::PURPOSES, true)) {
            throw new ValidationException('Unable to start email verification. Please try again.');
        }

        $code = (string)random_int(100000, 999999);
        $codeHash = password_hash($code, PASSWORD_ARGON2ID);
        if (!is_string($codeHash)) {
            throw new \RuntimeException('Verification code could not be secured.');
        }

        $challenge = [
            'purpose' => $purpose,
            'email' => $email,
            'code_hash' => $codeHash,
            'expires_at' => time() + self::LIFETIME_SECONDS,
            'attempts' => 0,
            'payload' => $payload,
        ];
        $this->session->setPendingAuthChallenge($challenge);

        try {
            $this->sendCode($email, $code, $purpose);
        } catch (AppException $error) {
            $this->session->clearPendingAuthChallenge();
            throw $error;
        }
    }

    public function resend(): string
    {
        $challenge = $this->session->pendingAuthChallenge();
        if (!$this->isUsable($challenge)) {
            $this->session->clearPendingAuthChallenge();
            throw new ValidationException('Your verification request expired. Please start again.');
        }

        $this->issue(
            (string)$challenge['email'],
            (string)$challenge['purpose'],
            $challenge['payload']
        );
        return (string)$challenge['email'];
    }

    /** @return array{purpose:string, email:string, payload:array<string, mixed>} */
    public function verify(string $code): array
    {
        $challenge = $this->session->pendingAuthChallenge();
        if (!$this->isUsable($challenge)) {
            $this->session->clearPendingAuthChallenge();
            throw new ValidationException('The verification code is invalid or expired. Please start again.');
        }

        if (preg_match('/^[0-9]{6}$/', $code) !== 1 || !password_verify($code, (string)$challenge['code_hash'])) {
            $challenge['attempts'] = (int)$challenge['attempts'] + 1;
            if ($challenge['attempts'] >= self::MAX_ATTEMPTS) {
                $this->session->clearPendingAuthChallenge();
            } else {
                $this->session->setPendingAuthChallenge($challenge);
            }
            throw new ValidationException('The verification code is invalid or expired. Please request a new code.');
        }

        $verified = [
            'purpose' => (string)$challenge['purpose'],
            'email' => (string)$challenge['email'],
            'payload' => $challenge['payload'],
        ];
        $this->session->clearPendingAuthChallenge();
        return $verified;
    }

    /** @param array<string, mixed>|null $challenge */
    private function isUsable(?array $challenge): bool
    {
        return $challenge !== null
            && is_string($challenge['purpose'] ?? null)
            && in_array($challenge['purpose'], self::PURPOSES, true)
            && is_string($challenge['email'] ?? null)
            && is_string($challenge['code_hash'] ?? null)
            && is_int($challenge['expires_at'] ?? null)
            && $challenge['expires_at'] > time()
            && is_int($challenge['attempts'] ?? null)
            && $challenge['attempts'] < self::MAX_ATTEMPTS
            && is_array($challenge['payload'] ?? null);
    }

    private function sendCode(string $email, string $code, string $purpose): void
    {
        $subject = 'Your CPESCDO ORAS security code';
        $reason = $purpose === 'signup' ? 'verify your email and finish creating your account' : 'finish signing in';
        $body = "Use this 6-digit code to {$reason}:\n\n{$code}\n\n"
            . "This code expires in 10 minutes and can be tried 5 times. If you did not request it, you can ignore this email.";

        if ($this->mailer !== null) {
            if (!(($this->mailer)($email, $subject, $body))) {
                throw new AppException('The verification email could not be sent. Please try again later.', 503);
            }
            return;
        }

        $host = trim($this->config->getOr('MAIL_HOST', ''));
        $portValue = $this->config->getOr('MAIL_PORT', '');
        $username = $this->config->getOr('MAIL_USERNAME', '');
        $password = $this->config->getOr('MAIL_PASSWORD', '');
        $encryption = strtolower(trim($this->config->getOr('MAIL_ENCRYPTION', 'tls')));
        $from = trim($this->config->getOr('MAIL_FROM', ''));
        if ($host === '' || !ctype_digit($portValue) || (int)$portValue < 1 || (int)$portValue > 65535
            || !in_array($encryption, ['tls', 'ssl'], true)
            || (($username === '') !== ($password === ''))
            || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new AppException('Email verification is not configured. Set the SMTP mail settings on the server.', 503);
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = (int)$portValue;
            $mail->SMTPAuth = $username !== '';
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->Timeout = 8;
            $mail->SMTPDebug = 0;
            if ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            }
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom($from, 'CPESCDO ORAS');
            $mail->addAddress($email);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->isHTML(false);
            if (!$mail->send()) {
                throw new AppException('The verification email could not be sent. Please try again later.', 503);
            }
        } catch (MailException $error) {
            throw new AppException('The verification email could not be sent. Please try again later.', 503, $error);
        }
    }
}
