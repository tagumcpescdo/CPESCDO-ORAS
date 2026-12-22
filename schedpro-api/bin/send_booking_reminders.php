<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;
use App\Repositories\BookingRepository;
use App\Services\BookingDecisionEmailService;
use App\Services\BookingReminderService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

$arguments = array_slice($argv, 1);
if (count($arguments) > 1 || ($arguments !== [] && $arguments[0] !== '--dry-run')) {
    fwrite(STDERR, "Usage: php bin/send_booking_reminders.php [--dry-run]\n");
    exit(2);
}

$date = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$config = Config::fromEnvironment();
$repository = new BookingRepository(Database::connect($config));
$dryRun = $arguments === ['--dry-run'];

if ($dryRun) {
    $due = $repository->findApprovedForReminder($date);
    printf("Dry run: %d approved appointment reminder(s) due for %s; no email sent.\n", count($due), $date);
    exit(0);
}

$reminders = new BookingReminderService($repository, new BookingDecisionEmailService($config));
$result = $reminders->sendForDate($date);
printf("Sent %d reminder(s); %d failed for %s.\n", $result['sent'], $result['failed'], $date);
if ($result['failed'] > 0) {
    fwrite(STDERR, 'Failed booking IDs: ' . implode(', ', $result['failed_booking_ids']) . PHP_EOL);
    exit(1);
}
