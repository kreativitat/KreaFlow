<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Exercise Dolibarr's real date helpers without bootstrapping a database or session.
define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT') ?: dirname(__DIR__, 3));
require_once __DIR__ . '/../lib/leave_list.lib.php';

function dol_syslog() {}
function getDolGlobalInt($key, $default = 0) {
	global $conf;
	return (int) ($conf->global->$key ?? $default);
}
$mysoc = (object) array('country_code' => 999);
$conf = (object) array(
	'global' => (object) array('ZS_PUNCH_DAY_CHANGE_HOUR' => 3),
	'cache' => array('arrayOfActivePublicHolidays_999' => array(
		array('dayrule' => 'date', 'year' => 2026, 'month' => 4, 'day' => 1),
		array('dayrule' => 'date', 'year' => 2026, 'month' => 3, 'day' => 28),
	)),
);

function checkListPeriod($start, $end, $mode, $minutes, $cutoff, $expected)
{
	$row = (object) array('date_start' => $start, 'date_end' => $end, 'halfday' => $mode,
		'minutes_total' => $minutes, 'day_change_hour' => $cutoff);
	$result = kreaflow_leave_list_period($row, 480);
	$actual = $result ? array(gmdate('Y-m-d H:i:s', $result['start']), gmdate('Y-m-d H:i:s', $result['end']),
		$result['days'], $result['working']) : null;
	if ($actual !== $expected) {
		throw new RuntimeException(date_default_timezone_get() . " $start to $end: " . json_encode($actual));
	}
}

foreach (array('Europe/Lisbon', 'America/New_York', 'UTC') as $timezone) {
	date_default_timezone_set($timezone);
	// A business open seven days a week still reports Monday to Friday on the leave list.
	$conf->global->MAIN_NON_WORKING_DAYS_INCLUDE_SATURDAY = 0;
	$conf->global->MAIN_NON_WORKING_DAYS_INCLUDE_SUNDAY = 0;
	checkListPeriod('2027-02-03 03:00:00', '2027-02-25 03:00:00', 0, 0, 3,
		array('2027-02-03 00:00:00', '2027-02-24 00:00:00', 22.0, 16.0));
	checkListPeriod('2027-02-03 00:00:00', '2027-02-24 00:00:00', 0, 0, 3,
		array('2027-02-03 00:00:00', '2027-02-24 00:00:00', 22.0, 16.0));
	checkListPeriod('2027-02-06 03:00:00', '2027-02-08 03:00:00', 0, 0, 3,
		array('2027-02-06 00:00:00', '2027-02-07 00:00:00', 2.0, 0.0));
	checkListPeriod('2027-02-07 03:00:00', '2027-02-08 03:00:00', 1, 0, 3,
		array('2027-02-07 00:00:00', '2027-02-07 00:00:00', 0.5, 0.0));
	unset($conf->global->MAIN_NON_WORKING_DAYS_INCLUDE_SATURDAY, $conf->global->MAIN_NON_WORKING_DAYS_INCLUDE_SUNDAY);

	checkListPeriod('2026-03-27 03:00:00', '2026-04-02 03:00:00', 0, 0, 3,
		array('2026-03-27 00:00:00', '2026-04-01 00:00:00', 6.0, 3.0));
	checkListPeriod('2026-10-24 03:00:00', '2026-10-27 03:00:00', 0, 0, null,
		array('2026-10-24 00:00:00', '2026-10-26 00:00:00', 3.0, 1.0));
	checkListPeriod('2025-12-30 00:00:00', '2026-01-03 00:00:00', 0, 0, 0,
		array('2025-12-30 00:00:00', '2026-01-02 00:00:00', 4.0, 4.0));
	checkListPeriod('2026-06-08 00:00:00', '2026-06-08 00:00:00', 1, 0, 3,
		array('2026-06-08 00:00:00', '2026-06-08 00:00:00', 0.5, 0.5));
	checkListPeriod('2026-06-08 01:00:00', '2026-06-08 03:00:00', 2, 0, 3,
		array('2026-06-07 00:00:00', '2026-06-07 00:00:00', 0.25, 0.25));
	checkListPeriod('2026-06-08 03:00:00', '2026-06-08 04:00:00', 3, 60, 3,
		array('2026-06-08 00:00:00', '2026-06-08 00:00:00', 0.13, 0.13));
	checkListPeriod('invalid', '2026-01-01 03:00:00', 0, 0, 3, null);
	checkListPeriod('2026-06-01 03:00:00', '2026-05-31 03:00:00', 0, 0, 3, null);
}
echo "Leave list date and duration checks passed.\n";
