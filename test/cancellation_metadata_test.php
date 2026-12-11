<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

require_once __DIR__.'/../class/zscancellationmetadata.class.php';
function checkMetadata($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
class CancellationMetadataDb {
    public $sql = array();
    public $users = array();
    public function prefix() { return 'llx_'; }
    public function escape($text) { return str_replace("'", "''", $text); }
    public function query($sql) { $this->sql[] = $sql; return true; }
    public function num_rows($result) { return count($this->users); }
    public function fetch_object($result) { return $this->users ? (object) $this->users[0] : false; }
}
checkMetadata(ZSCancellationMetadata::extract((object) array()) === array(), 'Absent evidence ignored');
checkMetadata(ZSCancellationMetadata::extract(array('empanulado' => null, 'descanulado' => null)) === array(), 'Null evidence ignored');
foreach (array(-1, '1.2', true, array(), '2147483648', '') as $invalid) {
    checkMetadata(!isset(ZSCancellationMetadata::extract(array('empanulado' => $invalid))['empanulado_zs']), 'Invalid employee rejected');
}
checkMetadata(ZSCancellationMetadata::extract(array('empanulado' => '0021', 'descanulado' => 'Engano')) === array('empanulado_zs' => 21, 'descanulado_zs' => 'Engano'), 'Explicit evidence mapped');
$db = new CancellationMetadataDb();
$source = (object) array('doc' => 'FT', 'serie' => 'A', 'numero' => 123, 'data' => '2026-12-10', 'loja' => 4, 'empanulado' => 21, 'descanulado' => "Reason ' <script>");
checkMetadata(ZSCancellationMetadata::persist($db, 2, 4, $source), 'Evidence saved');
$sql = end($db->sql);
foreach (array('entity = 2', 'loja_zs = 4', "invoice_ref = 'FT_A_123_20261210'", "doc = 'FT'", "doc_serie = 'A'", 'doc_num = 123', "data_zs = '2026-12-10'", 'empanulado_zs IS NULL OR empanulado_zs <> 21') as $scope) {
    checkMetadata(strpos($sql, $scope) !== false, 'Scoped idempotent update: '.$scope);
}
checkMetadata(!preg_match('/\b(synch|anulado_zs)\s*=/', $sql), 'No lifecycle state changes');
checkMetadata(ZSCancellationMetadata::persist($db, 2, 4, $source) && end($db->sql) === $sql, 'Repeated evidence uses same guarded update');
checkMetadata(ZSCancellationMetadata::persist($db, 2, 4, $source, 71), 'Exact locked row accepted');
checkMetadata(strpos(end($db->sql), 'AND rowid = 71') !== false && strpos(end($db->sql), 'entity = 2 AND loja_zs = 4') !== false && strpos(end($db->sql), 'invoice_ref =') === false, 'Exact row restriction retains company/store identity');
foreach (array(-1, '71', 1.5, true, null) as $invalidRow) {
    $beforeInvalid = count($db->sql);
    checkMetadata(!ZSCancellationMetadata::persist($db, 2, 4, $source, $invalidRow) && count($db->sql) === $beforeInvalid, 'Invalid row selector rejected before writes');
}

checkMetadata(!ZSCancellationMetadata::persist($db, 2, 5, $source), 'Wrong company store rejected');
$source->empanulado = null; $source->descanulado = null;
$count = count($db->sql);
checkMetadata(ZSCancellationMetadata::persist($db, 2, 4, $source) && count($db->sql) === $count, 'Null historical update preserves evidence');
$source->descanulado = 'Corrected reason';
checkMetadata(ZSCancellationMetadata::persist($db, 2, 4, $source), 'Historical reason correction saved');
checkMetadata(strpos(end($db->sql), 'empanulado_zs =') === false, 'Partial reason update retains employee');
checkMetadata(ZSCancellationMetadata::resolveEmployee($db, 2, 21)['status'] === 'unknown', 'Unmatched source ID remains unknown');
$db->users = array(array('rowid' => 7, 'firstname' => 'DG01', 'lastname' => 'Chefe Turno 01', 'login' => 'shift'));
checkMetadata(ZSCancellationMetadata::resolveEmployee($db, 2, 21)['name'] === 'DG01 Chefe Turno 01', 'Recorded account resolved');
$sql = end($db->sql);
checkMetadata(strpos($sql, 'u.entity = 2') !== false && strpos($sql, 'ugu.entity = 2') !== false, 'Company ownership enforced');
$db->users[] = $db->users[0];
checkMetadata(ZSCancellationMetadata::resolveEmployee($db, 2, 21)['status'] === 'ambiguous', 'Ambiguous accounts never chosen');
echo "Cancellation metadata checks passed\n";

// Exercise the actual header mapper used by both fresh records and replacements.
require_once __DIR__.'/../class/zssyncstatus.class.php';
require_once __DIR__.'/../class/trait/ZSInvoiceSynchronization.trait.php';
class CancellationMetadataHeaderHarness extends stdClass {
    use ZSInvoiceSynchronization;
    public function mapHeader($source, $preserve = false) {
        $this->setInvoiceData($source, 'FT_A_123_20261210', $preserve);
    }
}
$conf = (object) array('entity' => 2);
$header = (object) array('doc' => 'FT', 'numero' => 123, 'serie' => 'A', 'contribuinte' => '', 'countrycode' => 'PT', 'data' => '2026-12-10', 'datahora' => '2026-12-10 12:00:00', 'liquido' => 10, 'total' => 12.3, 'pagamento' => 1, 'pago' => 1, 'anulado' => 1, 'loja' => 4, 'tipo' => 1, 'mesa' => 0, 'emp' => 3);
$mapper = new CancellationMetadataHeaderHarness();
$mapper->empanulado_zs = 21;
$mapper->descanulado_zs = 'Retained';
$mapper->mapHeader($header, true);
checkMetadata($mapper->empanulado_zs === 21 && $mapper->descanulado_zs === 'Retained', 'Loaded replacement retains absent evidence');
$header->empanulado = null;
$header->descanulado = null;
$mapper->mapHeader($header, true);
checkMetadata($mapper->empanulado_zs === 21 && $mapper->descanulado_zs === 'Retained', 'Loaded replacement retains null evidence');
$header->descanulado = 'Revised';
$mapper->mapHeader($header, true);
checkMetadata($mapper->empanulado_zs === 21 && $mapper->descanulado_zs === 'Revised', 'Loaded replacement merges partial revision');
$header->empanulado = 24;
$mapper->mapHeader($header, true);
checkMetadata($mapper->empanulado_zs === 24, 'Loaded replacement accepts explicit new account');
$header->empanulado = null;
$header->descanulado = null;
$mapper->mapHeader($header);
checkMetadata($mapper->empanulado_zs === null && $mapper->descanulado_zs === null, 'New header clears reused object evidence');
echo "Cancellation header mapping checks passed\n";

// Optional integration checks use only connection-local temporary tables.
$testRoot = getenv('DOLIBARR_TEST_ROOT');
if ($testRoot) {
    require_once rtrim($testRoot, '/').'/master.inc.php';
    class CancellationMetadataNativeDb {
        private $native;
        private $testPrefix;
        public function __construct($native) {
            $this->native = $native;
            $this->testPrefix = 'kf_cancel_'.bin2hex(random_bytes(6)).'_';
        }
        public function prefix() { return $this->testPrefix; }
        public function escape($text) { return $this->native->escape($text); }
        public function query($sql) {
            $result = $this->native->query($sql);
            if (!$result) { throw new RuntimeException($this->native->lasterror()); }
            return $result;
        }
        public function num_rows($result) { return $this->native->num_rows($result); }
        public function fetch_object($result) { return $this->native->fetch_object($result); }
        public function affected_rows($result) { return $this->native->affected_rows($result); }
    }
    $nativeTest = new CancellationMetadataNativeDb($db);
    $prefix = $nativeTest->prefix();
    $nativeTest->query('CREATE TEMPORARY TABLE '.$prefix.'dolizsynch_zsinvoicesynch (rowid INT PRIMARY KEY, entity INT, loja_zs INT, doc VARCHAR(6), doc_serie VARCHAR(12), doc_num INT, data_zs DATE, invoice_ref VARCHAR(100), empanulado_zs INT NULL, descanulado_zs TEXT NULL, synch INT, fk_facture INT) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
    $nativeTest->query("INSERT INTO ".$prefix."dolizsynch_zsinvoicesynch VALUES (1,2,4,'FT','A',123,'2026-12-10','FT_A_123_20261210',NULL,NULL,1,78),(2,3,4,'FT','A',123,'2026-12-10','FT_A_123_20261210',99,'Other company',1,79),(3,2,5,'FT','A',123,'2026-12-10','FT_A_123_20261210',98,'Other store',1,80),(4,2,4,'FT','B',123,'2026-12-10','FT_B_123_20261210',97,'Other series',1,81)");
    $source = (object) array('doc' => 'FT', 'serie' => 'A', 'numero' => 123, 'data' => '2026-12-10', 'loja' => 4, 'empanulado' => 21, 'descanulado' => 'Reason');
    checkMetadata(ZSCancellationMetadata::persist($nativeTest, 2, 4, $source), 'Native initial metadata persisted');
    $read = function ($id) use ($nativeTest, $prefix) {
        return $nativeTest->fetch_object($nativeTest->query('SELECT * FROM '.$prefix.'dolizsynch_zsinvoicesynch WHERE rowid = '.((int) $id)));
    };
    checkMetadata((int) $read(1)->empanulado_zs === 21 && $read(1)->descanulado_zs === 'Reason', 'Native values stored');
    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source);
    checkMetadata($nativeTest->affected_rows(null) === 0, 'Native repeated update writes zero rows');
    $source->descanulado = 'reason';
    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source);
    checkMetadata($read(1)->descanulado_zs === 'reason', 'Native case-only revision preserved');
    $source->descanulado = 'reason ';
    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source);
    checkMetadata($read(1)->descanulado_zs === 'reason ', 'Native trailing-space revision preserved');
    $source->empanulado = null;
    $source->descanulado = null;
    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source);
    checkMetadata((int) $read(1)->empanulado_zs === 21 && $read(1)->descanulado_zs === 'reason ', 'Native null source preserves prior evidence');
    $source->descanulado = 'Corrected';
    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source);
    checkMetadata((int) $read(1)->empanulado_zs === 21 && $read(1)->descanulado_zs === 'Corrected', 'Native partial historical revision preserves ID');
    checkMetadata((int) $read(1)->synch === 1 && (int) $read(1)->fk_facture === 78, 'Native lifecycle values unchanged');
    foreach (array(2 => 'Other company', 3 => 'Other store', 4 => 'Other series') as $id => $expected) {
        checkMetadata($read($id)->descanulado_zs === $expected, 'Native unrelated identity remains unchanged');
    }
    $nativeTest->query("INSERT INTO ".$prefix."dolizsynch_zsinvoicesynch VALUES (5,2,4,'FT','A',123,'2026-12-10','legacy-oddity',77,'Duplicate identity',1,82)");
    $source->descanulado = 'Exact locked-row update';
    checkMetadata(ZSCancellationMetadata::persist($nativeTest, 2, 4, $source, 1), 'Native exact-row update accepted');
    checkMetadata($read(1)->descanulado_zs === 'Exact locked-row update' && $read(5)->descanulado_zs === 'Duplicate identity', 'Native exact row selector preserves duplicate source identity');
    $oddSource = clone $source;
    $oddSource->descanulado = 'Historical odd reference update';
    checkMetadata(ZSCancellationMetadata::persist($nativeTest, 2, 4, $oddSource, 5), 'Native exact-row accepts historical reference oddity');
    checkMetadata($read(5)->descanulado_zs === 'Historical odd reference update', 'Native backfill row selector does not require derived reference');

    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source, 1);
    checkMetadata($nativeTest->affected_rows(null) === 0, 'Native exact-row repeated update writes zero rows');
    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source, 2);
    checkMetadata($read(2)->descanulado_zs === 'Other company', 'Native exact row selector cannot bypass company scope');
    ZSCancellationMetadata::persist($nativeTest, 2, 4, $source, 3);
    checkMetadata($read(3)->descanulado_zs === 'Other store', 'Native exact row selector cannot bypass store scope');
    $nativeTest->query('CREATE TEMPORARY TABLE '.$prefix.'user (rowid INT PRIMARY KEY, entity INT, firstname VARCHAR(50), lastname VARCHAR(50), login VARCHAR(50))');
    $nativeTest->query('CREATE TEMPORARY TABLE '.$prefix.'user_extrafields (fk_object INT, zs_employee_id INT)');
    $nativeTest->query('CREATE TEMPORARY TABLE '.$prefix.'usergroup_user (fk_user INT, entity INT)');
    $nativeTest->query("INSERT INTO ".$prefix."user VALUES (1,2,'Local','Account','local'),(2,3,'Foreign','Account','foreign'),(3,0,'Shared','Account','shared')");
    $nativeTest->query('INSERT INTO '.$prefix.'user_extrafields VALUES (1,21),(2,21),(3,22)');
    checkMetadata(ZSCancellationMetadata::resolveEmployee($nativeTest, 2, 21)['name'] === 'Local Account', 'Native foreign company match excluded');
    checkMetadata(ZSCancellationMetadata::resolveEmployee($nativeTest, 2, 22)['status'] === 'unknown', 'Native global account without membership excluded');
    $nativeTest->query('INSERT INTO '.$prefix.'usergroup_user VALUES (3,2)');
    checkMetadata(ZSCancellationMetadata::resolveEmployee($nativeTest, 2, 22)['name'] === 'Shared Account', 'Native explicitly shared account resolved');
    $nativeTest->query('INSERT INTO '.$prefix.'user_extrafields VALUES (3,21)');
    checkMetadata(ZSCancellationMetadata::resolveEmployee($nativeTest, 2, 21)['status'] === 'ambiguous', 'Native ambiguity never selects arbitrary account');
    echo "Cancellation metadata native database checks passed\n";
}
