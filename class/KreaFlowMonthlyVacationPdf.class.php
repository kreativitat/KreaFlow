<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__ . '/KreaFlowMonthlyVacationReport.class.php';

/** Dedicated print document using the same scoped projection as the monthly screen. */
class KreaFlowMonthlyVacationPdf
{
    /**
     * Build the complete PDF before the caller sends response headers.
     *
     * @param array<string,mixed> $report Authorized monthly vacation projection.
     * @param string $companyName Active company display name.
     * @param Translate $langs Native translations.
     * @return string Complete PDF bytes, without browser navigation or editing actions.
     */
    public static function render(array $report, $companyName, $langs)
    {
        $pdf = pdf_getInstance('A4');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetTitle($langs->transnoentities('VacationMonthlyTitle', (int) $report['year']));
        $pdf->SetCreator('KreaFlow');
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->AddPage('P', 'A4');
        $pdf->SetFont(pdf_getPDFFont($langs), '', 9);
        $title = self::escape($langs->transnoentities('VacationMonthlyTitle', (int) $report['year']));
        $pdf->writeHTML('<h1 style="font-size:16pt;">' . $title . '</h1><p>' . self::escape($companyName) . '</p>', true, false, true, false);
        $pdf->writeHTML('<p style="color:#555555;">' . self::escape($langs->transnoentities('VacationMonthlyMethod')) . '</p>', true, false, true, false);
        if (!empty($report['invalid_records'])) {
            $pdf->writeHTML('<p>' . self::escape($langs->transnoentities('VacationMonthlyInvalid', (int) $report['invalid_records'])) . '</p>', true, false, true, false);
        }
        if (empty($report['has_vacation_type'])) {
            $pdf->writeHTML('<p>' . self::escape($langs->transnoentities('VacationMonthlyNoType')) . '</p>', true, false, true, false);
        }
        foreach ($report['months'] as $month => $employees) {
            if ($pdf->GetY() > $pdf->getPageHeight() - 55) {
                $pdf->AddPage('P', 'A4');
            }
            $monthName = $langs->transnoentities('Month' . sprintf('%02d', $month));
            $pdf->writeHTML('<h2 style="font-size:12pt;">' . self::escape($monthName) . '</h2>', true, false, true, false);
            if (!$employees) {
                $pdf->writeHTML('<p style="color:#555555;">' . self::escape($langs->transnoentities('VacationMonthlyEmpty')) . '</p>', true, false, true, false);
                continue;
            }
            foreach ($employees as $employee) {
                // Leave room for the repeated employee/table header and at least one source row.
                if ($pdf->GetY() > $pdf->getPageHeight() - 60) {
                    $pdf->AddPage('P', 'A4');
                }
                $table = '<table border="1" cellpadding="4" cellspacing="0" width="100%"><thead>';
                $table .= '<tr style="background-color:#f1f3f5;"><th colspan="5"><b>' . self::escape($monthName . ' - ' . $employee['name']) . '</b><br>';
                $table .= self::escape(KreaFlowVacationReport::number($employee['calendar_days']) . ' ' . $langs->transnoentities('VacationMonthlyCalendarDays'));
                $table .= ' (' . self::escape(KreaFlowVacationReport::number($employee['weekdays']) . ' ' . $langs->transnoentities('VacationMonthlyWeekdays')) . ')</th></tr>';
                $table .= '<tr style="font-weight:bold;background-color:#f8f9fa;">';
                $widths = array(12, 24, 24, 20, 20);
                $labels = array('Ref', 'DateStart', 'EndDate', 'VacationMonthlyWeekdays', 'VacationMonthlyCalendarDays');
                foreach ($labels as $index => $label) {
                    $table .= '<th width="' . $widths[$index] . '%">' . self::escape($langs->transnoentities($label)) . '</th>';
                }
                $table .= '</tr></thead><tbody>';
                foreach ($employee['periods'] as $period) {
                    $values = array(
                        'LV' . (int) $period['id'],
                        (new DateTimeImmutable($period['start']))->format('d/m/Y'),
                        (new DateTimeImmutable($period['end']))->format('d/m/Y'),
                        KreaFlowVacationReport::number($period['weekdays']),
                        KreaFlowVacationReport::number($period['calendar_days']),
                    );
                    $table .= '<tr nobr="true">';
                    foreach ($values as $index => $value) {
                        $table .= '<td width="' . $widths[$index] . '%">' . self::escape($value) . '</td>';
                    }
                    $table .= '</tr>';
                }
                $pdf->writeHTML($table . '</tbody></table>', true, false, true, false);
                $pdf->Ln(3);
            }
        }
        $pages = $pdf->getNumPages();
        for ($page = 1; $page <= $pages; $page++) {
            $pdf->setPage($page);
            // setPage restores that page's saved break settings. Disable them afterwards.
            $pdf->SetAutoPageBreak(false, 0);
            $pdf->SetY(-11);
            $pdf->SetFont('', '', 8);
            $pdf->Cell(0, 5, $langs->transnoentities('Page') . ' ' . $page . ' / ' . $pages, 0, 0, 'C');
        }
        $bytes = $pdf->Output('', 'S');
        if (substr($bytes, 0, 5) !== '%PDF-') {
            throw new RuntimeException('Monthly vacation PDF generation failed');
        }
        return $bytes;
    }

    /** @param string $text Untrusted display text. @return string Escaped TCPDF HTML text. */
    private static function escape($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
