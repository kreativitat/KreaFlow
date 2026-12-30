<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__ . '/KreaFlowVacationReport.class.php';

/** Read-only month/employee/period view of the existing vacation ledger. */
class KreaFlowMonthlyVacationReport
{
    /** @return bool Whether the current internal user may read this report. */
    public static function canRead($conf, $user)
    {
        return !empty($conf->dolizsynch->enabled) && empty($user->socid)
            && (!empty($user->rights->dolizsynch->shift->schedule_vacations_view)
                || !empty($user->rights->dolizsynch->vacations_monthly->read));
    }

    /** @return bool Whether native vacation editing links may be offered in this report. */
    public static function canEdit($conf, $user)
    {
        return self::canRead($conf, $user)
            && !empty($user->rights->dolizsynch->shift->write)
            && !empty($user->rights->dolizsynch->vacations_monthly->write);
    }

    /** @return array<object> Query errors must not appear as an empty report. */
    private static function rows($db, $sql)
    {
        $result = $db->query($sql);
        if (!$result) {
            throw new RuntimeException('Unable to read monthly vacation source');
        }
        $rows = array();
        while ($row = $db->fetch_object($result)) {
            $rows[] = $row;
        }
        $db->free($result);
        return $rows;
    }

    /** @return array<string,mixed> Company-scoped report and available years. */
    public static function load($db, $conf, $user, $year)
    {
        if (!self::canRead($conf, $user)) {
            throw new RuntimeException('Monthly vacation report access denied');
        }
        return self::loadPeriods($db, $conf, $year, false);
    }

    /** Annual screen and PDF require the annual permission even for monthly readers. */
    public static function loadAnnual($db, $conf, $user, $year)
    {
        if (!KreaFlowVacationReport::canRead($conf, $user)) {
            throw new RuntimeException('Annual vacation report access denied');
        }
        return self::loadPeriods($db, $conf, $year, true);
    }

    /**
     * Sort displayed periods within each employee for the annual page and PDF.
     * @param array<string,mixed> $report Annual projection
     * @param string $column Requested zero-based column
     * @param string $direction Requested order
     * @return array{int,string} Effective column and direction
     */
    public static function sortAnnualPeriods(array &$report, string $column, string $direction): array
    {
        $fields = ['id', 'start', 'end', 'weekdays', 'calendar_days'];
        if (!isset($fields[$column])) {
            $column = '1';
            $direction = 'desc';
        }
        $field = $fields[$column];
        $order = $direction === 'asc' ? 1 : -1;
        foreach ($report['employees'] as &$employee) {
            usort($employee['periods'], static function (array $a, array $b) use ($field, $order): int {
                return $order * ($a[$field] <=> $b[$field]) ?: ($a['id'] <=> $b['id']);
            });
        }
        unset($employee);
        return [(int) $column, $order === 1 ? 'asc' : 'desc'];
    }

    private static function loadPeriods($db, $conf, $year, $annual)
    {
        if ($year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Invalid report year');
        }
        $entity = (int) $conf->entity;
        // Match the annual period report's configured active vacation types.
        $types = self::rows($db, 'SELECT rowid, code, label FROM ' . MAIN_DB_PREFIX . 'c_holiday_types'
            . ' WHERE active = 1 AND entity IN (0, ' . $entity . ')');
        $typeIds = KreaFlowVacationReport::vacationTypeIds($types);
        // Historical employees remain included through their scoped leave, as on the annual report.
        $sqlSource = ' FROM ' . MAIN_DB_PREFIX . 'dolizsynch_leave l'
            . ' INNER JOIN ' . MAIN_DB_PREFIX . 'user u ON u.rowid = l.fk_user'
            . ' WHERE (l.entity IS NULL OR l.entity IN (0, ' . $entity . '))'
            . ' AND l.fk_type IN (' . implode(',', $typeIds ?: array(-1)) . ')';
        $bounds = self::rows($db, 'SELECT MIN(l.date_start) first_date, MAX(l.date_end) last_date' . $sqlSource);
        $records = self::rows($db, 'SELECT l.rowid, l.fk_user, l.date_start, l.date_end, l.halfday,'
            . ' l.minutes_total, l.day_change_hour, u.firstname, u.lastname, u.ref_employee' . $sqlSource
            . " AND l.date_end >= '" . $db->escape(sprintf('%04d-12-31 00:00:00', $year - 1)) . "'"
            . " AND l.date_start < '" . $db->escape(sprintf('%04d-01-02 00:00:00', $year + 1)) . "'"
            . ' ORDER BY u.firstname, u.lastname, u.rowid, l.date_start, l.rowid');
        $hours = (float) getDolGlobalString('DOLIZSYNCH_SHIFT_MAX_HOURS', '8');
        $dayMinutes = max(1, ($hours > 0 ? $hours : 8) * 60);
        if ($annual) {
            $employees = array();
            foreach ($records as $record) {
                $id = (int) $record->fk_user;
                $employees[$id] = (object) array('rowid' => $id, 'firstname' => $record->firstname,
                    'lastname' => $record->lastname, 'ref_employee' => $record->ref_employee);
            }
            ksort($employees, SORT_NUMERIC);
            $report = KreaFlowVacationReport::project($year, $employees, $records, array(),
                sprintf('%04d-01-01', $year), $dayMinutes);
            $report = KreaFlowVacationReport::withoutEmptyEmployees($report);
        } else {
            $report = self::project($year, $records, $dayMinutes);
        }
        $todayYear = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y');
        $report['years'] = self::availableYears($todayYear, (int) $year, $bounds);
        $report['has_vacation_type'] = (bool) $typeIds;
        return $report;
    }

