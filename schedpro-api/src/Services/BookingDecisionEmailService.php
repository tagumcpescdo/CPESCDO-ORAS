<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use Closure;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

final class BookingDecisionEmailService
{
    private readonly CareerConfirmationLetterService $careerLetters;

    /**
     * The optional callback keeps booking-email behavior testable without SMTP.
     * @param null|Closure(string, string, string, list<array{name:string,path:string}>): bool $mailer
     */
    public function __construct(
        private readonly Config $config,
        private readonly ?Closure $mailer = null,
        ?CareerConfirmationLetterService $careerLetters = null
    ) {
        $this->careerLetters = $careerLetters ?? new CareerConfirmationLetterService();
    }

    /** @param array<string, mixed> $booking */
    public function sendDecision(array $booking, string $status, string $remark, array $attachments = []): bool
    {
        $email = is_string($booking['email'] ?? null) ? trim($booking['email']) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($status, ['approved', 'rejected'], true)) {
            $this->logFailure();
            return false;
        }

        $decision = $status === 'approved' ? 'approved' : 'declined';
        $subject = 'CPESCDO ORAS: Your booking request was ' . $decision;
        $date = is_string($booking['schedule_date'] ?? null) ? $booking['schedule_date'] : 'your requested date';
        $start = is_string($booking['start_time'] ?? null) ? $booking['start_time'] : '';
        $end = is_string($booking['end_time'] ?? null) ? $booking['end_time'] : '';
        $name = is_string($booking['full_name'] ?? null) ? trim($booking['full_name']) : '';
        $service = is_string($booking['service_title'] ?? null) ? trim($booking['service_title']) : '';
        $websiteUrl = $this->websiteUrl();
        if ($websiteUrl === null) {
            $this->logFailure();
            return false;
        }
        $body = 'Hello' . ($name !== '' ? ' ' . $name : '') . ",\n\n"
            . 'Your booking request' . ($service !== '' ? ' for ' . $service : '') . ' has been ' . $decision . ".\n"
            . 'Date: ' . $date . "\n"
            . 'Time: ' . $start . ($end !== '' ? ' - ' . $end : '') . "\n";
        if (trim($remark) !== '') {
            $body .= "\nAdmin message:\n" . trim($remark) . "\n";
        }
        $careerLetter = null;
        if ($status === 'approved' && strtolower($service) === 'career guidance') {
            try {
                $careerLetter = $this->careerLetters->create($booking);
            } catch (\RuntimeException) {
                $this->logFailure();
                return false;
            }
            $attachments[] = $careerLetter;
            $body .= "\nYour official career service confirmation letter is attached to this email.\n";
        }
        if ($attachments !== [] && $careerLetter === null) {
            $body .= "\nThe schedule receipt from CPESCDO is attached to this email.\n";
        }
        $body .= "\nYou can view your booking details by signing in to CPESCDO ORAS.\n"
            . "Open CPESCDO ORAS:\n{$websiteUrl}\n";

