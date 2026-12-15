<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Metadata-only upgrade. Dry run by default; never reactivate the module.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$options = getopt('', array('apply', 'user-id:', 'groups:', 'edit-groups:', 'backup-dir:'));
define('NOLOGIN', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
require (getenv('DOLIBARR_TEST_ROOT') ?: dirname(__DIR__, 3)) . '/master.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/menubase.class.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/usergroup.class.php';
require_once dirname(__DIR__) . '/compatibility/dolizsynch/descriptor.php';

/** @return array<array<string,mixed>> Checked database rows. */
function monthlyInstallRows($db, $sql)
{
    $result = $db->query($sql);
    if (!$result) { throw new RuntimeException('Monthly report metadata query failed'); }
    $rows = array();
    while ($row = $db->fetch_object($result)) { $rows[] = (array) $row; }
    $db->free($result);
    return $rows;
}
try {
    $actor = new User($db);
    if (empty($options['user-id']) || !ctype_digit($options['user-id'])
        || $actor->fetch((int) $options['user-id']) <= 0 || empty($actor->admin) || empty($actor->statut)
        || !empty($actor->socid) || (int) $actor->entity !== 0) {
        throw new RuntimeException('An active internal global administrator --user-id is required');
    }
    $user = $actor; // Native group triggers use the authenticated maintenance actor.
    $rawGroups = $options['groups'] ?? '';
    if (!preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $rawGroups)) {
        throw new RuntimeException('Explicit comma-separated authorized --groups IDs are required');
    }
    $groupIds = array_values(array_unique(array_map('intval', explode(',', $rawGroups))));
    $rawEditGroups = $options['edit-groups'] ?? '';
    if ($rawEditGroups!=='' && !preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $rawEditGroups)) { throw new RuntimeException('Invalid --edit-groups IDs'); }
    $editGroupIds = $rawEditGroups==='' ? array() : array_values(array_unique(array_map('intval',explode(',',$rawEditGroups))));
    if (array_diff($editGroupIds,$groupIds)) { throw new RuntimeException('Edit groups must also be authorized report groups'); }
    $groups = monthlyInstallRows($db, 'SELECT rowid, nom, entity FROM ' . MAIN_DB_PREFIX . 'usergroup WHERE rowid IN (' . implode(',', $groupIds) . ') ORDER BY rowid');
    if (count($groups) !== count($groupIds)) { throw new RuntimeException('An authorized group does not exist'); }
    $entities = monthlyInstallRows($db, 'SELECT DISTINCT c.entity FROM ' . MAIN_DB_PREFIX . 'const c'
        . ' INNER JOIN ' . MAIN_DB_PREFIX . 'entity e ON e.rowid=c.entity AND e.active=1'
        . " WHERE c.name='MAIN_MODULE_DOLIZSYNCH' AND c.value='1' AND c.entity>0 ORDER BY c.entity");
    if (!$entities) { throw new RuntimeException('No active synchronization companies'); }
    $enabledEntities = array_fill_keys(array_map('intval', array_column($entities, 'entity')), true);
    $rightId = 1565581415;
    $permission = '($user->rights->dolizsynch->shift->schedule_vacations_view || $user->rights->dolizsynch->vacations_monthly->read)';
    $before = array(
        'rights' => monthlyInstallRows($db, 'SELECT * FROM ' . MAIN_DB_PREFIX . 'rights_def WHERE id=' . $rightId),
        'grants' => monthlyInstallRows($db, 'SELECT * FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id IN (' . $rightId . ',1565581112,156558304)'),
        'menus' => monthlyInstallRows($db, 'SELECT * FROM ' . MAIN_DB_PREFIX . "menu WHERE leftmenu IN ('degema_leaves','hrm_leaves','degema_schedule_vacations','hrm_schedule_vacations','degema_vacations_monthly','hrm_vacations_monthly') ORDER BY rowid"),
    );
    foreach ($before['rights'] as $right) {
        if ($right['module'] !== 'dolizsynch' || $right['perms'] !== 'vacations_monthly' || $right['subperms'] !== 'read') {
            throw new RuntimeException('Permission ID already has another meaning');
        }
    }
    $templates = array();
    foreach ((new modDoliZSynch($db))->menu as $menu) {
        if (in_array($menu['leftmenu'] ?? '', array('degema_vacations_monthly','hrm_vacations_monthly'), true)) { $templates[$menu['mainmenu']]=$menu; }
    }
    if (count($templates)!==2) { throw new RuntimeException('Monthly menu definitions missing'); }
    $changes = array('rights'=>0, 'grants'=>0, 'menus'=>0, 'parents'=>0, 'edit_grants'=>0);
    $apply = isset($options['apply']);
    if ($apply) {
        if (empty($options['backup-dir'])) { throw new RuntimeException('An explicit private --backup-dir is required'); }
        $directory = realpath($options['backup-dir']);
        $webRoot = realpath(DOL_DOCUMENT_ROOT);
        if (!$directory || !is_writable($directory) || $directory===$webRoot || strpos($directory, $webRoot . DIRECTORY_SEPARATOR)===0) {
            throw new RuntimeException('An existing writable private --backup-dir outside the web root is required');
        }
        $file = $directory . '/monthly-metadata-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
        $json = json_encode($before, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
        $oldMask = umask(0077);
        try {
            if ($json===false || file_put_contents($file,$json,LOCK_EX)===false || !chmod($file,0600)) { throw new RuntimeException('Metadata backup failed'); }
        } finally { umask($oldMask); }
        if ($db->begin()<=0) { throw new RuntimeException('Unable to begin metadata transaction'); }
    }
    foreach ($entities as $scope) {
        $entity = (int) $scope['entity'];
        $existing = monthlyInstallRows($db, 'SELECT id FROM ' . MAIN_DB_PREFIX . 'rights_def WHERE id=' . $rightId . ' AND entity=' . $entity);
        if (!$existing) {
            $changes['rights']++;
            if ($apply && !$db->query('INSERT INTO ' . MAIN_DB_PREFIX . 'rights_def (id,entity,libelle,module,perms,subperms,bydefault) VALUES ('
                . $rightId . ',' . $entity . ", 'View monthly vacations', 'dolizsynch', 'vacations_monthly', 'read', 0)")) {
                throw new RuntimeException('Unable to register report-only permission');
            }
        }
        foreach ($groups as $group) {
            if ((int) $group['entity']!==0 && (int) $group['entity']!==$entity) { continue; }
            if (in_array((int)$group['rowid'],$editGroupIds,true)) {
                $definitions = monthlyInstallRows($db,'SELECT module,perms,subperms FROM ' . MAIN_DB_PREFIX . 'rights_def WHERE id=1565581112 AND entity=' . $entity);
                if (count($definitions)!==1 || $definitions[0]['module']!=='dolizsynch' || $definitions[0]['perms']!=='shift' || $definitions[0]['subperms']!=='schedule_vacations_edit') { throw new RuntimeException('Native vacation-edit permission is unavailable'); }
                $nativeWrite = monthlyInstallRows($db,'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=156558405 AND entity=' . $entity . ' AND fk_usergroup=' . (int)$group['rowid']);
                $nativeRead = monthlyInstallRows($db,'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=156558304 AND entity=' . $entity . ' AND fk_usergroup=' . (int)$group['rowid']);
                if (count($nativeWrite)!==1 || count($nativeRead)!==1) { throw new RuntimeException('Vacation editor must already have native shift read/write permissions'); }
                $editGrants = monthlyInstallRows($db,'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=1565581112 AND entity=' . $entity . ' AND fk_usergroup=' . (int)$group['rowid']);
                if (!$editGrants) {
                    $changes['edit_grants']++;
                    if ($apply) {
                        $nativeGroup = new UserGroup($db);
                        if ($nativeGroup->fetch((int)$group['rowid'])<=0) { throw new RuntimeException('Authorized editor group disappeared'); }
                        $originalEntity=$conf->entity;
                        try { $conf->entity=$entity; if ($nativeGroup->addrights(1565581112,'','',$entity)<=0) { throw new RuntimeException('Vacation editor grant failed'); } }
                        finally { $conf->entity=$originalEntity; }
                        $verified = monthlyInstallRows($db,'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=1565581112 AND entity=' . $entity . ' AND fk_usergroup=' . (int)$group['rowid']);
                        $verifiedRead = monthlyInstallRows($db,'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=156558304 AND entity=' . $entity . ' AND fk_usergroup=' . (int)$group['rowid']);
                        $verifiedWrite = monthlyInstallRows($db,'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=156558405 AND entity=' . $entity . ' AND fk_usergroup=' . (int)$group['rowid']);
                        if (count($verified)!==1 || count($verifiedRead)!==1 || count($verifiedWrite)!==1) { throw new RuntimeException('Vacation editor grant readback failed'); }
                    }
                }
            }
            $grants = monthlyInstallRows($db, 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=' . $rightId . ' AND entity=' . $entity . ' AND fk_usergroup=' . (int) $group['rowid']);
            if ($grants) { continue; }
            $changes['grants']++;
            if ($apply) {
                $nativeGroup = new UserGroup($db);
                if ($nativeGroup->fetch((int) $group['rowid']) <= 0) { throw new RuntimeException('Authorized group disappeared'); }
                $originalEntity = $conf->entity;
                try {
                    $conf->entity = $entity;
                    if ($nativeGroup->addrights($rightId, '', '', $entity)<=0) { throw new RuntimeException('Native group grant failed'); }
                } finally { $conf->entity = $originalEntity; }
                $verified = monthlyInstallRows($db, 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup_rights WHERE fk_id=' . $rightId . ' AND entity=' . $entity . ' AND fk_usergroup=' . (int) $group['rowid']);
                if (count($verified)!==1) { throw new RuntimeException('Group grant readback failed'); }
            }
        }
    }
    foreach ($before['menus'] as $parent) {
        if ((int)$parent['entity']!==0 && !isset($enabledEntities[(int)$parent['entity']])) { continue; }
        if (!in_array($parent['leftmenu'], array('degema_leaves','hrm_leaves'),true)
            || $parent['perms'] !== '$user->rights->dolizsynch->shift->schedule_vacations_view') { continue; }
        $changes['parents']++;
        if ($apply && !$db->query('UPDATE ' . MAIN_DB_PREFIX . "menu SET perms='" . $db->escape($permission) . "' WHERE rowid=" . (int) $parent['rowid'] . ' AND entity=' . (int) $parent['entity'])) {
            throw new RuntimeException('Parent visibility update failed');
        }
    }
    foreach ($templates as $mainmenu=>$definition) {
        $anchors = array_values(array_filter($before['menus'], function ($row) use ($mainmenu) { return $row['leftmenu']===$mainmenu . '_schedule_vacations'; }));
        if (!$anchors) { throw new RuntimeException('An annual menu anchor is missing'); }
        foreach ($anchors as $anchor) {
            if ((int)$anchor['entity']!==0 && !isset($enabledEntities[(int)$anchor['entity']])) { continue; }
            $matches = array_values(array_filter($before['menus'], function ($row) use ($anchor,$definition) { return (int)$row['entity']===(int)$anchor['entity'] && $row['leftmenu']===$definition['leftmenu']; }));
            if ($matches) {
                if (count($matches)!==1 || $matches[0]['url']!==$definition['url'] || $matches[0]['perms']!==$permission) { throw new RuntimeException('Existing monthly menu differs; review it'); }
                continue;
            }
            $changes['menus']++;
            if (!$apply) { continue; }
            $menu = new Menubase($db);
            foreach (array('type','mainmenu','leftmenu','url','langs','perms','target','user','enabled') as $key) { $menu->$key=$definition[$key]; }
            $menu->menu_handler=$anchor['menu_handler']; $menu->module='dolizsynch'; $menu->entity=(int)$anchor['entity'];
            $menu->fk_menu=-1; $menu->fk_mainmenu=$mainmenu; $menu->fk_leftmenu=$mainmenu . '_leaves';
            $menu->title=$definition['titre']; $menu->position=(int)$anchor['position']; $menu->prefix='';
            $originalEntity=$conf->entity;
            try { $conf->entity=$menu->entity; $id=$menu->create($actor); } finally { $conf->entity=$originalEntity; }
            if ($id<=0) { throw new RuntimeException('Native menu creation failed'); }
            $verified=monthlyInstallRows($db,'SELECT entity,leftmenu,perms,url FROM ' . MAIN_DB_PREFIX . 'menu WHERE rowid=' . (int)$id);
            if (count($verified)!==1 || (int)$verified[0]['entity']!==$menu->entity || $verified[0]['perms']!==$permission || $verified[0]['url']!==$definition['url']) { throw new RuntimeException('Menu readback failed'); }
        }
    }
    if ($apply && $db->commit()<=0) { throw new RuntimeException('Metadata commit failed'); }
    echo json_encode(array('apply'=>$apply,'changes'=>$changes,'entities'=>array_column($entities,'entity'),'groups'=>array_column($groups,'nom')),JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $error) {
    if (!empty($apply)) { $db->rollback(); }
    fwrite(STDERR,$error->getMessage() . PHP_EOL);
    exit(1);
}
