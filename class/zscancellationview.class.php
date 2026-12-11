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

require_once __DIR__.'/zscancellationmetadata.class.php';

/** Read-only cancellation evidence in the native customer invoice details table. */
class ZSCancellationView
{
    /**
     * @param DoliDB $db Native database handle
     * @param Conf $conf Active company configuration
     * @param User $user Current native user
     * @param Translate $langs Native translations
     * @param array<string,mixed> $parameters Native hook parameters
     * @param CommonObject $object Authorized invoice object
     * @param string $action Current native action
     * @return string Native table rows, or empty outside authorized invoice details
     */
    public static function render($db, $conf, $user, $langs, $parameters, $object, $action)
    {
        $contexts = explode(':', (string) ($parameters['context'] ?? ''));
        if (!in_array('invoicecard', $contexts, true) || !is_object($object)
            || ($object->element ?? '') !== 'facture' || (int) ($object->id ?? 0) <= 0
            || (int) ($conf->entity ?? 0) <= 0 || (int) ($object->entity ?? 0) !== (int) $conf->entity
            || !is_object($user) || !empty($user->socid) || !$user->hasRight('facture', 'lire')
            || in_array($action, array('create', 'edit', 'edit_extras'), true)) {
            return '';
        }
        $nativeCancelled = (int) ($object->status ?? $object->statut ?? -1) === 3;
        $sqlSelect = 'SELECT empanulado_zs, descanulado_zs FROM '.$db->prefix().'dolizsynch_zsinvoicesynch';
        $sqlSelect .= ' WHERE entity = '.((int) $conf->entity).' AND fk_facture = '.((int) $object->id).' AND anulado_zs = 1';
        $sqlSelect .= $db->plimit(2);
        $result = $db->query($sqlSelect);
        $source = null;
        $hasSource = $result && $db->num_rows($result) > 0;
        if ($result && $db->num_rows($result) === 1) {
            $source = $db->fetch_object($result);
        }
        if (!$nativeCancelled && !$hasSource) {
            return '';
        }
        $langs->load('kreaflow@kreaflow');
        $unknown = $langs->trans('ZSCancellationUnknown');
        $author = $unknown;
        $reason = $unknown;
        if ($source) {
            $employeeId = $source->empanulado_zs;
            $account = ZSCancellationMetadata::resolveEmployee($db, (int) $conf->entity, $employeeId);
            if ($account['status'] === 'matched') {
                $author = $account['name'];
            } elseif ($account['status'] === 'ambiguous') {
                $author = $langs->trans('ZSCancellationAmbiguous');
            }
            if ($employeeId !== null && $employeeId !== '') {
                $author .= ' · '.$langs->trans('ZSCancellationSourceId', (string) $employeeId);
            }
            if ($source->descanulado_zs !== null && trim((string) $source->descanulado_zs) !== '') {
                $reason = (string) $source->descanulado_zs;
            }
        }
        $cellStyle = 'overflow-wrap:anywhere;word-break:break-word;white-space:normal';
        $rows = '<tr class="kf-cancellation-attribution"><td class="titlefield">'.dol_escape_htmltag($langs->trans('ZSCancellationBy')).'</td>';
        $rows .= '<td style="'.$cellStyle.'">'.dol_nl2br(dol_escape_htmltag($author));
        $rows .= '<div class="opacitymedium small">'.dol_escape_htmltag($langs->trans('ZSCancellationRecordedAccount')).'</div></td></tr>';
        $rows .= '<tr class="kf-cancellation-attribution"><td class="titlefield">'.dol_escape_htmltag($langs->trans('ZSCancellationReason')).'</td>';
        $rows .= '<td style="'.$cellStyle.'">'.dol_nl2br(dol_escape_htmltag($reason)).'</td></tr>';
        return $rows;
    }
}
