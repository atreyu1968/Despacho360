<?php
// Transactional email outbox. No network calls during booking requests.
function mail_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS mail_config(id INTEGER PRIMARY KEY CHECK(id=1),enabled INTEGER NOT NULL DEFAULT 0,from_email TEXT NOT NULL DEFAULT '',from_name TEXT NOT NULL DEFAULT 'Despacho360',reminder_hours INTEGER NOT NULL DEFAULT 24);
 INSERT OR IGNORE INTO mail_config(id) VALUES(1);
 CREATE TABLE IF NOT EXISTS mail_templates(kind TEXT PRIMARY KEY,subject TEXT NOT NULL,body TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS mail_outbox(id INTEGER PRIMARY KEY,event_key TEXT NOT NULL UNIQUE,kind TEXT NOT NULL,entity_id INTEGER,recipient TEXT NOT NULL,subject TEXT NOT NULL,body TEXT NOT NULL,due TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'Pendiente',created TEXT NOT NULL,provider_id TEXT,error TEXT);
 CREATE INDEX IF NOT EXISTS mail_due ON mail_outbox(status,due);");
 foreach(mail_defaults() as $kind=>[$subject,$body])q('INSERT OR IGNORE INTO mail_templates VALUES(?,?,?)',[$kind,$subject,$body]);
}
function mail_defaults():array{return [
 'request'=>['Solicitud de cita recibida','Hola {cliente}. Hemos recibido su solicitud de cita para el {fecha}, a las {hora} (hora canaria). Está pendiente de confirmación.'],
 'confirm'=>['Confirmación de cita','Hola {cliente}. Su cita del {fecha}, a las {hora} (hora canaria), ha sido confirmada. Modalidad: {modalidad}.'],
 'cancel'=>['Cancelación de cita','Hola {cliente}. Su cita del {fecha}, a las {hora} (hora canaria), ha sido cancelada. Contacte con el despacho si necesita otra cita.'],
 'reminder'=>['Recordatorio de cita','Hola {cliente}. Le recordamos su cita del {fecha}, a las {hora} (hora canaria). Modalidad: {modalidad}.'],
 'document'=>['Documentación pendiente','Hola {cliente}. Tiene documentación pendiente de aportar al despacho. Fecha límite: {plazo}. Contacte con nosotros para conocer los detalles.'],
 'test'=>['Prueba de Despacho360','Este mensaje confirma que la configuración de correo permite solicitar un envío.']
];}
function mail_cfg():array{return q('SELECT * FROM mail_config WHERE id=1')->fetch();}
function mail_key_path():string{global $dir;return $dir.'/resend.key';}
function mail_api_key():string{$p=mail_key_path();return is_file($p)?trim((string)file_get_contents($p)):'';}
function mail_key_set(string $key):void{
 global $dir;
 $tmp=tempnam($dir,'resend-');if($tmp===false)throw new RuntimeException('No se pudo guardar la clave.');
 try{if(!chmod($tmp,0600)||file_put_contents($tmp,$key,LOCK_EX)===false||!rename($tmp,mail_key_path()))throw new RuntimeException('No se pudo guardar la clave.');}
 finally{if(is_file($tmp))unlink($tmp);}
}
function mail_enqueue(string $event,string $kind,?int $entity,string $to,array $vars,string $due):void{
 if(!(int)mail_cfg()['enabled']&&$kind!=='test')return;
 if(!filter_var($to,FILTER_VALIDATE_EMAIL))return;
 $t=q('SELECT subject,body FROM mail_templates WHERE kind=?',[$kind])->fetch();if(!$t)return;
 q("INSERT OR IGNORE INTO mail_outbox(event_key,kind,entity_id,recipient,subject,body,due,created) VALUES(?,?,?,?,?,?,?,?)",[$event,$kind,$entity,$to,strtr($t['subject'],$vars),strtr($t['body'],$vars),$due,date('Y-m-d H:i:s')]);
}
function mail_appointment(int $id,string $kind):void{
 $a=q("SELECT a.*,coalesce(c.name,a.contact_name) client,coalesce(nullif(c.email,''),a.contact_email) email FROM appointments a LEFT JOIN clients c ON c.id=a.client_id WHERE a.id=?",[$id])->fetch();if(!$a)return;
 $now=date('Y-m-d H:i:s');
 $vars=['{cliente}'=>$a['client']??'','{fecha}'=>date('d/m/Y',strtotime($a['starts'])),'{hora}'=>substr($a['starts'],11),'{modalidad}'=>$a['mode']];
 if($kind==='cancel')q("UPDATE mail_outbox SET status='Cancelado' WHERE entity_id=? AND kind IN ('request','confirm','reminder') AND status='Pendiente'",[$id]);
 if($kind==='confirm')q("UPDATE mail_outbox SET status='Cancelado' WHERE entity_id=? AND kind='request' AND status='Pendiente'",[$id]);
 mail_enqueue("appointment:$id:$kind",$kind,$id,(string)$a['email'],$vars,$now);
 if($kind==='confirm'){
  $due=(new DateTimeImmutable($a['starts']))->modify('-'.(int)mail_cfg()['reminder_hours'].' hours')->format('Y-m-d H:i:s');
  if($due>$now)mail_enqueue("appointment:$id:reminder",'reminder',$id,(string)$a['email'],$vars,$due);
 }
}
function mail_document(int $id):void{
 $r=q('SELECT d.*,c.name,c.email FROM document_requests d JOIN clients c ON c.id=d.client_id WHERE d.id=?',[$id])->fetch();
 if($r)mail_enqueue("document:$id",'document',$id,(string)$r['email'],['{cliente}'=>$r['name'],'{plazo}'=>$r['due']?:'A convenir'],date('Y-m-d H:i:s'));
}
function mail_action(string $action):never{
 if($action==='mail_config'){
  $from=email();$name=req('from_name',100);$hours=ident('reminder_hours');$enabled=val('enabled')==='1'?1:0;$key=val('api_key',300);
  if($hours>168||($from===''&&$enabled)||preg_match('/[\r\n<>]/',$name))throw new RuntimeException('Revise el remitente y las horas de aviso.');
  if($key!==''&&!preg_match('/^re_[A-Za-z0-9_-]+$/D',$key))throw new RuntimeException('Formato de clave Resend no válido.');
  if($enabled&&$key===''&&mail_api_key()==='')throw new RuntimeException('Configure la clave antes de activar envíos.');
  if($key!=='')mail_key_set($key);
  q('UPDATE mail_config SET enabled=?,from_email=?,from_name=?,reminder_hours=? WHERE id=1',[$enabled,$from,$name,$hours]);audit($action);
 }elseif($action==='mail_template'){
  $kind=choice('kind',array_keys(mail_defaults()));$subject=req('subject',200);$body=req('body',5000);
  if(preg_match('/[\r\n]/',$subject))throw new RuntimeException('Asunto no válido.');
  q('UPDATE mail_templates SET subject=?,body=? WHERE kind=?',[$subject,$body,$kind]);audit($action);
 }elseif($action==='mail_test'){
  $cfg=mail_cfg();$to=email();if(!(int)$cfg['enabled']||$to==='')throw new RuntimeException('Active el envío y especifique el destinatario de prueba.');
  mail_enqueue('test:'.bin2hex(random_bytes(16)),'test',null,$to,[],date('Y-m-d H:i:s'));audit($action);
 }elseif($action==='mail_cancel'){
  q("UPDATE mail_outbox SET status='Cancelado' WHERE id=? AND status='Pendiente'",[ident('id')]);audit($action);
 }else throw new RuntimeException('Operación no disponible.');
 $_SESSION['notice']='Configuración de correo actualizada.';redirect('mail');
}
function mail_response_id(bool $received,int $http,string $raw):?string{
 if(!$received||$http<200||$http>=300||strlen($raw)>262144)return null;
 $response=json_decode($raw,true);
 $id=is_array($response)?($response['id']??null):null;
 if(!is_string($id)||trim($id)===''||strlen($id)>200||preg_match('/[\x00-\x1F\x7F]/',$id))return null;
 return $id;
}
function mail_process(int $limit=10):int{
 global $db;
 $cfg=mail_cfg();$key=mail_api_key();
 if(!(int)$cfg['enabled']||$key===''||!filter_var($cfg['from_email'],FILTER_VALIDATE_EMAIL)||!function_exists('curl_init'))return 0;
 $count=0;
 for($i=0;$i<$limit;$i++){
  $db->exec('BEGIN IMMEDIATE');
  try{
   $r=q("SELECT * FROM mail_outbox WHERE status='Pendiente' AND due<=? ORDER BY due,id LIMIT 1",[date('Y-m-d H:i:s')])->fetch();
   if(!$r){$db->exec('COMMIT');break;}
   $skip=false;
   if(in_array($r['kind'],['request','confirm','reminder','cancel'],true)){
    $a=q('SELECT status,starts FROM appointments WHERE id=?',[$r['entity_id']])->fetch();
    $expected=match($r['kind']){'request'=>'Pendiente','cancel'=>'Cancelada',default=>'Confirmada'};
    $skip=!$a||$a['status']!==$expected||($r['kind']!=='cancel'&&$a['starts']<=date('Y-m-d H:i'));
   }elseif($r['kind']==='document')$skip=q('SELECT status FROM document_requests WHERE id=?',[$r['entity_id']])->fetchColumn()!=='Pendiente';
   q('UPDATE mail_outbox SET status=? WHERE id=?',[$skip?'Cancelado':'En proceso',$r['id']]);$db->exec('COMMIT');
   if($skip)continue;
  }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
  // A crash leaves En proceso for manual reconciliation; never retry an uncertain send automatically.
  $payload=['from'=>$cfg['from_name'].' <'.$cfg['from_email'].'>','to'=>[$r['recipient']],'subject'=>$r['subject'],'text'=>$r['body']];
  $ch=curl_init('https://api.resend.com/emails');$raw='';
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json','Idempotency-Key: despacho360-'.hash('sha256',$r['event_key'].'|'.$r['created'])],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$raw){if(strlen($raw)+strlen($chunk)>262144)return 0;$raw.=$chunk;return strlen($chunk);}]);
  $received=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
  $providerId=mail_response_id($received!==false,$http,$raw);$ok=$providerId!==null;
  q('UPDATE mail_outbox SET status=?,provider_id=?,error=? WHERE id=?',[$ok?'Aceptado por Resend':'Revisar',$providerId,$ok?null:'HTTP '.$http.'; comprobar en Resend antes de reenviar.',$r['id']]);
  $count++;
 }
 return $count;
}
function render_mail():void{
 $cfg=mail_cfg();
 echo '<h1>Comunicaciones y correo</h1><section><h2>Configuración Resend</h2><p class="muted">Desactivado por defecto. Use un dominio verificado en Resend. No se muestra la clave guardada.</p>'.form('mail_config').field('email','Correo remitente','email',false,$cfg['from_email']).field('from_name','Nombre del despacho','text',true,$cfg['from_name']).field('api_key',mail_api_key()!==''?'Nueva clave API (ya configurada)':'Clave API Resend','password',false).field('reminder_hours','Horas de antelación (1–168)','number',true,(string)$cfg['reminder_hours']).'<label class="check"><input type="checkbox" name="enabled" value="1" '.((int)$cfg['enabled']?'checked':'').'> Activar correo transaccional</label><button>Guardar configuración</button></form></section><section><h2>Correo de prueba</h2>'.form('mail_test').field('email','Destinatario de prueba','email').'<button>Añadir prueba a la cola</button></form><p class="muted">No se envía hasta que se ejecuta el trabajador de correo.</p></section><section><h2>Plantillas</h2>';
 foreach(rows('SELECT * FROM mail_templates ORDER BY kind') as $t)echo '<details><summary>'.e($t['kind']).' · '.e($t['subject']).'</summary>'.form('mail_template').'<input type="hidden" name="kind" value="'.e($t['kind']).'">'.field('subject','Asunto','text',true,$t['subject']).'<label class="crm-wide">Texto<textarea name="body" maxlength="5000">'.e($t['body']).'</textarea></label><button>Guardar plantilla</button></form></details>';
 echo '<p class="muted">Variables: {cliente}, {fecha}, {hora}, {modalidad}, {plazo}; según el tipo de aviso.</p></section><section><h2>Cola e historial de envíos</h2>';
 foreach(rows('SELECT id,kind,recipient,subject,due,status,provider_id,error FROM mail_outbox ORDER BY id DESC LIMIT 100') as $r){
  echo '<article class="record"><strong>'.e($r['subject']).'</strong><p>'.e($r['recipient'].' · '.$r['due'].' · '.$r['status']).'</p><p>'.e($r['provider_id']??$r['error']??'').'</p>';
  if($r['status']==='Pendiente')echo form('mail_cancel').'<input type="hidden" name="id" value="'.e($r['id']).'"><button>Cancelar envío</button></form>';
  echo '</article>';
 }
 echo '</section>';
}
