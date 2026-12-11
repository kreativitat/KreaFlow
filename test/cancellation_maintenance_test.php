<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Executes the actual CLI files with a synthetic bootstrap and connection-local tables.
$nativeRoot = getenv('DOLIBARR_TEST_ROOT');
if (!$nativeRoot) {
    echo "Cancellation maintenance integration skipped: set DOLIBARR_TEST_ROOT to a disposable installation\n";
    exit(0);
}
if (getenv('KF_CANCELLATION_CHILD')) {
    $scratch = getenv('KF_CANCELLATION_SCRATCH');
    $scenario = getenv('KF_CANCELLATION_SCENARIO');
    $script = strpos($scenario, 'migration') === 0 ? 'migrate_cancellation_metadata.php' : 'backfill_cancellation_metadata.php';
    // The second migration inclusion intentionally repeats its constant definitions.
    set_error_handler(function ($severity, $message) {
        return strpos($message, 'already defined') !== false;
    });
    require $scratch.'/custom/kreaflow/scripts/'.$script;
    if (strpos($scenario, 'migration') === 0) {
        require $scratch.'/custom/kreaflow/scripts/'.$script;
    }
    exit(0);
}
$project = dirname(__DIR__);
$scratch = sys_get_temp_dir().'/kf-cancellation-maintenance-'.bin2hex(random_bytes(6));
mkdir($scratch.'/custom/kreaflow/scripts', 0700, true);
mkdir($scratch.'/custom/kreaflow/class', 0700, true);
mkdir($scratch.'/backups', 0700);
foreach (array('migrate_cancellation_metadata.php', 'backfill_cancellation_metadata.php') as $script) {
    copy($project.'/scripts/'.$script, $scratch.'/custom/kreaflow/scripts/'.$script);
}
copy($project.'/class/zscancellationmetadata.class.php', $scratch.'/custom/kreaflow/class/zscancellationmetadata.class.php');
file_put_contents($scratch.'/custom/kreaflow/class/zsapisynch.class.php', <<<'STUB'
<?php
class ZSAPISynch {
    public function __construct($db) {}
    public function setInterface($interface) {
        if ($interface !== 'documents') { throw new RuntimeException('Unexpected interface'); }
    }
    public function executeForStore($action, $payload, $store) {
        if ($action !== 'getInstance' || $store !== '4') { throw new RuntimeException('Unexpected source operation'); }
        file_put_contents(getenv('KF_CANCELLATION_SCRATCH').'/source-calls-'.getenv('KF_CANCELLATION_SCENARIO'), 'read', FILE_APPEND);
        $source = $payload['document'];
        $source['loja'] = getenv('KF_CANCELLATION_SCENARIO') === 'mismatch' ? 5 : 4;
        $source['anulado'] = 1;
        $source['empanulado'] = 21;
        $source['descanulado'] = 'Source reason';
        return array('Response' => array('StatusCode' => 200, 'Content' => array('document' => $source)));
    }
}
STUB
);
file_put_contents($scratch.'/master.inc.php', <<<'BOOTSTRAP'
<?php
if (!empty($GLOBALS['cancellationMaintenanceBootstrapped'])) { return; }
$GLOBALS['cancellationMaintenanceBootstrapped'] = true;
require getenv('DOLIBARR_TEST_ROOT').'/master.inc.php';
class CancellationMaintenanceNativeDb {
    private $native;
    private $tablePrefix;
    public function __construct($native) {
        $this->native = $native;
        $this->tablePrefix = 'kf_maintenance_'.bin2hex(random_bytes(5)).'_';
    }
    public function prefix() { return $this->tablePrefix; }
    public function __call($method, $args) { return call_user_func_array(array($this->native, $method), $args); }
    public function __get($name) { return $this->native->$name; }
    public function query($sql) {
        // Native actor reads use the existing synthetic users, never alter them.
        if (stripos(ltrim($sql), 'SELECT') === 0) {
            $protected = $this->tablePrefix.'dolizsynch_zsinvoicesynch';
            $sql = str_replace($protected, '__cancellation_test_table__', $sql);
            $sql = str_replace($this->tablePrefix, $this->native->prefix(), $sql);
            $sql = str_replace('__cancellation_test_table__', $protected, $sql);
        }
        $result = $this->native->query($sql);
        if (!$result) { throw new RuntimeException($this->native->lasterror()); }
        return $result;
    }
}
$db = new CancellationMaintenanceNativeDb($db);
$conf->global->MAIN_MODULE_DOLIZSYNCH = 1;
$conf->global->ZS_API_STORE = '4';
$prefix = $db->prefix();
$scenario = getenv('KF_CANCELLATION_SCENARIO');
$table = $prefix.'dolizsynch_zsinvoicesynch';
if (strpos($scenario, 'migration') === 0) {
    $extra = $scenario === 'migration-partial' ? ', empanulado_zs INTEGER NULL' : '';
    $db->query('CREATE TEMPORARY TABLE '.$table.' (rowid INT PRIMARY KEY'.$extra.')');
    $db->query('INSERT INTO '.$table.' (rowid) VALUES (9)');
} else {
    $db->query('CREATE TEMPORARY TABLE '.$prefix.'entity (rowid INT PRIMARY KEY, active INT)');
    $db->query('INSERT INTO '.$prefix.'entity VALUES (1,1),(2,1)');
    $db->query('CREATE TEMPORARY TABLE '.$table.' (rowid INT PRIMARY KEY, entity INT, loja_zs INT, doc VARCHAR(6), doc_serie VARCHAR(12), doc_num INT, data_zs DATE, anulado_zs INT, empanulado_zs INT NULL, descanulado_zs TEXT NULL, synch INT, fk_facture INT, total_zs DECIMAL(12,2), tms TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)');
    $metadata = $scenario === 'repeat' ? "21,'Source reason'" : 'NULL,NULL';
    $db->query("INSERT INTO ".$table." (rowid,entity,loja_zs,doc,doc_serie,doc_num,data_zs,anulado_zs,empanulado_zs,descanulado_zs,synch,fk_facture,total_zs) VALUES (1,1,4,'FT','A',123,'2026-12-10',1,".$metadata.",7,78,12.30),(2,2,4,'FT','A',123,'2026-12-10',1,NULL,NULL,7,79,12.30),(3,1,5,'FT','A',123,'2026-12-10',1,NULL,NULL,7,80,12.30)");
}
register_shutdown_function(function () use ($db, $table, $scenario) {
    $columns = array();
    $result = $db->query('SHOW COLUMNS FROM '.$table);
    while ($row = $db->fetch_object($result)) { $columns[$row->Field] = array($row->Type, $row->Null); }
    $rows = array();
    $result = $db->query('SELECT * FROM '.$table.' ORDER BY rowid');
    while ($row = $db->fetch_object($result)) { $rows[] = $row; }
    file_put_contents(getenv('KF_CANCELLATION_SCRATCH').'/evidence-'.$scenario.'.json', json_encode(array('columns' => $columns, 'rows' => $rows)));
});
BOOTSTRAP
);
$checks = 0;
try {
    foreach (array('migration-dry', 'migration-apply', 'migration-partial', 'migration-no-actor', 'migration-denied-actor', 'dry', 'apply', 'repeat', 'mismatch', 'no-actor', 'denied-actor') as $scenario) {
        $migration = strpos($scenario, 'migration') === 0;
        $actorDenied = strpos($scenario, 'no-actor') !== false || strpos($scenario, 'denied-actor') !== false;
        $apply = in_array($scenario, array('migration-apply', 'migration-partial', 'migration-no-actor', 'migration-denied-actor', 'apply', 'repeat', 'mismatch'), true);
        $arguments = $migration ? '' : ' --entity=1 --limit=2 --through-id=3';
        if (strpos($scenario, 'no-actor') === false) { $arguments .= ' --user-id='.(strpos($scenario, 'denied-actor') !== false ? '2' : '1'); }
        if ($apply) { $arguments .= ' --apply --backup-dir='.escapeshellarg($scratch.'/backups'); }
        $environment = getenv();
        $environment['KF_CANCELLATION_CHILD'] = '1';
        $environment['KF_CANCELLATION_SCENARIO'] = $scenario;
        $environment['KF_CANCELLATION_SCRATCH'] = $scratch;
        $pipes = array();
        $process = proc_open(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).$arguments,
            array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, null, $environment);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== ($scenario === 'mismatch' || $actorDenied ? 1 : 0)
            || (trim($stderr) !== '' && !($migration && $actorDenied && strpos($stderr, 'administrator --user-id is required') !== false))) {
            throw new RuntimeException($scenario.' process failed: '.$stderr.' '.$stdout);
        }
        $evidence = json_decode(file_get_contents($scratch.'/evidence-'.$scenario.'.json'), true);
        $reports = array_map(function ($line) { return json_decode($line, true); }, array_filter(explode("\n", trim($stdout))));
        if ($migration) {
            $hasColumns = isset($evidence['columns']['empanulado_zs'], $evidence['columns']['descanulado_zs']);
            if ($hasColumns !== ($apply && !$actorDenied) || count($reports) !== ($actorDenied ? 0 : 2) || (int) $evidence['rows'][0]['rowid'] !== 9
                || ($apply && !$actorDenied && ($reports[1]['columns']['empanulado_zs'] !== 'present' || $reports[1]['columns']['descanulado_zs'] !== 'present'))) {
                throw new RuntimeException($scenario.' migration/readback mismatch');
            }
        } else {
            $report = $reports[0];
            $row = $evidence['rows'][0];
            $expectedId = in_array($scenario, array('apply', 'repeat'), true) ? 21 : null;
            if (($expectedId === null ? $row['empanulado_zs'] !== null : (int) $row['empanulado_zs'] !== $expectedId)
                || (int) $row['synch'] !== 7 || (int) $row['fk_facture'] !== 78 || $row['total_zs'] !== '12.30'
                || $evidence['rows'][1]['empanulado_zs'] !== null || $evidence['rows'][2]['empanulado_zs'] !== null
                || ($scenario === 'repeat' && ($report['changed'] !== 0 || $report['unchanged'] !== 1))
                || (in_array($scenario, array('mismatch', 'no-actor', 'denied-actor'), true) && ($report['failure'] !== 1 || $report['next_cursor'] !== 0))
                || (!in_array($scenario, array('mismatch', 'no-actor', 'denied-actor'), true) && ($report['failure'] !== 0 || $report['next_cursor'] !== 1))) {
                throw new RuntimeException($scenario.' backfill/readback mismatch');
            }
        }
        if (in_array($scenario, array('no-actor', 'denied-actor'), true)
            && file_exists($scratch.'/source-calls-'.$scenario)) {
            throw new RuntimeException('Unauthorized actor reached source API');
        }
        $checks++;
    }
    $backups = glob($scratch.'/backups/*.json');
    if (count($backups) !== 1 || (fileperms($backups[0]) & 0777) !== 0600) {
        throw new RuntimeException('Only the changed applied row should create a private 0600 snapshot');
    }
    echo 'Cancellation CLI maintenance checks passed: '.$checks.' scenarios'.PHP_EOL;
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $path) {
        if ($path->isDir()) { rmdir($path->getPathname()); } else { unlink($path->getPathname()); }
    }
    rmdir($scratch);
}
