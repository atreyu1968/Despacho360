<?php
// Additive audit migration; historical records are deliberately not attributed retroactively.
function access_audit_schema():void{
 global $db;
 $names=array_column(rows('PRAGMA table_info(audit)'),'name');
 if(in_array('actor_type',$names,true)&&in_array('actor_id',$names,true))return;
 $db->exec('BEGIN IMMEDIATE');
 try{
  $names=array_column(rows('PRAGMA table_info(audit)'),'name');
  if(!in_array('actor_type',$names,true))$db->exec("ALTER TABLE audit ADD COLUMN actor_type TEXT NOT NULL DEFAULT 'Sin atribuir'");
  if(!in_array('actor_id',$names,true))$db->exec('ALTER TABLE audit ADD COLUMN actor_id INTEGER');
  $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
}
function access_actor():array{
 if(PHP_SAPI==='cli')return ['Sistema',null];
 if(($_SESSION['admin']??false)===true)return ['Administrador',null];
 if(!empty($_SESSION['team_staff']))return ['Personal',(int)$_SESSION['team_staff']];
 if(!empty($_SESSION['portal_client']))return ['Cliente',(int)$_SESSION['portal_client']];
 return ['Anónimo',null];
}
function access_expired(int $since,int $last,?int $now=null):bool{
 $now=$now??time();
 return $since<=0||$last<$since||$since>$now||$last>$now||$now-$since>28800||$now-$last>1800;
}
function access_private_read_routes():array{
 return ['lookup','vf-demo-pdf','vf-queue-xml','vf-correction-xml','vf-fixture-xml','vf-test-xml','contract-pdf','margin-pdf','payment-pdf','export-xlsx','finance-pdf','case-pdf','export-csv','team-photo','portal-upload-download','portal-download','download','finance-print'];
}
function access_read_method(string $page):void{
 if(in_array($page,access_private_read_routes(),true)&&$_SERVER['REQUEST_METHOD']!=='GET'){
  http_response_code(405);header('Allow: GET');exit('Método no permitido.');
 }
}

function access_assert_admin_current():void{
 if(($_SESSION['admin']??false)!==true||!hash_equals(session_epoch(),(string)($_SESSION['epoch']??''))||(int)mfa_info()['revision']!==(int)($_SESSION['mfa_revision']??1)||access_expired((int)($_SESSION['admin_since']??0),(int)($_SESSION['admin_last']??0)))throw new RuntimeException('Sesión revocada.');
}
