<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Deliberately do not load ZSInvoiceSynch: no fiscal or cancellation lifecycle is reachable here.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
$options = getopt('', array('entity:', 'user-id:', 'after-id:', 'through-id:', 'limit:', 'apply', 'backup-dir:'));
foreach (array('entity', 'after-id', 'through-id', 'limit') as $key) {
    if (isset($options[$key]) && (!is_string($options[$key]) || !ctype_digit($options[$key]))) {
        fwrite(STDERR, 'Expected a nonnegative integer for --'.$key.PHP_EOL);
        exit(1);
    }
}
$entity = (int) ($options['entity'] ?? 0);
$after = (int) ($options['after-id'] ?? 0);
$limit = (int) ($options['limit'] ?? 100);
if ($entity < 1 || $limit < 1 || $limit > 250) {
    fwrite(STDERR, 'Use --entity=<positive ID> and --limit=1..250'.PHP_EOL);
    exit(1);
}
define('NOLOGIN', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
require dirname(__DIR__, 3).'/master.inc.php';
require_once dirname(__DIR__).'/class/zsapisynch.class.php';
require_once dirname(__DIR__).'/class/zscancellationmetadata.class.php';

/** @return object Native query result, or throw without leaking records/secrets. */
function cancellationBackfillQuery($db, $sql)
{
    $result = $db->query($sql);
    if (!$result) {
        throw new RuntimeException('Cancellation metadata database operation failed');
    }
    return $result;
}

$report = array('entity' => $entity, 'apply' => isset($options['apply']), 'fetched' => 0,
    'changed' => 0, 'unchanged' => 0, 'unknown' => 0, 'failure' => 0,
    'next_cursor' => $after, 'through_id' => null, 'rows' => array());
$locked = false;
try {
    $actor = new User($db);
    if (empty($options['user-id']) || !ctype_digit($options['user-id'])
        || $actor->fetch((int) $options['user-id']) <= 0 || empty($actor->admin)
        || empty($actor->statut) || !empty($actor->socid)
        || !in_array((int) $actor->entity, array(0, $entity), true)) {
        throw new RuntimeException('An active internal global or target-company administrator --user-id is required');
    }
    $report['actor_id'] = (int) $actor->id;
    $result = cancellationBackfillQuery($db, 'SELECT rowid FROM '.$db->prefix().'entity WHERE rowid = '.$entity.' AND active = 1');
    if ($db->num_rows($result) !== 1) {
        throw new RuntimeException('Company is absent or inactive');
    }
    if ($conf->setEntityValues($db, $entity) < 0) {
        throw new RuntimeException('Unable to load company configuration');
    }
    if (empty($conf->global->MAIN_MODULE_DOLIZSYNCH)) {
        throw new RuntimeException('Synchronization is disabled for this company');
    }
    $store = (string) ($conf->global->ZS_API_STORE ?? '');
    if (!ctype_digit($store) || (int) $store < 1) {
        throw new RuntimeException('One positive configured store is required');
    }
    $table = $db->prefix().'dolizsynch_zsinvoicesynch';
    $result = cancellationBackfillQuery($db, "SELECT GET_LOCK('kreaflow_cancel_metadata_".$entity."', 0) AS acquired");
    $lockRow = $db->fetch_object($result);
    if (!$lockRow || (int) $lockRow->acquired !== 1) {
        throw new RuntimeException('A cancellation metadata backfill is already running for this company');
    }
    $locked = true;
    $result = cancellationBackfillQuery($db, 'SELECT MAX(rowid) AS last_id FROM '.$table.' WHERE entity = '.$entity.' AND anulado_zs = 1');
    $maxRow = $db->fetch_object($result);
    $through = isset($options['through-id']) ? (int) $options['through-id'] : (int) $maxRow->last_id;
    $report['through_id'] = $through;
    $backup = false;
    if (isset($options['apply'])) {
        $backup = isset($options['backup-dir']) ? realpath($options['backup-dir']) : false;
        $webRoot = realpath(DOL_DOCUMENT_ROOT);
        if (!$backup || !is_dir($backup) || !is_writable($backup)
            || ($webRoot && ($backup === $webRoot || strpos($backup, $webRoot.DIRECTORY_SEPARATOR) === 0))) {
            throw new RuntimeException('An existing writable private --backup-dir outside the web root is required');
        }
    }
    $sqlSelect = 'SELECT * FROM '.$table.' WHERE entity = '.$entity.' AND loja_zs = '.((int) $store);
    $sqlSelect .= ' AND anulado_zs = 1 AND rowid > '.$after.' AND rowid <= '.$through.' ORDER BY rowid ASC LIMIT '.$limit;
    $result = cancellationBackfillQuery($db, $sqlSelect);
    $rows = array();
    while ($row = $db->fetch_object($result)) {
        $rows[] = $row;
    }
    $api = new ZSAPISynch($db);
    $api->setInterface('documents');
    foreach ($rows as $row) {
        try {
            $payload = array('document' => array('doc' => $row->doc, 'serie' => $row->doc_serie,
                'numero' => $row->doc_num, 'data' => $row->data_zs));
            try {
                $response = json_decode(json_encode($api->executeForStore('getInstance', $payload, $store)));
            } catch (Throwable $e) {
                throw new RuntimeException('Source request failed; inspect private server logs');
            }
            if ((int) ($response->Response->StatusCode ?? 0) !== 200) {
                throw new RuntimeException('Source document unavailable');
            }
            $source = $response->Response->Content->document ?? null;
            if (!is_object($source) || (int) ($source->anulado ?? 0) !== 1
                || (string) ($source->doc ?? '') !== (string) $row->doc
                || (string) ($source->serie ?? '') !== (string) $row->doc_serie
                || !ctype_digit((string) ($source->numero ?? '')) || (int) $source->numero !== (int) $row->doc_num
                || !ctype_digit((string) ($source->loja ?? '')) || (int) $source->loja !== (int) $store
                || (string) ($source->data ?? '') !== (string) $row->data_zs) {
                throw new RuntimeException('Source cancellation identity mismatch');
            }
            $report['fetched']++;
            $values = ZSCancellationMetadata::extract($source);
            if ($db->begin() <= 0) {
                throw new RuntimeException('Unable to begin metadata transaction');
            }
            $currentResult = cancellationBackfillQuery($db, 'SELECT * FROM '.$table.' WHERE rowid = '.((int) $row->rowid).' AND entity = '.$entity.' AND anulado_zs = 1 FOR UPDATE');
            $current = $db->fetch_object($currentResult);
            if (!$current || (string) $current->loja_zs !== (string) $row->loja_zs
                || $current->doc !== $row->doc || $current->doc_serie !== $row->doc_serie
                || $current->doc_num !== $row->doc_num || $current->data_zs !== $row->data_zs) {
                throw new RuntimeException('Stored document changed during source read');
            }
            $changed = false;
            foreach ($values as $field => $value) {
                if ($current->$field === null || (string) $current->$field !== (string) $value) {
                    $changed = true;
                }
            }
            if (!$values) {
                $status = 'unknown';
            } elseif (!$changed) {
                $status = 'unchanged';
            } else {
                $status = 'changed';
                if (isset($options['apply'])) {
                    $identitySql = 'SELECT rowid FROM '.$table.' WHERE entity = '.$entity.' AND loja_zs = '.((int) $store)
                        ." AND doc = '".$db->escape($row->doc)."' AND doc_serie = '".$db->escape($row->doc_serie)
                        ."' AND doc_num = ".((int) $row->doc_num)." AND data_zs = '".$db->escape($row->data_zs)."' FOR UPDATE";
                    if ($db->num_rows(cancellationBackfillQuery($db, $identitySql)) !== 1) {
                        throw new RuntimeException('Ambiguous stored source identity');
                    }
                    $path = $backup.'/cancellation-before-'.$entity.'-'.$row->rowid.'-'.bin2hex(random_bytes(6)).'.json';
                    $oldMask = umask(0077);
                    $handle = fopen($path, 'x');
                    umask($oldMask);
                    $json = json_encode(array('before' => $current, 'source_metadata' => $values), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    if (!$handle || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                        if (is_resource($handle)) {
                            fclose($handle);
                        }
                        throw new RuntimeException('Private before snapshot failed');
                    }
                    fclose($handle);
                    if (!ZSCancellationMetadata::persist($db, $entity, (int) $store, $source)) {
                        throw new RuntimeException('Metadata update failed');
                    }
                    $readback = $db->fetch_object(cancellationBackfillQuery($db, 'SELECT * FROM '.$table.' WHERE rowid = '.((int) $row->rowid).' AND entity = '.$entity));
                    foreach ((array) $current as $field => $value) {
                        $expected = array_key_exists($field, $values) ? $values[$field] : $value;
                        if ($field !== 'tms' && ($expected === null ? $readback->$field !== null : (string) $readback->$field !== (string) $expected)) {
                            throw new RuntimeException('Stored metadata or unchanged business field failed readback');
                        }
                    }
                }
            }
            if ($db->commit() <= 0) {
                throw new RuntimeException('Metadata transaction commit failed');
            }
            $report[$status]++;
            $report['rows'][] = array('rowid' => (int) $row->rowid, 'status' => $status,
                'employee_present' => array_key_exists('empanulado_zs', $values), 'reason_present' => array_key_exists('descanulado_zs', $values));
            $report['next_cursor'] = (int) $row->rowid;
        } catch (Throwable $e) {
            $db->rollback();
            $report['failure']++;
            $report['rows'][] = array('rowid' => (int) $row->rowid, 'status' => 'failure', 'error' => $e->getMessage());
            break; // Cursor remains before the failed row. Rerun explicitly; no automatic API retry.
        }
    }
    $report['batch_complete'] = $report['failure'] === 0;
    $report['range_complete'] = $report['failure'] === 0 && count($rows) < $limit;
} catch (Throwable $e) {
    $report['failure']++;
    $report['error'] = $e->getMessage();
} finally {
    if ($locked) {
        $db->query("SELECT RELEASE_LOCK('kreaflow_cancel_metadata_".$entity."')");
    }
}
echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($report['failure'] > 0 ? 1 : 0);
