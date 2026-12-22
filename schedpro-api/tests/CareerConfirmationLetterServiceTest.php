<?php
declare(strict_types=1);

namespace App\Tests;

use App\Services\CareerConfirmationLetterService;
use App\Exceptions\ValidationException;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class CareerConfirmationLetterServiceTest extends TestCase
{
    public function testCreatesPersonalizedConfirmationWithReusableLetterhead(): void
    {
        $service = new CareerConfirmationLetterService();
        $letter = $service->create([
            'id' => 417,
            'full_name' => 'Jamie Dela Cruz',
            'company_name' => 'Northstar High School',
            'service_title' => 'Career guidance',
            'schedule_date' => '2026-12-28',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'purpose' => "Career service: Career Guidance (Grades 6, 10, and 12)\nTotal number of participants: 45",
        ]);
        $template = $service->createLetterheadTemplate();

        try {
            self::assertSame('CPESCDO-Career-Service-Confirmation-417.docx', $letter['name']);
            foreach ([$letter['path'], $template['path']] as $path) {
                self::assertFileExists($path);
                $zip = new ZipArchive();
                self::assertSame(true, $zip->open($path) === true);
                for ($index = 0; $index < $zip->numFiles; $index++) {
                    $entry = $zip->getNameIndex($index);
                    if (is_string($entry) && str_ends_with($entry, '.xml')) {
                        $xml = $zip->getFromIndex($index);
                        self::assertIsString($xml);
                        $documentXml = new \DOMDocument();
                        self::assertTrue($documentXml->loadXML($xml));
                    }
                }
                self::assertNotFalse($zip->getFromName('word/header1.xml'));
                self::assertNotFalse($zip->getFromName('word/footer1.xml'));
                self::assertNotFalse($zip->getFromName('word/media/cpescdo-letterhead-header.png'));
                self::assertNotFalse($zip->getFromName('word/media/cpescdo-letterhead-footer.png'));

                $header = $zip->getFromName('word/header1.xml');
                $footer = $zip->getFromName('word/footer1.xml');
                $headerImage = $zip->getFromName('word/media/cpescdo-letterhead-header.png');
                $footerImage = $zip->getFromName('word/media/cpescdo-letterhead-footer.png');
                self::assertIsString($header);
                self::assertIsString($footer);
                self::assertIsString($headerImage);
                self::assertIsString($footerImage);
                self::assertStringContainsString('cx="7772400"', $header);
                self::assertStringContainsString('rId1', $footer);
                self::assertSame(
                    file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'letterhead' . DIRECTORY_SEPARATOR . 'cpescdo-letterhead-header.png'),
                    $headerImage
                );
                self::assertSame(
                    file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'letterhead' . DIRECTORY_SEPARATOR . 'cpescdo-letterhead-footer.png'),
                    $footerImage
                );
                self::assertTrue($zip->close());
            }

            $zip = new ZipArchive();
            self::assertTrue($zip->open($letter['path']) === true);
            $document = $zip->getFromName('word/document.xml');
            self::assertIsString($document);
            self::assertStringContainsString('Jamie Dela Cruz', $document);
            self::assertStringContainsString('Career Guidance (Grades 6, 10, and 12)', $document);
            self::assertStringContainsString('December 28, 2026', $document);
            self::assertStringContainsString('45', $document);
            self::assertSame(1, preg_match('/<w:pgMar w:top="(\d+)"[^>]*w:bottom="(\d+)"/', $document, $margins));
            self::assertLessThan(4000, (int)$margins[1]);
            self::assertLessThan(2500, (int)$margins[2]);
            self::assertTrue($zip->close());

            $zip = new ZipArchive();
            self::assertTrue($zip->open($template['path']) === true);
            self::assertSame(
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>',
                substr((string)$zip->getFromName('word/document.xml'), 0, 55)
            );
            self::assertTrue($zip->close());
        } finally {
            @unlink($letter['path']);
            @unlink($template['path']);
        }
    }

    public function testCreatesLraAndSraNocsWithEmployerDateAndLetterhead(): void
    {
        $service = new CareerConfirmationLetterService();
        $letters = [];
        foreach ([
            ['Local Recruitment Activity', 'LRA'],
            ['Special Recruitment Activity', 'SRA'],
        ] as [$serviceTitle, $activityCode]) {
            $letters[$activityCode] = $service->createRecruitmentNoc([
                'id' => 417,
                'full_name' => 'Jamie Dela Cruz',
                'service_title' => $serviceTitle,
            ], 'Goldmarc & Partners', '2030-01-19');
        }

        try {
            foreach ($letters as $activityCode => $letter) {
                self::assertSame('CPESCDO-NOC-' . $activityCode . '-417.docx', $letter['name']);
                $zip = new ZipArchive();
                self::assertTrue($zip->open($letter['path']) === true);
                $document = $zip->getFromName('word/document.xml');
                self::assertIsString($document);
                $documentXml = new \DOMDocument();
                self::assertTrue($documentXml->loadXML($document));
                $textNodes = $documentXml->getElementsByTagNameNS(
                    'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                    't'
                );
                $documentText = '';
                foreach ($textNodes as $textNode) {
                    $documentText .= $textNode->textContent . ' ';
                }
                self::assertStringContainsString('Goldmarc & Partners', $documentText);
                self::assertStringContainsString('NO OBJECTION CERTIFICATE', $document);
                self::assertStringContainsString('w:pgSz w:w="11906" w:h="16838"', $document);
                self::assertSame(1, preg_match('/<w:pgMar w:top="(\d+)"/', $document, $topMargin));
                self::assertLessThan(4000, (int)$topMargin[1]);
                self::assertStringContainsString('w:tabs><w:tab w:val="left" w:pos="1350"/></w:tabs>', $document);
                self::assertStringContainsString('w:ind w:left="1350" w:hanging="1350"', $document);
                self::assertStringContainsString('<w:keepNext/>', $document);
                self::assertStringContainsString('<w:keepLines/>', $document);
                self::assertSame(3, substr_count($document, '<w:tab/>'));
                self::assertStringContainsString('w:ascii="Arial" w:hAnsi="Arial"', $document);
                self::assertStringContainsString('<w:sz w:val="22"/>', $document);
                if ($activityCode === 'LRA') {
                    self::assertStringContainsString('January 19, 2030', $documentText);
                    self::assertStringContainsString('Letter of intent', $documentText);
                    self::assertStringContainsString('Business Permit', $documentText);
                    self::assertStringContainsString('BIR 2303', $documentText);
                    self::assertStringContainsString('Updated Job Order or Job Balances', $documentText);
                    self::assertStringContainsString('Advertisements and other forms of Advocacy', $documentText);
                    self::assertStringNotContainsString('SRA Acknowledgement', $documentText);
                    self::assertStringNotContainsString('Php 1,360.00', $documentText);
                } else {
                    self::assertStringContainsString('JANUARY 19, 2030', $documentText);
                    self::assertStringContainsString('Special Recruitment Authority (SRA)', $documentText);
                    self::assertStringContainsString('Valid License of the Agency (Certified True Copy from the Original)', $documentText);
                    self::assertStringContainsString('SRA Acknowledgement from the DMW (Original Copy)', $documentText);
                    self::assertStringContainsString("SPECIAL MAYOR'S PERMIT FEE - Php 1,360.00", $documentText);
                    self::assertStringContainsString('NO COMPLETE DOCUMENTS', $documentText);
                    self::assertStringContainsString('w:val="C00000"', $document);
                }
                self::assertNotFalse($zip->getFromName('word/header1.xml'));
                self::assertNotFalse($zip->getFromName('word/footer1.xml'));
                $header = $zip->getFromName('word/header1.xml');
                self::assertIsString($header);
                self::assertStringContainsString('cx="7560310"', $header);
                self::assertTrue($zip->close());
            }
        } finally {
            foreach ($letters as $letter) {
                @unlink($letter['path']);
            }
        }
    }

    public function testRejectsInvalidRecruitmentNocDate(): void
    {
        $this->expectException(ValidationException::class);
        (new CareerConfirmationLetterService())->createRecruitmentNoc([
            'id' => 417,
            'full_name' => 'Jamie Dela Cruz',
            'service_title' => 'Local Recruitment Activity',
        ], 'Goldmarc & Partners', '2030-02-31');
    }
}
