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
     * @param array<int,array<int,int>> $rowOrder Browser period IDs grouped by month; never a source of report records.
     * @return string Complete PDF bytes, without browser navigation or editing actions.
     */
    public static function render(array $report, $companyName, $langs, array $rowOrder = array())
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
        // Reserve the tallest employee name for every period, including continuation rows.
        $rowHeight = 9;
        $nameWidth = ($pdf->getPageWidth() - 20) * .32 - 4;
        $visibleMonths = array_filter($report['months']);
        foreach ($visibleMonths as $employees) {
            foreach ($employees as $employee) {
                $pdf->SetFont('', 'B', 9);
                $nameHeight = $pdf->getStringHeight($nameWidth, $employee['name']);
                $rowHeight = max($rowHeight, $nameHeight + 2 * $pdf->getHTMLUnitToUnits('4px') + .2);
            }
        }
        $pdf->SetFont('', '', 9);
        $pdf->writeHTML('<h1 style="font-size:16pt;">' . $title . '</h1><p>' . self::escape($companyName) . '</p>', true, false, true, false);
        if (!empty($report['invalid_records'])) {
            $pdf->writeHTML('<p>' . self::escape($langs->transnoentities('VacationMonthlyInvalid', (int) $report['invalid_records'])) . '</p>', true, false, true, false);
        }
        if (empty($report['has_vacation_type'])) {
            $pdf->writeHTML('<p>' . self::escape($langs->transnoentities('VacationMonthlyNoType')) . '</p>', true, false, true, false);
        } elseif (!$visibleMonths && empty($report['invalid_records'])) {
            $pdf->writeHTML('<p>' . self::escape($langs->transnoentities('VacationMonthlyEmpty')) . '</p>', true, false, true, false);
        }
        foreach ($visibleMonths as $month => $employees) {
            if ($pdf->GetY() > $pdf->getPageHeight() - 55) {
                $pdf->AddPage('P', 'A4');
            }
            $monthName = $langs->transnoentities('Month' . sprintf('%02d', $month));
            $widths = array(32, 12, 16, 16, 12, 12);
            $labels = array('VacationMonthlyEmployee', 'Ref', 'DateStart', 'EndDate', 'VacationMonthlyWeekdays', 'VacationMonthlyCalendarDays');
            $table = '<table border="0" cellpadding="4" cellspacing="0" width="100%"><thead>';
            $table .= '<tr><th colspan="6"><b>' . self::escape($monthName) . '</b></th></tr>';
            $table .= '<tr style="font-weight:bold;background-color:#f1f3f5;">';
            foreach ($labels as $index => $label) {
                $table .= '<th width="' . $widths[$index] . '%">' . self::escape($langs->transnoentities($label)) . '</th>';
            }
            $table .= '</tr></thead><tbody>';
            foreach (self::orderedPeriods($employees, $rowOrder[$month] ?? array()) as $row) {
                $employee = $row['employee'];
                $period = $row['period'];
                $values = array(
                    $employee['name'],
                    'LV' . (int) $period['id'],
                    (new DateTimeImmutable($period['start']))->format('d/m/Y'),
                    (new DateTimeImmutable($period['end']))->format('d/m/Y'),
                    KreaFlowVacationReport::number($period['weekdays']),
                    KreaFlowVacationReport::number($period['calendar_days']),
                );
                $table .= '<tr nobr="true">';
                foreach ($values as $index => $value) {
                    $content = self::escape($value);
                    if ($index === 0) {
                        $content = '<b>' . $content . '</b>';
                    }
                    $table .= '<td height="' . ($rowHeight * 72 / 25.4) . 'pt" style="border-bottom:0.3pt solid #dddddd;" width="' . $widths[$index] . '%">' . $content . '</td>';
                }
                $table .= '</tr>';
            }
            $pdf->writeHTML($table . '</tbody></table>', true, false, true, false);
            $pdf->Ln(3);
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

    /**
     * Reorder only authorized projected rows; unknown IDs cannot add or hide records.
     * Missing or newly added periods retain deterministic start-date order at the end.
     *
     * @param array<int,array<string,mixed>> $employees Authorized employees and periods for one month.
     * @param mixed $order Untrusted browser list of period IDs.
     * @return array<int,array{employee:array<string,mixed>,period:array<string,mixed>}>
     */
    public static function orderedPeriods(array $employees, $order = array())
    {
        $rows = array();
        foreach ($employees as $employee) {
            foreach ($employee['periods'] as $period) {
                $rows[] = array('employee' => $employee, 'period' => $period);
            }
        }
        $ranks = array();
        if (is_array($order) && count($order) <= 5000) {
            foreach ($order as $id) {
                if (is_int($id) && $id > 0 && !isset($ranks[$id])) {
                    $ranks[$id] = count($ranks);
                }
            }
        }
        usort($rows, static function ($left, $right) use ($ranks) {
            $leftId = (int) $left['period']['id'];
            $rightId = (int) $right['period']['id'];
            $rank = ($ranks[$leftId] ?? PHP_INT_MAX) <=> ($ranks[$rightId] ?? PHP_INT_MAX);
            if ($rank !== 0) {
                return $rank;
            }
            $date = strcmp($left['period']['start'], $right['period']['start']);
            return $date !== 0 ? $date : ($leftId <=> $rightId);
        });
        return $rows;
    }

    /** @param string $text Untrusted display text. @return string Escaped TCPDF HTML text. */
    private static function escape($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
