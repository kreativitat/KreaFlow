<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com> */
define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT') ?: dirname(__DIR__, 3));
require_once __DIR__ . '/../class/KreaFlowVacationReport.class.php';
function checkVacation($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$employee = (object) array('rowid'=>823, 'firstname'=>'Synthetic', 'lastname'=>'Employee', 'ref_employee'=>'0012');
$make = function ($start, $end, $mode = 0, $minutes = 0, $cutoff = 3) {
 return (object) array('fk_user'=>823,'date_start'=>$start,'date_end'=>$end,'halfday'=>$mode,'minutes_total'=>$minutes,'day_change_hour'=>$cutoff);
};
$project = function ($records, $year = 2026, $quotas = array()) use ($employee) {
 return KreaFlowVacationReport::project($year, array($employee), $records, $quotas, '2026-11-16');
};
foreach (array(array('2026-03-28 03:00:00','2026-03-31 03:00:00'), array('2026-10-24 03:00:00','2026-10-27 03:00:00')) as $range) {
 $r=$project(array($make($range[0],$range[1]))); checkVacation($r['employees'][823]['scheduled'] === 3, 'DST must preserve three calendar days');
}
$r=$project(array($make('2025-12-30 03:00:00','2026-01-03 03:00:00')));
checkVacation($r['employees'][823]['scheduled'] === 2, 'Clip at working-year boundary');
$r=$project(array($make('2024-02-28 03:00:00','2024-03-01 03:00:00')),2024);
checkVacation($r['employees'][823]['scheduled'] === 2, 'Leap day retained');
$r=$project(array($make('2026-01-01 02:00:00','2026-01-01 06:00:00',2)));
checkVacation(abs($r['employees'][823]['scheduled']-.375)<.00001, 'Hourly leave allocated by interval intersection');
foreach (array(array(1,0,.5),array(2,0,.25),array(3,120,.25)) as $partial) {
 $r=$project(array($make('2026-01-01 03:00:00','2026-01-01 05:00:00',$partial[0],$partial[1])));
 checkVacation(abs($r['employees'][823]['scheduled']-$partial[2])<.00001, 'Partial duration');
}
$r=$project(array($make('2026-01-01 00:00:00','2026-01-01 00:00:00'), $make('2026-01-02 00:00:00','2026-01-04 00:00:00')));
checkVacation($r['employees'][823]['scheduled'] === 4, 'Inclusive standalone card dates');
$r=$project(array($make('2026-01-01 00:00:00','2026-01-02 00:00:00',0,0,0)));
checkVacation($r['employees'][823]['scheduled'] === 1, 'Midnight planner half-open contract');
$leave=$make('2026-01-01 03:00:00','2026-01-02 03:00:00');
$r=$project(array($leave,$leave));
checkVacation($r['employees'][823]['scheduled'] === 1, 'Overlap cannot duplicate a calendar absence');
checkVacation($r['employees'][823]['entitlement'] === null, 'Missing quota must remain unavailable');
$r=$project(array($make('invalid','invalid')));
checkVacation($r['invalid_records'] === 1, 'Bad records disclosed');
$conf=(object) array('entity'=>7,'dolizsynch'=>(object)array('enabled'=>1));
$user=(object) array('socid'=>0,'rights'=>(object)array('dolizsynch'=>(object)array('shift'=>(object)array('schedule_vacations_view'=>1))));
checkVacation(KreaFlowVacationReport::canRead($conf,$user),'Authorized internal reader');
$user->socid=12; checkVacation(!KreaFlowVacationReport::canRead($conf,$user),'External denied');
$user->socid=0; $user->rights->dolizsynch->shift->schedule_vacations_view=0;
checkVacation(!KreaFlowVacationReport::canRead($conf,$user),'Permission denied');
class VacationNoQueryDb { public function query($sql) { throw new RuntimeException('QUERIED'); } }
try { KreaFlowVacationReport::load(new VacationNoQueryDb(),$conf,$user,2026,'2026-11-16'); throw new RuntimeException('Access allowed'); }
catch (RuntimeException $e) { checkVacation($e->getMessage()==='Vacation report access denied','Deny before SQL'); }
$active=$make('2026-01-01 03:00:00','2026-01-01 05:00:00',3,120);
$r=$project(array($active));
$empty=$r['employees'][823]; $empty['name']='Empty employee'; $empty['scheduled']=0; $empty['months']=array_fill(1,12,0); $empty['days']=array();
$r['employees'][824]=$empty;
$filtered=KreaFlowVacationReport::withoutEmptyEmployees($r);
checkVacation(array_keys($filtered['employees'])===array(823),'Hide zero-year employees while retaining fractional leave and IDs');
checkVacation(count($r['employees'])===2 && $filtered['employees'][823]===$r['employees'][823],'Do not mutate source, quotas or totals');
checkVacation(KreaFlowVacationReport::withoutEmptyEmployees($r,2)['employees']===array(),'Skip month without leave');
checkVacation(count(KreaFlowVacationReport::withoutEmptyEmployees($r,1)['employees'])===1,'Monthly roster includes only employees with leave');
if (!function_exists('dol_escape_htmltag')) { function dol_escape_htmltag($text) { return htmlspecialchars((string)$text,ENT_QUOTES,'UTF-8'); } }
class VacationTemplateLang { public function trans($key,...$args) { return $key; } }
$langs=new VacationTemplateLang(); $selectedYear=2026; $selectedMonth=0; $today='2026-11-16'; $companyName='Synthetic company';
$months=array(); for($month=1;$month<=12;$month++) $months[$month]='Month'.$month;
$report=$r; $report['has_vacation_type']=true; $report['holidays']=array();
ob_start(); require __DIR__.'/../tpl/vacation_report.tpl.php'; $html=ob_get_clean();
checkVacation(strpos($html,'Empty employee')===false,'Empty employee absent from desktop and phone layouts');
checkVacation(strpos($html,'id="vacation-month-1"')!==false && strpos($html,'id="vacation-month-2"')===false,'Only occupied month sections rendered');
$selectedMonth=2;
ob_start(); require __DIR__.'/../tpl/vacation_report.tpl.php'; $html=ob_get_clean();
checkVacation(strpos($html,'id="vacation-summary"')!==false && strpos($html,'id="vacation-month-1"')===false,'Annual summary survives empty selected month');

$types = array((object) array('rowid'=>12,'code'=>'OTHER','label'=>'Feriado'),
    (object) array('rowid'=>13,'code'=>'LOCAL','label'=>'Férias'));
checkVacation(KreaFlowVacationReport::vacationTypeIds($types) === array(13), 'Accented vacation label excludes public holidays');
$types[] = (object) array('rowid'=>14,'code'=>'CP','label'=>'Paid leave');
checkVacation(KreaFlowVacationReport::vacationTypeIds($types) === array(14), 'Configured codes take precedence');

$long = $make('2025-12-24 03:00:00','2026-02-06 03:00:00');
$short = $make('2025-12-29 03:00:00','2026-01-07 03:00:00');
$other = $make('2026-10-12 03:00:00','2026-10-13 03:00:00');
$long->rowid = 41;
$short->rowid = 42;
$other->rowid = 43;
$report = $project(array($long, $short, $other));
$staff = $report['employees'][823];
checkVacation($staff['scheduled'] === 37 && $staff['months'][2] === 5, 'Cap overlapping days and retain other months');
checkVacation(array_column($staff['overlapping_periods'], 'id') === array(41,42), 'Flag only references on overbooked dates');
$selectedMonth = 0;
ob_start(); require __DIR__.'/../tpl/vacation_report.tpl.php'; $html=ob_get_clean();
checkVacation(strpos($html,'LV41') !== false && strpos($html,'LV42') !== false && strpos($html,'LV43') === false
    && strpos($html,'05/02/2026') !== false && strpos($html,'06/01/2026') !== false, 'Show only affected periods clipped to this year');
$fixed = $project(array($short));
checkVacation($fixed['employees'][823]['scheduled'] === 6 && !$fixed['employees'][823]['overlapping_periods'],
    'Removing one mistaken entry leaves the intended dates and no warning');
$half = $make('2026-04-13 03:00:00','2026-04-14 03:00:00',1);
$paired = $project(array($half, $half));
// min(1, 0.5 + 0.5) can return either numeric type across PHP versions.
$pairedTotal = $paired['employees'][823]['scheduled'];
checkVacation(in_array($pairedTotal, array(1, 1.0), true) && !$paired['employees'][823]['overlapping_periods'],
    'Two half days do not exceed one day');
$report = $project(array($make('2026-04-25 03:00:00', '2026-04-26 03:00:00')));
$report['holidays'] = array('2026-04-25' => '25 Abril <test>');
$selectedMonth = 4;
ob_start(); require __DIR__.'/../tpl/vacation_report.tpl.php'; $html = ob_get_clean();
checkVacation(strpos($html, '25 Abril &lt;test&gt;') !== false && strpos($html, '25 Abril <test>') === false, 'Holiday names visible and escaped');
checkVacation(substr_count($html, 'kf-vacation-holiday kf-vacation-mark') === 2, 'Holiday and leave coexist on desktop and phone');
checkVacation(strpos($html, '2026-04-25: 1 · 25 Abril &lt;test&gt;') !== false, 'Phone holiday accessible name');
checkVacation(strpos($html, '<strong>25*</strong>') !== false, 'Visible dated holiday key also survives print');
if (getenv('KREAFLOW_HTML_TEST_OUTPUT')) file_put_contents(getenv('KREAFLOW_HTML_TEST_OUTPUT'), '<meta name="viewport" content="width=device-width, initial-scale=1"><style>'.file_get_contents(__DIR__.'/../css/vacation_report.css').'</style><div class="kf-vacation-report">'.$html.'</div>');
print "Vacation report regression checks passed\n";
