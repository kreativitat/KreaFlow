<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com> */
define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT') ?: dirname(__DIR__, 3));
require_once __DIR__ . '/../class/KreaFlowMonthlyVacationReport.class.php';
function checkMonthly($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function monthlyLeave($id, $start, $end, $mode = 0, $minutes = 0) {
    return (object) array('rowid'=>$id, 'fk_user'=>77, 'firstname'=>'Synthetic', 'lastname'=>'Employee',
        'ref_employee'=>'T77', 'date_start'=>$start, 'date_end'=>$end, 'halfday'=>$mode,
        'minutes_total'=>$minutes, 'day_change_hour'=>3);
}
$project = function ($records, $year=2026) { return KreaFlowMonthlyVacationReport::project($year, $records); };
$r=$project(array(monthlyLeave(1,'2026-01-30 03:00:00','2026-02-03 03:00:00')));
checkMonthly(count($r['months'])===12, 'Keep all twelve ordered months in the projection');
checkMonthly($r['months'][1][77]['calendar_days']==2 && $r['months'][2][77]['calendar_days']==2,'Split cross-month leave');
checkMonthly($r['months'][1][77]['periods'][0]['end']==='2026-01-31','Clip January end');
checkMonthly($r['months'][2][77]['periods'][0]['start']==='2026-02-01','Clip February start');
checkMonthly($r['months'][2][77]['periods'][0]['id']===1,'Preserve source reference across months');
checkMonthly($r['months'][1][77]['weekdays']==1 && $r['months'][2][77]['weekdays']==1,'Count weekdays within each month');
checkMonthly($r['months'][3]===array(),'No employees without leave in the month');
$r=$project(array(monthlyLeave(2,'2026-01-31 03:00:00','2026-02-01 03:00:00')));
checkMonthly($r['months'][2]===array(),'Exclusive month boundary must not add another month');
$r=$project(array(monthlyLeave(3,'2025-12-30 03:00:00','2026-01-03 03:00:00')));
checkMonthly($r['months'][1][77]['calendar_days']==2 && $r['months'][12]===array(),'Clip cross-year period');
foreach (array(array('2026-03-28 03:00:00','2026-03-31 03:00:00',3),array('2026-10-24 03:00:00','2026-10-27 03:00:00',10)) as $case) {
    $r=$project(array(monthlyLeave(4,$case[0],$case[1])));
    checkMonthly($r['months'][$case[2]][77]['calendar_days']==3,'DST must preserve calendar days');
}
$r=$project(array(monthlyLeave(5,'2024-02-28 03:00:00','2024-03-01 03:00:00')),2024);
checkMonthly($r['months'][2][77]['calendar_days']==2 && $r['months'][3]===array(),'Leap day preserved');
$r=$project(array(monthlyLeave(6,'2026-01-31 23:00:00','2026-02-01 05:00:00',2)));
checkMonthly(abs($r['months'][1][77]['calendar_days']-.5)<.00001 && abs($r['months'][2][77]['calendar_days']-.25)<.00001,'Allocate hourly leave across operational months');
$r=$project(array(monthlyLeave(7,'2026-02-02 03:00:00','2026-02-03 03:00:00',1)));
checkMonthly($r['months'][2][77]['calendar_days']==.5 && $r['months'][2][77]['weekdays']==.5,'Half day');
$r=$project(array(monthlyLeave(8,'2026-02-02 03:00:00','2026-02-02 05:00:00',3,120)));
checkMonthly($r['months'][2][77]['calendar_days']==.25,'Minutes use configured working day');
$leave=monthlyLeave(9,'2026-02-02 03:00:00','2026-02-03 03:00:00');
$r=$project(array($leave,$leave));
checkMonthly($r['months'][2][77]['calendar_days']==1 && count($r['months'][2][77]['periods'])===2,'Cap employee total but retain all source periods');
$r=$project(array(monthlyLeave(10,'invalid','invalid')));
checkMonthly($r['invalid_records']===1,'Invalid source disclosed');
$conf=(object)array('entity'=>7,'dolizsynch'=>(object)array('enabled'=>1));
$user=(object)array('socid'=>0,'rights'=>(object)array('dolizsynch'=>(object)array('shift'=>(object)array(), 'vacations_monthly'=>(object)array('read'=>1))));
checkMonthly(KreaFlowMonthlyVacationReport::canRead($conf,$user),'Monthly-only reader allowed');
checkMonthly(!KreaFlowVacationReport::canRead($conf,$user),'Monthly grant must not grant annual access');
checkMonthly(!KreaFlowMonthlyVacationReport::canEdit($conf,$user),'Report-only reader has no edit links');
$user->rights->dolizsynch->shift->write=1;
checkMonthly(!KreaFlowMonthlyVacationReport::canEdit($conf,$user),'General shift editing alone must not expose report editing');
$user->rights->dolizsynch->vacations_monthly->write=1;
checkMonthly(KreaFlowMonthlyVacationReport::canEdit($conf,$user),'Explicit vacation editors have native edit links');
$user->rights->dolizsynch->shift->write=0;
checkMonthly(!KreaFlowMonthlyVacationReport::canEdit($conf,$user),'Native write permission still required');
$user->rights->dolizsynch->vacations_monthly->write=0;
$user->socid=8; checkMonthly(!KreaFlowMonthlyVacationReport::canRead($conf,$user),'External denied');
$user->socid=0; $conf->dolizsynch->enabled=0; checkMonthly(!KreaFlowMonthlyVacationReport::canRead($conf,$user),'Disabled provider denied');
$conf->dolizsynch->enabled=1; $user->rights->dolizsynch->vacations_monthly->read=0;
class MonthlyNoQueryDb { public function query($sql) { throw new RuntimeException('QUERIED'); } }
try { KreaFlowMonthlyVacationReport::load(new MonthlyNoQueryDb(),$conf,$user,2026); throw new RuntimeException('Unexpected access'); }
catch(RuntimeException $e) { checkMonthly($e->getMessage()==='Monthly vacation report access denied','Deny before SQL'); }
$user->rights->dolizsynch->shift->schedule_vacations_view=1;
checkMonthly(KreaFlowMonthlyVacationReport::canRead($conf,$user),'Existing annual readers retain access');
class MonthlyFixtureDb {
    public $queries=array(); private $rows=array();
    public $bounds=array('first_date'=>'2025-01-01','last_date'=>'2027-01-01');
    public $records;
    public function escape($value) { return addslashes($value); }
    public function query($sql) {
        $this->queries[]=$sql;
        if (strpos($sql,'c_holiday_types')!==false) $this->rows=array((object)array('rowid'=>3,'code'=>'CP','label'=>'Vacation'));
        elseif(strpos($sql,'MIN(')!==false) $this->rows=array((object)$this->bounds);
        else $this->rows=$this->records ?? array(monthlyLeave(11,'2026-01-01 03:00:00','2026-01-02 03:00:00'));
        return true;
    }
    public function fetch_object($result) { return array_shift($this->rows); }
    public function free($result) {}
}
if (!defined('MAIN_DB_PREFIX')) define('MAIN_DB_PREFIX','llx_');
if (!function_exists('getDolGlobalString')) { function getDolGlobalString($key,$default='') { return $default; } }
$db=new MonthlyFixtureDb(); $r=KreaFlowMonthlyVacationReport::load($db,$conf,$user,2026);
checkMonthly(count($db->queries)===3,'Bounded source query count');
foreach(array_slice($db->queries,1) as $sql) {
    checkMonthly(strpos($sql,'l.entity IS NULL OR l.entity IN (0, 7)')!==false,'Active company/global leave boundary in every source query');
    checkMonthly(strpos($sql,'l.fk_type IN (3)')!==false,'Vacation-only source queries');
}
checkMonthly(strpos($db->queries[0],'active = 1 AND entity IN (0, 7)')!==false,'Match annual type activation and ownership');
checkMonthly(in_array(2025,$r['years']) && in_array(2027,$r['years']),'Source years retained');

// Both selectors offer the next Lisbon year even on a company with no source rows.
$emptyDb = new MonthlyFixtureDb();
$emptyDb->bounds = array('first_date'=>null, 'last_date'=>null);
$emptyDb->records = array();
$currentYear = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y');
$annual = KreaFlowMonthlyVacationReport::loadAnnual($emptyDb, $conf, $user, $currentYear);
$monthly = KreaFlowMonthlyVacationReport::load($emptyDb, $conf, $user, $currentYear);
checkMonthly($annual['years'] === array($currentYear + 1, $currentYear) && $annual['years'] === $monthly['years'],
    'Allow planning before any vacation exists');
checkMonthly(!$annual['employees'] && !array_filter($monthly['months']), 'No bookings invented');
$selected = KreaFlowMonthlyVacationReport::loadAnnual($emptyDb, $conf, $user, 2095);
checkMonthly(in_array(2095, $selected['years'], true), 'Explicit year retained');
$user->rights->dolizsynch->shift->schedule_vacations_view = 0;
$user->rights->dolizsynch->vacations_monthly->read = 1;
try {
    KreaFlowMonthlyVacationReport::loadAnnual(new MonthlyNoQueryDb(), $conf, $user, 2027);
    throw new RuntimeException('Unexpected annual access');
} catch (RuntimeException $error) {
    checkMonthly($error->getMessage() === 'Annual vacation report access denied', 'Monthly readers denied before annual SQL');
}
$user->rights->dolizsynch->shift->schedule_vacations_view = 1;

$crossYearDb = new MonthlyFixtureDb();
$crossYearDb->records = array(monthlyLeave(51,'2026-12-30 03:00:00','2027-01-06 03:00:00'),
    monthlyLeave(52,'2027-01-04 03:00:00','2027-01-05 03:00:00'));
$annual = KreaFlowMonthlyVacationReport::loadAnnual($crossYearDb, $conf, $user, 2027);
$monthly = KreaFlowMonthlyVacationReport::load($crossYearDb, $conf, $user, 2027);
$staff = $annual['employees'][77];
checkMonthly($staff['scheduled'] === 5 && $staff['weekdays'] === 3 && count($staff['periods']) === 2,
    'Cap overlapping annual dates, preserving the two contributing records');
checkMonthly($staff['periods'] === $monthly['months'][1][77]['periods'] && $staff['periods'][0]['start'] === '2027-01-01'
    && $staff['periods'][0]['end'] === '2027-01-05', 'Year and month clip to the same inclusive dates');
$sorted = $annual;
$sorted['employees'][88] = $staff;
$sorted['employees'][88]['periods'][0]['id'] = 9;
$sorted['employees'][88]['periods'][1]['id'] = 100;
checkMonthly(KreaFlowMonthlyVacationReport::sortAnnualPeriods($sorted, '', '') === [1, 'desc']
    && $sorted['employees'][77]['periods'][0]['id'] === 52, 'Default to latest annual start');
foreach ([51, 51, 52, 52, 52] as $column => $first) {
    foreach (['asc', 'desc'] as $direction) {
        KreaFlowMonthlyVacationReport::sortAnnualPeriods($sorted, (string) $column, $direction);
        $expected = $direction === 'asc' ? $first : 103 - $first;
        checkMonthly(array_keys($sorted['employees']) === [77, 88]
            && $sorted['employees'][77]['periods'][0]['id'] === $expected
            && $sorted['employees'][88]['periods'][0]['id'] === ($expected === 51 ? 9 : 100)
            && $sorted['employees'][77]['scheduled'] === 5, "Sort annual groups $column $direction");
    }
}
checkMonthly(KreaFlowMonthlyVacationReport::sortAnnualPeriods($sorted, '99', 'asc') === [1, 'desc'],
    'Invalid annual sort falls back to latest start');
$previous = KreaFlowMonthlyVacationReport::loadAnnual($crossYearDb, $conf, $user, 2026);
checkMonthly($previous['employees'][77]['scheduled'] === 2 && $previous['employees'][77]['periods'][0]['end'] === '2026-12-31',
    'Clip at December 31 without counting part of January');
$crossYearDb->records = array(monthlyLeave(53,'2026-12-31 03:00:00','2027-01-01 03:00:00'));
checkMonthly(!KreaFlowMonthlyVacationReport::loadAnnual($crossYearDb, $conf, $user, 2027)['employees'],
    'January 1 cutoff is not a vacation in the next year');
$crossYearDb->records = array(monthlyLeave(54,'2027-03-26 03:00:00','2027-03-29 03:00:00'),
    monthlyLeave(55,'2027-03-29 03:00:00','2027-03-29 05:00:00',3,120));
$staff = KreaFlowMonthlyVacationReport::loadAnnual($crossYearDb, $conf, $user, 2027)['employees'][77];
checkMonthly($staff['scheduled'] === 3.25 && $staff['weekdays'] === 1.25, 'Annual DST and partial days');
if (!function_exists('dol_escape_htmltag')) { function dol_escape_htmltag($value) { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); } }
if (!function_exists('dol_buildpath')) { function dol_buildpath($path,$mode=0) { return '/custom'.$path; } }
if (!function_exists('dolGetButtonAction')) {
    function dolGetButtonAction($label,$text='',$type='default',$url='',$id='',$right=1,$params=array()) {
        return '<a class="'.dol_escape_htmltag($params['attr']['classOverride']??'butAction').'" id="'.dol_escape_htmltag($id).'" href="'.dol_escape_htmltag($url).'">'.dol_escape_htmltag($label).'</a>';
    }
}
class MonthlyTemplateLang {
    public function trans($key,...$args) {
        static $values=null;
        if ($values===null) {
            $values=array('Year'=>'Ano','Refresh'=>'Atualizar','Print'=>'Imprimir','Ref'=>'Ref.','DateStart'=>'Data de início','EndDate'=>'Data final');
            foreach (file(__DIR__.'/../langs/pt_PT/vacation_monthly.lang',FILE_IGNORE_NEW_LINES) as $line) {
                if (strpos($line,'=')!==false) { list($k,$v)=explode('=',$line,2); $values[$k]=$v; }
            }
            foreach (array('Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro') as $i=>$v) $values['Month'.sprintf('%02d',$i+1)]=$v;
        }
        return $values[$key]??$key;
    }
}
function newToken() { return 'synthetic-token'; }
function renderMonthlyFixture($report,$conf,$user) {
    $selectedYear=2026; $pageTitle='Synthetic report'; $langs=new MonthlyTemplateLang(); $mysoc=(object)array('name'=>'Synthetic company');
    ob_start(); require __DIR__.'/../tpl/vacation_monthly.tpl.php'; return ob_get_clean();
}
$user->rights->dolizsynch->shift->write=1;
$user->rights->dolizsynch->vacations_monthly->write=0;
$html=renderMonthlyFixture($r,$conf,$user);
checkMonthly(strpos($html,'/leaves/card.php')===false,'Read-only report must not expose native holiday editor links, even with general shift write');
checkMonthly(strpos($html,'LV11')!==false,'Read-only report retains source reference');
checkMonthly(strpos($html,'zsvacations_monthly_print.php')!==false && strpos($html,'name="year" value="2026"')!==false,'Read-only readers have selected-year PDF export');
$user->rights->dolizsynch->vacations_monthly->write=1;
$html=renderMonthlyFixture($r,$conf,$user);
checkMonthly(strpos($html,'&amp;action=edit')!==false,'Permitted editor receives native editing link');
checkMonthly(substr_count($html,'<table ')===1 && substr_count($html,'class="kf-vacation-monthly-month"')===1
    && strpos($html,'>Janeiro</th>')!==false,'Only January has a booking');
