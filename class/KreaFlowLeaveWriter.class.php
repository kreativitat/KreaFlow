<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__ . '/../lib/shiftplanner.lib.php';

/** Shared persistence for the leave card, planner and shift conversions. */
final class KreaFlowLeaveWriter
{
    private static function query($db, $sql)
    {
        $result = $db->query($sql);
        if (!$result) {
            throw new RuntimeException('Leave query failed');
        }
        return $result;
    }

    private static function rows($db, $sql)
    {
        $result = self::query($db, $sql);
        $rows = array();
        while ($row = $db->fetch_object($result)) {
            $rows[] = $row;
        }
        $db->free($result);
        return $rows;
    }

    /** Normalize older inclusive date-only cards and modern exclusive end boundaries. */
    private static function interval($row)
    {
        $start = shiftplanner_parse_wall_clock_datetime($row->date_start);
        $end = shiftplanner_parse_wall_clock_datetime($row->date_end);
        $cutoff = (int) ($row->day_change_hour ?? shiftplanner_get_day_change_hour());
        $mode = (int) $row->halfday;
        if (!$start || !$end || $end < $start || $mode < 0 || $mode > 3) {
            throw new DomainException('LeaveInvalidPeriod', 400);
        }
        if ($mode <= 1 && $start->format('H:i:s') === '00:00:00' && $end->format('H:i:s') === '00:00:00'
            && ($cutoff > 0 || $start == $end)) {
            $start = $start->setTime($cutoff, 0);
            $end = $end->modify('+1 day')->setTime($cutoff, 0);
        }
        if ($end <= $start) {
            throw new DomainException('LeaveInvalidPeriod', 400);
        }
        // Untimed partial absences have no distinct clock slot to disambiguate a retry.
        if ($mode === 1 || $mode === 3) {
            $end = $start->modify('+1 day');
        }
        return array($start, $end);
    }

    private static function checkVacation($db, $entity, $data, $id, $current)
    {
        require_once __DIR__ . '/KreaFlowVacationReport.class.php';
        $types = self::rows($db, 'SELECT rowid, code, label, active FROM ' . MAIN_DB_PREFIX
            . 'c_holiday_types WHERE entity IN (0,' . $entity . ')');
        $active = array_filter($types, static function ($type) { return !empty($type->active); });
        $typeId = (int) $data['fk_type'];
        if (!in_array($typeId, array_column($active, 'rowid')) && (!$current || (int) $current->fk_type !== $typeId)) {
            throw new DomainException('LeaveInvalidScope', 403);
        }
        $ids = array_unique(array_merge(KreaFlowVacationReport::vacationTypeIds($active),
            KreaFlowVacationReport::vacationTypeIds($types)));
        if (!in_array($typeId, $ids, true)) {
            return;
        }
        list($start, $end) = self::interval((object) $data);
        // Include the last day of legacy midnight rows and partial-day records.
        $sql = 'SELECT rowid, date_start, date_end, halfday, day_change_hour FROM ' . MAIN_DB_PREFIX . 'dolizsynch_leave'
            . ' WHERE fk_user = ' . (int) $data['fk_user'] . ' AND (entity IS NULL OR entity IN (0,' . $entity . '))'
            . ' AND fk_type IN (' . implode(',', $ids) . ') AND rowid <> ' . $id
            . " AND date_end >= '" . $start->modify('-1 day')->format('Y-m-d') . " 00:00:00'"
            . " AND date_start < '" . $end->modify('+1 day')->format('Y-m-d') . " 00:00:00'"
            . ' ORDER BY rowid FOR UPDATE';
        foreach (self::rows($db, $sql) as $other) {
            list($from, $until) = self::interval($other);
            if ($start < $until && $from < $end) {
                throw new DomainException('LeaveVacationOverlap:' . (int) $other->rowid, 409);
            }
        }
    }

    public static function message(Throwable $error)
    {
        global $langs;
        $langs->load('leave_validation@kreaflow');
        if ($error instanceof DomainException) {
            $parts = explode(':', $error->getMessage(), 2);
            return $langs->transnoentities($parts[0], (int) ($parts[1] ?? 0));
        }
        dol_syslog(__METHOD__ . ' failed to save leave', LOG_ERR);
        return $langs->transnoentities('LeaveSaveFailed');
    }

