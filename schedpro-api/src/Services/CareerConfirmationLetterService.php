<?php
declare(strict_types=1);

namespace App\Services;

use ZipArchive;

final class CareerConfirmationLetterService
{
    private const DARK_GREEN = '14532D';

    public function __construct(private readonly ?string $assetDirectory = null)
    {
    }

    /** @param array<string, mixed> $booking @return array{name:string,path:string} */
    public function create(array $booking): array
    {
        $clientName = trim((string)($booking['full_name'] ?? ''));
        if ($clientName === '') {
            throw new \RuntimeException('A client name is required to generate a career confirmation letter.');
        }

        $bookingId = filter_var($booking['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($bookingId === false) {
            throw new \RuntimeException('A valid booking identifier is required to generate a career confirmation letter.');
        }

        $activity = $this->careerActivity($booking);
        $date = $this->formatDate($booking['schedule_date'] ?? null);
        $time = $this->formatTime($booking['start_time'] ?? null) . ' - ' . $this->formatTime($booking['end_time'] ?? null);
        $content = $this->confirmationBody($clientName, $activity, $date, $time, $booking);
        $safeId = (string)$bookingId;
        $filename = 'CPESCDO-Career-Service-Confirmation-' . $safeId . '.docx';

        return [
            'name' => $filename,
            'path' => $this->writeDocument($content),
        ];
    }

    /** @return array{name:string,path:string} */
    public function createLetterheadTemplate(): array
    {
        return [
            'name' => 'CPESCDO-Letterhead-Template.docx',
            'path' => $this->writeDocument(''),
        ];
    }

    /** @param array<string, mixed> $booking @return array{name:string,path:string} */
    public function createRecruitmentNoc(array $booking, string $employerName, string $scheduleDate): array
    {
        $bookingId = filter_var($booking['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($bookingId === false) {
            throw new \App\Exceptions\ValidationException('A valid booking identifier is required to generate the NOC.');
        }

        $clientName = trim((string)($booking['full_name'] ?? ''));
        if ($clientName === '') {
            throw new \App\Exceptions\ValidationException('A client name is required to generate the NOC.');
        }

        $employerName = preg_replace('/\s+/', ' ', trim($employerName)) ?? '';
        if ($employerName === '' || mb_strlen($employerName) > 150 || preg_match('/[\x00-\x1F\x7F]/', $employerName) === 1) {
            throw new \App\Exceptions\ValidationException('Enter a valid employer or recruitment agency name (up to 150 characters).');
        }

        $schedule = \DateTimeImmutable::createFromFormat('!Y-m-d', $scheduleDate, new \DateTimeZone('Asia/Manila'));
        if ($schedule === false || $schedule->format('Y-m-d') !== $scheduleDate) {
            throw new \App\Exceptions\ValidationException('Enter a valid recruitment activity date.');
        }

        $serviceTitle = mb_strtolower(trim((string)($booking['service_title'] ?? '')));
        $activity = match ($serviceTitle) {
            'local recruitment activity' => ['code' => 'LRA'],
            'special recruitment activity' => ['code' => 'SRA'],
            default => throw new \App\Exceptions\ValidationException('NOCs can only be generated for LRA or SRA requests.'),
        };
        $date = $schedule->format('F j, Y');
        $filename = 'CPESCDO-NOC-' . $activity['code'] . '-' . $bookingId . '.docx';

        return [
            'name' => $filename,
            'path' => $this->writeDocument($this->recruitmentNocBody($clientName, $employerName, $activity, $date), true),
        ];
    }

    private function confirmationBody(string $clientName, string $activity, string $date, string $time, array $booking): string
    {
        $paragraphs = [
            $this->paragraph($this->escape($this->formatDate(new \DateTimeImmutable('now', new \DateTimeZone('Asia/Manila')))), ['after' => 340]),
            $this->paragraph($this->run('TO: ' . $clientName, '<w:b/>'), ['after' => 300]),
        ];

        $companyName = trim((string)($booking['company_name'] ?? ''));
        if ($companyName !== '') {
            $paragraphs[] = $this->paragraph($this->escape($companyName), ['after' => 300]);
        }

        $paragraphs[] = $this->paragraph(
            $this->run('SUBJECT: CONFIRMATION OF CAREER SERVICE REQUEST', '<w:b/><w:color w:val="' . self::DARK_GREEN . '"/>'),
            ['after' => 340]
        );
        $paragraphs[] = $this->paragraph('Dear ' . $this->escape($clientName) . ':', ['after' => 160]);
        $paragraphs[] = $this->paragraph($this->run('Greetings!', '<w:b/>'), ['after' => 220]);
        $paragraphs[] = $this->paragraph(
            $this->run('This is to formally confirm that your request for ')
            . $this->run($activity, '<w:b/>')
            . $this->run(' has been approved by the City Public Employment Services and Capability Development Office (CPESCDO).'),
            ['after' => 180, 'line' => 300, 'align' => 'both']
        );
        $paragraphs[] = $this->paragraph(
            $this->run('Your appointment is scheduled for ')
            . $this->run($date, '<w:b/>')
            . $this->run(', from ')
            . $this->run($time, '<w:b/>')
            . $this->run('.'),
            ['after' => 180, 'line' => 300, 'align' => 'both']
        );

        $participantCount = $this->participantCount((string)($booking['purpose'] ?? ''));
        if ($participantCount !== null) {
            $paragraphs[] = $this->paragraph(
                $this->run('Number of participants: ') . $this->run($participantCount, '<w:b/>') . $this->run('.'),
                ['after' => 180]
            );
        }

        $paragraphs[] = $this->paragraph(
            'Please keep this letter for your records. Kindly coordinate with CPESCDO should you need assistance or wish to provide additional information related to your request.',
            ['after' => 180, 'line' => 300, 'align' => 'both']
        );
        $paragraphs[] = $this->paragraph('Thank you.', ['after' => 450]);
        $paragraphs[] = $this->paragraph('Respectfully yours,', ['after' => 700]);
        $paragraphs[] = $this->paragraph($this->run('MAE-ANN M. ANG', '<w:b/><w:u w:val="single"/>'), ['after' => 50]);
        $paragraphs[] = $this->paragraph('CPESCDO Department Head', ['after' => 0]);

        return implode('', $paragraphs);
    }

    /** @param array{code:string} $activity */
    private function recruitmentNocBody(string $clientName, string $employerName, array $activity, string $date): string
    {
        return $activity['code'] === 'LRA'
            ? $this->localRecruitmentNocBody($clientName, $employerName, $date)
            : $this->specialRecruitmentNocBody($clientName, $employerName, $date);
    }

    private function localRecruitmentNocBody(string $clientName, string $employerName, string $date): string
    {
        $paragraphs = [
            $this->paragraph($this->escape($this->formatDate(new \DateTimeImmutable('now', new \DateTimeZone('Asia/Manila')))), ['after' => 360]),
            $this->paragraph($this->run('TO:', '<w:b/>') . $this->tab() . $this->run($clientName, '<w:b/>'), ['after' => 45, 'hanging' => 1350, 'keep_next' => true, 'tab_stop' => 1350]),
            $this->paragraph('General Manager', ['indent' => 1350, 'after' => 35, 'keep_next' => true]),
            $this->paragraph($this->run($employerName, '<w:b/>'), ['indent' => 1350, 'after' => 230]),
            $this->paragraph($this->run('FROM:', '<w:b/>') . $this->tab() . $this->run('MAE ANN M. ANG', '<w:b/>'), ['after' => 45, 'hanging' => 1350, 'keep_next' => true, 'tab_stop' => 1350]),
            $this->paragraph('Department Head, PESCDO Tagum City', ['indent' => 1350, 'after' => 35, 'keep_next' => true]),
            $this->paragraph('Tagum City', ['indent' => 1350, 'after' => 240]),
            $this->paragraph(
                $this->run('RE:', '<w:b/>') . $this->tab() . $this->run('NO OBJECTION CERTIFICATE', '<w:b/>'),
                ['after' => 110, 'bottom_border' => true, 'hanging' => 1350, 'keep_next' => true, 'tab_stop' => 1350]
            ),
            $this->paragraph(
                $this->run('As per your request for the conduct of Local Recruitment Activity (LRA) at Public Employment Services and Capability Development Office (PESCDO), 2nd Floor, New City Hall, Apokon, Tagum City. The undersigned would like to inform you that this office has scheduled your LRA on ')
                . $this->run($date, '<w:b/>')
                . $this->run(' at the PESCDO, thus this office INTERPOSE NO OBJECTION regarding your request.'),
                ['after' => 175, 'line' => 290, 'align' => 'both', 'keep_lines' => true]
            ),
            $this->paragraph(
                'Further, we would like to inform you that you have to submit/comply with the following documents, vis a vis requirement for conducting LRA, to wit:',
                ['after' => 105, 'line' => 280, 'align' => 'both', 'keep_lines' => true]
            ),
        ];

        $requirements = [
            'Letter of intent',
            'Business Permit',
            'BIR 2303',
            'Updated Job Order or Job Balances',
        ];
        foreach ($requirements as $index => $requirement) {
            $paragraphs[] = $this->paragraph(
                $this->run(($index + 1) . '. ', '<w:b/>') . $this->run($requirement),
                ['after' => 35, 'hanging' => 420, 'indent' => 420, 'keep_lines' => true, 'line' => 260]
            );
        }
        $paragraphs[] = $this->paragraph(
            'Furthermore, LRA request for the schedule will only be final UPON ISSUANCE of the Special Mayor\'s Permit. Otherwise, requests for LRA will be on a first-come, first serve basis.',
            ['after' => 110, 'line' => 280, 'align' => 'both', 'keep_lines' => true]
        );
        $paragraphs[] = $this->paragraph(
            'Please be advised also that Advertisements and other forms of Advocacy only commence after obtaining the Special Mayor\'s Permit.',
            ['after' => 160, 'line' => 280, 'align' => 'both', 'keep_lines' => true]
        );
        $paragraphs[] = $this->paragraph(
            'For your information and guidance.',
            ['after' => 420]
        );
        $paragraphs[] = $this->paragraph($this->run('MAE ANN M. ANG', '<w:b/>'), ['after' => 50, 'keep_next' => true]);
        $paragraphs[] = $this->paragraph('CPESCDO Department Head', ['after' => 0]);

        return implode('', $paragraphs);
    }

    private function specialRecruitmentNocBody(string $clientName, string $employerName, string $date): string
    {
        $date = strtoupper($date);
        $paragraphs = [
            $this->paragraph($this->escape($this->formatDate(new \DateTimeImmutable('now', new \DateTimeZone('Asia/Manila')))), ['after' => 300]),
            $this->paragraph($this->run('TO:', '<w:b/>') . $this->tab() . $this->run($clientName, '<w:b/>'), ['after' => 40, 'hanging' => 1350, 'keep_next' => true, 'tab_stop' => 1350]),
            $this->paragraph('Recruitment Manager', ['indent' => 1350, 'after' => 35, 'keep_next' => true]),
            $this->paragraph($this->run($employerName, '<w:b/>'), ['indent' => 1350, 'after' => 210]),
            $this->paragraph($this->run('FROM:', '<w:b/>') . $this->tab() . $this->run('MAE-ANN M. ANG', '<w:b/>'), ['after' => 40, 'hanging' => 1350, 'keep_next' => true, 'tab_stop' => 1350]),
            $this->paragraph('CPESCDO Department Head', ['indent' => 1350, 'after' => 35, 'keep_next' => true]),
            $this->paragraph('Tagum City', ['indent' => 1350, 'after' => 220]),
            $this->paragraph(
                $this->run('RE:', '<w:b/>') . $this->tab() . $this->run('NO OBJECTION CERTIFICATE', '<w:b/>'),
                ['after' => 125, 'bottom_border' => true, 'hanging' => 1350, 'keep_next' => true, 'tab_stop' => 1350]
            ),
            $this->paragraph(
                $this->run('As per request of your company to conduct a Special Recruitment Authority (SRA) at New City Hall, Government Center, JV Ayala Ave., Apokon, Tagum City. The undersigned would like to inform you that this office has scheduled your SRA on ')
                . $this->run($date, '<w:b/>')
                . $this->run(' at the aforementioned venues with the supervision of Tagum CPESCDO. Thus, this office INTERPOSE NO OBJECTION regarding your request.'),
                ['after' => 120, 'line' => 270, 'align' => 'both', 'keep_lines' => true]
            ),
            $this->paragraph(
                'Further, please be informed that you are required to submit/comply the following documents, vis a vis requirement prior to the conduct of the SRA, to wit:',
                ['after' => 75, 'line' => 260, 'align' => 'both', 'keep_lines' => true]
            ),
        ];

        $requirements = [
            'Valid License of the Agency (Certified True Copy from the Original)',
            'Updated Job Order or Job Balances validated by DMW (Certified True Copy from the Original)',
            'Certification of No Pending Case from DMW',
            'Affidavit of Undertaking signed by the President or Vice-President only indorsing the Agency representatives (Original Copy)',
            'Letter of Acknowledgement (LOA) from the DMW for Foreign Recruiter (Original Copy)',
            'SRA Acknowledgement from the DMW (Original Copy)',
            'Deployment Report (report of your last SRA here in Tagum City)',
            "SPECIAL MAYOR'S PERMIT FEE - Php 1,360.00",
        ];
        foreach ($requirements as $index => $requirement) {
            $paragraphs[] = $this->paragraph(
                $this->run(($index + 1) . '. ', '<w:b/>') . $this->run($requirement),
                ['after' => 25, 'hanging' => 420, 'indent' => 420, 'keep_lines' => true, 'line' => 245]
            );
        }

        $paragraphs[] = $this->paragraph(
            $this->run('FAILURE TO SUBMIT THE AFOREMENTIONED DOCUMENTS 7 DAYS PRIOR CPESCDO TAGUM WILL AUTOMATICALLY CANCEL YOUR SCHEDULED RECRUITMENT ACTIVITY. MANPOWER POOLING IS NOT ALLOWED.', '<w:b/><w:color w:val="C00000"/>'),
            ['after' => 105, 'line' => 255, 'align' => 'both', 'keep_lines' => true]
        );
        $paragraphs[] = $this->paragraph(
            $this->run("FURTHERMORE, SRA REQUEST FOR SCHEDULE WILL BE FINAL UPON PAYMENT OF SPECIAL MAYOR'S PERMIT, AND SHALL BE ON A FIRST COME, FIRST SERVE BASIS.", '<w:b/><w:color w:val="C00000"/>'),
            ['after' => 150, 'line' => 255, 'align' => 'both', 'keep_lines' => true]
        );
        foreach (['NO COMPLETE DOCUMENTS', 'NO PERMIT', 'NO SRA'] as $warning) {
            $paragraphs[] = $this->paragraph(
                $this->run($warning, '<w:b/><w:color w:val="C00000"/>'),
                ['align' => 'center', 'after' => 5, 'keep_lines' => true]
            );
        }
        $paragraphs[] = $this->paragraph('For guidance and strict compliance.', ['after' => 170]);
        $paragraphs[] = $this->paragraph($this->run('MAE-ANN M. ANG', '<w:b/>'), ['after' => 50, 'keep_next' => true]);
        $paragraphs[] = $this->paragraph('CPESCDO Department Head', ['after' => 0]);

        return implode('', $paragraphs);
    }

    private function paragraph(string $content, array $options = []): string
    {
        $properties = [];
        if (!empty($options['keep_next'])) {
            $properties[] = '<w:keepNext/>';
        }
        if (!empty($options['keep_lines'])) {
            $properties[] = '<w:keepLines/>';
        }
        if (!empty($options['bottom_border'])) {
            $properties[] = '<w:pBdr><w:bottom w:val="single" w:sz="5" w:space="3" w:color="808080"/></w:pBdr>';
        }
        if (isset($options['tab_stop'])) {
            $properties[] = '<w:tabs><w:tab w:val="left" w:pos="' . (int)$options['tab_stop'] . '"/></w:tabs>';
        }
        $properties[] = '<w:spacing w:after="' . (int)($options['after'] ?? 160) . '"'
            . (isset($options['line']) ? ' w:line="' . (int)$options['line'] . '" w:lineRule="auto"' : '')
            . '/>';
        if (isset($options['indent']) || isset($options['hanging'])) {
            $left = (int)($options['indent'] ?? $options['hanging']);
            $hanging = isset($options['hanging']) ? ' w:hanging="' . (int)$options['hanging'] . '"' : '';
            $properties[] = '<w:ind w:left="' . $left . '"' . $hanging . '/>';
        }
        if (isset($options['align'])) {
            $properties[] = '<w:jc w:val="' . $options['align'] . '"/>';
        }
        $run = str_contains($content, '<w:r')
            ? $content
            : '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="22"/></w:rPr><w:t xml:space="preserve">' . $content . '</w:t></w:r>';

        return '<w:p><w:pPr>' . implode('', $properties) . '</w:pPr>' . $run . '</w:p>';
    }

    private function tab(): string
    {
        return '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="22"/></w:rPr><w:tab/></w:r>';
    }

    private function run(string $text, string $formatting = ''): string
    {
        return '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="22"/>'
            . $formatting . '</w:rPr><w:t xml:space="preserve">' . $this->escape($text) . '</w:t></w:r>';
    }

    private function writeDocument(string $body, bool $a4 = false): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('PHP ZIP support is required to generate this document.');
        }

        $pageWidthTwips = $a4 ? 11906 : 12240;
        $pageHeightTwips = $a4 ? 16838 : 15840;
        $imageWidth = $a4 ? $pageWidthTwips * 635 : 7772400;
        $assets = $this->assetDirectory ?? dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'letterhead';
        $headerImagePath = $assets . DIRECTORY_SEPARATOR . 'cpescdo-letterhead-header.png';
        $footerImagePath = $assets . DIRECTORY_SEPARATOR . 'cpescdo-letterhead-footer.png';
        foreach ([$headerImagePath, $footerImagePath] as $imagePath) {
            if (!is_file($imagePath) || !is_readable($imagePath)) {
                throw new \RuntimeException('The supplied CPESCDO letterhead images are unavailable.');
            }
        }
        [$headerWidth, $headerHeight] = $this->imageDimensions($headerImagePath, $imageWidth);
        [$footerWidth, $footerHeight] = $this->imageDimensions($footerImagePath, $imageWidth);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'schedpro-letter-');
        if (!is_string($temporaryPath)) {
            throw new \RuntimeException('A temporary letter document could not be created.');
        }