checkMonthly(strpos($html,'<article')===false && strpos($html,'<nav')===false,'No cards or month shortcuts');
checkMonthly(strpos($html,'zsvacations.php')===false && strpos($html,'month_report.php')===false,'No annual planner button');
checkMonthly(strpos($html,'Os períodos são repartidos')===false,'Remove method paragraph');
checkMonthly(strpos($html,'name="month"')===false,'Year-only filtering');
checkMonthly(strpos($html,'class="button" type="submit" id="vacations-monthly-print"')!==false,'PDF uses native neutral button class');

$empty=$project(array());
$empty['has_vacation_type']=true;
$emptyHtml=renderMonthlyFixture($empty,$conf,$user);
$emptyMessage=(new MonthlyTemplateLang())->trans('VacationMonthlyEmpty');
checkMonthly(substr_count($emptyHtml,$emptyMessage)===1 && strpos($emptyHtml,'<table ')===false
    && strpos($emptyHtml,'id="vacations-monthly-year"')!==false,'Empty year keeps the selector and shows one message');
foreach (array(array('has_vacation_type'=>false),array('invalid_records'=>1)) as $warning) {
    $warningHtml=renderMonthlyFixture($warning+$empty,$conf,$user);
    checkMonthly(strpos($warningHtml,'class="warning"')!==false && strpos($warningHtml,$emptyMessage)===false,
        'Preserve report warnings without suggesting the year has no bookings');
}
checkMonthly(strpos(renderMonthlyFixture(null,$conf,$user),$emptyMessage)===false,'A failed query is not an empty year');

