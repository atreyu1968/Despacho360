<?php
// Administrative correction workflows. Keep historic appointments and explicit client links.
function corrections_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS admin_reschedules(old_id INTEGER PRIMARY KEY REFERENCES appointments(id),new_id INTEGER NOT NULL UNIQUE REFERENCES appointments(id),reason TEXT NOT NULL,created TEXT NOT NULL);");
}
function corrections_action(string $action):never{
 global $db;
 $db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='service_edit'){
   $id=ident('id');$duration=ident('duration');$price=finance_decimal(req('price',20));
   if($duration<15||$duration>240||$duration%15)throw new RuntimeException('Duración no válida.');
   if(!q('SELECT 1 FROM services WHERE id=?',[$id])->fetchColumn())throw new RuntimeException('Servicio inexistente.');
   q('UPDATE services SET name=?,duration=?,price_cents=? WHERE id=?',[req('name'),$duration,$price,$id]);$target='services';
  }elseif($action==='appointment_link'){
   $id=ident('id');$client=ident('client');
   $a=q('SELECT * FROM appointments WHERE id=?',[$id])->fetch();
   if(!$a||$a['client_id']||$a['status']!=='Pendiente')throw new RuntimeException('Solo se vinculan solicitudes pendientes sin cliente.');
   work_client_case($client,null);
   // Do not infer identity from an unverified email address.
   if(val('verified')!=='yes')throw new RuntimeException('Confirme que ha comprobado la identidad y la ficha.');
   q('UPDATE appointments SET client_id=? WHERE id=?',[$client,$id]);
   // Pending receipt was directed to the submitted address; do not resend to a new address.
   q("UPDATE mail_outbox SET status='Cancelado' WHERE kind='request' AND entity_id=? AND status='Pendiente'",[$id]);
   $target='agenda';
  }elseif($action==='admin_reschedule'){
   $id=ident('id');$reason=req('reason',300);$a=q('SELECT * FROM appointments WHERE id=?',[$id])->fetch();
   if(!$a||!in_array($a['status'],['Pendiente','Confirmada'],true)||$a['starts']<=date('Y-m-d H:i'))throw new RuntimeException('Cita no disponible para reprogramar.');
   $start=local_datetime(req('date',10).'T'.req('time',5));$staff=ident('staff');
   if(!q('SELECT 1 FROM staff WHERE id=?',[$staff])->fetchColumn())throw new RuntimeException('Profesional inexistente.');
   // Preserve the booked duration, even if the catalogue has changed.
   $minutes=(int)((strtotime($a['ends'])-strtotime($a['starts']))/60);
   if($minutes<15||$minutes>240)throw new RuntimeException('Duración original no válida.');
   $end=$start->modify('+'.$minutes.' minutes');
   if($start<=new DateTimeImmutable()||$start>new DateTimeImmutable('+90 days')||!available($staff,$start,$end))throw new RuntimeException('Horario no disponible.');
   $s=$start->format('Y-m-d H:i');$t=$end->format('Y-m-d H:i');
   if($s===$a['starts']&&$staff===(int)$a['staff_id'])throw new RuntimeException('Indique otra franja o profesional.');
   if(q("SELECT 1 FROM appointments WHERE staff_id=? AND id<>? AND starts<? AND ends>? AND status IN ('Pendiente','Confirmada')",[$staff,$id,$t,$s])->fetchColumn())throw new RuntimeException('Franja ocupada. Se mantiene la cita original.');
   if(val('verified')!=='yes')throw new RuntimeException('Confirme el cambio y su comunicación al cliente.');
   q('INSERT INTO appointments(client_id,staff_id,service_id,starts,ends,status,mode,contact_name,contact_email,contact_phone,created) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$a['client_id'],$staff,$a['service_id'],$s,$t,$a['status'],$a['mode'],$a['contact_name'],$a['contact_email'],$a['contact_phone'],date('c')]);
   $new=(int)$db->lastInsertId();
   q("UPDATE appointments SET status='Cancelada' WHERE id=?",[$id]);q('INSERT INTO admin_reschedules VALUES(?,?,?,?)',[$id,$new,$reason,date('c')]);
   mail_appointment($id,'cancel');mail_appointment($new,$a['status']==='Confirmada'?'confirm':'request');$target='agenda';
  }else throw new RuntimeException('Operación no disponible.');
  audit($action,$target,$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Registro actualizado.';redirect($target);
}
function render_services():void{
 echo '<h1>Catálogo de servicios</h1><section><h2>Nuevo servicio</h2>'.form('service').field('name','Denominación').field('duration','Duración en minutos (múltiplo de 15)','number',true,'45').field('price','Tarifa orientativa (€)','text',true,'0').'<button>Guardar servicio</button></form></section><section><h2>Servicios registrados</h2><p class="muted">Los cambios de tarifa y duración se aplican al catálogo y a nuevas reservas; no recalculan citas ni documentos existentes. El nombre mostrado se actualiza también en el historial.</p>';
 foreach(rows('SELECT * FROM services ORDER BY name') as $r){
  echo '<article class="record"><strong>'.e($r['name']).'</strong><p>'.e($r['duration'].' min · '.finance_money((int)$r['price_cents'])).'</p><details><summary>Editar servicio</summary>'.form('service_edit').'<input type="hidden" name="id" value="'.e($r['id']).'">'.field('name','Denominación','text',true,$r['name']).field('duration','Duración','number',true,(string)$r['duration']).field('price','Tarifa (€)','text',true,number_format($r['price_cents']/100,2,'.','')).'<button>Guardar cambios</button></form></details></article>';
 }
 echo '</section>';
}
function render_appointment_corrections(array $r):void{
 $id=(int)$r['id'];$hidden='<input type="hidden" name="id" value="'.e($id).'">';
 if(!$r['client_id']&&$r['status']==='Pendiente'){
  echo '<details><summary>Vincular a un cliente existente</summary><p class="muted">Compruebe la identidad del solicitante. No se asigna automáticamente por coincidencia de correo.</p>'.form('appointment_link').$hidden.selectField('client','Cliente existente',options(rows('SELECT id,name FROM clients ORDER BY name'))).'<label class="check"><input type="checkbox" name="verified" value="yes" required> Identidad y ficha comprobadas</label><button>Vincular solicitud</button></form></details>';
 }
 if(in_array($r['status'],['Pendiente','Confirmada'],true)&&$r['starts']>date('Y-m-d H:i')){
  echo '<details><summary>Reprogramar cita</summary><p class="muted">Conserva la duración y el servicio. Cancela el registro anterior y crea otro; si hay conflicto se mantiene la cita original.</p>'.form('admin_reschedule').$hidden.selectField('staff','Profesional',options(rows('SELECT id,name FROM staff ORDER BY name'),'name',(int)$r['staff_id'])).field('date','Nueva fecha','date',true,substr($r['starts'],0,10)).field('time','Nueva hora','time',true,substr($r['starts'],11)).field('reason','Motivo interno').'<label class="check"><input type="checkbox" name="verified" value="yes" required> Confirmo el cambio y la comunicación al cliente</label><button>Guardar cambio</button></form></details>';
 }
 $new=q('SELECT new_id FROM admin_reschedules WHERE old_id=?',[$id])->fetchColumn();
 if($new)echo '<p>Reprogramada: <a href="?p=agenda#cita-'.e($new).'">ver nueva cita</a></p>';
}