    /** Lock even when no leave exists yet. Locking reads see a concurrent winner after waiting. */
    public static function save($db, $user, array $data, $id = 0, $shift = null)
    {
        global $conf;
        $entity = (int) $conf->entity;
        $employee = (int) $data['fk_user'];
        $id = (int) $id;
        if ($entity <= 0 || $employee <= 0 || empty($user->id) || !empty($user->socid)
            || empty($user->rights->dolizsynch->shift->write) || ($shift && (empty($user->rights->dolizsynch->shift->delete) || $id))) {
            throw new DomainException('LeaveInvalidScope', 403);
        }
        $table = MAIN_DB_PREFIX . 'dolizsynch_leave';
        $nested = !empty($db->transaction_opened);
        if ($nested) {
            self::query($db, 'SAVEPOINT kf_leave_write');
        } elseif (!$db->begin()) {
            throw new RuntimeException('Leave transaction failed');
        }
        try {
            $employeeLock = self::rows($db, 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'user WHERE rowid = ' . $employee . ' FOR UPDATE');
            $current = null;
            if ($id) {
                $current = self::rows($db, 'SELECT fk_user, fk_type FROM ' . $table
                    . ' WHERE entity = ' . $entity . ' AND rowid = ' . $id . ' FOR UPDATE')[0] ?? null;
                if (!$current) {
                    throw new DomainException('LeaveInvalidScope', 403);
                }
            }
            if (!$employeeLock || ((!$current || (int) $current->fk_user !== $employee)
                && !self::rows($db, 'SELECT fk_user FROM ' . MAIN_DB_PREFIX . 'usergroup_user WHERE fk_user = '
                    . $employee . ' AND entity = ' . $entity . ' LIMIT 1'))) {
                throw new DomainException('LeaveInvalidScope', 403);
            }
            self::checkVacation($db, $entity, $data, $id, $current);
            $fields = array(
                'fk_user' => $employee, 'fk_type' => (int) $data['fk_type'],
                'date_start' => "'" . $db->escape($data['date_start']) . "'",
                'date_end' => "'" . $db->escape($data['date_end']) . "'",
                'halfday' => (int) $data['halfday'], 'minutes_total' => (int) $data['minutes_total'],
                'description' => $data['description'] !== '' ? "'" . $db->escape($data['description']) . "'" : 'NULL',
                'day_change_hour' => (int) $data['day_change_hour'], 'fk_user_modif' => (int) $user->id,
            );
            if ($id) {
                $set = array();
                foreach ($fields as $key => $value) {
                    $set[] = $key . '=' . $value;
                }
                self::query($db, 'UPDATE ' . $table . ' SET ' . implode(',', $set)
                    . ' WHERE entity = ' . $entity . ' AND rowid = ' . $id);
            } else {
                $fields['entity'] = $entity;
                $fields['created_by'] = (int) $user->id;
                self::query($db, 'INSERT INTO ' . $table . ' (' . implode(',', array_keys($fields))
                    . ') VALUES (' . implode(',', $fields) . ')');
                $id = (int) $db->last_insert_id($table, 'rowid');
                if ($id <= 0) {
                    throw new RuntimeException('Missing leave ID');
                }
            }
            if ($shift) {
                $deleted = self::query($db, 'DELETE FROM ' . MAIN_DB_PREFIX . 'dolizsynch_shift WHERE entity = ' . $entity
                    . ' AND rowid = ' . (int) $shift->rowid . ' AND fk_user = ' . $employee
                    . " AND date_start = '" . $db->escape($shift->date_start) . "' AND date_end = '" . $db->escape($shift->date_end) . "'");
                if ((int) $db->affected_rows($deleted) !== 1) {
                    throw new DomainException('LeaveShiftChanged', 409);
                }
            }
            if ($nested) {
                self::query($db, 'RELEASE SAVEPOINT kf_leave_write');
            } elseif (!$db->commit()) {
                throw new RuntimeException('Leave commit failed');
            }
            return $id;
        } catch (Throwable $e) {
            if ($nested) {
                self::query($db, 'ROLLBACK TO SAVEPOINT kf_leave_write');
                self::query($db, 'RELEASE SAVEPOINT kf_leave_write');
            } else {
                $db->rollback();
            }
            throw $e;
        }
    }
}