        try {
            return $this->sendMail($email, $subject, $body, $attachments);
        } finally {
            if ($careerLetter !== null && is_file($careerLetter['path'])) {
                unlink($careerLetter['path']);
            }
        }
    }

    /** @param array<string, mixed> $booking @param list<string> $requirements */
    public function sendPrebooked(array $booking, array $requirements, string $paymentInstructions, array $attachments = []): bool
    {
        $email = is_string($booking['email'] ?? null) ? trim($booking['email']) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || $requirements === []
            || trim($paymentInstructions) === '') {
            $this->logFailure();
            return false;
        }

        $websiteUrl = $this->websiteUrl();
        if ($websiteUrl === null) {
            $this->logFailure();
            return false;
        }

        $name = is_string($booking['full_name'] ?? null) ? trim($booking['full_name']) : '';
        $service = is_string($booking['service_title'] ?? null) ? trim($booking['service_title']) : '';
        $date = is_string($booking['schedule_date'] ?? null) ? $booking['schedule_date'] : 'your requested date';
        $start = is_string($booking['start_time'] ?? null) ? $booking['start_time'] : '';
        $end = is_string($booking['end_time'] ?? null) ? $booking['end_time'] : '';
        $isRecruitment = in_array(mb_strtolower($service), ['local recruitment activity', 'special recruitment activity'], true);
        if ($isRecruitment && $attachments === []) {
            $this->logFailure();
            return false;
        }
        $body = 'Hello' . ($name !== '' ? ' ' . $name : '') . ",\n\n"
            . 'Your booking request' . ($service !== '' ? ' for ' . $service : '')
            . ($isRecruitment ? " is ready for post-NOC document submission.\n" : " has been pre-approved.\n")
            . 'Requested date: ' . $date . "\n"
            . 'Time: ' . $start . ($end !== '' ? ' - ' . $end : '') . "\n\n"
            . ($isRecruitment
                ? "Your signed No Objection Certificate is attached. You can also download it from your booking in CPESCDO ORAS. After receiving it, submit these requirements:\n"
                : "Please complete these requirements:\n");
        foreach ($requirements as $index => $requirement) {
            $body .= ($index + 1) . '. ' . trim($requirement) . "\n";
        }
        $body .= ($isRecruitment ? "\nAccounting receipt instructions:\n" : "\nPayment instructions:\n")
            . trim($paymentInstructions) . "\n\n"
            . ($isRecruitment
                ? "Your appointment is not confirmed until the required documents and Accounting Office receipt are submitted and reviewed by CPESCDO.\n"
                : "Your appointment is not confirmed until the required documents and payment receipt are submitted and reviewed by CPESCDO.\n")
            . "Sign in to complete your submission:\n{$websiteUrl}\n";

        $subject = $isRecruitment
            ? 'CPESCDO ORAS: Submit your post-NOC recruitment documents'
            : 'CPESCDO ORAS: Your booking request is pre-approved';
        return $this->sendMail($email, $subject, $body, $attachments);
    }

    /** @param array<string, mixed> $booking */
    public function sendReminder(array $booking): bool
    {
        $email = is_string($booking['email'] ?? null) ? trim($booking['email']) : '';
        $dateValue = is_string($booking['schedule_date'] ?? null) ? $booking['schedule_date'] : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dateValue)
            || !checkdate((int)substr($dateValue, 5, 2), (int)substr($dateValue, 8, 2), (int)substr($dateValue, 0, 4))) {
            $this->logFailure();
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue, new \DateTimeZone('Asia/Manila'));
        $websiteUrl = $this->websiteUrl();
        if ($date === false || $websiteUrl === null) {
            $this->logFailure();
            return false;
        }

        $name = is_string($booking['full_name'] ?? null) ? trim($booking['full_name']) : '';
        $service = is_string($booking['service_title'] ?? null) ? trim($booking['service_title']) : '';
        $meetingType = is_string($booking['meeting_type'] ?? null) ? trim($booking['meeting_type']) : '';
        $start = $this->formatTime($booking['start_time'] ?? null);
        $end = $this->formatTime($booking['end_time'] ?? null);
        $body = 'Hello' . ($name !== '' ? ' ' . $name : '') . ",\n\n"
            . 'This is a friendly reminder that your CPESCDO ORAS appointment is today.' . "\n";
        if ($service !== '') {
            $body .= 'Service: ' . $service . "\n";
        }
        $body .= 'Date: ' . $date->format('l, F j, Y') . "\n";
        if ($start !== '') {
            $body .= 'Time: ' . $start . ($end !== '' ? ' - ' . $end : '') . "\n";
        }
        if ($meetingType !== '') {
            $body .= 'Meeting type: ' . $meetingType . "\n";
        }
        $body .= "\nYou can view your booking details by signing in to CPESCDO ORAS.\n"
            . "Open CPESCDO ORAS:\n{$websiteUrl}\n";

        return $this->sendMail($email, 'CPESCDO ORAS: Your appointment is today', $body);
    }

    /** @param list<array{name:string,path:string}> $attachments */
    private function sendMail(string $email, string $subject, string $body, array $attachments = []): bool
    {
        if ($this->mailer !== null) {
            $sent = (bool)(($this->mailer)($email, $subject, $body, $attachments));
            if (!$sent) {
                $this->logFailure();
            }
            return $sent;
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
            $this->logFailure();
            return false;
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
            $mail->SMTPSecure = $encryption === 'tls'
                ? PHPMailer::ENCRYPTION_STARTTLS
                : PHPMailer::ENCRYPTION_SMTPS;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom($from, 'CPESCDO ORAS');
            $mail->addAddress($email);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->isHTML(false);
            foreach ($attachments as $attachment) {
                if (!isset($attachment['path'], $attachment['name'])
                    || !is_file($attachment['path'])
                    || !is_readable($attachment['path'])) {
                    $this->logFailure();
                    return false;
                }
                $mail->addAttachment($attachment['path'], $attachment['name']);
            }
            if (!$mail->send()) {
                $this->logFailure();
                return false;
            }
            return true;
        } catch (MailException) {
            $this->logFailure();
            return false;
        }
    }

    private function logFailure(): void
    {
        error_log('[CPESCDO ORAS] Booking email could not be sent.');
    }

    private function formatTime(mixed $value): string
    {
        if (!is_string($value)
            || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $value)) {
            return '';
        }
        $format = strlen($value) === 8 ? '!H:i:s' : '!H:i';
        $time = \DateTimeImmutable::createFromFormat($format, $value, new \DateTimeZone('Asia/Manila'));
        return $time === false ? '' : $time->format('g:i A');
    }

    private function websiteUrl(): ?string
    {
        $url = trim($this->config->getOr(
            'APP_PUBLIC_URL',
            $this->config->getOr('APP_ALLOWED_ORIGIN', '')
        ));
        $parts = parse_url($url);
        if (!is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])) {
            return null;
        }
        return rtrim($url, '/');
    }
}