    /** Planning for next year must work before the first booking is entered. */
    private static function availableYears($todayYear, $selectedYear, array $bounds)
    {
        $years = array($todayYear, min(2100, $todayYear + 1), $selectedYear);
        if (!empty($bounds[0]->first_date) && !empty($bounds[0]->last_date)) {
            $firstYear = max(2000, (int) substr($bounds[0]->first_date, 0, 4));
            $lastYear = min(2100, (int) substr($bounds[0]->last_date, 0, 4));
            if ($firstYear <= $lastYear) {
                $years = array_merge($years, range($firstYear, $lastYear));
            }
        }
        $years = array_values(array_unique($years));
        rsort($years, SORT_NUMERIC);
        return $years;
    }

    /**
     * Split each source period by its effective operational dates; retain LV references.
     * @param int $year Selected calendar year.
     * @param array<object> $records Joined leave/employee source rows.
     * @param float $dayMinutes Configured minutes in a working day.
     * @return array<string,mixed> Twelve ordered months, their employees and clipped source periods.
     */
    public static function project($year, array $records, $dayMinutes = 480)
    {
        $months = array_fill(1, 12, array());
        $invalid = 0;
        foreach ($records as $record) {
            $id = (int) $record->fk_user;
            $employee = (object) array('rowid' => $id, 'firstname' => $record->firstname,
                'lastname' => $record->lastname, 'ref_employee' => $record->ref_employee);
            $projection = KreaFlowVacationReport::project($year, array($employee), array($record), array(),
                sprintf('%04d-01-01', $year), $dayMinutes);
            $invalid += $projection['invalid_records'];
            $daysByMonth = array();
            foreach ($projection['employees'][$id]['days'] as $date => $weight) {
                $month = (int) substr($date, 5, 2);
                $daysByMonth[$month][$date] = $weight;
            }
            foreach ($daysByMonth as $month => $days) {
                if (!isset($months[$month][$id])) {
                    $months[$month][$id] = array('id' => $id, 'name' => $projection['employees'][$id]['name'],
                        'days' => array(), 'periods' => array(), 'calendar_days' => 0, 'weekdays' => 0);
                }
                $dates = array_keys($days);
                $months[$month][$id]['periods'][] = array('id' => (int) $record->rowid,
                    'start' => $dates[0], 'end' => $dates[count($dates) - 1],
                    'calendar_days' => array_sum($days), 'weekdays' => KreaFlowVacationReport::weekdays($days));
                foreach ($days as $date => $weight) {
                    $previous = $months[$month][$id]['days'][$date] ?? 0;
                    $months[$month][$id]['days'][$date] = min(1, $previous + $weight);
                }
            }
        }
        foreach ($months as &$employees) {
            foreach ($employees as &$employee) {
                $employee['calendar_days'] = array_sum($employee['days']);
                $employee['weekdays'] = KreaFlowVacationReport::weekdays($employee['days']);
            }
            unset($employee);
        }
        unset($employees);
        return array('year' => (int) $year, 'months' => $months, 'invalid_records' => $invalid);
    }
}
