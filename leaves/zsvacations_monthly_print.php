<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
define('NOTOKENRENEWAL', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIREAJAX', 1);
require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
require_once __DIR__ . '/../class/KreaFlowMonthlyVacationPdf.class.php';

$langs->loadLangs(array('main', 'users', 'dolizsynch@kreaflow', 'vacation_monthly@kreaflow'));
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
if (!KreaFlowMonthlyVacationReport::canRead($conf, $user)) {
    accessforbidden();
}
$selectedYear = (int) GETPOST('year', 'int');
if (!$selectedYear) {
    $selectedYear = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y');
}
if ($selectedYear < 2000 || $selectedYear > 2100) {
    http_response_code(400);
    print dol_escape_htmltag($langs->trans('ErrorBadParameters'));
    exit;
}
$orderJson = GETPOST('row_order', 'restricthtml');
// Keep exceptionally large reports printable without decoding unbounded request data.
$rowOrder = strlen($orderJson) <= 1048576 ? ($orderJson === '' ? array() : json_decode($orderJson, true, 4)) : array();
if (!is_array($rowOrder) || count($rowOrder) > 12) {
    http_response_code(400);
    print dol_escape_htmltag($langs->trans('ErrorBadParameters'));
    exit;
}
try {
    $report = KreaFlowMonthlyVacationReport::load($db, $conf, $user, $selectedYear);
    $bytes = KreaFlowMonthlyVacationPdf::render($report, $mysoc->name, $langs, $rowOrder);
} catch (Throwable $error) {
    dol_syslog('KreaFlow monthly vacation PDF: ' . $error->getMessage(), LOG_ERR);
    http_response_code(500);
    print dol_escape_htmltag($langs->trans('VacationMonthlyReadError'));
    exit;
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="vacations_monthly_' . $selectedYear . '.pdf"');
header('Content-Length: ' . strlen($bytes));
print $bytes;
$db->close();
