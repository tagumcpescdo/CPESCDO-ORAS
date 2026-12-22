<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

use App\Services\CareerConfirmationLetterService;

$outputDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'examples';
if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0700, true) && !is_dir($outputDirectory)) {
    throw new RuntimeException('The career letter examples folder could not be created.');
}

$letters = new CareerConfirmationLetterService();
$sample = $letters->create([
    'id' => 417,
    'full_name' => 'Jamie Dela Cruz (Sample)',
    'company_name' => 'Northstar High School',
    'service_title' => 'Career guidance',
    'schedule_date' => '2026-12-28',
    'start_time' => '08:00:00',
    'end_time' => '17:00:00',
    'purpose' => "Career service: Career Guidance (Grades 6, 10, and 12)\nTotal number of participants: 45",
]);
$template = $letters->createLetterheadTemplate();

try {
    foreach ([$sample, $template] as $document) {
        $destination = $outputDirectory . DIRECTORY_SEPARATOR . $document['name'];
        if (!copy($document['path'], $destination)) {
            throw new RuntimeException('Could not write sample document: ' . $destination);
        }
        echo $destination . PHP_EOL;
    }
} finally {
    @unlink($sample['path']);
    @unlink($template['path']);
}
