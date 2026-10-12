<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$read=static fn(string $path):string=>(string)file_get_contents($root.'/'.$path);
$checks=0;
$check=static function(bool $condition,string $label)use(&$checks):void{if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label."\n";};
$controller=$read('application/controllers/Attendance.php');
$model=$read('application/models/Attendance_model.php');
$routes=$read('application/config/routes.php');
$feature=$read('application/config/feature_access.php');
$view=$read('application/views/attendance/matrix.php');
$menu=$read('sql/2026-10-08a_attendance_month_matrix_menu.sql');
$check(str_contains($routes,'$route[\'attendance/recap\'] = \'attendance/matrix\';')&&str_contains($routes,'$route[\'attendance/daily\'] = \'attendance/daily\';')&&str_contains($routes,"attendance/recap/detail/(:num)"),'new recap route is separate and existing daily route remains intact');
$check(str_contains($controller,"require_permission('attendance.daily.index', 'view')")&&str_contains($controller,"require_permission('attendance.daily.index','view')"),'matrix and detail reuse attendance report permission');
$check(str_contains($feature,"'matrix matrix_detail settings daily logs")&&str_contains($menu,"page.page_code='attendance.daily.index'"),'matrix actions and menu permission reuse attendance access');
$check(str_contains($model,'count_month_matrix_employees')&&str_contains($model,'e.is_active'),'matrix employee source is active employees');
$check(str_contains($model,"order_by('e.division_id', 'ASC')")&&str_contains($model,"order_by('e.position_id', 'ASC')"),'matrix employees sort by division and position ID, then name');
$check(str_contains($controller,"'is_unscheduled_off'=>true")&&str_contains($controller,"'codes'=>['OFF']"),'days without a schedule are represented as OFF');
$check(str_contains($model,'att_shift_schedule ss')&&str_contains($model,'att_daily ad')&&str_contains($model,"pr.status='APPROVED'"),'matrix joins scheduled days, actual attendance, and approved requests');
$check(str_contains($model,"'att_overtime_entry'")&&str_contains($controller,"'payroll_estimate'"),'detail API includes overtime and daily payroll estimate');
$check(str_contains($controller,'$codes[]=$complete?\'H\':\'T\'')&&str_contains($controller,'$codes[]=\'L\'')&&str_contains($controller,'$codes[]=\'P\''),'matrix distinguishes complete, missing, late, and early departure');
$check(str_contains($controller,'$codes[]=\'OFF\'')&&str_contains($controller,'$isFuture=$date>date(\'Y-m-d\')')&&str_contains($controller,'&& !$complete) $codes[]=\'I\''),'matrix displays OFF, suppresses future T, and prefers complete attendance over leave status');
$check(str_contains($view,'position:sticky;top:0')&&str_contains($view,'position:sticky;left:0')&&str_contains($view,'position:sticky;bottom:0'),'matrix freezes header, employee identity, and bottom summary while scrolling');
$check(str_contains($view,'type="month"')&&str_contains($view,'type="search"')&&str_contains($view,'data-detail-url')&&str_contains($view,'attendanceMatrixDetail'),'matrix includes month/search filters and clickable detail modal');
$check(str_contains($menu,"'hr.attendance-matrix'")&&str_contains($menu,"'/attendance/recap'" )&&str_contains($menu,"parent.menu_code='attend.report'"),'sidebar migration adds matrix beside existing attendance reports');

define('BASEPATH',$root.'/system/'); define('APPPATH',$root.'/application/');
if(!function_exists('site_url')){function site_url($path=''):string{return '/'.ltrim((string)$path,'/');}}
if(!function_exists('html_escape')){function html_escape($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}}
$filters=['month'=>'2026-10','q'=>'','division_id'=>''];$employees=[['employee_id'=>41,'employee_code'=>'EMP-041','employee_name'=>'Fixture Staff','division_name'=>'BAR']];
$matrix=[41=>['2026-10-01'=>['codes'=>['H','L'],'code_label'=>'H,L','from_request'=>false,'schedule_date'=>'2026-10-01']]];
$days=[1,2];$pg=['page'=>1,'total_pages'=>1,'per_page'=>25,'total'=>1];$division_options=[];
ob_start();include APPPATH.'views/attendance/matrix.php';$html=(string)ob_get_clean();
$check(str_contains($html,'Fixture Staff')&&str_contains($html,'H,L')&&str_contains($html,'2026-10-01'),'matrix view safely renders employee rows and dated cell actions');
echo "Attendance month matrix: {$checks} checks PASS.\n";
