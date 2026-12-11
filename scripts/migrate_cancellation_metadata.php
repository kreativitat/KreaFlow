<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// DDL may commit implicitly. Check each column independently so interrupted runs resume.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
$options = getopt('', array('apply', 'user-id:'));
define('NOLOGIN', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
require dirname(__DIR__, 3).'/master.inc.php';

try {
    $actor = new User($db);
    if (empty($options['user-id']) || !ctype_digit($options['user-id'])
        || $actor->fetch((int) $options['user-id']) <= 0 || empty($actor->admin)
        || empty($actor->statut) || !empty($actor->socid) || (int) $actor->entity !== 0) {
        throw new RuntimeException('An active internal global administrator --user-id is required');
    }
    $table = $db->prefix().'dolizsynch_zsinvoicesynch';
    $report = array('apply' => isset($options['apply']), 'columns' => array());
    foreach (array('empanulado_zs' => 'INTEGER NULL', 'descanulado_zs' => 'TEXT NULL') as $column => $definition) {
        $sqlSelect = 'SHOW COLUMNS FROM '.$table." WHERE Field = '".$db->escape($column)."'";
        $result = $db->query($sqlSelect);
        if (!$result) {
            throw new RuntimeException('Unable to inspect cancellation schema');
        }
        if ($db->num_rows($result)) {
            $existing = $db->fetch_object($result);
            $expectedType = $column === 'empanulado_zs' ? '/^int(?:eger)?(?:\\([0-9]+\\))?$/i' : '/^text$/i';
            if ($existing->Null !== 'YES' || !preg_match($expectedType, $existing->Type)) {
                throw new RuntimeException('Unexpected existing column definition: '.$column);
            }
            $report['columns'][$column] = 'present';
            continue;
        }
        $report['columns'][$column] = 'missing';
        if (isset($options['apply'])) {
            $sqlAlter = 'ALTER TABLE '.$table.' ADD COLUMN '.$column.' '.$definition;
            if (!$db->query($sqlAlter)) {
                throw new RuntimeException('Unable to add '.$column.'; rerun after resolving the database error');
            }
            $result = $db->query($sqlSelect);
            if (!$result || $db->num_rows($result) !== 1) {
                throw new RuntimeException('Column readback failed: '.$column);
            }
            $report['columns'][$column] = 'added';
        }
    }
    echo json_encode($report, JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(array('error' => $e->getMessage())).PHP_EOL);
    exit(1);
}
