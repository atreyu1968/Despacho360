<?php
// Queue operates exclusively on the fixed synthetic fixture; no background worker.
function vf_queue_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS vf_lab_queue(id INTEGER PRIMARY KEY,digest TEXT NOT NULL UNIQUE,request_xml TEXT NOT NULL,created TEXT NOT NULL,state TEXT NOT NULL DEFAULT 'Pendiente',retry_after INTEGER NOT NULL DEFAULT 0);
 CREATE TABLE IF NOT EXISTS vf_lab_attempts(id INTEGER PRIMARY KEY,queue_id INTEGER NOT NULL REFERENCES vf_lab_queue(id),created TEXT NOT NULL,scenario TEXT NOT NULL,response_xml TEXT NOT NULL,result_json TEXT NOT NULL);
 CREATE TRIGGER IF NOT EXISTS vf_lab_request_immutable BEFORE UPDATE OF digest,request_xml,created ON vf_lab_queue BEGIN SELECT RAISE(ABORT,'Lote de prueba inmutable'); END;
 CREATE TRIGGER IF NOT EXISTS vf_lab_attempt_immutable BEFORE UPDATE ON vf_lab_attempts BEGIN SELECT RAISE(ABORT,'Intento de prueba inmutable'); END;
 CREATE TRIGGER IF NOT EXISTS vf_lab_attempt_no_delete BEFORE DELETE ON vf_lab_attempts BEGIN SELECT RAISE(ABORT,'Intento de prueba no eliminable'); END;");
}
function vf_queue_action(string $action):never{
 global $db;$db->exec('BEGIN IMMEDIATE');
 try{
  if(val('confirm')!=='yes')throw new RuntimeException('Confirme que es una prueba exclusivamente local.');
  if($action==='vf_queue_add'){
   $xml=vf_soap_wrap();$digest=hash('sha256',$xml);
   if(q('SELECT 1 FROM vf_lab_queue WHERE digest=?',[$digest])->fetchColumn())throw new RuntimeException('El lote de prueba ya está en la cola.');
   q('INSERT INTO vf_lab_queue(digest,request_xml,created) VALUES(?,?,?)',[$digest,$xml,date('c')]);$id=(int)$db->lastInsertId();
  }elseif($action==='vf_queue_run'){
   $id=ident('queue_id');$r=q('SELECT * FROM vf_lab_queue WHERE id=?',[$id])->fetch();
   if(!$r||!in_array($r['state'],['Pendiente','Reintento disponible'],true))throw new RuntimeException('Lote no disponible para otro intento.');
   if((int)$r['retry_after']>time())throw new RuntimeException('Respete el tiempo de espera del laboratorio.');
   if(!hash_equals($r['digest'],hash('sha256',$r['request_xml']))||!hash_equals($r['request_xml'],vf_soap_wrap()))throw new RuntimeException('El lote ha cambiado o pertenece a otra versión. No se procesa.');
   if((int)q('SELECT count(*) FROM vf_lab_attempts WHERE queue_id=?',[$id])->fetchColumn()>=20)throw new RuntimeException('Límite de intentos de laboratorio alcanzado.');
   if(!class_exists('DOMDocument'))throw new RuntimeException('Instale php-xml y reinicie PHP-FPM antes de ejecutar el laboratorio.');
   $scenario=choice('scenario',['correct','mixed','rejected','duplicate','server','client','timeout','invalid']);
   $raw=vf_soap_response_fixture($scenario);
   try{$result=vf_soap_parse($raw);}catch(RuntimeException $ex){$result=['state'=>'Respuesta inesperada','retry'=>true,'wait'=>60,'csv'=>'','lines'=>[],'fault'=>$ex->getMessage()];}
   $state=$result['retry']?'Reintento disponible':'Revisión final';
   q('INSERT INTO vf_lab_attempts(queue_id,created,scenario,response_xml,result_json) VALUES(?,?,?,?,?)',[$id,date('c'),$scenario,$raw,json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
   q('UPDATE vf_lab_queue SET state=?,retry_after=? WHERE id=?',[$state,$result['retry']?time()+max(60,$result['wait']):0,$id]);
  }else throw new RuntimeException('Operación no disponible.');
  audit($action,'vf_lab_queue',$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Operación local de laboratorio registrada. No se ha remitido ningún dato.';redirect('vf-queue');
}
function vf_queue_download(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 $id=crm_id();$r=q('SELECT request_xml FROM vf_lab_queue WHERE id=?',[$id])->fetch();
 if(!$r){http_response_code(404);exit('Lote inexistente.');}
 audit('vf_lab_soap_download','vf_lab_queue',$id);
 header('Content-Type: application/xml; charset=UTF-8');header('Content-Disposition: attachment; filename="SIM-NO-REMITIR-SOAP.xml"');echo $r['request_xml'];exit;
}
function vf_queue_options():string{
 $html='';foreach(['correct'=>'Todos correctos','mixed'=>'Aceptación parcial','rejected'=>'Todos rechazados','duplicate'=>'Registro duplicado','server'=>'Fallo de servidor','client'=>'Fallo de cliente','timeout'=>'Sin respuesta','invalid'=>'Respuesta inválida'] as $value=>$label)$html.='<option value="'.e($value).'">'.e($label).'</option>';return $html;
}
function render_vf_queue():void{
 echo '<h1>Cola de remisión · laboratorio</h1><div class="message fiscal-warning">TRANSPORTE SIMULADO · NO CONECTADO A LA AEAT</div><section><h2>Preparar lote fijo</h2><p>Dos altas y una anulación sintéticas. Se conserva el sobre SOAP original y se evita encolarlo dos veces. No se usa un certificado ni se realiza ninguna conexión externa.</p>'.form('vf_queue_add').'<label class="check"><input type="checkbox" name="confirm" value="yes" required> Solo laboratorio local</label><button>Preparar lote SOAP</button></form></section>';
 foreach(rows('SELECT * FROM vf_lab_queue ORDER BY id DESC') as $r){
  $id=(int)$r['id'];echo '<section><h2>SIM-ENV-'.e(sprintf('%06d',$id)).'</h2><p>'.e($r['state'].' · '.$r['created']).'</p><p><a href="?p=vf-queue-xml&amp;id='.e($id).'">Descargar mensaje SOAP de prueba</a></p>';
  if(in_array($r['state'],['Pendiente','Reintento disponible'],true)){
   if((int)$r['retry_after']>time())echo '<p>Próximo intento a partir de '.e(date('d/m/Y H:i:s',(int)$r['retry_after'])).'.</p>';
   else echo form('vf_queue_run').'<input type="hidden" name="queue_id" value="'.e($id).'">'.selectField('scenario','Respuesta simulada',vf_queue_options()).'<label class="check"><input type="checkbox" name="confirm" value="yes" required> Ejecutar solo simulación</label><button>Simular intento</button></form>';
  }
  $attempts=rows('SELECT * FROM vf_lab_attempts WHERE queue_id=? ORDER BY id DESC',[$id]);
  foreach($attempts as $a){
   $result=json_decode($a['result_json'],true,512,JSON_THROW_ON_ERROR);echo '<article class="record"><h3>Intento '.e($a['id']).' · '.e($result['state']).'</h3><p>'.e($a['created'].' · Escenario: '.$a['scenario']).'</p><p>CSV de prueba: '.e($result['csv']?:'No disponible').' · Espera: '.e($result['wait']).' s</p>';
   if(isset($result['fault']))echo '<p>'.e($result['fault']).'</p>';
   if($result['lines'])table(['Referencia','Operación','Estado simulado','Error','Duplicado'],array_map(fn($l)=>[$l['number'],$l['operation'],$l['status'],$l['error'],$l['duplicate']],$result['lines']));
   render_vf_review($a,$result,$r['state']==='Revisión final'&&(int)$a['id']===(int)$attempts[0]['id']);
   echo '<details><summary>Respuesta XML sintética conservada</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">'.e($a['response_xml']).'</pre></details></article>';
  }
  echo '</section>';
 }
 echo '<section><h2>Conexión externa</h2><p>Bloqueada en esta versión. Pendiente de certificado autorizado, verificación del WSDL y validación de respuestas reales del entorno de pruebas. No se solicitan ni guardan certificados en el navegador.</p></section>';
}
