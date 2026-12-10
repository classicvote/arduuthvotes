<?php

namespace App\Services;

use App\Support\Pdf\PdfDocument;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Builds the downloadable results reports from the canonical published
 * results. Reports contain aggregate figures only: no voter identities and no
 * individual ballot choices.
 */
class ElectionReportService
{
    private const EMERALD = [0.0, 0.294, 0.231];

    private const HEADING = [0.0, 0.239, 0.18];

    private const TEXT = [0.063, 0.094, 0.157];

    private const MUTED = [0.278, 0.329, 0.404];

    private const LIME = [0.91, 0.984, 0.722];

    private const AMBER_SOFT = [1.0, 0.941, 0.761];

    private const BORDER = [0.804, 0.922, 0.545];

    private const MARGIN = 48;

    private const BOTTOM_LIMIT = PdfDocument::PAGE_HEIGHT - 64;

    public function filename(array $results, string $extension): string
    {
        $title = (string) ($results['electionTitle'] ?? 'ARD-UUTH Election');
        $slug = preg_replace('/[^A-Za-z0-9]+/', '_', $title) ?? 'Election';
        $slug = trim($slug, '_');
        if (! str_starts_with($slug, 'ARD')) {
            $slug = 'ARD-UUTH_'.$slug;
        }

        return str_replace('ARD_UUTH', 'ARD-UUTH', $slug)."_Results.{$extension}";
    }

    /**
     * @param  array<string, mixed>  $results
     */
    public function pdf(array $results, CarbonImmutable $generatedAt): string
    {
        $timezone = (string) $results['timezone'];
        $pdf = new PdfDocument(($results['electionTitle'] ?? 'Election').' results');
        $pdf->loadPng(public_path('images/logo.png'));
        $pdf->addPage();
        $y = $this->pdfHeader($pdf, $results);

        $y = $this->pdfSectionTitle($pdf, $y, 'A. Election information');
        $rows = [
            ['Election', (string) $results['electionTitle']],
            ['Poll opened', $this->formatDateTime($results['opensAt'], $timezone)],
            ['Poll closed', $this->formatDateTime($results['closesAt'], $timezone)],
            ['Timezone', $timezone.' (WAT)'],
            ['Results published', $this->formatDateTime($results['publishedAt'], $timezone)],
            ['Report generated', $this->formatDateTime($generatedAt->toIso8601String(), $timezone)],
        ];
        foreach ($rows as [$label, $value]) {
            $pdf->text(self::MARGIN, $y, $label, 9.5, false, self::MUTED);
            $pdf->text(self::MARGIN + 150, $y, $value, 9.5, true, self::TEXT);
            $y += 16;
        }

        $y = $this->pdfSectionTitle($pdf, $y + 10, 'B. Election summary');
        $metrics = $results['metrics'];
        $cards = [
            ['Members enrolled', number_format($metrics['membersEnrolled'])],
            ['Eligible voters', number_format($metrics['eligibleVoters'])],
            ['Ballots cast', number_format($metrics['ballotsCast'])],
            ['Did not vote', number_format($metrics['notVoted'])],
            ['Turnout', $metrics['turnoutLabel']],
        ];
        $cardWidth = (PdfDocument::PAGE_WIDTH - 2 * self::MARGIN - 4 * 8) / 5;
        foreach ($cards as $index => [$label, $value]) {
            $x = self::MARGIN + $index * ($cardWidth + 8);
            $pdf->rect($x, $y, $cardWidth, 50, [1, 1, 1], self::BORDER);
            $pdf->text($x + $cardWidth / 2, $y + 17, $label, 8, false, self::MUTED, 'center');
            $pdf->text($x + $cardWidth / 2, $y + 39, $value, 16, true, self::HEADING, 'center');
        }

        $y += 70;
        $competitive = array_values(array_filter($results['positions'], fn (array $position): bool => $position['method'] === BallotDefinitionService::METHOD_CANDIDATE));
        $approval = array_values(array_filter($results['positions'], fn (array $position): bool => $position['method'] === BallotDefinitionService::METHOD_APPROVAL));

        $y = $this->ensureSpace($pdf, $y, 60);
        $y = $this->pdfSectionTitle($pdf, $y, 'C. Contested positions');
        if ($competitive === []) {
            $pdf->text(self::MARGIN, $y, 'No contested positions were on this ballot.', 9.5, false, self::MUTED);
            $y += 20;
        }

        foreach ($competitive as $position) {
            $y = $this->pdfCompetitivePosition($pdf, $y, $position);
        }

        $y = $this->ensureSpace($pdf, $y + 6, 60);
        $y = $this->pdfSectionTitle($pdf, $y, 'D. Single-candidate approval positions');
        $rule = $results['approvalRule']['description'] ?? 'No approval rule was required for this ballot.';
        $pdf->text(self::MARGIN, $y, $rule.' Percentages exclude void votes.', 9, false, self::MUTED);
        $y += 18;
        if ($approval === []) {
            $pdf->text(self::MARGIN, $y, 'No single-candidate positions were on this ballot.', 9.5, false, self::MUTED);
            $y += 20;
        }

        foreach ($approval as $position) {
            $y = $this->pdfApprovalPosition($pdf, $y, $position, $results['approvalRule']['label'] ?? 'Not confirmed');
        }

        $reference = strtoupper(substr((string) $results['reference'], 0, 8));
        $pdf->eachPage(function (PdfDocument $page, int $number, int $total) use ($results, $reference): void {
            $page->line(self::MARGIN, PdfDocument::PAGE_HEIGHT - 44, PdfDocument::PAGE_WIDTH - self::MARGIN, PdfDocument::PAGE_HEIGHT - 44);
            $page->text(self::MARGIN, PdfDocument::PAGE_HEIGHT - 30, "E. {$results['electionTitle']} · Reference {$reference} · Aggregate results only", 7.5, false, self::MUTED);
            $page->text(PdfDocument::PAGE_WIDTH - self::MARGIN, PdfDocument::PAGE_HEIGHT - 30, "Page {$number} of {$total}", 7.5, true, self::MUTED, 'right');
        });

        return $pdf->render();
    }

