<?php
// Private client portal. Never use a client-supplied ID as the session identity.
function portal_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS portal_accounts(client_id INTEGER PRIMARY KEY REFERENCES clients(id),login TEXT NOT NULL UNIQUE COLLATE NOCASE,password_hash TEXT NOT NULL,enabled INTEGER NOT NULL DEFAULT 0,revision INTEGER NOT NULL DEFAULT 1);
 CREATE TABLE IF NOT EXISTS portal_shares(version_id INTEGER PRIMARY KEY REFERENCES document_versions(id),shared_at TEXT NOT NULL);");
}
function portal_identity():int{
 $id=(int)($_SESSION['portal_client']??0);
 if(!$id)return 0;
 $a=q('SELECT enabled,revision FROM portal_accounts WHERE client_id=?',[$id])->fetch();
 if(!$a||!(int)$a['enabled']||(int)$a['revision']!==(int)($_SESSION['portal_revision']??0)||access_expired((int)($_SESSION['portal_since']??0),(int)($_SESSION['portal_last']??0))){
  unset($_SESSION['portal_client'],$_SESSION['portal_revision'],$_SESSION['portal_since'],$_SESSION['portal_last']);return 0;
 }
 $_SESSION['portal_last']=time();return $id;
}
function portal_login():never{
 throttle('portal-login',10,900);
 $login=email();$password=req('password',72);
 $a=q('SELECT * FROM portal_accounts WHERE login=?',[$login])->fetch();
 if(!$a||!(int)$a['enabled']||!password_verify($password,$a['password_hash']))throw new RuntimeException('Credenciales incorrectas.');
 session_regenerate_id(true);$_SESSION=['epoch'=>session_epoch()];$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['portal_client']=(int)$a['client_id'];$_SESSION['portal_revision']=(int)$a['revision'];$_SESSION['portal_since']=$_SESSION['portal_last']=time();audit('portal_login','clients',(int)$a['client_id']);redirect('portal');
}
function portal_logout():never{
 audit('portal_logout','clients',(int)$_SESSION['portal_client']);$_SESSION=[];session_destroy();redirect('portal');
}
function portal_admin_action(string $action):never{
 global $db;
 $db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='portal_account'){
   $client=ident('client_id');work_client_case($client,null);
   $login=email();$password=val('password',72);$enabled=val('enabled')==='1'?1:0;
   if($login==='')throw new RuntimeException('Indique el correo de acceso.');
   $old=q('SELECT * FROM portal_accounts WHERE client_id=?',[$client])->fetch();
   if(!$old||$password!==''){
    if(strlen($password)<12)throw new RuntimeException('La contraseña debe tener entre 12 y 72 bytes.');
    $hash=password_hash($password,PASSWORD_DEFAULT);
   }else $hash=$old['password_hash'];
   q("INSERT INTO portal_accounts(client_id,login,password_hash,enabled) VALUES(?,?,?,?) ON CONFLICT(client_id) DO UPDATE SET login=excluded.login,password_hash=excluded.password_hash,enabled=excluded.enabled,revision=portal_accounts.revision+1",[$client,$login,$hash,$enabled]);
   audit($action,'clients',$client);
  }elseif($action==='portal_share'){
   $version=ident('version_id');$client=(int)q('SELECT d.client_id FROM document_versions v JOIN documents d ON d.id=v.document_id WHERE v.id=?',[$version])->fetchColumn();
   if(!$client)throw new RuntimeException('Versión inexistente.');
   if(choice('share',['0','1'])==='1')q('INSERT OR IGNORE INTO portal_shares VALUES(?,?)',[$version,date('c')]);
   else q('DELETE FROM portal_shares WHERE version_id=?',[$version]);
   audit($action,'document_versions',$version);
  }else throw new RuntimeException('Operación no disponible.');
  $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Acceso al portal actualizado.';
 header('Location: ?p=portal-admin&client='.$client,true,303);exit;
}
function portal_download(int $client):never{
 if(!$client){http_response_code(403);exit('Acceso restringido.');}
 $id=filter_var($_GET['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $r=$id?q('SELECT v.* FROM document_versions v JOIN documents d ON d.id=v.document_id JOIN portal_shares s ON s.version_id=v.id WHERE v.id=? AND d.client_id=?',[$id,$client])->fetch():false;
 if(!$r){http_response_code(404);exit('Documento inexistente.');}
 document_verify_download($r);
 audit('portal_download','document_versions',(int)$id);
 header('Content-Type: '.$r['mime']);header('Content-Length: '.$r['bytes']);header('Content-Disposition: attachment; filename="'.$r['filename'].'"');header("Content-Security-Policy: sandbox; default-src 'none'");
 echo $r['content'];exit;
}
function portal_password(int $client):never{
 if(!$client)throw new RuntimeException('Acceso restringido.');
 throttle('portal-password-'.$client,10,900);
 $old=req('current',72);$new=req('password',72);
 if(strlen($new)<12||$new!==req('repeat',72))throw new RuntimeException('Las contraseñas deben coincidir y tener entre 12 y 72 bytes.');
 global $db;$db->exec('BEGIN IMMEDIATE');
 try{
  $a=q('SELECT * FROM portal_accounts WHERE client_id=?',[$client])->fetch();
  if(!$a||!(int)$a['enabled']||(int)$a['revision']!==(int)($_SESSION['portal_revision']??0)||!password_verify($old,$a['password_hash']))throw new RuntimeException('No se pudo cambiar la contraseña.');
  q('UPDATE portal_accounts SET password_hash=?,revision=revision+1 WHERE client_id=?',[password_hash($new,PASSWORD_DEFAULT),$client]);audit('portal_password','clients',$client);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 session_regenerate_id(true);$_SESSION['portal_revision']=(int)$a['revision']+1;$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['notice']='Contraseña actualizada.';redirect('portal');
}
function render_portal_admin():void{
 $client=filter_var($_GET['client']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 echo '<h1>Portal de clientes · Administración</h1><section><h2>Seleccionar cliente</h2><form method="get"><input type="hidden" name="p" value="portal-admin">'.lookup_field('client','Cliente','clients',(int)$client).'<button>Abrir</button></form></section>';
 if(!$client)return;
 $c=q('SELECT id,name,email FROM clients WHERE id=?',[$client])->fetch();if(!$c)return;
 $a=q('SELECT * FROM portal_accounts WHERE client_id=?',[$client])->fetch();
 echo '<section><h2>Credenciales de '.e($c['name']).'</h2><p class="muted">Entregue la contraseña inicial mediante un canal seguro y pida al cliente que la cambie. Cada cambio de cuenta revoca sesiones anteriores.</p>'.form('portal_account').crm_hidden($client).field('email','Correo de acceso','email',true,$a['login']??$c['email']??'').field('password',$a?'Nueva contraseña (opcional)':'Contraseña inicial','password',!$a).'<label class="check"><input type="checkbox" name="enabled" value="1" '.(!empty($a['enabled'])?'checked':'').'> Habilitar acceso</label><button>Guardar cuenta</button></form><a href="?p=portal" target="_blank" rel="noopener">Abrir portal</a></section><section><h2>Documentos compartidos</h2><p class="muted">Cada versión requiere autorización independiente. Revocar retira el acceso futuro, no las copias ya descargadas.</p>';
 foreach(rows('SELECT v.id,v.version,v.filename,d.title,coalesce(s.version_id,0) shared FROM document_versions v JOIN documents d ON d.id=v.document_id LEFT JOIN portal_shares s ON s.version_id=v.id WHERE d.client_id=? ORDER BY d.id DESC,v.version DESC',[$client]) as $r){
  echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e('Versión '.$r['version'].' · '.$r['filename'].' · '.($r['shared']?'Compartida':'Privada')).'</p>'.form('portal_share').'<input type="hidden" name="version_id" value="'.e($r['id']).'"><input type="hidden" name="share" value="'.($r['shared']?'0':'1').'"><button>'.($r['shared']?'Retirar acceso':'Compartir versión').'</button></form></article>';
 }
 echo '</section>';render_portal_review($client);
}
function render_portal(int $client):void{
 if(!$client){
  echo '<section class="auth"><span class="eyebrow">ÁREA PRIVADA</span><h1>Portal del cliente</h1><p>Acceda con las credenciales facilitadas por su despacho.</p>'.form('portal_login').field('email','Correo de acceso','email').field('password','Contraseña','password').'<button>Acceder</button></form><p><a href="?p=booking">Solicitar cita</a> · <a href="?p=home">Acceso profesional</a></p></section>';return;
 }
 $c=q('SELECT name FROM clients WHERE id=?',[$client])->fetch();
 $tabs=['summary'=>'Inicio','appointments'=>'Mis citas','cases'=>'Mis expedientes','documents'=>'Mis documentos','finance'=>'Mis presupuestos','password'=>'Mi contraseña'];
 $tab=is_string($_GET['tab']??null)&&isset($tabs[$_GET['tab']])?$_GET['tab']:'summary';
 echo '<section class="crm-hero"><div class="crm-avatar">C</div><div><span class="eyebrow">ÁREA PRIVADA DEL CLIENTE</span><h1>'.e($c['name']).'</h1><p>Bienvenido a su espacio personal</p></div>'.form('portal_logout').'<button>Cerrar sesión</button></form></section><nav class="crm-tabs">';
 foreach($tabs as $k=>$label)echo '<a class="cal-tab '.($tab===$k?'selected':'').'" href="?p=portal&amp;tab='.e($k).'">'.e($label).'</a>';
 echo '</nav>';
 if($tab==='summary'){
  echo '<div class="metrics">';
  foreach(['Citas confirmadas'=>["SELECT count(*) FROM appointments WHERE client_id=? AND status='Confirmada' AND starts>=?",[$client,date('Y-m-d H:i')]],'Expedientes abiertos'=>["SELECT count(*) FROM cases WHERE client_id=? AND status<>'Cerrado'",[$client]],'Documentos compartidos'=>['SELECT count(*) FROM portal_shares s JOIN document_versions v ON v.id=s.version_id JOIN documents d ON d.id=v.document_id WHERE d.client_id=?',[$client]],'Documentación pendiente'=>["SELECT count(*) FROM document_requests WHERE client_id=? AND status='Pendiente'",[$client]]] as $label=>[$sql,$params])echo '<article><small>'.e($label).'</small><strong>'.e(q($sql,$params)->fetchColumn()).'</strong></article>';
  echo '</div><section><h2>Atención al cliente</h2><a class="button" href="?p=booking">Solicitar una cita</a><p class="muted">Las solicitudes realizadas con su cuenta quedan vinculadas a su ficha y pendientes de confirmación. Puede cancelar o cambiar citas futuras desde Mis citas.</p></section>';
 }elseif($tab==='appointments'){
  render_portal_appointments($client);
 }elseif($tab==='cases'){
  echo '<section><h2>Mis expedientes</h2>';table(['Referencia','Asunto','Estado','Vencimiento'],rows("SELECT printf('EXP-%06d',id),title,status,due FROM cases WHERE client_id=? ORDER BY id DESC",[$client]));echo '<p class="muted">No se muestran notas ni actuaciones internas.</p></section>';
 }elseif($tab==='documents'){
  echo '<section><h2>Documentación compartida</h2>';
  foreach(rows('SELECT v.id,v.filename,v.version,d.title FROM portal_shares s JOIN document_versions v ON v.id=s.version_id JOIN documents d ON d.id=v.document_id WHERE d.client_id=? ORDER BY v.id DESC',[$client]) as $r)echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e($r['filename'].' · versión '.$r['version']).'</p><a class="button" href="?p=portal-download&amp;version='.e($r['id']).'">Descargar</a></article>';
  echo '</section>';render_portal_requests($client);
 }elseif($tab==='finance'){
  echo '<section><h2>Mis presupuestos</h2><p class="muted">Solo presupuestos presentados, aceptados o rechazados; no se muestran borradores internos.</p>';
  foreach(rows("SELECT * FROM finance_docs WHERE client_id=? AND kind='Presupuesto' AND status IN ('Presentado','Aceptado','Rechazado') ORDER BY id DESC",[$client]) as $r){$t=finance_totals((int)$r['id']);echo '<article class="record"><strong>'.e(finance_code($r).' · '.$r['status']).'</strong><p>'.e($r['created'].' · '.finance_money($t['total'])).'</p>';table(['Concepto','Cantidad','Base','Impuesto','Retención'],array_map(fn($l)=>[$l['description'],$l['quantity'],finance_money($l['base_cents']),$l['tax_kind'].' '.finance_money($l['tax_cents']),finance_money($l['withholding_cents'])],rows('SELECT * FROM finance_lines WHERE doc_id=? ORDER BY id',[$r['id']])));echo '<p>Validez: '.e($r['due']?:'Sin fecha indicada').'</p>';render_quote_decision($r);echo '</article>';}
  echo '</section>';
 }else{
  echo '<section><h2>Cambiar contraseña</h2>'.form('portal_password').field('current','Contraseña actual','password').field('password','Nueva contraseña','password').field('repeat','Repita contraseña','password').'<button>Actualizar contraseña</button></form></section>';
 }
}
