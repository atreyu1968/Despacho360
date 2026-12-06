<?php
// Single-office staff administration and strictly scoped staff workspace.
function team_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS team_departments(id INTEGER PRIMARY KEY,name TEXT NOT NULL UNIQUE COLLATE NOCASE);
 CREATE TABLE IF NOT EXISTS team_sites(id INTEGER PRIMARY KEY,name TEXT NOT NULL UNIQUE COLLATE NOCASE,address TEXT);
 CREATE TABLE IF NOT EXISTS team_profiles(staff_id INTEGER PRIMARY KEY REFERENCES staff(id),phone TEXT,position TEXT,site_id INTEGER REFERENCES team_sites(id),photo BLOB,photo_mime TEXT);
 CREATE TABLE IF NOT EXISTS team_accounts(staff_id INTEGER PRIMARY KEY REFERENCES staff(id),login TEXT NOT NULL UNIQUE COLLATE NOCASE,password_hash TEXT NOT NULL,role TEXT NOT NULL,enabled INTEGER NOT NULL DEFAULT 0,revision INTEGER NOT NULL DEFAULT 1);
 CREATE TABLE IF NOT EXISTS team_events(id INTEGER PRIMARY KEY,staff_id INTEGER NOT NULL REFERENCES staff(id),at TEXT NOT NULL,action TEXT NOT NULL,entity_id INTEGER);
 CREATE TABLE IF NOT EXISTS office_profile(id INTEGER PRIMARY KEY CHECK(id=1),name TEXT NOT NULL DEFAULT 'Despacho360',tax_id TEXT,address TEXT,phone TEXT,email TEXT);
 INSERT OR IGNORE INTO office_profile(id) VALUES(1);");
}
function team_identity():?array{
 $id=(int)($_SESSION['team_staff']??0);
 if(!$id)return null;
 $r=q('SELECT a.staff_id,a.role,a.enabled,a.revision,s.name FROM team_accounts a JOIN staff s ON s.id=a.staff_id WHERE a.staff_id=?',[$id])->fetch();
 if(!$r||!(int)$r['enabled']||(int)$r['revision']!==(int)($_SESSION['team_revision']??0)||time()-(int)($_SESSION['team_since']??0)>28800){
  unset($_SESSION['team_staff'],$_SESSION['team_revision'],$_SESSION['team_since']);return null;
 }
 return $r;
}
function team_event(int $id,string $action,?int $entity=null):void{
 q('INSERT INTO team_events(staff_id,at,action,entity_id) VALUES(?,?,?,?)',[$id,date('c'),$action,$entity]);
}
function team_login():never{
 throttle('team-login',10,900);$login=email();$password=req('password',72);
 $r=q('SELECT * FROM team_accounts WHERE login=?',[$login])->fetch();
 if(!$r||!(int)$r['enabled']||!password_verify($password,$r['password_hash']))throw new RuntimeException('Credenciales incorrectas.');
 session_regenerate_id(true);$_SESSION=['epoch'=>session_epoch()];$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['team_staff']=(int)$r['staff_id'];$_SESSION['team_revision']=(int)$r['revision'];$_SESSION['team_since']=time();
 team_event((int)$r['staff_id'],'login');redirect('team');
}
function team_logout():never{$_SESSION=[];session_destroy();redirect('team');}
function team_roles():array{return ['Profesional','Recepción','Dirección'];}
function team_admin_action(string $action):never{
 global $db;$id=null;$target='staff';
 $db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='team_department'){
   q('INSERT INTO team_departments(name) VALUES(?)',[req('name')]);$target='organization';
  }elseif($action==='team_site'){
   q('INSERT INTO team_sites(name,address) VALUES(?,?)',[req('name'),val('address',300)]);$target='organization';
  }elseif($action==='office_save'){
   q('UPDATE office_profile SET name=?,tax_id=?,address=?,phone=?,email=? WHERE id=1',[req('name'),val('tax_id',30),val('address',300),val('phone',40),email()]);$target='organization';
  }else{
   $id=ident('staff_id');if(!q('SELECT 1 FROM staff WHERE id=?',[$id])->fetchColumn())throw new RuntimeException('Profesional inexistente.');
   if($action==='team_profile'){
    $site=val('site_id',20)===''?null:ident('site_id');
    $department=val('department');if($department!=='')q('INSERT OR IGNORE INTO team_departments(name) VALUES(?)',[$department]);
    q('UPDATE staff SET name=?,email=?,department=? WHERE id=?',[req('name'),email(),$department,$id]);
    q("INSERT INTO team_profiles(staff_id,phone,position,site_id) VALUES(?,?,?,?) ON CONFLICT(staff_id) DO UPDATE SET phone=excluded.phone,position=excluded.position,site_id=excluded.site_id",[$id,val('phone',40),val('position'),$site]);
   }elseif($action==='team_photo'){
    $file=work_upload();
    if(!in_array($file[1],['image/png','image/jpeg'],true)||$file[2]>2*1024*1024)throw new RuntimeException('Fotografía PNG o JPEG de hasta 2 MB.');
    $dimensions=@getimagesizefromstring($file[4]);
    if(!$dimensions||$dimensions[0]>3000||$dimensions[1]>3000)throw new RuntimeException('Imagen inválida o superior a 3000 píxeles por lado.');
    $s=$db->prepare("INSERT INTO team_profiles(staff_id,photo,photo_mime) VALUES(?,?,?) ON CONFLICT(staff_id) DO UPDATE SET photo=excluded.photo,photo_mime=excluded.photo_mime");
    $s->bindValue(1,$id,PDO::PARAM_INT);$s->bindValue(2,$file[4],PDO::PARAM_LOB);$s->bindValue(3,$file[1]);$s->execute();
   }elseif($action==='team_photo_remove'){
    q('UPDATE team_profiles SET photo=NULL,photo_mime=NULL WHERE staff_id=?',[$id]);
   }elseif($action==='team_account'){
    $login=email();if($login==='')throw new RuntimeException('Indique correo de acceso.');
    $password=val('password',72);$role=choice('role',team_roles());$enabled=val('enabled')==='1'?1:0;
    $old=q('SELECT * FROM team_accounts WHERE staff_id=?',[$id])->fetch();
    if(!$old||$password!==''){if(strlen($password)<12)throw new RuntimeException('Contraseña de al menos 12 bytes.');$hash=password_hash($password,PASSWORD_DEFAULT);}else $hash=$old['password_hash'];
    q("INSERT INTO team_accounts(staff_id,login,password_hash,role,enabled) VALUES(?,?,?,?,?) ON CONFLICT(staff_id) DO UPDATE SET login=excluded.login,password_hash=excluded.password_hash,role=excluded.role,enabled=excluded.enabled,revision=team_accounts.revision+1",[$id,$login,$hash,$role,$enabled]);
   }else throw new RuntimeException('Operación no disponible.');
  }
  audit($action,$target,$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Organización actualizada.';header('Location: ?p='.$target.($id?'&id='.$id:''),true,303);exit;
}
function team_photo_download(bool $admin,?array $actor):never{
 $id=crm_id();
 if(!$admin&&(!$actor||(int)$actor['staff_id']!==$id)){http_response_code(403);exit('Acceso restringido.');}
 $r=q('SELECT photo,photo_mime FROM team_profiles WHERE staff_id=?',[$id])->fetch();
 if(!$r||!$r['photo']){http_response_code(404);exit('Fotografía inexistente.');}
 header('Content-Type: '.$r['photo_mime']);header('Content-Length: '.strlen($r['photo']));header("Content-Security-Policy: sandbox; default-src 'none'");echo $r['photo'];exit;
}
function team_self_action(string $action,?array $actor):never{
 if(!$actor)throw new RuntimeException('Acceso restringido.');
 $id=(int)$actor['staff_id'];global $db;$db->exec('BEGIN IMMEDIATE');
 try{
  $a=q('SELECT * FROM team_accounts WHERE staff_id=?',[$id])->fetch();
  if(!$a||!(int)$a['enabled']||(int)$a['revision']!==(int)($_SESSION['team_revision']??0))throw new RuntimeException('Sesión revocada.');
  if($action==='team_password'){
   $old=req('current',72);$new=req('password',72);
   if(strlen($new)<12||$new!==req('repeat',72)||!password_verify($old,$a['password_hash']))throw new RuntimeException('Revise las contraseñas.');
   q('UPDATE team_accounts SET password_hash=?,revision=revision+1 WHERE staff_id=?',[password_hash($new,PASSWORD_DEFAULT),$id]);$entity=null;
  }elseif($action==='team_task'){
   if($a['role']!=='Profesional')throw new RuntimeException('Acceso restringido.');
   $entity=ident('task_id');$done=choice('done',['0','1']);
   $r=q('SELECT t.*,c.status FROM case_tasks t JOIN cases c ON c.id=t.case_id WHERE t.id=? AND t.staff_id=?',[$entity,$id])->fetch();
   if(!$r||$r['status']==='Cerrado')throw new RuntimeException('Tarea no disponible.');
   q('UPDATE case_tasks SET done=? WHERE id=? AND staff_id=?',[(int)$done,$entity,$id]);
  }else throw new RuntimeException('Operación no disponible.');
  team_event($id,$action,$entity);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 if($action==='team_password'){session_regenerate_id(true);$_SESSION['team_revision']=(int)$a['revision']+1;$_SESSION['csrf']=bin2hex(random_bytes(32));}
 $_SESSION['notice']='Operación guardada.';redirect('team');
}
function render_organization():void{
 $o=q('SELECT * FROM office_profile WHERE id=1')->fetch();
 echo '<h1>Organización del despacho</h1><section><h2>Datos corporativos</h2>'.form('office_save').field('name','Nombre','text',true,$o['name']).field('tax_id','NIF','text',false,$o['tax_id']??'').field('address','Dirección','text',false,$o['address']??'').field('phone','Teléfono','tel',false,$o['phone']??'').field('email','Correo','email',false,$o['email']??'').'<button>Guardar</button></form></section><section><h2>Departamentos</h2>'.form('team_department').field('name','Departamento').'<button>Añadir</button></form>';
 table(['ID','Departamento'],rows('SELECT id,name FROM team_departments ORDER BY name'));
 echo '</section><section><h2>Sedes del mismo despacho</h2>'.form('team_site').field('name','Nombre de sede').field('address','Dirección','text',false).'<button>Añadir sede</button></form>';
 table(['ID','Sede','Dirección'],rows('SELECT id,name,address FROM team_sites ORDER BY name'));echo '<p class="muted">Las sedes son organizativas. No constituyen espacios de datos independientes ni restringen acceso por sede.</p></section>';
}
function team_hidden(int $id):string{return '<input type="hidden" name="staff_id" value="'.e($id).'">';}
function render_team_admin():void{
 $id=crm_id();
 if(!$id){
  echo '<h1>Profesionales</h1><section><h2>Nuevo profesional</h2>'.form('staff').field('name','Nombre').field('email','Correo','email',false).field('department','Departamento','text',false).'<button>Guardar</button></form></section><section><h2>Directorio</h2><div class="table"><table><thead><tr><th>Nombre</th><th>Departamento</th><th>Sede</th><th>Acceso</th></tr></thead><tbody>';
  foreach(rows("SELECT s.*,p.position,t.name site,a.role,a.enabled FROM staff s LEFT JOIN team_profiles p ON p.staff_id=s.id LEFT JOIN team_sites t ON t.id=p.site_id LEFT JOIN team_accounts a ON a.staff_id=s.id ORDER BY s.name") as $r)echo '<tr><td><a href="?p=staff&amp;id='.e($r['id']).'">'.e($r['name']).'</a></td><td>'.e($r['department']).'</td><td>'.e($r['site']??'—').'</td><td>'.e($r['enabled']?$r['role']:'Sin acceso').'</td></tr>';
  echo '</tbody></table></div></section>';return;
 }
 $r=q('SELECT s.*,p.phone,p.position,p.site_id,p.photo IS NOT NULL has_photo FROM staff s LEFT JOIN team_profiles p ON p.staff_id=s.id WHERE s.id=?',[$id])->fetch();
 if(!$r){echo '<section>Profesional inexistente.</section>';return;}
 $a=q('SELECT login,role,enabled FROM team_accounts WHERE staff_id=?',[$id])->fetch();
 $hidden=team_hidden($id);
 echo '<p><a href="?p=staff">← Profesionales</a></p><section class="crm-hero">';
 if($r['has_photo'])echo '<img class="staff-photo" src="?p=team-photo&amp;id='.e($id).'" alt="Fotografía del profesional">';else echo '<div class="crm-avatar">'.e(mb_safe_initial($r['name'])).'</div>';
 echo '<div><span class="eyebrow">FICHA PROFESIONAL</span><h1>'.e($r['name']).'</h1><p>'.e($r['department']).'</p></div></section><section><h2>Datos profesionales</h2>'.form('team_profile').$hidden.field('name','Nombre','text',true,$r['name']).field('email','Correo','email',false,$r['email']??'').field('phone','Teléfono','tel',false,$r['phone']??'').field('position','Puesto','text',false,$r['position']??'').field('department','Departamento','text',false,$r['department']??'').'<label>Sede<select name="site_id"><option value="">Sin sede</option>';
 foreach(rows('SELECT id,name FROM team_sites ORDER BY name') as $site)echo '<option value="'.e($site['id']).'" '.((int)$r['site_id']===(int)$site['id']?'selected':'').'>'.e($site['name']).'</option>';
 echo '</select></label><button>Guardar ficha</button></form></section><section><h2>Fotografía privada</h2>'.work_upload_form('team_photo').$hidden.'<label>PNG o JPEG (máximo 2 MB)<input type="file" name="file" accept=".png,.jpg,.jpeg" required></label><button>Guardar fotografía</button></form>';
 if($r['has_photo'])echo form('team_photo_remove').$hidden.'<button>Retirar fotografía</button></form>';
 echo '</section><section><h2>Cuenta profesional</h2>'.form('team_account').$hidden.field('email','Correo de acceso','email',true,$a['login']??$r['email']??'').field('password',$a?'Nueva contraseña (opcional)':'Contraseña inicial','password',!$a).crm_select('role','Perfil',team_roles(),$a['role']??'Profesional').'<label class="check"><input type="checkbox" name="enabled" value="1" '.(!empty($a['enabled'])?'checked':'').'> Habilitar acceso</label><button>Guardar cuenta</button></form><p class="muted">Profesional: citas, expedientes y tareas asignadas. Recepción: agenda de todos los profesionales en modo consulta. Dirección: indicadores agregados. Ningún perfil accede a módulos de administración ni a documentos privados.</p><a href="?p=team" target="_blank" rel="noopener">Acceso individual del personal</a></section><section><h2>Actividad de la cuenta</h2>';
 table(['Fecha','Acción','Registro'],rows('SELECT at,action,entity_id FROM team_events WHERE staff_id=? ORDER BY id DESC LIMIT 50',[$id]));echo '</section>';
}
function render_team(?array $actor):void{
 if(!$actor){echo '<section class="auth"><span class="eyebrow">ACCESO INDIVIDUAL</span><h1>Área del personal</h1>'.form('team_login').field('email','Correo de acceso','email').field('password','Contraseña','password').'<button>Acceder</button></form><p><a href="?p=home">Administración</a> · <a href="?p=portal">Clientes</a></p></section>';return;}
 $id=(int)$actor['staff_id'];$role=$actor['role'];
 echo '<section class="crm-hero"><div class="crm-avatar">P</div><div><span class="eyebrow">'.e($role).'</span><h1>'.e($actor['name']).'</h1><p>Área de trabajo individual</p></div>'.form('team_logout').'<button>Cerrar sesión</button></form></section>';
 if($role==='Profesional'){
  echo '<section><h2>Mis citas</h2>';table(['Fecha','Servicio','Cliente','Estado'],rows("SELECT a.starts,s.name,coalesce(c.name,a.contact_name),a.status FROM appointments a JOIN services s ON s.id=a.service_id LEFT JOIN clients c ON c.id=a.client_id WHERE a.staff_id=? ORDER BY a.starts DESC LIMIT 100",[$id]));echo '</section><section><h2>Mis expedientes asignados</h2>';table(['Asunto','Cliente','Estado','Vencimiento'],rows('SELECT x.title,c.name,x.status,x.due FROM cases x JOIN clients c ON c.id=x.client_id WHERE x.staff_id=? ORDER BY x.id DESC',[$id]));echo '</section><section><h2>Mis tareas</h2>';
  foreach(rows('SELECT t.*,c.title expediente,c.status FROM case_tasks t JOIN cases c ON c.id=t.case_id WHERE t.staff_id=? ORDER BY t.done,t.due',[$id]) as $r){echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e($r['expediente'].' · '.$r['due'].' · '.((int)$r['done']?'Completada':'Pendiente')).'</p>';if($r['status']!=='Cerrado')echo form('team_task').'<input type="hidden" name="task_id" value="'.e($r['id']).'"><input type="hidden" name="done" value="'.((int)$r['done']?'0':'1').'"><button>'.((int)$r['done']?'Reabrir':'Completar').'</button></form>';echo '</article>';}
  echo '</section>';
 }elseif($role==='Recepción'){
  echo '<section><h2>Agenda general · Consulta</h2>';table(['Fecha','Profesional','Servicio','Cliente','Estado'],rows("SELECT a.starts,t.name,s.name,coalesce(c.name,a.contact_name),a.status FROM appointments a JOIN staff t ON t.id=a.staff_id JOIN services s ON s.id=a.service_id LEFT JOIN clients c ON c.id=a.client_id WHERE a.starts>=? ORDER BY a.starts LIMIT 200",[date('Y-m-d H:i')]));echo '</section>';
 }elseif($role==='Dirección'){
  echo '<div class="metrics">';foreach(['Clientes'=>'SELECT count(*) FROM clients','Profesionales'=>'SELECT count(*) FROM staff','Expedientes abiertos'=>"SELECT count(*) FROM cases WHERE status<>'Cerrado'",'Tareas pendientes'=>'SELECT count(*) FROM case_tasks WHERE done=0'] as $label=>$sql)echo '<article><small>'.e($label).'</small><strong>'.e(q($sql)->fetchColumn()).'</strong></article>';echo '</div>';
 }
 echo '<section><h2>Mi contraseña</h2>'.form('team_password').field('current','Contraseña actual','password').field('password','Nueva contraseña','password').field('repeat','Repita contraseña','password').'<button>Cambiar contraseña</button></form></section>';
}