    /**
     * @param  array<string, mixed>  $results
     */
    public function xlsx(array $results): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator('ARD-UUTH e-vote')->setTitle(($results['electionTitle'] ?? 'Election').' results');
        $timezone = (string) $results['timezone'];
        $metrics = $results['metrics'];

        $summary = $spreadsheet->getActiveSheet()->setTitle('Election Summary');
        $summary->setCellValue('A1', 'ARD-UUTH · Association of Resident Doctors, University of Uyo Teaching Hospital');
        $summary->mergeCells('A1:B1');
        $this->styleBanner($summary, 'A1:B1');
        $summaryRows = [
            ['Election title', (string) $results['electionTitle'], DataType::TYPE_STRING],
            ['Opening date', $this->formatDateTime($results['opensAt'], $timezone), DataType::TYPE_STRING],
            ['Closing date', $this->formatDateTime($results['closesAt'], $timezone), DataType::TYPE_STRING],
            ['Members enrolled', $metrics['membersEnrolled'], DataType::TYPE_NUMERIC],
            ['Eligible voters', $metrics['eligibleVoters'], DataType::TYPE_NUMERIC],
            ['Ballots cast', $metrics['ballotsCast'], DataType::TYPE_NUMERIC],
            ['Not voted', $metrics['notVoted'], DataType::TYPE_NUMERIC],
            ['Turnout', $metrics['eligibleVoters'] > 0 ? $metrics['ballotsCast'] / $metrics['eligibleVoters'] : 0, DataType::TYPE_NUMERIC],
        ];
        $this->writeHeader($summary, 3, ['Item', 'Value']);
        foreach ($summaryRows as $index => [$label, $value, $type]) {
            $row = $index + 4;
            $summary->setCellValueExplicit("A{$row}", $label, DataType::TYPE_STRING);
            $summary->setCellValueExplicit("B{$row}", $value, $type);
        }
        $summary->getStyle('B11')->getNumberFormat()->setFormatCode('0.00%');
        $summary->getStyle('B7:B10')->getNumberFormat()->setFormatCode('#,##0');
        $summary->getColumnDimension('A')->setWidth(24);
        $summary->getColumnDimension('B')->setWidth(48);
        $summary->freezePane('A4');

