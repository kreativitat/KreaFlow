<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Read one native selectDate value in the same wall clock used by ZSLeaves. */
function kreaflow_leave_card_timestamp($prefix, $hour, $minute = 0)
{
	$year = GETPOSTINT($prefix . 'year', 2);
	$month = GETPOSTINT($prefix . 'month', 2);
	$day = GETPOSTINT($prefix . 'day', 2);
	if (!checkdate($month, $day, $year) || $hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
		return 0;
	}

	return dol_mktime($hour, $minute, 0, $month, $day, $year, 'tzserver');
}

/** Convert the planner's exclusive day boundary back to the last selected date.
 * Older cards also stored inclusive midnight dates. See kreaflow_leave_list_period().
 */
function kreaflow_leave_card_last_day($start, $end, $cutoff)
{
	if (!$start || !$end || $end <= $start) {
		return $end;
	}
	$endTime = date('H:i:s', $end);
	if ($cutoff > 0 && date('H:i:s', $start) === '00:00:00' && $endTime === '00:00:00') {
		return $end;
	}

	return $endTime <= sprintf('%02d:00:00', $cutoff) ? dol_time_plus_duree($end, -1, 'd', 0, 'tzserver') : $end;
}

/**
 * Apply the submitted period for either save action. Only full days have a second date.
 * Return a translation key on error, retaining the submitted dates for correction.
 */
function kreaflow_leave_card_apply_period($object, $mode, $cutoff)
{
	$previousMode = (int) ($object->halfday ?? 0);
	$previousStart = $object->date_start ?? null;
	$previousEnd = $object->date_end ?? null;
	$object->halfday = $mode;
	$object->minutes_total = $mode === 3 ? max(0, GETPOSTINT('minutes_total', 2)) : 0;
	if ($mode === 2) {
		$object->date_start = kreaflow_leave_card_timestamp('date_start', GETPOSTINT('date_starthour', 2), GETPOSTINT('date_startmin', 2));
		$object->date_end = kreaflow_leave_card_timestamp('date_start', GETPOSTINT('date_endhour', 2), GETPOSTINT('date_endmin', 2));
	} else {
		$object->date_start = kreaflow_leave_card_timestamp('date_start', $cutoff);
		$object->date_end = $mode === 0 ? kreaflow_leave_card_timestamp('date_end', $cutoff) : $object->date_start;
		if ($mode === 3 && $object->date_start) {
			$object->date_end = $object->date_start + $object->minutes_total * 60;
		}
	}

	if (!$object->date_start || !$object->date_end) {
		return 'ErrorWrongDate';
	}
	if ($object->date_end < $object->date_start) {
		return $mode === 2 ? 'ErrorEndTimeMustBeGreaterThanStartTime' : 'ErrorEndDateCP';
	}
	if ($mode >= 2 && date('Y-m-d', $object->date_start) !== date('Y-m-d', $object->date_end)) {
		return 'ErrorPartialLeaveSameDay';
	}

	if ($mode <= 1) {
		// Editing only the description, employee or type must not rewrite legacy boundaries.
		if ($previousMode === $mode && $previousStart && $previousEnd
			&& date('Y-m-d', $previousStart) === date('Y-m-d', $object->date_start)
			&& date('Y-m-d', kreaflow_leave_card_last_day($previousStart, $previousEnd, $cutoff)) === date('Y-m-d', $object->date_end)) {
			$object->date_start = $previousStart;
			$object->date_end = $previousEnd;
		} else {
			$object->date_end = dol_time_plus_duree($object->date_end, 1, 'd', 0, 'tzserver');
		}
	}

	return '';
}

/** Use a single native picker per prefix, including all hidden date components. */
function kreaflow_leave_card_date_rows($form, $langs, $start, $end, $titleClass)
{
	$html = '';
	foreach (array('date_start' => $start, 'date_end' => $end) as $prefix => $value) {
		$label = $langs->trans($prefix === 'date_start' ? 'DateStart' : 'DateEnd');
		$html .= '<tr id="row_' . $prefix . '"><td class="' . $titleClass . '"><label for="' . $prefix . '">' . $label . '</label></td><td>';
		$html .= $form->selectDate($value, $prefix, 0, 0, 0, '', 1, 0, 0, '', '', '', '', 1, '', '', 'tzserver');
		$html .= '</td></tr>';
	}
	return $html;
}
