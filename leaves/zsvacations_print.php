<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * Vacations yearly PDF export.
 */

define('NOCSRFCHECK', 1);
define('NOTOKENRENEWAL', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIREAJAX', 1);

require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/security.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions.lib.php';
require_once __DIR__ . '/../class/KreaFlowMonthlyVacationReport.class.php';

global $db, $conf, $langs, $user;

$langs->loadLangs(['main', 'dolizsynch@kreaflow', 'vacation_monthly@kreaflow']);

if (!KreaFlowVacationReport::canRead($conf, $user)) {
	accessforbidden();
}

$selectedYear = (int) GETPOST('year', 'int');
if ($selectedYear <= 0) {
	$selectedYear = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y');
}

if ($selectedYear < 2000 || $selectedYear > 2100) {
	accessforbidden('Invalid year');
}
try {
	$report = KreaFlowMonthlyVacationReport::loadAnnual($db, $conf, $user, $selectedYear);
	KreaFlowMonthlyVacationReport::sortAnnualPeriods(
		$report,
		(string) GETPOST('sort_column', 'alphanohtml'),
		(string) GETPOST('sort_direction', 'alpha')
	);
} catch (RuntimeException $error) {
	dol_syslog('KreaFlow annual vacation report: ' . $error->getMessage(), LOG_ERR);
	http_response_code(500);
	exit(dol_escape_htmltag($langs->transnoentities('VacationMonthlyReadError')));
}

$pdfTitle = $langs->transnoentities('VacationsYearTitle', $selectedYear);
if (!$pdfTitle || $pdfTitle === 'VacationsYearTitle') {
	$pdfTitle = 'Vacations ' . $selectedYear;
}
$pdf = pdf_getInstance('A4');
if (class_exists('TCPDF')) {
	$pdf->setPrintHeader(false);
	$pdf->setPrintFooter(false);
}
$pdf->SetTitle($pdfTitle);
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 20);
$pdf->AddPage('P', 'A4');
$pdf->SetFont(pdf_getPDFFont($langs), '', 10);

$pdf->SetFont('', 'B', 14);
$pdf->Cell(0, 8, $pdfTitle, 0, 1, 'C');
$pdf->Ln(4);

$printedEmployees = 0;
$noDataLabel = $langs->transnoentities('NoDataFound');
if (!$noDataLabel || $noDataLabel === 'NoDataFound') {
	$noDataLabel = 'Sem registos';
}
$startLabel = $langs->transnoentities('DateStart');
if (!$startLabel || $startLabel === 'DateStart') {
	$startLabel = 'Data Início';
}
$endLabel = $langs->transnoentities('EndDate');
if (!$endLabel || $endLabel === 'EndDate') {
	$endLabel = 'Data Fim';
}
$durationLabel = $langs->transnoentities('VacationMonthlyWeekdays');
$totalLabel = $langs->transnoentities('VacationMonthlyCalendarDays');

if ($report['invalid_records']) {
	$pdf->MultiCell(0, 6, $langs->transnoentities('VacationMonthlyInvalid', $report['invalid_records']));
}
foreach ($report['employees'] as $employee) {
	$records = $employee['periods'];
	$printedEmployees++;
	$header = $employee['name'] . ' - ' . KreaFlowVacationReport::number($employee['scheduled']) . ' ' . $totalLabel
		. ' (' . KreaFlowVacationReport::number($employee['weekdays']) . ' ' . $durationLabel . ')';
	$pdf->SetFont('', 'B', 11);
	$pdf->MultiCell(0, 6, $header, 0, 'L');

	$pdf->SetFont('', '', 9);
	$table = '<table border="1" cellpadding="4" cellspacing="0" width="100%">';
	$table .= '<tr style="font-weight:bold;text-align:center;background-color:#efefef;">';
	$table .= '<th width="25%">' . dol_escape_htmltag($startLabel) . '</th>';
	$table .= '<th width="25%">' . dol_escape_htmltag($endLabel) . '</th>';
	$table .= '<th width="25%">' . dol_escape_htmltag($durationLabel) . '</th>';
	$table .= '<th width="25%">' . dol_escape_htmltag($totalLabel) . '</th>';
	$table .= '</tr>';
	foreach ($records as $record) {
		$table .= '<tr>';
		$table .= '<td>' . dol_escape_htmltag((new DateTimeImmutable($record['start']))->format('d/m/Y')) . '</td>';
		$table .= '<td>' . dol_escape_htmltag((new DateTimeImmutable($record['end']))->format('d/m/Y')) . '</td>';
		$table .= '<td>' . dol_escape_htmltag(KreaFlowVacationReport::number($record['weekdays'])) . '</td>';
		$table .= '<td>' . dol_escape_htmltag(KreaFlowVacationReport::number($record['calendar_days'])) . '</td>';
		$table .= '</tr>';
	}
	$table .= '</table>';
	$pdf->writeHTML($table, true, false, true, false);
	$pdf->Ln(3);
}

if ($printedEmployees === 0) {
	$pdf->SetFont('', '', 10);
	$pdf->Cell(0, 6, $noDataLabel, 0, 1, 'C');
}

$fileName = 'vacations_' . $selectedYear . '.pdf';
$pdf->Output($fileName, 'I');
exit;
