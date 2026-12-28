<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require __DIR__ . '/run_vacation_report_tests.php';
require_once __DIR__ . '/../lib/vacation_report_xlsx.lib.php';
if (!function_exists('dol_strlen')) {
    function dol_strlen($text) { return mb_strlen($text); }
}

$report = $project(array(
    $make('2026-04-25 03:00:00', '2026-04-26 03:00:00', 1),
    $make('2026-05-04 03:00:00', '2026-05-05 03:00:00'),
));
$report['holidays'] = array('2026-04-25' => '=Synthetic holiday', '2026-04-03' => 'Good Friday');
$book = kreaflow_vacation_report_workbook($report, 4, 'Synthetic company', $months, $langs);
$sheet = $book->getSheet(1);
checkVacation($book->getSheetCount() === 2, 'Selected month only plus annual summary');
checkVacation($sheet->getCell('AA5')->getValue() === "25*\nShortSaturday", 'Saturday holiday header marker');
checkVacation($sheet->getStyle('AA5')->getFill()->getStartColor()->getRGB() === 'FFF0CD', 'Holiday header amber');
checkVacation($sheet->getStyle('E6')->getFill()->getStartColor()->getRGB() === 'FFF0CD', 'Unbooked holiday column amber');
checkVacation($sheet->getCell('AA6')->getValue() === 0.5 && $sheet->getCell('AA6')->getDataType() === 'n', 'Fractional leave stays numeric');
checkVacation($sheet->getStyle('AA6')->getFill()->getStartColor()->getRGB() === 'D3EEE0', 'Booked holiday stays green');
checkVacation($sheet->getStyle('AA6')->getBorders()->getBottom()->getColor()->getRGB() === 'A97713', 'Holiday and leave overlap marker');
checkVacation($sheet->getComment('AA5')->getText()->getPlainText() === '=Synthetic holiday', 'Holiday name in date comment');
checkVacation($sheet->getCell('AG6')->getValue() === 0.5 && $book->getSheet(0)->getCell('O6')->getValue() === 1.5, 'Month and annual totals unchanged');
checkVacation($sheet->getCell('A4')->getValue() === 'VacationMapPublicHoliday: 3* · Good Friday · 25* · =Synthetic holiday', 'Visible holiday key sorted by date');
checkVacation($sheet->getCell('A4')->getDataType() === 's', 'Holiday key is literal text');
checkVacation($sheet->getPageSetup()->getRowsToRepeatAtTop() === array(1, 5), 'Holiday key repeats on printed sheets');

$all = kreaflow_vacation_report_workbook($report, 0, 'Synthetic company', $months, $langs);
checkVacation($all->getSheetCount() === 3 && $all->getSheet(2)->getCell('A4')->getValue() === null, 'No-holiday month has no invented holiday key');
$empty = kreaflow_vacation_report_workbook($report, 6, 'Synthetic company', $months, $langs);
checkVacation($empty->getSheetCount() === 1, 'Empty selected month remains omitted');

// Test the real bundled XLSX writer and reader against synthetic data only.
$path = tempnam(sys_get_temp_dir(), 'kf-vacation-xlsx-');
try {
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
    $loaded = (new PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
    $savedSheet = $loaded->getSheet(1);
    checkVacation($savedSheet->getCell('AA6')->getValue() === 0.5, 'Serialized leave value preserved');
    checkVacation($savedSheet->getCell('A4')->getValue() === $sheet->getCell('A4')->getValue(), 'Serialized holiday names preserved');
    checkVacation($savedSheet->getCell('A4')->getDataType() === 's', 'Serialized key cannot become a formula');
    checkVacation($savedSheet->getComment('AA5')->getText()->getPlainText() === '=Synthetic holiday', 'Serialized holiday comment preserved');
    checkVacation($savedSheet->getStyle('AA5')->getFill()->getStartColor()->getRGB() === 'FFF0CD', 'Serialized holiday highlight preserved');
} finally {
    unlink($path);
}
print "Vacation Excel holiday regression checks passed\n";