        $contested = $spreadsheet->createSheet()->setTitle('Contested Positions');
        $this->writeHeader($contested, 1, ['Position', 'Candidate', 'Specialty', 'Votes', 'Percentage', 'Valid votes', 'Void votes', 'Outcome']);
        $row = 2;
        foreach ($results['positions'] as $position) {
            if ($position['method'] !== BallotDefinitionService::METHOD_CANDIDATE) {
                continue;
            }

            foreach ($position['candidates'] as $candidate) {
                $outcome = $candidate['isWinner'] ? 'Winner' : ($candidate['isTied'] ? 'Tied' : ($position['outcome'] === 'no_valid_votes' ? 'No valid votes' : 'Not elected'));
                $this->writeRow($contested, $row++, [
                    [$position['name'], DataType::TYPE_STRING],
                    [$candidate['name'], DataType::TYPE_STRING],
                    [(string) ($candidate['specialty'] ?? ''), DataType::TYPE_STRING],
                    [$candidate['votes'], DataType::TYPE_NUMERIC],
                    [$candidate['percentage'] / 100, DataType::TYPE_NUMERIC],
                    [$position['validVotes'], DataType::TYPE_NUMERIC],
                    [$position['voidVotes'], DataType::TYPE_NUMERIC],
                    [$outcome, DataType::TYPE_STRING],
                ]);
            }
        }
        $this->finishTable($contested, 'H', $row - 1, ['E'], [28, 28, 26, 10, 12, 12, 12, 16]);

        $approvals = $spreadsheet->createSheet()->setTitle('Approval Positions');
        $this->writeHeader($approvals, 1, ['Position', 'Candidate', 'Specialty', 'Yes votes', 'No votes', 'Yes percentage', 'No percentage', 'Valid votes', 'Void votes', 'Required threshold', 'Outcome']);
        $row = 2;
        foreach ($results['positions'] as $position) {
            if ($position['method'] !== BallotDefinitionService::METHOD_APPROVAL) {
                continue;
            }

            $approval = $position['approval'];
            $this->writeRow($approvals, $row++, [
                [$position['name'], DataType::TYPE_STRING],
                [$approval['candidate']['name'], DataType::TYPE_STRING],
                [(string) ($approval['candidate']['specialty'] ?? ''), DataType::TYPE_STRING],
                [$approval['yesVotes'], DataType::TYPE_NUMERIC],
                [$approval['noVotes'], DataType::TYPE_NUMERIC],
                [$approval['yesPercentage'] / 100, DataType::TYPE_NUMERIC],
                [$approval['noPercentage'] / 100, DataType::TYPE_NUMERIC],
                [$position['validVotes'], DataType::TYPE_NUMERIC],
                [$position['voidVotes'], DataType::TYPE_NUMERIC],
                [$results['approvalRule']['label'] ?? 'Not confirmed', DataType::TYPE_STRING],
                [(string) $position['outcomeLabel'], DataType::TYPE_STRING],
            ]);
        }
        $this->finishTable($approvals, 'K', $row - 1, ['F', 'G'], [28, 28, 26, 11, 11, 15, 15, 12, 12, 30, 28]);

        $reconciliation = $spreadsheet->createSheet()->setTitle('Reconciliation');
        $this->writeHeader($reconciliation, 1, ['Position', 'Voting method', 'Valid votes', 'Void votes', 'Accounted ballots', 'Total ballots cast', 'Reconciliation status']);
        $row = 2;
        foreach ($results['positions'] as $position) {
            $accounted = $position['validVotes'] + $position['voidVotes'];
            $this->writeRow($reconciliation, $row++, [
                [$position['name'], DataType::TYPE_STRING],
                [$position['method'] === BallotDefinitionService::METHOD_APPROVAL ? 'Yes/No approval' : 'Candidate selection', DataType::TYPE_STRING],
                [$position['validVotes'], DataType::TYPE_NUMERIC],
                [$position['voidVotes'], DataType::TYPE_NUMERIC],
                [$accounted, DataType::TYPE_NUMERIC],
                [$metrics['ballotsCast'], DataType::TYPE_NUMERIC],
                [$accounted === $metrics['ballotsCast'] ? 'Reconciled' : 'Mismatch', DataType::TYPE_STRING],
            ]);
        }
        $this->finishTable($reconciliation, 'G', $row - 1, [], [28, 20, 12, 12, 17, 17, 22]);
        $spreadsheet->setActiveSheetIndex(0);

