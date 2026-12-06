<?php
declare(strict_types=1);
date_default_timezone_set('Atlantic/Canary');
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>getenv('DESPACHO_HTTPS')==='1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'),'samesite'=>'Lax']);
if(PHP_SAPI!=='cli')session_start();
else $_SESSION=[];
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$hash=getenv('DESPACHO_ADMIN_HASH');
if (!$hash && getenv('DESPACHO_ADMIN_HASH_FILE')) {$hash=trim((string)@file_get_contents(getenv('DESPACHO_ADMIN_HASH_FILE')));}
$dir=getenv('DESPACHO_DATA_DIR') ?: dirname(__DIR__).'/data';
if (!$hash || !is_dir($dir) || !is_writable($dir)) {http_response_code(503); exit('Instalación pendiente: configure la contraseña y el directorio de datos.');}
if(is_file($dir.'/maintenance.flag')){
 if(PHP_SAPI==='cli'&&($argv[1]??'')==='mail-worker')exit;
 if(PHP_SAPI!=='cli'){http_response_code(503);header('Retry-After: 120');exit('Mantenimiento del despacho. Inténtelo más tarde.');}
}
function session_epoch():string{global $dir;$path=$dir.'/session.epoch';return is_file($path)?trim((string)file_get_contents($path)):'';}
if(PHP_SAPI!=='cli'){
 $epoch=session_epoch();
 if(!hash_equals($epoch,(string)($_SESSION['epoch']??''))){$_SESSION=[];session_regenerate_id(true);}
 $_SESSION['epoch']=$epoch;
}
$db=new PDO('sqlite:'.$dir.'/despacho.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000; PRAGMA journal_mode=WAL;');
$db->exec("CREATE TABLE IF NOT EXISTS clients(id INTEGER PRIMARY KEY,name TEXT NOT NULL,email TEXT,phone TEXT,tax_id TEXT);
CREATE TABLE IF NOT EXISTS staff(id INTEGER PRIMARY KEY,name TEXT NOT NULL,email TEXT,department TEXT);
CREATE TABLE IF NOT EXISTS services(id INTEGER PRIMARY KEY,name TEXT NOT NULL,duration INTEGER NOT NULL CHECK(duration BETWEEN 15 AND 240),price_cents INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS cases(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),staff_id INTEGER NOT NULL REFERENCES staff(id),title TEXT NOT NULL,status TEXT NOT NULL,due TEXT,notes TEXT);
CREATE TABLE IF NOT EXISTS appointments(id INTEGER PRIMARY KEY,client_id INTEGER REFERENCES clients(id),staff_id INTEGER NOT NULL REFERENCES staff(id),service_id INTEGER NOT NULL REFERENCES services(id),starts TEXT NOT NULL,ends TEXT NOT NULL,status TEXT NOT NULL,mode TEXT NOT NULL,contact_name TEXT,contact_email TEXT,contact_phone TEXT,created TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS appointments_staff_time ON appointments(staff_id,starts,ends);
CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY,at TEXT NOT NULL,action TEXT NOT NULL,entity TEXT,entity_id INTEGER);
CREATE TABLE IF NOT EXISTS throttle(key TEXT PRIMARY KEY,window INTEGER NOT NULL,count INTEGER NOT NULL);");
function e($x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function q(string $sql,array $args=[]):PDOStatement{global $db;$s=$db->prepare($sql);$s->execute($args);return $s;}
function rows(string $sql,array $args=[]):array{return q($sql,$args)->fetchAll();}
function val(string $key,int $max=200):string{$v=$_POST[$key]??'';if(!is_string($v)||strlen($v)>$max)throw new RuntimeException('Campo no válido.');return trim($v);}
function req(string $key,int $max=200):string{$v=val($key,$max);if($v==='')throw new RuntimeException('Complete los campos obligatorios.');return $v;}
function email():string{$v=val('email');if($v!==''&&!filter_var($v,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Correo no válido.');return $v;}
function ident(string $key):int{$v=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$v)throw new RuntimeException('Seleccione un registro.');return $v;}
function choice(string $key,array $list):string{$v=req($key);if(!in_array($v,$list,true))throw new RuntimeException('Opción no válida.');return $v;}
function day(string $v):bool{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);return $d!==false && $d->format('Y-m-d')===$v;}
function audit(string $action,string $entity='',?int $id=null):void{[$actor,$actorId]=access_actor();q('INSERT INTO audit(at,action,entity,entity_id,actor_type,actor_id) VALUES(?,?,?,?,?,?)',[date('c'),$action,$entity,$id,$actor,$actorId]);}
function redirect(string $page):never{header('Location: ?p='.rawurlencode($page),true,303);exit;}
function throttle(string $type,int $limit,int $seconds):void{
 global $db;
 $key=hash('sha256',$type.'|'.($_SERVER['REMOTE_ADDR']??'local'));
 $now=time();$db->exec('BEGIN IMMEDIATE');
 try{q('DELETE FROM throttle WHERE window<?',[$now-86400]);
 $r=q('SELECT * FROM throttle WHERE key=?',[$key])->fetch();
 $count=($r && $r['window']>$now-$seconds)?(int)$r['count']+1:1;
 $window=$count===1?$now:(int)$r['window'];
 q('INSERT INTO throttle VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET window=excluded.window,count=excluded.count',[$key,$window,$count]);
 $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 if($count>$limit)throw new RuntimeException('Demasiados intentos. Inténtelo más tarde.');
}
function options(array $list,string $field='name',int $selected=0):string{$out='<option value="">Seleccione…</option>';foreach($list as $r)$out.='<option value="'.e($r['id']).'" '.($selected===(int)$r['id']?'selected':'').'>'.e($r[$field]).'</option>';return $out;}
function csrf():string{return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
function form(string $act):string{return '<form method="post">'.csrf().'<input type="hidden" name="action" value="'.e($act).'">';}
function field(string $name,string $label,string $type='text',bool $required=true,string $value=''):string{return '<label>'.e($label).'<input name="'.e($name).'" type="'.e($type).'" value="'.e($value).'" '.($required?'required':'').'></label>';}
function selectField(string $name,string $label,string $opts):string{return '<label>'.e($label).'<select required name="'.e($name).'">'.$opts.'</select></label>';}
function enums(array $values):string{return implode('',array_map(fn($v)=>'<option>'.e($v).'</option>',$values));}
function table(array $headers,array $data):void{echo '<div class="table"><table><thead><tr>';foreach($headers as $h)echo '<th>'.e($h).'</th>';echo '</tr></thead><tbody>';foreach($data as $r){echo '<tr>';foreach($r as $v)echo '<td>'.e($v).'</td>';echo '</tr>';}if(!$data)echo '<tr><td colspan="'.count($headers).'">No hay registros.</td></tr>';echo '</tbody></table></div>';}
require_once __DIR__.'/access.php';
access_audit_schema();
require_once __DIR__.'/availability.php';
availability_schema();
require_once __DIR__.'/crm.php';
crm_schema();
require_once __DIR__.'/work.php';
work_schema();
require_once __DIR__.'/mail.php';
mail_schema();
require_once __DIR__.'/finance.php';
finance_schema();
require_once __DIR__.'/portal.php';
portal_schema();
require_once __DIR__.'/team.php';
team_schema();
require_once __DIR__.'/selfservice.php';
selfservice_schema();
require_once __DIR__.'/recurring.php';
recurring_schema();
require_once __DIR__.'/brand.php';
brand_schema();
require_once __DIR__.'/assistant.php';
assistant_schema();
require_once __DIR__.'/corrections.php';
corrections_schema();
require_once __DIR__.'/security.php';
security_schema();
require_once __DIR__.'/export.php';
require_once __DIR__.'/xlsx.php';
require_once __DIR__.'/procedures.php';
procedures_schema();
require_once __DIR__.'/pdf.php';
require_once __DIR__.'/team_operations.php';
require_once __DIR__.'/fiscal.php';
fiscal_schema();
require_once __DIR__.'/fiscal_adjust.php';
fiscal_adjust_schema();
require_once __DIR__.'/vf_technical.php';
require_once __DIR__.'/vf_xml.php';
require_once __DIR__.'/vf_corrections_xml.php';
require_once __DIR__.'/vf_qr.php';
require_once __DIR__.'/vf_soap.php';
require_once __DIR__.'/vf_queue.php';
vf_queue_schema();
require_once __DIR__.'/vf_review.php';
vf_review_schema();
require_once __DIR__.'/readiness.php';
require_once __DIR__.'/performance.php';
performance_schema();
require_once __DIR__.'/lookup.php';
$brand=brand_info();
if(PHP_SAPI==='cli'){
 if(($argv[1]??'')==='health-check'){
  if(q('PRAGMA quick_check')->fetchColumn()!=='ok'||q('PRAGMA foreign_key_check')->fetch())exit(1);
  echo 'OK: esquema, SQLite y claves foráneas'.PHP_EOL;exit;
 }
 if(($argv[1]??'')==='mail-worker'){if(is_file($dir.'/maintenance.flag'))exit;echo 'Procesados: '.mail_process().PHP_EOL;exit;}
 exit(1);
}
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$admin=($_SESSION['admin']??false)===true;
if($admin&&(int)mfa_info()['revision']!==(int)($_SESSION['mfa_revision']??1)){$_SESSION=['epoch'=>session_epoch()];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));$admin=false;}
if($admin&&(access_expired((int)($_SESSION['admin_since']??0),(int)($_SESSION['admin_last']??0)))){
 $_SESSION=['epoch'=>session_epoch()];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));$admin=false;
}
if($admin)$_SESSION['admin_last']=time();
$page=is_string($_GET['p']??null)?$_GET['p']:'home';
$public=in_array($page,['booking','portal','team','help'],true);
$teamActor=team_identity();
$portalClient=portal_identity();
access_read_method($page);
if($page==='lookup')lookup_endpoint($admin,$teamActor);
if($page==='vf-demo-pdf')vf_demo_pdf($admin);
if($page==='vf-queue-xml')vf_queue_download($admin);
if($page==='vf-correction-xml')vf_correction_download($admin);
if($page==='vf-fixture-xml')vf_fixture_download($admin);
if($page==='vf-test-xml')vf_download($admin);
if($page==='contract-pdf')contract_pdf($admin);
if($page==='margin-pdf')margin_pdf($admin);
if($page==='payment-pdf')payment_pdf($admin);
if($page==='export-xlsx')export_xlsx($admin);
if($page==='finance-pdf')finance_pdf($admin);
if($page==='case-pdf')case_pdf($admin);
if($page==='export-csv')export_csv($admin);
if($page==='brand-logo')brand_logo();
if($page==='team-photo')team_photo_download($admin,$teamActor);
if($page==='portal-upload-download')portal_upload_download($admin);
if($page==='portal-download')portal_download($portalClient);
if($page==='download')document_download($admin);
if($page==='finance-print')finance_print($admin);
$error='';$notice=$_SESSION['notice']??'';unset($_SESSION['notice']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new RuntimeException('Sesión caducada. Recargue la página.');
  $action=req('action');
  if($action==='login'){
   throttle('login',10,900);
   if(!password_verify(req('password',1024),$hash))throw new RuntimeException('Credenciales incorrectas.');
   $mfaRevision=mfa_login(val('code',6));
   session_regenerate_id(true);$_SESSION=['epoch'=>session_epoch(),'mfa_revision'=>$mfaRevision];$_SESSION['admin']=true;$_SESSION['admin_since']=time();$_SESSION['admin_last']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));audit('login');redirect('home');
  }
  if($action==='team_login')team_login();
  if($action==='team_logout'&&$teamActor)team_logout();
  if(in_array($action,['team_password','team_task'],true))team_self_action($action,$teamActor);
  if(in_array($action,['team_record_action','team_case_progress','reception_book','reception_status'],true))team_operations($action,$teamActor);
  if($action==='portal_login')portal_login();
  if($action==='portal_logout'&&$portalClient)portal_logout();
  if($action==='portal_password')portal_password($portalClient);
  if(in_array($action,['portal_cancel_appointment','portal_reschedule','portal_quote_decide','portal_upload'],true))selfservice_action($action,$portalClient);
  if($action!=='public_book'&&!$admin)throw new RuntimeException('Acceso restringido.');
  if($action==='logout'){audit('logout');$_SESSION=[];session_destroy();redirect('home');}
  $id=null;$target=$page;
  switch($action){
   case 'vf_lab_review':
    vf_review_action();
   case 'vf_queue_add':
   case 'vf_queue_run':
    vf_queue_action($action);
   case 'fiscal_adjust':
    fiscal_adjust_action();
   case 'fiscal_config':
   case 'fiscal_series':
   case 'fiscal_simulate':
    fiscal_action($action);
   case 'procedure_new':
   case 'procedure_item':
   case 'procedure_remove':
   case 'procedure_archive':
   case 'procedure_apply':
    procedure_action($action);
   case 'mfa_prepare':
   case 'mfa_enable':
   case 'mfa_disable':
    security_action($action);
   case 'service_edit':
   case 'appointment_link':
   case 'admin_reschedule':
    corrections_action($action);
   case 'ai_config':
   case 'ai_remove_key':
   case 'ai_prepare':
   case 'ai_generate':
   case 'ai_save':
   case 'ai_delete':
   case 'ai_clear':
    assistant_action($action);
   case 'brand_save':
   case 'brand_logo':
   case 'brand_remove':
    brand_action($action);
   case 'contract_new':
   case 'contract_status':
   case 'contract_generate':
   case 'contract_batch':
   case 'staff_cost':
   case 'case_expense':
    recurring_action($action);
   case 'portal_upload_accept':
   case 'portal_upload_reject':
    portal_upload_admin($action);
   case 'team_department':
   case 'team_site':
   case 'office_save':
   case 'team_profile':
   case 'team_photo':
   case 'team_photo_remove':
   case 'team_account':
    team_admin_action($action);
   case 'portal_account':
   case 'portal_share':
    portal_admin_action($action);
   case 'finance_new':
   case 'finance_line':
   case 'finance_remove_line':
   case 'finance_status':
   case 'finance_convert':
   case 'finance_payment':
    finance_action($action);
   case 'mail_config':
   case 'mail_template':
   case 'mail_test':
   case 'mail_cancel':
    mail_action($action);
   case 'task_add':
   case 'task_toggle':
   case 'action_add':
   case 'case_edit':
    work_action($action);
   case 'doc_add':
   case 'doc_version':
   case 'request_add':
   case 'request_status':
    document_action($action);
   case 'client_edit':
   case 'contact_save':
   case 'contact_remove':
   case 'interaction_add':
    crm_action($action);
   case 'schedule_save':
   case 'block_add':
   case 'block_remove':
    availability_action($action);$_SESSION['notice']='Disponibilidad actualizada.';header('Location: ?p=availability&staff='.ident('staff'),true,303);exit;
   case 'client':
    $tax=val('tax_id',30);if($tax!==''&&q("SELECT 1 FROM clients WHERE upper(replace(trim(tax_id),' ',''))=upper(replace(trim(?),' ',''))",[$tax])->fetchColumn())throw new RuntimeException('Ya existe un cliente con este identificador fiscal.');
    q('INSERT INTO clients(name,email,phone,tax_id) VALUES(?,?,?,?)',[req('name'),email(),val('phone',40),val('tax_id',30)]);$target='clients';break;
   case 'staff':
    q('INSERT INTO staff(name,email,department) VALUES(?,?,?)',[req('name'),email(),val('department')]);$target='staff';break;
   case 'service':
    $minutes=ident('duration');$price=finance_decimal(req('price',20));
    if($minutes<15||$minutes>240||$minutes%15)throw new RuntimeException('Duración o tarifa no válida.');
    q('INSERT INTO services(name,duration,price_cents) VALUES(?,?,?)',[req('name'),$minutes,$price]);$target='services';break;
   case 'case':
    $due=val('due',10);if($due!==''&&!day($due))throw new RuntimeException('Fecha no válida.');
    q('INSERT INTO cases(client_id,staff_id,title,status,due,notes) VALUES(?,?,?,?,?,?)',[ident('client'),ident('staff'),req('title'),'Abierto',$due,val('notes',5000)]);$target='cases';break;
   case 'case_status':
    $id=ident('id');$status=choice('status',['Abierto','En tramitación','Pendiente de cliente','Cerrado']);$db->exec('BEGIN IMMEDIATE');try{if($status==='Cerrado'&&q('SELECT 1 FROM case_tasks WHERE case_id=? AND done=0',[$id])->fetchColumn())throw new RuntimeException('Complete las tareas pendientes antes de cerrar.');q('UPDATE cases SET status=? WHERE id=?',[$status,$id]);$db->exec('COMMIT');}catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}$target='cases';break;
   case 'book':
   case 'public_book':
    $isPublic=$action==='public_book';
    if($isPublic){throttle('booking',10,3600);if(val('consent')!=='yes')throw new RuntimeException('Debe aceptar el aviso de privacidad.');}
    $staff=ident('staff');$service=ident('service');
    $duration=q('SELECT duration FROM services WHERE id=?',[$service])->fetchColumn();
    if(!$duration||!q('SELECT id FROM staff WHERE id=?',[$staff])->fetchColumn())throw new RuntimeException('Profesional o servicio inexistente.');
    $date=req('date',10);$time=req('time',5);
    $start=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$date.' '.$time);
    if(!$start||$start->format('Y-m-d H:i')!==$date.' '.$time||((int)$start->format('i'))%15!==0)throw new RuntimeException('Fecha u hora no válida.');
    $end=$start->modify('+'.(int)$duration.' minutes');
    if($start<=new DateTimeImmutable()||$start>new DateTimeImmutable('+90 days'))throw new RuntimeException('Seleccione una fecha futura dentro de los próximos 90 días.');
    $client=$isPublic?($portalClient?:null):ident('client');
    $name=$isPublic&&!$portalClient?req('name'):null;$mail=$isPublic&&!$portalClient?email():null;$phone=$isPublic&&!$portalClient?req('phone',40):null;
    if($isPublic&&$portalClient){$pc=q('SELECT c.name,c.phone,coalesce(nullif(c.email,\'\'),a.login) email FROM clients c JOIN portal_accounts a ON a.client_id=c.id WHERE c.id=?',[$portalClient])->fetch();$name=$pc['name'];$mail=$pc['email'];$phone=$pc['phone'];}
    if($isPublic&&$mail==='')throw new RuntimeException('Introduzca un correo.');
    $mode=choice('mode',['Presencial','Telefónica','Videollamada']);
    $db->exec('BEGIN IMMEDIATE');
    try{
     if($isPublic&&$portalClient&&portal_identity()!==$portalClient)throw new RuntimeException('Sesión revocada.');
     $currentDuration=q('SELECT duration FROM services WHERE id=?',[$service])->fetchColumn();
     if((int)$currentDuration!==(int)$duration)throw new RuntimeException('El servicio ha cambiado. Consulte de nuevo la disponibilidad.');
     if(!available($staff,$start,$end))throw new RuntimeException('Horario no disponible para este profesional.');
     if(q("SELECT 1 FROM appointments WHERE staff_id=? AND status IN ('Pendiente','Confirmada') AND starts<? AND ends>? LIMIT 1",[$staff,$end->format('Y-m-d H:i'),$start->format('Y-m-d H:i')])->fetchColumn())throw new RuntimeException('Franja ocupada. Seleccione otra hora.');
     q('INSERT INTO appointments(client_id,staff_id,service_id,starts,ends,status,mode,contact_name,contact_email,contact_phone,created) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$client,$staff,$service,$start->format('Y-m-d H:i'),$end->format('Y-m-d H:i'),$isPublic?'Pendiente':'Confirmada',$mode,$name,$mail,$phone,date('c')]);
     $id=(int)$db->lastInsertId();audit($action,'appointments',$id);mail_appointment($id,$isPublic?'request':'confirm');$db->exec('COMMIT');
    }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
    $_SESSION['notice']=$isPublic?'Solicitud registrada. El despacho debe confirmar la cita.':'Cita registrada.';redirect($isPublic?'booking':'agenda');
   case 'appointment_status':
    $id=ident('id');$status=choice('status',['Confirmada','Cancelada','Realizada','No presentada']);
    $db->exec('BEGIN IMMEDIATE');
    try{
     $a=q('SELECT * FROM appointments WHERE id=?',[$id])->fetch();
     if(!$a||!in_array($a['status'],['Pendiente','Confirmada'],true))throw new RuntimeException('La cita ya está cerrada.');
     if($status==='Confirmada'&&$a['starts']<=date('Y-m-d H:i'))throw new RuntimeException('La cita ya ha pasado.');
     if(in_array($status,['Realizada','No presentada'],true)&&$a['starts']>date('Y-m-d H:i'))throw new RuntimeException('La cita aún no ha comenzado.');
     if($status==='Confirmada'&&!$a['client_id']){
      if(q("SELECT 1 FROM clients WHERE lower(trim(email))=lower(trim(?)) AND email<>''",[$a['contact_email']])->fetchColumn())throw new RuntimeException('Existe una ficha con ese correo. Compruebe la identidad y vincule al cliente existente antes de confirmar.');
      q('INSERT INTO clients(name,email,phone) VALUES(?,?,?)',[$a['contact_name'],$a['contact_email'],$a['contact_phone']]);
      q('UPDATE appointments SET client_id=? WHERE id=?',[(int)$db->lastInsertId(),$id]);
     }
     q('UPDATE appointments SET status=? WHERE id=?',[$status,$id]);audit($action,'appointments',$id);if($status==='Confirmada')mail_appointment($id,'confirm');elseif($status==='Cancelada')mail_appointment($id,'cancel');$db->exec('COMMIT');
    }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
    $_SESSION['notice']='Estado actualizado.';redirect('agenda');
   default:throw new RuntimeException('Operación no disponible.');
  }
  audit($action,$target,$id??(int)$db->lastInsertId());$_SESSION['notice']='Registro guardado.';redirect($target);
 }catch(PDOException $ex){error_log($ex->getMessage());$error='No se pudo guardar el registro. Compruebe los datos.';}
 catch(RuntimeException $ex){$error=$ex->getMessage();}
}
if(!$admin&&!$public)$page='login';
$nav=['home'=>'Resumen','agenda'=>'Agenda y citas','availability'=>'Disponibilidad','clients'=>'Clientes','staff'=>'Profesionales','organization'=>'Organización','branding'=>'Identidad corporativa','services'=>'Servicios','cases'=>'Expedientes','tasks'=>'Tareas y plazos','procedures'=>'Plantillas de procedimientos','documents'=>'Documentos','mail'=>'Comunicaciones','assistant'=>'Asistente IA','finance'=>'Gestión económica','fiscal'=>'Facturación · pruebas','fiscal-adjust'=>'Rectificaciones · pruebas','vf-technical'=>'VERI*FACTU · laboratorio','vf-queue'=>'Cola de remisión · pruebas','contracts'=>'Contratos e igualas','reports'=>'Informes de dirección','portal-admin'=>'Portal clientes','security'=>'Seguridad','audit'=>'Auditoría','readiness'=>'Comprobar instalación','help'=>'Ayuda'];
if($admin&&!$public&&!isset($nav[$page]))$page='home';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($brand['commercial_name'])?> · Despacho360</title><link rel="stylesheet" href="style.css"><script src="lookup.js" defer></script><script src="layout.js" defer></script></head><body class="palette-<?=e($brand['palette'])?>"><a class="skip-link" href="#main-content">Saltar al contenido</a>
<?php if($admin&&!$public)render_navigation($nav,$page,$brand);?>
<div class="<?= $admin&&!$public?'workspace':'public' ?>"><header><div class="header-brand"><?php if($brand['has_logo']):?><img src="?p=brand-logo" alt=""><?php endif;?><strong><?=e($brand['commercial_name'])?></strong></div><span><?=e($brand['tagline'])?> · v1.0.0-rc.1 piloto</span></header><main id="main-content" tabindex="-1">
<?php if($error):?><div class="message error"><?=e($error)?></div><?php endif;if($notice):?><div class="message"><?=e($notice)?></div><?php endif;?>
<?php if($page==='login'):?><section class="auth"><span class="eyebrow">ACCESO PROFESIONAL</span><h1>Bienvenido a Despacho360</h1><p>Acceda al espacio privado de gestión.</p><?=form('login').field('password','Contraseña','password').(mfa_info()['secret']!==''?field('code','Código de verificación (6 dígitos)'): '')?><button>Entrar</button></form><p><a href="?p=booking">Solicitar una cita</a> · <a href="?p=portal">Portal del cliente</a> · <a href="?p=team">Acceso del personal</a></p></section>
<?php elseif($page==='readiness'):?><?php render_readiness();?>
<?php elseif($page==='help'):?><?php render_help($admin);?>
<?php elseif($page==='security'):?><?php render_security();?>
<?php elseif($page==='team'):?><?php render_team($teamActor);?>
<?php elseif($page==='organization'):?><?php render_organization();?>
<?php elseif($page==='portal'):?><?php render_portal($portalClient);?>
<?php elseif($page==='portal-admin'):?><?php render_portal_admin();?>
<?php elseif($page==='booking'):?><?php render_free_slots();?><section class="auth" id="booking-form"><span class="eyebrow">ATENCIÓN AL CLIENTE</span><h1>Solicite una cita</h1><p>La reserva queda pendiente de confirmación por el despacho. Consulte las horas libres según el profesional y el servicio (hora canaria).</p>
<?=form('public_book').($portalClient?'<p>La solicitud se vinculará a su cuenta privada.</p>':field('name','Nombre y apellidos').field('email','Correo electrónico','email').field('phone','Teléfono','tel')).selectField('service','Servicio',options(rows('SELECT * FROM services ORDER BY name'),'name',(int)($_GET['service']??0))).selectField('staff','Profesional',options(rows('SELECT * FROM staff ORDER BY name'),'name',(int)($_GET['staff']??0))).field('date','Fecha','date',true,is_string($_GET['date']??null)?$_GET['date']:'').field('time','Hora (intervalos de 15 minutos)','time',true,is_string($_GET['time']??null)?$_GET['time']:'').selectField('mode','Modalidad',enums(['Presencial','Telefónica','Videollamada']))?><label class="check"><input type="checkbox" name="consent" value="yes" required> He leído el aviso: los datos se emplean para tramitar mi solicitud de cita.</label><button>Solicitar cita</button></form><p class="muted">Versión piloto: no introduzca datos personales reales hasta que el despacho publique su información de privacidad completa.</p><a href="?p=home">Acceso profesional</a></section>
<?php elseif($page==='home'):?><?php render_dashboard();?>
<?php elseif($page==='assistant'):?><?php render_assistant();?>
<?php elseif($page==='branding'):?><?php render_branding();?>
<?php elseif($page==='clients'):?><?php render_crm();?>
<?php elseif($page==='staff'):?><?php render_team_admin();?>
<?php elseif($page==='services'):?><?php render_services();?>
<?php elseif($page==='contracts'):?><?php render_contracts();?>
<?php elseif($page==='reports'):?><?php render_reports();render_exports();?>
<?php elseif($page==='vf-queue'):?><?php render_vf_queue();?>
<?php elseif($page==='vf-technical'):?><?php render_vf_technical();?>
<?php elseif($page==='fiscal-adjust'):?><?php render_fiscal_adjust();?>
<?php elseif($page==='fiscal'):?><?php render_fiscal();?>
<?php elseif($page==='finance'):?><?php render_finance();?>
<?php elseif($page==='mail'):?><?php render_mail();?>
<?php elseif($page==='documents'):?><?php render_documents();?>
<?php elseif($page==='procedures'):?><?php render_procedures();?>
<?php elseif($page==='tasks'):?><?php render_tasks();?>
<?php elseif($page==='cases'&&crm_id()):?><?php render_case_detail(crm_id());?>
<?php elseif($page==='cases'):?><h1>Expedientes</h1><section><h2>Abrir expediente</h2><?=form('case').lookup_field('client','Cliente','clients',(int)(is_scalar($_GET['client']??null)?$_GET['client']:0)).selectField('staff','Responsable',options(rows('SELECT * FROM staff ORDER BY name'))).field('title','Asunto').field('due','Vencimiento','date',false)?><label>Notas<textarea name="notes" maxlength="5000"></textarea></label><button>Abrir expediente</button></form></section><section><h2>Expedientes registrados</h2><?php foreach(cases_listing() as $r):?><article class="record"><strong><a href="?p=cases&amp;id=<?=e($r['id'])?>">EXP-<?=e(sprintf('%06d',$r['id']))?> · <?=e($r['title'])?></a></strong><p><?=e($r['client'])?> · <?=e($r['staff'])?> · <?=e($r['status'])?> · <?=e($r['due'])?></p><p><?=e($r['notes'])?></p><?=form('case_status')?><input type="hidden" name="id" value="<?=e($r['id'])?>"><?=selectField('status','Nuevo estado',enums(['Abierto','En tramitación','Pendiente de cliente','Cerrado']))?><button>Actualizar</button></form></article><?php endforeach;?></section>
<?php elseif($page==='availability'):?><h1>Disponibilidad de profesionales</h1><?php render_availability();?>
<?php elseif($page==='agenda'):?><h1>Agenda y citas</h1><?php require_once __DIR__.'/calendar.php'; render_calendar();?><section><h2>Nueva cita</h2><?=form('book').lookup_field('client','Cliente','clients',(int)(is_scalar($_GET['client']??null)?$_GET['client']:0)).selectField('staff','Profesional',options(rows('SELECT * FROM staff ORDER BY name'))).selectField('service','Servicio',options(rows('SELECT * FROM services ORDER BY name'))).field('date','Fecha','date',true,date('Y-m-d')).field('time','Hora','time').selectField('mode','Modalidad',enums(['Presencial','Telefónica','Videollamada']))?><button>Registrar cita</button></form></section><section id="agenda-list"><h2>Agenda cronológica</h2><form method="get" class="filter"><input type="hidden" name="p" value="agenda"><?=field('date','Filtrar por día','date',false,is_string($_GET['date']??null)?$_GET['date']:'')?><button>Filtrar</button><a href="?p=agenda">Ver todas</a></form><?php $filter=is_string($_GET['date']??null)&&day($_GET['date'])?$_GET['date']:null;foreach(appointment_listing($filter) as $r):?><article class="record" id="cita-<?=e($r['id'])?>"><strong><?=e($r['starts'])?> – <?=e(substr($r['ends'],11))?> · <?=e($r['service'])?></strong><p><?=e($r['client'])?> · <?=e($r['staff'])?> · <?=e($r['mode'])?> · <b><?=e($r['status'])?></b></p><?php if(!$r['client_id']):?><p><?=e($r['contact_email'])?> · <?=e($r['contact_phone'])?></p><?php endif;if(in_array($r['status'],['Pendiente','Confirmada'],true)):?><?=form('appointment_status')?><input type="hidden" name="id" value="<?=e($r['id'])?>"><?=selectField('status','Cambiar estado',enums(['Confirmada','Cancelada','Realizada','No presentada']))?><button>Actualizar cita</button></form><?php endif;render_appointment_corrections($r);?></article><?php endforeach;?></section>
<?php elseif($page==='audit'):?><h1>Registro de actividad</h1><section><?php table(['Fecha','Actor','ID actor','Acción','Entidad','Registro'],rows('SELECT at,actor_type,actor_id,action,entity,entity_id FROM audit ORDER BY id DESC LIMIT 200'));?></section><?php endif;?>
</main><footer>Despacho360 · Versión piloto 1.0.0-RC1</footer></div></body></html>
