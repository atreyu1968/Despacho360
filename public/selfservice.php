<?php
// Self-service operations. Identity always comes from the authenticated session.
function selfservice_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS portal_uploads(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),request_id INTEGER NOT NULL REFERENCES document_requests(id),filename TEXT NOT NULL,mime TEXT NOT NULL,bytes INTEGER NOT NULL,sha256 TEXT NOT NULL,content BLOB,created TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'Pendiente de revisión',reviewed TEXT,review_note TEXT,document_id INTEGER REFERENCES documents(id));
 CREATE INDEX IF NOT EXISTS portal_uploads_client ON portal_uploads(client_id,request_id);
 CREATE TABLE IF NOT EXISTS portal_quote_decisions(doc_id INTEGER PRIMARY KEY REFERENCES finance_docs(id),client_id INTEGER NOT NULL REFERENCES clients(id),decision TEXT NOT NULL,decided_at TEXT NOT NULL,total_cents INTEGER NOT NULL,snapshot_hash TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS portal_reschedules(old_id INTEGER PRIMARY KEY REFERENCES appointments(id),new_id INTEGER NOT NULL UNIQUE REFERENCES appointments(id),client_id INTEGER NOT NULL REFERENCES clients(id),created TEXT NOT NULL);");
}
function selfservice_action(string $action,int $client):never{
 if(!$client)throw new RuntimeException('Acceso restringido.');
 global $db;
 if($action==='portal_upload'){
  throttle('portal-upload-'.$client,10,3600);
  $request=ident('request_id');
  if(!q("SELECT 1 FROM document_requests WHERE id=? AND client_id=? AND status='Pendiente'",[$request,$client])->fetchColumn())throw new RuntimeException('Solicitud documental no disponible.');
  if(q("SELECT 1 FROM portal_uploads WHERE request_id=? AND status='Pendiente de revisión'",[$request])->fetchColumn())throw new RuntimeException('Ya existe un archivo pendiente de revisión para esta solicitud.');
  $file=work_upload();
 }
 $tab='appointments';$db->exec('BEGIN IMMEDIATE');
 try{
  if(portal_identity()!==$client)throw new RuntimeException('Sesión revocada.');
  if(in_array($action,['portal_cancel_appointment','portal_reschedule'],true)){
   $id=ident('appointment_id');
   $a=q("SELECT a.*,s.duration FROM appointments a JOIN services s ON s.id=a.service_id WHERE a.id=? AND a.client_id=?",[$id,$client])->fetch();
   if(!$a||!in_array($a['status'],['Pendiente','Confirmada'],true)||$a['starts']<=date('Y-m-d H:i'))throw new RuntimeException('Cita no disponible para modificar.');
   if($action==='portal_cancel_appointment'&&val('confirm')!=='yes')throw new RuntimeException('Confirme la cancelación.');
   if($action==='portal_reschedule'){
    $start=local_datetime(req('date',10).'T'.req('time',5));
    $minutes=(int)((strtotime($a['ends'])-strtotime($a['starts']))/60);
    if($minutes<15||$minutes>240)throw new RuntimeException('Duración original no válida.');
    $end=$start->modify('+'.$minutes.' minutes');
    if($start<=new DateTimeImmutable()||$start>new DateTimeImmutable('+90 days')||$start->format('Y-m-d H:i')===$a['starts']||!available((int)$a['staff_id'],$start,$end))throw new RuntimeException('Seleccione otra fecha y hora disponible.');
    if(q("SELECT 1 FROM appointments WHERE staff_id=? AND id<>? AND status IN ('Pendiente','Confirmada') AND starts<? AND ends>?",[$a['staff_id'],$id,$end->format('Y-m-d H:i'),$start->format('Y-m-d H:i')])->fetchColumn())throw new RuntimeException('Franja ocupada. Se mantiene la cita original.');
    q("INSERT INTO appointments(client_id,staff_id,service_id,starts,ends,status,mode,contact_name,contact_email,contact_phone,created) VALUES(?,?,?,?,?,'Pendiente',?,?,?,?,?)",[$client,$a['staff_id'],$a['service_id'],$start->format('Y-m-d H:i'),$end->format('Y-m-d H:i'),$a['mode'],$a['contact_name'],$a['contact_email'],$a['contact_phone'],date('c')]);
    $new=(int)$db->lastInsertId();
    q('INSERT INTO portal_reschedules VALUES(?,?,?,?)',[$id,$new,$client,date('c')]);mail_appointment($new,'request');
   }
   q("UPDATE appointments SET status='Cancelada' WHERE id=? AND client_id=?",[$id,$client]);
   mail_appointment($id,'cancel');audit($action,'appointments',$id);
  }elseif($action==='portal_quote_decide'){
   $tab='finance';$id=ident('doc_id');
   $r=q("SELECT * FROM finance_docs WHERE id=? AND client_id=? AND kind='Presupuesto' AND status='Presentado'",[$id,$client])->fetch();
   if(!$r||(!empty($r['due'])&&$r['due']<date('Y-m-d')))throw new RuntimeException('Presupuesto no disponible o caducado.');
   $decision=choice('decision',['Aceptado','Rechazado']);
   if(val('confirm')!=='yes')throw new RuntimeException('Confirme expresamente su decisión.');
   $t=finance_validate_document($id);$snapshot=json_encode([$r,rows('SELECT * FROM finance_lines WHERE doc_id=? ORDER BY id',[$id]),$t],JSON_THROW_ON_ERROR);
   q('INSERT INTO portal_quote_decisions VALUES(?,?,?,?,?,?)',[$id,$client,$decision,date('c'),$t['total'],hash('sha256',$snapshot)]);
   q('UPDATE finance_docs SET status=? WHERE id=? AND client_id=?',[$decision,$id,$client]);audit($action,'finance_docs',$id);
  }elseif($action==='portal_upload'){
   $tab='documents';$request=ident('request_id');
   $r=q("SELECT * FROM document_requests WHERE id=? AND client_id=? AND status='Pendiente'",[$request,$client])->fetch();
   if(!$r)throw new RuntimeException('Solicitud documental no disponible.');
   if(q("SELECT 1 FROM portal_uploads WHERE request_id=? AND status='Pendiente de revisión'",[$request])->fetchColumn())throw new RuntimeException('Ya existe un archivo pendiente de revisión para esta solicitud.');
   $s=$db->prepare('INSERT INTO portal_uploads(client_id,request_id,filename,mime,bytes,sha256,content,created) VALUES(?,?,?,?,?,?,?,?)');
   foreach([$client,$request,$file[0],$file[1],$file[2],$file[3],$file[4],date('c')] as $i=>$v)$s->bindValue($i+1,$v,$i===6?PDO::PARAM_LOB:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR));
   $s->execute();audit($action,'portal_uploads',(int)$db->lastInsertId());
  }else throw new RuntimeException('Operación no disponible.');
  $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Operación del portal registrada.';header('Location: ?p=portal&tab='.$tab,true,303);exit;
}
function portal_upload_admin(string $action):never{
 global $db;$id=ident('upload_id');$scannedHash=null;
 if($action==='portal_upload_accept'){
  if(val('checked')!=='yes')throw new RuntimeException('Confirme la revisión externa del archivo.');
  $candidate=q("SELECT u.* FROM portal_uploads u JOIN document_requests d ON d.id=u.request_id AND d.client_id=u.client_id WHERE u.id=? AND u.status='Pendiente de revisión' AND d.status='Pendiente'",[$id])->fetch();
  if(!$candidate)throw new RuntimeException('Envío no disponible o solicitud documental no pendiente.');
  document_verify($candidate);scan_content($candidate['content']);$scannedHash=$candidate['sha256'];unset($candidate);
 }
 $db->exec('BEGIN IMMEDIATE');
 try{
  $r=q('SELECT u.*,d.title,d.case_id,d.status request_status FROM portal_uploads u JOIN document_requests d ON d.id=u.request_id AND d.client_id=u.client_id WHERE u.id=?',[$id])->fetch();
  if(!$r||$r['status']!=='Pendiente de revisión')throw new RuntimeException('Envío no disponible.');
  $note=val('note',500);
  if($action==='portal_upload_accept'){
   if($r['request_status']!=='Pendiente')throw new RuntimeException('La solicitud documental ya no está pendiente.');
   if(val('checked')!=='yes')throw new RuntimeException('Confirme la revisión externa del archivo.');
   access_assert_admin_current();document_verify($r);
   if(!is_string($scannedHash)||!hash_equals($scannedHash,$r['sha256']))throw new RuntimeException('El archivo ha cambiado. Repita la revisión.');
   q('INSERT INTO documents(client_id,case_id,title,category,created) VALUES(?,?,?,?,?)',[$r['client_id'],$r['case_id'],$r['title'],'Otro',date('c')]);
   $doc=(int)$db->lastInsertId();
   q('INSERT INTO document_versions(document_id,version,filename,mime,bytes,sha256,content,created) SELECT ?,1,filename,mime,bytes,sha256,content,? FROM portal_uploads WHERE id=?',[$doc,date('c'),$id]);
   q("UPDATE document_requests SET status='Recibido' WHERE id=? AND client_id=?",[$r['request_id'],$r['client_id']]);
   q("UPDATE portal_uploads SET status='Aceptado',reviewed=?,review_note=?,document_id=?,content=NULL WHERE id=?",[date('c'),$note,$doc,$id]);
  }elseif($action==='portal_upload_reject'){
   if($note==='')throw new RuntimeException('Indique el motivo del rechazo.');
   q("UPDATE portal_uploads SET status='Rechazado',reviewed=?,review_note=?,content=NULL WHERE id=?",[date('c'),$note,$id]);
  }else throw new RuntimeException('Operación no disponible.');
  audit($action,'portal_uploads',$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Envío documental revisado.';header('Location: ?p=portal-admin&client='.$r['client_id'],true,303);exit;
}
function portal_upload_download(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 $id=crm_id();$r=q("SELECT * FROM portal_uploads WHERE id=? AND status='Pendiente de revisión'",[$id])->fetch();
 if(!$r||$r['content']===null){http_response_code(404);exit('Archivo inexistente.');}
 document_verify_download($r);
 audit('portal_upload_download','portal_uploads',$id);
 header('Content-Type: application/octet-stream');header('Content-Length: '.$r['bytes']);header('Content-Disposition: attachment; filename="'.$r['filename'].'"');header("Content-Security-Policy: sandbox; default-src 'none'");echo $r['content'];exit;
}
function render_portal_appointments(int $client):void{
 echo '<section><h2>Mis citas</h2><a class="button" href="?p=booking">Solicitar cita</a>';
 foreach(rows('SELECT a.*,s.name service,t.name staff FROM appointments a JOIN services s ON s.id=a.service_id JOIN staff t ON t.id=a.staff_id WHERE a.client_id=? ORDER BY a.starts DESC',[$client]) as $r){
  echo '<article class="record"><strong>'.e($r['starts'].' · '.$r['service']).'</strong><p>'.e($r['staff'].' · '.$r['mode'].' · '.$r['status']).'</p>';
  if(in_array($r['status'],['Pendiente','Confirmada'],true)&&$r['starts']>date('Y-m-d H:i')){
   $hidden='<input type="hidden" name="appointment_id" value="'.e($r['id']).'">';
   echo '<details><summary>Cancelar o cambiar fecha</summary><p class="muted">Si la nueva franja está libre, se cancela la cita original y se crea una nueva solicitud pendiente de confirmación. Si no hay disponibilidad, se conserva la cita original.</p>'.form('portal_reschedule').$hidden.field('date','Nueva fecha','date').field('time','Nueva hora','time').'<button>Solicitar cambio</button></form>'.form('portal_cancel_appointment').$hidden.'<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo la cancelación de esta cita</label><button>Cancelar cita</button></form></details>';
  }echo '</article>';
 }echo '</section>';
}
function render_portal_requests(int $client):void{
 echo '<section><h2>Documentación solicitada</h2><p class="muted">Los archivos se reciben pendientes de revisión. PDF, PNG y JPEG, hasta 5 MB.</p>';
 foreach(rows("SELECT * FROM document_requests WHERE client_id=? AND status<>'Cancelado' ORDER BY id DESC",[$client]) as $r){
  echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e($r['due'].' · '.$r['status']).'</p>';
  $pending=false;
  foreach(rows('SELECT filename,status,review_note,created FROM portal_uploads WHERE request_id=? AND client_id=? ORDER BY id DESC',[$r['id'],$client]) as $u){
   echo '<p>'.e($u['filename'].' · '.$u['status'].' · '.$u['review_note']).'</p>';if($u['status']==='Pendiente de revisión')$pending=true;
  }
  if($r['status']==='Pendiente'&&!$pending)echo work_upload_form('portal_upload').'<input type="hidden" name="request_id" value="'.e($r['id']).'"><label>Archivo<input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg" required></label><button>Enviar para revisión</button></form>';
  echo '</article>';
 }echo '</section>';
}
function render_portal_review(int $client):void{
 echo '<section><h2>Documentos recibidos del cliente</h2><p class="muted">Archivos en cuarentena lógica. '.(scanner_required()?'Análisis antivirus obligatorio activado; no garantiza ausencia de malware.':'Análisis antivirus obligatorio desactivado.').' Revise en un entorno seguro antes de aceptar. No se previsualizan.</p>';
 foreach(rows('SELECT u.id,u.filename,u.bytes,u.created,u.status,u.review_note,d.title FROM portal_uploads u JOIN document_requests d ON d.id=u.request_id WHERE u.client_id=? ORDER BY u.id DESC',[$client]) as $u){
  echo '<article class="record"><strong>'.e($u['title']).'</strong><p>'.e($u['filename'].' · '.$u['status'].' · '.$u['review_note']).'</p>';
  if($u['status']==='Pendiente de revisión'){
   $h='<input type="hidden" name="upload_id" value="'.e($u['id']).'">';
   echo '<a href="?p=portal-upload-download&amp;id='.e($u['id']).'">Descargar para revisión externa</a>'.form('portal_upload_accept').$h.'<label class="check"><input type="checkbox" name="checked" value="yes" required> He revisado el archivo externamente</label><button>Incorporar al archivo</button></form>'.form('portal_upload_reject').$h.field('note','Motivo de rechazo (visible al cliente)').'<button>Rechazar</button></form>';
  }echo '</article>';
 }echo '</section>';
}
function render_quote_decision(array $r):void{
 $decision=q('SELECT * FROM portal_quote_decisions WHERE doc_id=?',[$r['id']])->fetch();
 if($decision)echo '<p class="muted">'.e('Decisión registrada desde el portal: '.$decision['decision'].' · '.$decision['decided_at']).'</p>';
 if($r['status']!=='Presentado')return;
 if($r['due']&&$r['due']<date('Y-m-d')){echo '<p>Presupuesto caducado.</p>';return;}
 echo '<p class="muted">La decisión queda registrada en su cuenta. No equivale a firma electrónica cualificada.</p>'.form('portal_quote_decide').'<input type="hidden" name="doc_id" value="'.e($r['id']).'">'.selectField('decision','Decisión',enums(['Aceptado','Rechazado'])).'<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo que he revisado los conceptos y el importe total.</label><button>Registrar decisión</button></form>';
}