        $stream = fopen('php://temp', 'r+');
        (new Xlsx($spreadsheet))->save($stream);
        rewind($stream);
        $contents = (string) stream_get_contents($stream);
        fclose($stream);
        $spreadsheet->disconnectWorksheets();

        return $contents;
    }

    /**
     * @param  array<string, mixed>  $results
     */
    private function pdfHeader(PdfDocument $pdf, array $results): float
    {
        $pdf->rect(0, 0, PdfDocument::PAGE_WIDTH, 96, self::EMERALD);
        $pdf->rect(self::MARGIN - 4, 18, 60, 60, [1, 1, 1]);
        $pdf->image(self::MARGIN - 1, 21, 54, 54);
        $pdf->text(self::MARGIN + 70, 40, 'ARD-UUTH', 18, true, [1, 1, 1]);
        $pdf->text(self::MARGIN + 70, 56, 'Association of Resident Doctors, University of Uyo Teaching Hospital', 9, false, [0.91, 0.984, 0.722]);
        $pdf->text(self::MARGIN + 70, 76, ($results['electionTitle'] ?? 'Election').' · Official results report', 11, true, [1, 1, 1]);

        return 126;
    }

    private function pdfSectionTitle(PdfDocument $pdf, float $y, string $title): float
    {
        $pdf->text(self::MARGIN, $y, $title, 12.5, true, self::HEADING);
        $pdf->line(self::MARGIN, $y + 6, PdfDocument::PAGE_WIDTH - self::MARGIN, $y + 6, self::BORDER, 1);

        return $y + 24;
    }

    private function ensureSpace(PdfDocument $pdf, float $y, float $height): float
    {
        if ($y + $height <= self::BOTTOM_LIMIT) {
            return $y;
        }

        $pdf->addPage();

        return 56;
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function pdfCompetitivePosition(PdfDocument $pdf, float $y, array $position): float
    {
        $rowHeight = 18;
        $height = 52 + count($position['candidates']) * $rowHeight + 20;
        $y = $this->ensureSpace($pdf, $y, $height);
        $width = PdfDocument::PAGE_WIDTH - 2 * self::MARGIN;
        $pdf->rect(self::MARGIN, $y, $width, $height - 8, [1, 1, 1], self::BORDER);
        $left = self::MARGIN + 12;
        $pdf->text($left, $y + 20, $position['name'], 12, true, self::HEADING);
        $pdf->text(self::MARGIN + $width - 12, $y + 20, (string) ($position['outcomeLabel'] ?? ''), 9, true, self::MUTED, 'right');

        $columns = ['Candidate' => $left, 'Specialty' => $left + 170, 'Votes' => $left + 330, '%' => $left + 385, 'Outcome' => $left + 430];
        foreach ($columns as $label => $x) {
            $pdf->text($x, $y + 38, $label, 8, true, self::MUTED);
        }

        $rowY = $y + 54;
        foreach ($position['candidates'] as $candidate) {
            if ($candidate['isWinner']) {
                $pdf->rect($left - 6, $rowY - 12, $width - 12, $rowHeight - 2, self::LIME);
            }

            $pdf->text($columns['Candidate'], $rowY, $this->truncate($pdf, $candidate['name'], 160, 9.5, true), 9.5, true, self::TEXT);
            $pdf->text($columns['Specialty'], $rowY, $this->truncate($pdf, (string) ($candidate['specialty'] ?? '—'), 150, 9), 9, false, self::MUTED);
            $pdf->text($columns['Votes'], $rowY, number_format($candidate['votes']), 9.5, true, self::TEXT);
            $pdf->text($columns['%'], $rowY, $candidate['percentageLabel'], 9.5, true, self::HEADING);
            $pdf->text($columns['Outcome'], $rowY, $candidate['isWinner'] ? 'Winner' : ($candidate['isTied'] ? 'Tied' : ''), 9, true, self::HEADING);
            $rowY += $rowHeight;
        }

        $pdf->line($left, $rowY - 8, self::MARGIN + $width - 12, $rowY - 8);
        $pdf->text($left, $rowY + 6, 'Valid votes: '.number_format($position['validVotes']).'    Void votes: '.number_format($position['voidVotes']), 9, false, self::TEXT);

        return $y + $height + 4;
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function pdfApprovalPosition(PdfDocument $pdf, float $y, array $position, string $threshold): float
    {
        $height = 120 + ($position['outcomeNote'] ? 12 : 0);
        $y = $this->ensureSpace($pdf, $y, $height);
        $width = PdfDocument::PAGE_WIDTH - 2 * self::MARGIN;
        $approval = $position['approval'];
        $left = self::MARGIN + 12;
        $pdf->rect(self::MARGIN, $y, $width, $height - 8, [1, 1, 1], self::BORDER);
        $pdf->text($left, $y + 20, $position['name'], 12, true, self::HEADING);
        $badgeFill = $position['outcome'] === 'approved' ? self::LIME : self::AMBER_SOFT;
        $badge = (string) $position['outcomeLabel'];
        $badgeWidth = $pdf->measure($badge, 9, true) + 16;
        $pdf->rect(self::MARGIN + $width - 12 - $badgeWidth, $y + 8, $badgeWidth, 17, $badgeFill);
        $pdf->text(self::MARGIN + $width - 20, $y + 20, $badge, 9, true, self::HEADING, 'right');
        $pdf->text($left, $y + 38, $approval['candidate']['name'].' · '.($approval['candidate']['specialty'] ?? 'Specialty not specified'), 9.5, false, self::TEXT);

        foreach ([['Yes', $approval['yesVotes'], $approval['yesLabel']], ['No', $approval['noVotes'], $approval['noLabel']]] as $index => [$label, $votes, $share]) {
            $rowY = $y + 58 + $index * 18;
            $pdf->text($left, $rowY, $label, 10, true, self::TEXT);
            $pdf->text($left + 120, $rowY, number_format($votes).' '.($votes === 1 ? 'vote' : 'votes'), 9.5, false, self::TEXT);
            $pdf->text($left + 260, $rowY, $share, 10, true, self::HEADING);
        }

        $pdf->text($left, $y + 100, 'Valid votes: '.number_format($position['validVotes']).'    Void votes: '.number_format($position['voidVotes']).'    Threshold: '.$threshold, 9, false, self::TEXT);
        if ($position['outcomeNote']) {
            $pdf->text($left, $y + 112, (string) $position['outcomeNote'], 8.5, false, self::MUTED);
        }

        return $y + $height + 4;
    }

    private function truncate(PdfDocument $pdf, string $text, float $width, float $size, bool $bold = false): string
    {
        if ($pdf->measure($text, $size, $bold) <= $width) {
            return $text;
        }

        while ($text !== '' && $pdf->measure($text.'…', $size, $bold) > $width) {
            $text = mb_substr($text, 0, -1);
        }

        return $text.'…';
    }

    private function formatDateTime(?string $value, string $timezone): string
    {
        if ($value === null) {
            return 'Not recorded';
        }

        return CarbonImmutable::parse($value)->setTimezone($timezone)->format('j F Y, h:i A').' WAT';
    }

    private function styleBanner(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('004B3B');
        $sheet->getRowDimension(1)->setRowHeight(24);
    }

    /**
     * @param  list<string>  $headings
     */
    private function writeHeader(Worksheet $sheet, int $row, array $headings): void
    {
        foreach ($headings as $index => $heading) {
            $sheet->setCellValueExplicit([$index + 1, $row], $heading, DataType::TYPE_STRING);
        }

        $lastColumn = chr(ord('A') + count($headings) - 1);
        $style = $sheet->getStyle("A{$row}:{$lastColumn}{$row}");
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('004B3B');
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    /**
     * @param  list<array{0: mixed, 1: string}>  $cells
     */
    private function writeRow(Worksheet $sheet, int $row, array $cells): void
    {
        foreach ($cells as $index => [$value, $type]) {
            $sheet->setCellValueExplicit([$index + 1, $row], $value, $type);
        }
    }

    /**
     * @param  list<string>  $percentageColumns
     * @param  list<int>  $widths
     */
    private function finishTable(Worksheet $sheet, string $lastColumn, int $lastRow, array $percentageColumns, array $widths): void
    {
        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(chr(ord('A') + $index))->setWidth($width);
        }

        if ($lastRow >= 2) {
            foreach ($percentageColumns as $column) {
                $sheet->getStyle("{$column}2:{$column}{$lastRow}")->getNumberFormat()->setFormatCode('0.00%');
            }
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastColumn}".max(1, $lastRow));
    }
}
