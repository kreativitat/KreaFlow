<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Isolated CI service only. Never read a Dolibarr database configuration.
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || !getenv('DOLIBARR_TEST_ROOT') || !getenv('MARIADB_PASSWORD')) {
    throw new RuntimeException('Run in the disposable GitHub Actions MariaDB job.');
}
define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT'));
define('MAIN_DB_PREFIX', 'qa_leave_');
require_once dirname(__DIR__) . '/class/KreaFlowLeaveWriter.class.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function verifyLeave($ok, $case)
{
    if (!$ok) throw new RuntimeException($case);
}

/** Minimal Dolibarr database interface with real transactions and independent InnoDB connections. */
final class LeaveDatabase
{
    public $transaction_opened = 0;
    private $connection;

    public function __construct()
    {
        $this->connection = new mysqli('127.0.0.1', 'leave_test', getenv('MARIADB_PASSWORD'), 'vacation_test', (int) getenv('LEAVE_TEST_PORT'));
        $this->connection->set_charset('utf8mb4');
        $this->query('SET SESSION innodb_lock_wait_timeout = 5');
    }

    public function begin() { $this->transaction_opened = 1; return $this->connection->begin_transaction(); }
    public function commit() { $this->transaction_opened = 0; return $this->connection->commit(); }
    public function rollback() { $this->transaction_opened = 0; return $this->connection->rollback(); }
    public function query($sql) { return $this->connection->query($sql); }
    public function escape($text) { return $this->connection->real_escape_string($text); }
    public function fetch_object($res) { return $res->fetch_object(); }
    public function free($res) { $res->free(); }
    public function affected_rows($res) { return $this->connection->affected_rows; }
    public function last_insert_id($table, $field) { return $this->connection->insert_id; }
    public function countLeaves() { return (int) $this->query('SELECT COUNT(*) FROM qa_leave_dolizsynch_leave')->fetch_row()[0]; }
}

function booking($start, $end, $employee = 71, $type = 31)
{
    return ['fk_user' => $employee, 'fk_type' => $type, 'date_start' => "$start 03:00:00",
        'date_end' => "$end 03:00:00", 'day_change_hour' => 3, 'halfday' => 0,
        'minutes_total' => 0, 'description' => 'Synthetic'];
}

function saveBooking($data, $id = 0, $shift = null)
{
    global $db, $user;
    return KreaFlowLeaveWriter::save($db, $user, $data, $id, $shift);
}

