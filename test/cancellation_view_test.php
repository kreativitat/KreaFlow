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

require_once __DIR__.'/../class/zscancellationview.class.php';
function viewCheck($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function dol_escape_htmltag($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function dol_nl2br($value) { return nl2br($value); }
class CancellationViewUser {
    public $socid = 0;
    public $allowed = true;
    public function hasRight($module, $permission) { return $module === 'facture' && $permission === 'lire' && $this->allowed; }
}
class CancellationViewLangs {
    private $labels = array();
    public function __construct() {
        foreach (file(__DIR__.'/../langs/pt_PT/kreaflow.lang', FILE_IGNORE_NEW_LINES) as $line) {
            if (strpos($line, '=') !== false) { list($key, $value) = explode('=', $line, 2); $this->labels[trim($key)] = trim($value); }
        }
    }
    public function load($domain) {}
    public function trans($key, ...$args) { return $args ? sprintf($this->labels[$key] ?? $key, ...$args) : ($this->labels[$key] ?? $key); }
}
class CancellationViewDb {
    public $queries = array();
    public $source = array();
    public $users = array();
    public function prefix() { return 'llx_'; }
    public function plimit($limit) { return ' LIMIT '.((int) $limit); }
    public function escape($text) { return str_replace("'", "''", $text); }
    public function query($sql) {
        $this->queries[] = $sql;
        if (strpos($sql, 'user_extrafields') !== false) { return (object) array('rows' => $this->users); }
        $rows = array();
        foreach ($this->source as $row) { if ((int) ($row['anulado_zs'] ?? 1) === 1) { $rows[] = $row; } }
        return (object) array('rows' => $rows);
    }
    public function num_rows($result) { return count($result->rows); }
    public function fetch_object($result) { return $result->rows ? (object) $result->rows[0] : false; }
}
$db = new CancellationViewDb();
$conf = (object) array('entity' => 2);
$user = new CancellationViewUser();
$langs = new CancellationViewLangs();
$parameters = array('context' => 'globalcard:invoicecard');
$invoice = (object) array('element' => 'facture', 'id' => 123, 'entity' => 2, 'status' => 3, 'user_close_id' => 999, 'user_modif' => 999);
$db->source = array(array('empanulado_zs' => 21, 'descanulado_zs' => "Reason <script>alert('x')</script>\nSecond line"));
$db->users = array(array('rowid' => 7, 'firstname' => 'DG01', 'lastname' => 'Chefe Turno 01', 'login' => 'shared'));
$html = ZSCancellationView::render($db, $conf, $user, $langs, $parameters, $invoice, '');
viewCheck(strpos($html, 'Anulado por') !== false && strpos($html, 'Motivo da anulação') !== false, 'Native translated labels rendered');
viewCheck(substr_count($html, '<tr ') === 2 && substr_count($html, '<td') === 4, 'Native two-column details layout retained');
viewCheck(strpos($html, 'DG01 Chefe Turno 01') !== false && strpos($html, 'ID do utilizador: 7') !== false && strpos($html, 'ID ZSBMS') === false, 'Native user ID and full account name rendered instead of source ID');
viewCheck(strpos($html, 'Uma conta partilhada não identifica a pessoa') !== false, 'Recorded account limitation visible');
viewCheck(strpos($html, '<script>') === false && strpos($html, '&lt;script&gt;') !== false && strpos($html, '<br') !== false, 'Reason HTML escaped and newlines preserved');
viewCheck(strpos($html, 'overflow-wrap:anywhere') !== false && strpos($html, 'white-space:normal') !== false, 'Long metadata wraps in native narrow layout');
viewCheck(strpos($db->queries[0], 'entity = 2 AND fk_facture = 123 AND anulado_zs = 1') !== false, 'Source read constrained by company and invoice');
$db->users = array();
$html = ZSCancellationView::render($db, $conf, $user, $langs, $parameters, $invoice, '');
viewCheck(strpos($html, 'Não identificado / indisponível') !== false && strpos($html, 'ID ZSBMS') === false && strpos($html, 'ID do utilizador:') === false, 'Unmatched account remains unknown without substituting a source ID');
$db->users = array(array('rowid' => 7), array('rowid' => 8));
$html = ZSCancellationView::render($db, $conf, $user, $langs, $parameters, $invoice, '');
viewCheck(strpos($html, 'associação ambígua') !== false && strpos($html, 'ID ZSBMS') === false && strpos($html, 'ID do utilizador:') === false, 'Ambiguous source mapping never chooses an account');
$db->source = array();
$html = ZSCancellationView::render($db, $conf, $user, $langs, $parameters, $invoice, '');
viewCheck(substr_count($html, 'Não identificado / indisponível') === 2 && strpos($html, '999') === false, 'Native cancelled invoice without source evidence stays unknown');
$invoice->status = 1;
viewCheck(ZSCancellationView::render($db, $conf, $user, $langs, $parameters, $invoice, '') === '', 'Uncancelled invoice without source cancellation omitted');
foreach (array(array('empanulado_zs' => 0, 'descanulado_zs' => ''), array('empanulado_zs' => 21, 'descanulado_zs' => 'Stale metadata')) as $activeMetadata) {
    $activeMetadata['anulado_zs'] = 0;
    $db->source = array($activeMetadata);
    viewCheck(ZSCancellationView::render($db, $conf, $user, $langs, $parameters, $invoice, '') === '', 'Active source invoice has no cancellation fields regardless of metadata');
}
$db->source = array(array('empanulado_zs' => null, 'descanulado_zs' => null));
viewCheck(strpos(ZSCancellationView::render($db, $conf, $user, $langs, $parameters, $invoice, ''), 'Anulado por') !== false, 'Source cancellation visible before native cancellation');
$invoice->status = 3;
foreach (array('company', 'permission', 'external', 'context', 'create', 'element') as $denial) {
    $before = count($db->queries);
    $testInvoice = clone $invoice; $testUser = clone $user; $testParameters = $parameters; $action = '';
    if ($denial === 'company') { $testInvoice->entity = 3; }
    if ($denial === 'permission') { $testUser->allowed = false; }
    if ($denial === 'external') { $testUser->socid = 9; }
    if ($denial === 'context') { $testParameters['context'] = 'productcard'; }
    if ($denial === 'create') { $action = 'create'; }
    if ($denial === 'element') { $testInvoice->element = 'product'; }
    viewCheck(ZSCancellationView::render($db, $conf, $testUser, $langs, $testParameters, $testInvoice, $action) === '', 'Unauthorized/context render omitted: '.$denial);
    viewCheck(count($db->queries) === $before, 'Denied context performs no metadata reads: '.$denial);
}
echo "Cancellation view checks passed\n";