$records=array(monthlyLeave(31,'2026-01-30 03:00:00','2026-02-03 03:00:00'),monthlyLeave(32,'2026-06-29 03:00:00','2026-06-30 03:00:00',1));
$fixture=$project($records); $fixture['has_vacation_type']=true;
$body=renderMonthlyFixture($fixture,$conf,$user);
preg_match_all('/<th scope="colgroup" colspan="6">([^<]+)<\/th>/', $body, $headings);
checkMonthly($headings[1]===array('Janeiro','Fevereiro','Junho') && substr_count($body,'LV31')===2
    && strpos($body,'LV32')!==false && strpos($body,$emptyMessage)===false,'Keep cross-month periods and a later half day in calendar order');
if (getenv('KREAFLOW_HTML_TEST_OUTPUT')) {
    file_put_contents(getenv('KREAFLOW_HTML_TEST_OUTPUT'),'<!doctype html><html lang="pt"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{font-family:Arial,sans-serif;margin:16px;color:#333}a{color:#444}.button,.butAction{font:inherit;padding:8px 12px;border:1px solid #aaa;background:#eee;text-decoration:none}table{width:100%}th{text-align:left}.liste_titre{background:#eee}select{font:inherit}</style><style>'.file_get_contents(__DIR__.'/../css/vacation_monthly.css').'</style>'.$body.'</html>');
}
$grouped=$project(array(monthlyLeave(41,'2026-01-05 03:00:00','2026-01-06 03:00:00'),monthlyLeave(42,'2026-01-12 03:00:00','2026-01-13 03:00:00')));
$grouped['has_vacation_type']=true;
$groupedHtml=renderMonthlyFixture($grouped,$conf,$user);
checkMonthly(substr_count($groupedHtml,'/user/card.php?id=77')===2,'Every sortable period retains its employee name');
checkMonthly(substr_count($groupedHtml,'class="kf-vacation-monthly-total"')===0,'Employee names have no totals subtitle');
checkMonthly(strpos($groupedHtml,'LV41')!==false && strpos($groupedHtml,'LV42')!==false,'All grouped periods remain visible');
print "Monthly vacation regression checks passed\n";