function expectDenial($code, $data, $id = 0, $shift = null)
{
    try {
        saveBooking($data, $id, $shift);
    } catch (DomainException $error) {
        verifyLeave($error->getCode() === $code, 'Unexpected denial: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Unexpected successful leave write');
}

$conf = (object) ['entity' => 9, 'global' => (object) ['ZS_PUNCH_DAY_CHANGE_HOUR' => 3]];
$user = (object) ['id' => 91, 'rights' => (object) ['dolizsynch' => (object) [
    'shift' => (object) ['write' => 1, 'delete' => 1],
]]];
$db = new LeaveDatabase();
if (($argv[1] ?? '') === 'worker') {
    // Pin a repeatable-read snapshot before the parent commits the competing save.
    $db->begin();
    $db->countLeaves();
    echo "ready\n";
    fflush(STDOUT);
    verifyLeave(fgets(STDIN) === "go\n", 'Missing race signal');
    expectDenial(409, booking($argv[2], $argv[3], 72));
    $db->commit();
    exit(0);
}

$p = MAIN_DB_PREFIX;
$db->query("CREATE TABLE {$p}user (rowid INT PRIMARY KEY, statut INT DEFAULT 1) ENGINE=InnoDB");
$db->query("INSERT INTO {$p}user (rowid) VALUES (71),(72),(73)");
$db->query("CREATE TABLE {$p}usergroup_user (entity INT, fk_user INT) ENGINE=InnoDB");
$db->query("INSERT INTO {$p}usergroup_user VALUES (9,71),(9,72),(10,71),(10,73)");
$db->query("CREATE TABLE {$p}c_holiday_types (rowid INT PRIMARY KEY, entity INT, code VARCHAR(20), label VARCHAR(32), active INT) ENGINE=InnoDB");
$db->query("INSERT INTO {$p}c_holiday_types VALUES (31,9,'VAC','Vacation',1),(32,10,'VAC','Vacation',1),(33,0,'CP','Shared',1)");
$schema = file_get_contents(dirname(__DIR__) . '/sql/llx_dolizsynch.sql');
foreach (['dolizsynch_leave', 'dolizsynch_shift'] as $name) {
    verifyLeave(preg_match('/CREATE TABLE IF NOT EXISTS llx_' . $name . '\s*\(.*?;/s', $schema, $match), 'Missing schema');
    $db->query(str_replace('llx_', $p, $match[0]));
}
verifyLeave($db->countLeaves() === 0, 'Expected empty CI fixture');
$first = booking('2032-05-04', '2032-05-09');
$id = saveBooking($first);
verifyLeave($id > 0 && saveBooking($first, $id) === $id, 'Edit must exclude itself');
expectDenial(409, $first);
expectDenial(409, booking('2032-05-06', '2032-05-10', 71, 33));
expectDenial(409, booking('2032-05-02', '2032-05-12'));
$next = saveBooking(booking('2032-05-09', '2032-05-10'));
expectDenial(409, booking('2032-05-08', '2032-05-10'), $next);
verifyLeave($db->countLeaves() === 2, 'Only adjacent bookings should exist');
expectDenial(403, booking('2032-05-04', '2032-05-09', 73));
$conf->entity = 10;
expectDenial(403, $first);
$foreign = booking('2032-05-04', '2032-05-09', 71, 32);
expectDenial(403, $foreign, $id);
verifyLeave(saveBooking($foreign) > 0, 'Independent company');
$conf->entity = 9;
$db->query("INSERT INTO {$p}dolizsynch_leave (entity,fk_user,fk_type,date_start,date_end,halfday,day_change_hour)
    VALUES (9,71,31,'2032-07-07','2032-07-07',0,3),(0,71,33,'2032-07-22','2032-07-24',0,3)");
expectDenial(409, booking('2032-07-07', '2032-07-08'));
expectDenial(409, booking('2032-07-24', '2032-07-25'));
$before = $db->countLeaves();
$shift = (object) ['rowid' => 98, 'date_start' => '2032-08-03 08:00:00', 'date_end' => '2032-08-03 12:00:00'];
$db->begin();
expectDenial(409, booking('2032-08-03', '2032-08-04'), 0, $shift);
$db->commit();
verifyLeave($db->countLeaves() === $before, 'A stale conversion must roll back its insert');

$db->query("INSERT INTO {$p}dolizsynch_shift (rowid,fk_user,entity,date_start,date_end)
    VALUES (98,71,9,'2032-08-03 08:00:00','2032-08-03 12:00:00')");
expectDenial(409, $first, 0, $shift);
verifyLeave($db->query("SELECT rowid FROM {$p}dolizsynch_shift WHERE rowid=98")->num_rows === 1, 'Keep the shift on overlap');
verifyLeave(saveBooking(booking('2032-08-03', '2032-08-04'), 0, $shift) > 0, 'Convert once');
verifyLeave($db->query("SELECT rowid FROM {$p}dolizsynch_shift WHERE rowid=98")->num_rows === 0, 'Remove converted shift');
$user->rights->dolizsynch->shift->write = 0;
expectDenial(403, booking('2032-11-01', '2032-11-02'));
$user->rights->dolizsynch->shift->write = 1;

foreach (['2032-09-11', '2032-10-14'] as $index => $start) {
    $day = new DateTimeImmutable($start);
    $end = $day->modify('+3 days')->format('Y-m-d');
    $other = $index ? $day->modify('+2 days')->format('Y-m-d') : $start;
    $before = $db->countLeaves();
    $proc = proc_open([PHP_BINARY, __FILE__, 'worker', $other, $end],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    verifyLeave(is_resource($proc) && fgets($pipes[1]) === "ready\n", 'Worker startup');
    $db->begin();
    verifyLeave(saveBooking(booking($start, $end, 72)) > 0, 'First writer');
    fwrite($pipes[0], "go\n");
    fclose($pipes[0]);
    usleep(150000);
    $db->commit();
    fclose($pipes[1]);
    verifyLeave(proc_close($proc) === 0 && $db->countLeaves() === $before + 1, 'Concurrent duplicate or overlap');
}
echo "MariaDB vacation contention, dates, edits, scope and rollback checks passed.\n";
