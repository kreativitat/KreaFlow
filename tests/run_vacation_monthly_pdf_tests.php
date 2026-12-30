<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com> */
define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT') ?: dirname(__DIR__, 3));
require_once __DIR__ . '/../class/KreaFlowMonthlyVacationPdf.class.php';
require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf.php';

// Exercise the real bundled PDF engine without a database or application session.
function pdf_getInstance($format) {
    return new TCPDF('P', 'mm', $format, true, 'UTF-8', false);
}
function pdf_getPDFFont($langs) { return 'dejavusans'; }
function checkMonthlyPdf($ok, $message) { if (!$ok) throw new RuntimeException($message); }
class MonthlyPdfFixtureLang {
    public $sections = array();
    public $values = array('Ref'=>'Ref.', 'DateStart'=>'Data de início', 'EndDate'=>'Data final', 'Page'=>'Página');
    public function __construct() {
        foreach (file(__DIR__.'/../langs/pt_PT/vacation_monthly.lang', FILE_IGNORE_NEW_LINES) as $line) {
            if (strpos($line, '=')!==false) { list($key,$value)=explode('=',$line,2); $this->values[$key]=$value; }
        }
        foreach (array('Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro') as $index=>$name) {
            $this->values['Month'.sprintf('%02d',$index+1)]=$name;
        }
    }
    public function transnoentities($key,...$args) {
        if (preg_match('/^Month[0-9]{2}$/', $key) || $key==='VacationMonthlyEmpty') {
            $this->sections[]=$key;
        }
        $text=$this->values[$key]??$key;
        return $args ? vsprintf($text,$args) : $text;
    }
}
$langs=new MonthlyPdfFixtureLang();
$records=array();
for ($i=1;$i<=42;$i++) {
    $records[]=(object)array('rowid'=>1000+$i,'fk_user'=>77,'firstname'=>'João António da Conceição - funcionário de demonstração com um nome bastante comprido para validar a quebra de linha',
        'lastname'=>'Álvares e Sá','ref_employee'=>'T77','date_start'=>'2026-01-30 03:00:00','date_end'=>'2026-02-03 03:00:00','halfday'=>0,'minutes_total'=>0,'day_change_hour'=>3);
}
$records[]=(object)array('rowid'=>2001,'fk_user'=>78,'firstname'=>'Maria <b>nome literal</b>','lastname'=>'Teste & Companhia','ref_employee'=>'T78',
    'date_start'=>'2026-06-29 03:00:00','date_end'=>'2026-06-30 03:00:00','halfday'=>1,'minutes_total'=>0,'day_change_hour'=>3);
$report=KreaFlowMonthlyVacationReport::project(2026,$records);
$report['has_vacation_type']=true;
$employees=$report['months'][1];
$ids=range(1001,1042);
$reverse=array_reverse($ids);
$ordered=KreaFlowMonthlyVacationPdf::orderedPeriods($employees,$reverse);
checkMonthlyPdf(array_column(array_column($ordered,'period'),'id')===$reverse,'PDF follows exact browser descending order');
$ordered=KreaFlowMonthlyVacationPdf::orderedPeriods($employees,array(999999,1003,1003,'1002',array(1001)));
$expected=array_merge(array(1003),array_values(array_diff($ids,array(1003))));
checkMonthlyPdf(array_column(array_column($ordered,'period'),'id')===$expected,'Forged, duplicate and malformed IDs cannot add, hide or duplicate authorized periods');
checkMonthlyPdf(count(KreaFlowMonthlyVacationPdf::orderedPeriods($employees,'invalid'))===42,'Malformed month order retains all periods');
$largeOrder=array_merge(range(100000,105999),$reverse);
$largeRows=KreaFlowMonthlyVacationPdf::orderedPeriods($employees,$largeOrder);
checkMonthlyPdf(strlen(json_encode($largeOrder))>32768 && array_column(array_column($largeRows,'period'),'id')===$reverse,'Orders above 32 KiB and 5000 IDs retain the selected sequence');
$defaultRows=KreaFlowMonthlyVacationPdf::orderedPeriods($employees);
checkMonthlyPdf(array_column(array_column($defaultRows,'period'),'id')===$ids,'Default PDF ordering is deterministic');
$bytes=KreaFlowMonthlyVacationPdf::render($report,'Empresa sintética de demonstração',$langs);
checkMonthlyPdf(substr($bytes,0,5)==='%PDF-','Real PDF bytes');
checkMonthlyPdf($langs->sections===array('Month01','Month02','Month06'),'Only months with periods receive PDF headings');
// TCPDF clears internal page state after Output(); count the generated page dictionaries.
$pages=preg_match_all('/\/Type\s*\/Page\b/', $bytes);
checkMonthlyPdf($pages===9,'Nine equal-height long-name fixture pages with no spurious footer pages');
$output=getenv('KREAFLOW_PDF_TEST_OUTPUT');
if ($output && file_put_contents($output,$bytes)===false) throw new RuntimeException('Unable to save synthetic PDF fixture');
$empty=KreaFlowMonthlyVacationReport::project(2026,array()); $empty['has_vacation_type']=true;
$langs->sections=array();
$emptyBytes=KreaFlowMonthlyVacationPdf::render($empty,'Empresa sintética',$langs);
checkMonthlyPdf(substr($emptyBytes,0,5)==='%PDF-','Empty year exports successfully');
checkMonthlyPdf(preg_match_all('/\/Type\s*\/Page\b/', $emptyBytes)===1 && $langs->sections===array('VacationMonthlyEmpty'),
    'An empty year exports one page with one message and no month headings');
$template=file_get_contents(__DIR__.'/../tpl/vacation_monthly.tpl.php');
checkMonthlyPdf(strpos($template,'zsvacations_monthly_print.php')!==false,'Print action targets dedicated export');
checkMonthlyPdf(strpos($template,'<form method="post" action=')!==false && strpos($template,'name="token"')!==false,'Print order uses POST with native CSRF token instead of a large URL');
$script = file_get_contents(__DIR__.'/../js/vacation_monthly.js');
checkMonthlyPdf(is_string($script) && $script !== '', 'Monthly vacation JavaScript is available');
checkMonthlyPdf(strpos($script,'window.print')===false,'Do not print browser interface');
print 'Monthly vacation PDF checks passed; fixture pages='.$pages.PHP_EOL;
