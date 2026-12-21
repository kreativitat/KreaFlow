<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__ . '/shiftplanner.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

/**
 * Resolve stored wall-clock times to inclusive UTC calendar dates for Dolibarr.
 * The planner stores an exclusive end. The standalone card can also save
 * inclusive date-only values, as in KreaFlowVacationReport::project().
 *
 * @return array{start:int,end:int,days:float,working:float}|null
 */
function kreaflow_leave_list_period($row, $dayMinutes)
{
	$start = shiftplanner_parse_wall_clock_datetime($row->date_start);
	$end = shiftplanner_parse_wall_clock_datetime($row->date_end);
	$mode = (int) $row->halfday;
	if (!$start || !$end || $end < $start || $mode < 0 || $mode > 3) {
		return null;
	}

	$cutoff = isset($row->day_change_hour) ? (int) $row->day_change_hour : shiftplanner_get_day_change_hour();
	$dateOnly = $mode <= 1 && $start->format('H:i:s') === '00:00:00' && $end->format('H:i:s') === '00:00:00'
		&& ($cutoff > 0 || $start == $end);
	if ($dateOnly) {
		$first = $start->getTimestamp();
		$last = $end->getTimestamp();
	} else {
		// Stored boundaries already start at the cutoff. Keep wall-clock arithmetic in UTC.
		if ($end <= $start || $cutoff < 0 || $cutoff > 23) {
			return null;
		}
		$first = $start->modify("-$cutoff hours")->setTime(0, 0)->getTimestamp();
		$last = $end->modify("-$cutoff hours -1 second")->setTime(0, 0)->getTimestamp();
	}

	// KreaFlow's hour/minute modes are not Dolibarr half-day flags.
	if ($mode === 2 || $mode === 3) {
		$minutes = $mode === 3 ? (int) $row->minutes_total : ($end->getTimestamp() - $start->getTimestamp()) / 60;
		if ($minutes <= 0) {
			return null;
		}
		$days = $working = min(1, $minutes / $dayMinutes);
	} else {
		// Count Monday to Friday regardless of opening hours. Dolibarr also excludes
		// public holidays and counts a holiday on a weekend only once.
		$calendarDays = num_between_day($first, $last, 1);
		$nonWorking = num_public_holiday($first, $last, '', 1, 1, 1, 0, 0);
		if (!is_numeric($nonWorking)) {
			return null;
		}
		$days = $mode === 1 ? 0.5 : $calendarDays;
		$working = min($days, $calendarDays - $nonWorking);
	}

	return array('start' => $first, 'end' => $last, 'days' => round($days, 2), 'working' => round($working, 2));
}