        $zip = new ZipArchive();
        if ($zip->open($temporaryPath, ZipArchive::OVERWRITE) !== true) {
            @unlink($temporaryPath);
            throw new \RuntimeException('The DOCX package could not be opened.');
        }

        try {
            $parts = [
                '[Content_Types].xml' => $this->contentTypesXml(),
                '_rels/.rels' => $this->rootRelationshipsXml(),
                'word/document.xml' => $this->documentXml($body, $headerHeight, $footerHeight, $pageWidthTwips, $pageHeightTwips),
                'word/_rels/document.xml.rels' => $this->documentRelationshipsXml(),
                'word/header1.xml' => $this->headerXml($headerWidth, $headerHeight, $pageWidthTwips),
                'word/_rels/header1.xml.rels' => $this->headerRelationshipsXml(),
                'word/footer1.xml' => $this->footerXml($footerWidth, $footerHeight, $pageWidthTwips),
                'word/_rels/footer1.xml.rels' => $this->footerRelationshipsXml(),
                'word/styles.xml' => $this->stylesXml(),
            ];
            foreach ($parts as $name => $contents) {
                if (!$zip->addFromString($name, $contents)) {
                    throw new \RuntimeException('A required part of the DOCX could not be written.');
                }
            }
            if (!$zip->addFile($headerImagePath, 'word/media/cpescdo-letterhead-header.png')
                || !$zip->addFile($footerImagePath, 'word/media/cpescdo-letterhead-footer.png')) {
                throw new \RuntimeException('The supplied letterhead images could not be embedded.');
            }
        } catch (\Throwable $error) {
            $zip->close();
            @unlink($temporaryPath);
            throw $error;
        }

