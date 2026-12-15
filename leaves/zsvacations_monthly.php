<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require '../../../main.inc.php';
require_once __DIR__ . '/../class/KreaFlowMonthlyVacationReport.class.php';

$langs->loadLangs(array('main', 'users', 'dolizsynch@kreaflow', 'vacation_monthly@kreaflow'));
if (!KreaFlowMonthlyVacationReport::canRead($conf, $user)) {
    accessforbidden();
}
$selectedYear = (int) GETPOST('year', 'int');
if (!$selectedYear) {
    $selectedYear = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y');
}
if ($selectedYear < 2000 || $selectedYear > 2100) {
    accessforbidden('Invalid year');
}
$report = null;
try {
    $report = KreaFlowMonthlyVacationReport::load($db, $conf, $user, $selectedYear);
} catch (RuntimeException $error) {
    dol_syslog('KreaFlow monthly vacation report: ' . $error->getMessage(), LOG_ERR);
    http_response_code(500);
    setEventMessages($langs->trans('VacationMonthlyReadError'), null, 'errors');
}
$pageTitle = $langs->trans('VacationMonthlyTitle', $selectedYear);
$styles = '/kreaflow/css/vacation_monthly.css?v=' . filemtime(__DIR__ . '/../css/vacation_monthly.css');
$script = '/kreaflow/scripts/vacation_monthly.js?v=' . filemtime(__DIR__ . '/../scripts/vacation_monthly.js');
llxHeader('', $pageTitle, '', '', 0, 0, array($script), array($styles));
require __DIR__ . '/../tpl/vacation_monthly.tpl.php';
llxFooter();
$db->close();
