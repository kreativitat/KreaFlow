<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Exercise the installed native picker and request helpers without a database or session.
define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT') ?: dirname(__DIR__, 3));
define('DOL_URL_ROOT', '');
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once __DIR__ . '/../lib/leave_card.lib.php';

date_default_timezone_set('Europe/Lisbon');
$conf = (object) array('global' => (object) array(), 'theme' => 'eldy', 'tzuserinputkey' => 'tzserver', 'tzuseroutputkey' => 'tzserver');
$user = (object) array('conf' => (object) array());
$langs = new class {
	public $defaultlang = 'pt_PT';
	public function trans($key)
	{
		return array('FormatDateShortInput' => '%d/%m/%Y', 'FormatDateShortJavaInput' => 'dd/MM/yyyy',
			'FormatDateShortJQueryInput' => 'dd/mm/yy')[$key] ?? $key;
	}
	public function transnoentitiesnoconv($key) { return $this->trans($key); }
};
$form = new Form(null);

function checkLeaveCard($condition, $case)
{
	if (!$condition) {
		throw new RuntimeException($case);
	}
}

foreach (array('titlefieldcreate', 'titlefield') as $titleClass) {
	foreach (array(1, 0) as $ajax) {
		$conf->use_javascript_ajax = $ajax;
		$rendered = kreaflow_leave_card_date_rows($form, $langs, strtotime('2026-04-04'), strtotime('2026-04-07'), $titleClass);
		foreach (array('date_start', 'date_end') as $prefix) {
			foreach (array('day', 'month', 'year') as $field) {
				foreach (array('name', 'id') as $attribute) {
					$token = $attribute . '="' . $prefix . $field . '"';
					checkLeaveCard(substr_count($rendered, $token) === 1, "Expected exactly one $token for $titleClass");
				}
			}
		}
	}
}

// A stale hidden end date and time controls from another mode must have no influence.
$fields = array('date_startyear' => '2027', 'date_startmonth' => '02', 'date_startday' => '27',
	'date_endyear' => '2027', 'date_endmonth' => '03', 'date_endday' => '01',
	'date_starthour' => '14', 'date_startmin' => '15', 'date_endhour' => '15', 'date_endmin' => '45', 'minutes_total' => '90');
$_GET = array('date_startday' => '11');
foreach (array('add', 'update') as $action) {
	foreach (array(
		0 => array('2027-02-27 03:00', '2027-03-02 03:00', 0),
		1 => array('2027-02-27 03:00', '2027-02-28 03:00', 0),
		2 => array('2027-02-27 14:15', '2027-02-27 15:45', 0),
		3 => array('2027-02-27 03:00', '2027-02-27 04:30', 90),
	) as $mode => $expected) {
		$_POST = $fields;
		$leave = (object) array('date_start' => $action === 'update' ? strtotime('2026-04-04') : null,
			'date_end' => $action === 'update' ? strtotime('2026-04-07') : null, 'halfday' => 0);
		checkLeaveCard(kreaflow_leave_card_apply_period($leave, $mode, 3) === '', "$action failed for mode $mode");
		$actual = array(date('Y-m-d H:i', $leave->date_start), date('Y-m-d H:i', $leave->date_end), $leave->minutes_total);
		checkLeaveCard($actual === $expected, "$action mode $mode: " . json_encode($actual));
	}
}

foreach (array('2026-03-28', '2026-10-24', '2028-02-29', '2026-12-31') as $day) {
	foreach (array(0, 3) as $cutoff) {
		list($year, $month, $date) = explode('-', $day);
		$_POST = array();
		foreach (array('date_start', 'date_end') as $prefix) {
			$_POST[$prefix . 'year'] = $year;
			$_POST[$prefix . 'month'] = $month;
			$_POST[$prefix . 'day'] = $date;
		}
		checkLeaveCard(kreaflow_leave_card_apply_period($leave, 0, $cutoff) === '', "Single day $day");
		$last = kreaflow_leave_card_last_day($leave->date_start, $leave->date_end, $cutoff);
		checkLeaveCard(date('Y-m-d', $last) === $day && date('Y-m-d H:i', $leave->date_end) ===
			date('Y-m-d', strtotime($day . ' +1 day')) . sprintf(' %02d:00', $cutoff), "Round trip $day at $cutoff");
	}
}