        if (!$zip->close()) {
            @unlink($temporaryPath);
            throw new \RuntimeException('The DOCX could not be finalized.');
        }

        return $temporaryPath;
    }

    private function documentXml(string $body, int $headerHeight, int $footerHeight, int $pageWidthTwips, int $pageHeightTwips): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:body>' . $body . '<w:sectPr>'
            . '<w:headerReference w:type="default" r:id="rId1"/>'
            . '<w:footerReference w:type="default" r:id="rId2"/>'
            . '<w:pgSz w:w="' . $pageWidthTwips . '" w:h="' . $pageHeightTwips . '"/>'
            . '<w:pgMar w:top="' . max(3100, (int)ceil($headerHeight / 635) + 350) . '" w:right="1440" w:bottom="' . max(1900, (int)ceil($footerHeight / 635) + 350)
            . '" w:left="1440" w:header="200" w:footer="200" w:gutter="0"/>'
            . '</w:sectPr></w:body></w:document>';
    }

    private function imageDrawing(string $relationshipId, string $filename, int $width, int $height, int $id): string
    {
        return '<w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<wp:extent cx="' . $width . '" cy="' . $height . '"/><wp:docPr id="' . $id . '" name="' . $this->escape($filename) . '"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="' . $this->escape($filename) . '"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $relationshipId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $width . '" cy="' . $height . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic>'
            . '</a:graphicData></a:graphic></wp:inline></w:drawing>';
    }

    private function headerXml(int $width, int $height, int $pageWidthTwips): string
    {
        $image = $this->imageDrawing('rId1', 'CPESCDO Supplied Header', $width, $height, 1);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:tbl><w:tblPr><w:tblW w:w="' . $pageWidthTwips . '" w:type="dxa"/><w:tblInd w:w="-1440" w:type="dxa"/>'
            . '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/>'
            . '<w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/>'
            . '<w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="' . $pageWidthTwips . '"/></w:tblGrid><w:tr><w:tc>'
            . '<w:tcPr><w:tcW w:w="' . $pageWidthTwips . '" w:type="dxa"/></w:tcPr><w:p><w:pPr><w:spacing w:before="0" w:after="0"/>'
            . '<w:jc w:val="center"/></w:pPr><w:r>' . $image . '</w:r></w:p></w:tc></w:tr></w:tbl></w:hdr>';
    }

    private function footerXml(int $width, int $height, int $pageWidthTwips): string
    {
        $image = $this->imageDrawing('rId1', 'CPESCDO Supplied Footer', $width, $height, 2);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:tbl><w:tblPr><w:tblW w:w="' . $pageWidthTwips . '" w:type="dxa"/><w:tblInd w:w="-1440" w:type="dxa"/>'
            . '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/>'
            . '<w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/>'
            . '<w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="' . $pageWidthTwips . '"/></w:tblGrid><w:tr><w:tc>'
            . '<w:tcPr><w:tcW w:w="' . $pageWidthTwips . '" w:type="dxa"/></w:tcPr><w:p><w:pPr><w:spacing w:before="0" w:after="0"/>'
            . '<w:jc w:val="center"/></w:pPr><w:r>' . $image . '</w:r></w:p></w:tc></w:tr></w:tbl></w:ftr>';
    }

    private function imageDimensions(string $path, int $width): array
    {
        $dimensions = getimagesize($path);
        if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new \RuntimeException('A supplied CPESCDO letterhead image is invalid.');
        }
        return [$width, (int)round($width * $dimensions[1] / $dimensions[0])];
    }

    private function documentRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function headerRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/cpescdo-letterhead-header.png"/>'
            . '</Relationships>';
    }

    private function footerRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/cpescdo-letterhead-footer.png"/>'
            . '</Relationships>';
    }

    private function rootRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '</Types>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="22"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="160" w:line="300" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '</w:styles>';
    }

    private function careerActivity(array $booking): string
    {
        $purpose = (string)($booking['purpose'] ?? '');
        if (preg_match('/^Career service:\s*(.+)$/mi', $purpose, $matches) === 1) {
            return trim($matches[1]);
        }
        return 'Career Development service';
    }

    private function participantCount(string $purpose): ?string
    {
        return preg_match('/^Total number of participants:\s*(\d{1,5})\s*$/mi', $purpose, $matches) === 1
            ? $matches[1]
            : null;
    }

    private function formatDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('F j, Y');
        }
        if (!is_string($value) || trim($value) === '') {
            return 'Date to be confirmed';
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('Asia/Manila')))->format('F j, Y');
        } catch (\Exception) {
            return 'Date to be confirmed';
        }
    }

    private function formatTime(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $value) !== 1) {
            return 'Time to be confirmed';
        }
        $time = \DateTimeImmutable::createFromFormat(strlen($value) === 8 ? '!H:i:s' : '!H:i', $value);
        return $time === false ? 'Time to be confirmed' : $time->format('g:i A');
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
