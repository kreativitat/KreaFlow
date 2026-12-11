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

/** Source-owned ZSBMS cancellation evidence. No business lifecycle operations. */
class ZSCancellationMetadata
{
    /**
     * Missing/null fields are not evidence and must never clear stored values.
     *
     * @param object|array<string,mixed> $source Source header or document
     * @return array<string,int|string>
     */
    public static function extract($source)
    {
        $source = (array) $source;
        $values = array();
        if (array_key_exists('empanulado', $source) && $source['empanulado'] !== null) {
            $id = $source['empanulado'];
            if ((is_int($id) || is_string($id)) && preg_match('/^\d+$/D', (string) $id)
                && strlen(ltrim((string) $id, '0')) <= 10 && (float) $id <= 2147483647) {
                $values['empanulado_zs'] = (int) $id;
            }
        }
        if (array_key_exists('descanulado', $source) && is_string($source['descanulado'])) {
            $values['descanulado_zs'] = $source['descanulado'];
        }
        return $values;
    }

    /**
     * Update evidence only, scoped to the complete source identity and company/store.
     *
     * @param DoliDB $db Native database handle
     * @param int $entity Active company
     * @param int $store Configured source store
     * @param object|array<string,mixed> $source Validated source document
     * @param int $rowId Optional exact row already locked by a bounded metadata backfill
     * @return bool False on invalid identity or database failure
     */
    public static function persist($db, $entity, $store, $source, $rowId = 0)
    {
        $source = (object) $source;
        $date = (string) ($source->data ?? '');
        if (!is_int($rowId) || $rowId < 0 || (int) $entity <= 0 || (int) $store <= 0
            || !isset($source->loja) || !ctype_digit((string) $source->loja) || (int) $source->loja !== (int) $store
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            || trim((string) ($source->doc ?? '')) === '' || trim((string) ($source->serie ?? '')) === ''
            || !ctype_digit((string) ($source->numero ?? '')) || (int) $source->numero <= 0) {
            return false;
        }
        $values = self::extract($source);
        if (!$values) {
            return true;
        }
        $assignments = array();
        $changes = array();
        foreach ($values as $field => $value) {
            $literal = is_int($value) ? (string) $value : "'".$db->escape($value)."'";
            $assignments[] = $field.' = '.$literal;
            $comparison = is_int($value) ? $field.' <> '.$literal : 'BINARY '.$field.' <> BINARY '.$literal;
            $changes[] = '('.$field.' IS NULL OR '.$comparison.')';
        }
        $sqlUpdate = 'UPDATE '.$db->prefix().'dolizsynch_zsinvoicesynch SET '.implode(', ', $assignments);
        $sqlUpdate .= ' WHERE entity = '.((int) $entity).' AND loja_zs = '.((int) $store);
        if ($rowId > 0) {
            $sqlUpdate .= ' AND rowid = '.$rowId;
        } else {
            // Match the importer reference so normal synchronization uses its index.
            $invoiceRef = (string) $source->doc.'_'.(string) $source->serie.'_'.(string) $source->numero.'_'.str_replace('-', '', $date);
            $sqlUpdate .= " AND invoice_ref = '".$db->escape($invoiceRef)."'";
        }
        $sqlUpdate .= " AND doc = '".$db->escape((string) $source->doc)."'";
        $sqlUpdate .= " AND doc_serie = '".$db->escape((string) $source->serie)."'";
        $sqlUpdate .= ' AND doc_num = '.((int) $source->numero);
        $sqlUpdate .= " AND data_zs = '".$db->escape($date)."'";
        $sqlUpdate .= ' AND ('.implode(' OR ', $changes).')';
        return (bool) $db->query($sqlUpdate);
    }

    /**
     * Resolve the recorded account only; never attribute a physical person.
     * Shared users require explicit membership in this company.
     *
     * @param DoliDB $db Native database handle
     * @param int $entity Company owning the source document
     * @param int|string|null $employeeId Preserved ZSBMS employee ID
     * @return array{status:string,name:?string,user_id:?int}
     */
    public static function resolveEmployee($db, $entity, $employeeId)
    {
        $unknown = array('status' => 'unknown', 'name' => null, 'user_id' => null);
        $values = self::extract(array('empanulado' => $employeeId));
        if ((int) $entity <= 0 || !isset($values['empanulado_zs']) || $values['empanulado_zs'] <= 0) {
            return $unknown;
        }
        $sqlSelect = 'SELECT DISTINCT u.rowid, u.firstname, u.lastname, u.login FROM '.$db->prefix().'user u';
        $sqlSelect .= ' INNER JOIN '.$db->prefix().'user_extrafields ue ON ue.fk_object = u.rowid';
        $sqlSelect .= " WHERE ue.zs_employee_id = '".$db->escape((string) $values['empanulado_zs'])."'";
        $sqlSelect .= ' AND (u.entity = '.((int) $entity).' OR (u.entity = 0 AND EXISTS (SELECT 1 FROM ';
        $sqlSelect .= $db->prefix().'usergroup_user ugu WHERE ugu.fk_user = u.rowid AND ugu.entity = '.((int) $entity).')))';
        $result = $db->query($sqlSelect);
        if (!$result) {
            return array('status' => 'unavailable', 'name' => null, 'user_id' => null);
        }
        if ($db->num_rows($result) > 1) {
            return array('status' => 'ambiguous', 'name' => null, 'user_id' => null);
        }
        $user = $db->fetch_object($result);
        if (!$user) {
            return $unknown;
        }
        $name = trim((string) $user->firstname.' '.(string) $user->lastname);
        return array('status' => 'matched', 'name' => $name !== '' ? $name : (string) $user->login, 'user_id' => (int) $user->rowid);
    }
}