$_POST = $fields;
$legacy = (object) array('date_start' => strtotime('2027-02-27'), 'date_end' => strtotime('2027-03-01'), 'halfday' => 0);
checkLeaveCard(kreaflow_leave_card_apply_period($legacy, 0, 3) === '' && $legacy->date_start === strtotime('2027-02-27')
	&& $legacy->date_end === strtotime('2027-03-01'), 'Unchanged legacy dates must keep midnight boundaries');
foreach (array('', '29') as $invalidDay) {
	$_POST['date_startday'] = $invalidDay;
	checkLeaveCard(kreaflow_leave_card_apply_period($legacy, 0, 3) === 'ErrorWrongDate', 'Missing or invalid start accepted');
}
$_POST = array('date_endyear' => '2026') + $fields;
checkLeaveCard(kreaflow_leave_card_apply_period($leave, 0, 3) === 'ErrorEndDateCP', 'Reversed dates accepted');
checkLeaveCard(date('Y-m-d', $leave->date_start) === '2027-02-27', 'Validation discarded the selected start');
$_POST = array('date_endhour' => '13') + $fields;
checkLeaveCard(kreaflow_leave_card_apply_period($leave, 2, 3) === 'ErrorEndTimeMustBeGreaterThanStartTime', 'Reversed times accepted');
$_POST = array('minutes_total' => '1440') + $fields;
checkLeaveCard(kreaflow_leave_card_apply_period($leave, 3, 3) === 'ErrorPartialLeaveSameDay', 'Cross-day duration accepted');
// The text box and native hidden components must agree for both create and edit.
$conf->use_javascript_ajax = 1;
foreach (array('add', 'update') as $action) {
    $record = (object) array('halfday'=>0, 'date_start'=>null, 'date_end'=>null);
    if ($action === 'update') {
        $record->date_start = strtotime('2032-04-04 03:00:00');
        $record->date_end = strtotime('2032-04-09 03:00:00');
    }
    $_POST = array('action'=>$action, 'date_start'=>'27/02/2027', 'date_end'=>'01/03/2027') + $fields;
    checkLeaveCard(kreaflow_leave_card_apply_period($record, 0, 3) === '', 'Consistent cross-month selection');
    checkLeaveCard(date('Y-m-d', kreaflow_leave_card_last_day($record->date_start, $record->date_end, 3)) === '2027-03-01', 'Inclusive end');
    $_POST['date_endmonth'] = '12';
    checkLeaveCard(kreaflow_leave_card_apply_period($record, 0, 3) === 'LeaveDateMismatch' && !$record->date_end, 'Stale end month');
    $_POST['date_endmonth'] = '03';
    $_POST['date_start'] = '2027-02-26';
    checkLeaveCard(kreaflow_leave_card_apply_period($record, 0, 3) === 'LeaveDateMismatch' && !$record->date_start, 'Stale start');
    $_POST['date_start'] = '2027-02-27';
    unset($_POST['date_end']);
    checkLeaveCard(kreaflow_leave_card_apply_period($record, 0, 3) === 'LeaveDateMismatch', 'Missing visible end');
    checkLeaveCard(kreaflow_leave_card_apply_period($record, 1, 3) === '', 'Half-days need only the start');
    $_POST['minutes_total'] = '0';
    checkLeaveCard(kreaflow_leave_card_apply_period($record, 3, 3) === 'LeaveInvalidPeriod', 'Zero duration');
}

echo "Leave card picker, create, update and validation checks passed.\n";
