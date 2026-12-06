<?php
// Operational permissions are checked again inside each transaction.
function team_operations(string $action,?array $actor):never{
 if(!$actor)throw new RuntimeException('Acceso restringido.');
 global $db;
 $staff=(int)$actor['staff_id'];$db->exec('BEGIN IMMEDIATE');
 try{
  $a=team_identity();
  if(!$a||(int)$a['staff_id']!==$staff)throw new RuntimeException('Sesión revocada.');
  if(in_array($action,['team_record_action','team_case_progress'],true)){
   if($a['role']!=='Profesional')throw new RuntimeException('Acceso restringido.');
   $id=ident('case_id');
   $r=q('SELECT * FROM cases WHERE id=? AND staff_id=?',[$id,$staff])->fetch();
   if(!$r||$r['status']==='Cerrado')throw new RuntimeException('Expediente no disponible.');
   if($action==='team_record_action'){
    $minutes=filter_var(req('minutes',4),FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1440]]);
    if($minutes===false)throw new RuntimeException('Indique minutos entre 0 y 1440.');
    q('INSERT INTO case_actions(case_id,staff_id,at,title,notes,minutes) VALUES(?,?,?,?,?,?)',[$id,$staff,date('Y-m-d H:i'),req('title'),val('notes',5000),$minutes]);
   }else{
    $status=choice('status',['Abierto','En tramitación','Pendiente de cliente']);
    q('UPDATE cases SET status=? WHERE id=? AND staff_id=?',[$status,$id,$staff]);
   }
  }elseif(in_array($action,['reception_book','reception_status'],true)){
   if($a['role']!=='Recepción')throw new RuntimeException('Acceso restringido.');
   if(val('verified')!=='yes')throw new RuntimeException('Confirme que ha comprobado la identidad y la solicitud.');
   if($action==='reception_book'){
    $client=ident('client');work_client_case($client,null);
    $professional=ident('staff');$service=ident('service');
    $duration=q('SELECT duration FROM services WHERE id=?',[$service])->fetchColumn();
    if(!$duration||!q('SELECT 1 FROM staff WHERE id=?',[$professional])->fetchColumn())throw new RuntimeException('Profesional o servicio inexistente.');
    $start=local_datetime(req('date',10).'T'.req('time',5));$end=$start->modify('+'.(int)$duration.' minutes');
    if($start<=new DateTimeImmutable()||$start>new DateTimeImmutable('+90 days')||!available($professional,$start,$end))throw new RuntimeException('Horario no disponible.');
    $s=$start->format('Y-m-d H:i');$t=$end->format('Y-m-d H:i');
    if(q("SELECT 1 FROM appointments WHERE staff_id=? AND starts<? AND ends>? AND status IN ('Pendiente','Confirmada')",[$professional,$t,$s])->fetchColumn())throw new RuntimeException('Franja ocupada. Seleccione otra hora.');
    q("INSERT INTO appointments(client_id,staff_id,service_id,starts,ends,status,mode,created) VALUES(?,?,?,?,?,'Confirmada',?,?)",[$client,$professional,$service,$s,$t,choice('mode',['Presencial','Telefónica','Videollamada']),date('c')]);
    $id=(int)$db->lastInsertId();mail_appointment($id,'confirm');
   }else{
    $id=ident('appointment_id');$r=q('SELECT * FROM appointments WHERE id=?',[$id])->fetch();
    $status=choice('status',['Confirmada','Cancelada']);
    if(!$r||!in_array($r['status'],['Pendiente','Confirmada'],true)||$r['starts']<=date('Y-m-d H:i'))throw new RuntimeException('Cita no disponible.');
    if($status==='Confirmada'&&(!$r['client_id']||$r['status']!=='Pendiente'))throw new RuntimeException('La solicitud debe estar vinculada a un cliente y pendiente. Solicite revisión administrativa.');
    q('UPDATE appointments SET status=? WHERE id=?',[$status,$id]);mail_appointment($id,$status==='Confirmada'?'confirm':'cancel');
   }
  }else throw new RuntimeException('Operación no disponible.');
  team_event($staff,$action,$id);audit($action,in_array($action,['team_record_action','team_case_progress'],true)?'cases':'appointments',$id);
  $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Operación guardada.';redirect('team');
}
function render_team_cases(int $staff):void{
 echo '<section><h2>Mis expedientes asignados</h2>';
 foreach(rows('SELECT x.*,c.name client FROM cases x JOIN clients c ON c.id=x.client_id WHERE x.staff_id=? ORDER BY x.id DESC',[$staff]) as $r){
  $id=(int)$r['id'];$h='<input type="hidden" name="case_id" value="'.e($id).'">';
  echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e($r['client'].' · '.$r['status'].' · '.$r['due']).'</p><details><summary>Actuaciones y seguimiento</summary>';
  if($r['status']!=='Cerrado'){
   echo form('team_case_progress').$h.crm_select('status','Estado',['Abierto','En tramitación','Pendiente de cliente'],$r['status']).'<button>Actualizar estado</button></form>';
   echo form('team_record_action').$h.field('title','Actuación').field('minutes','Minutos dedicados','number',true,'0').'<label class="crm-wide">Descripción<textarea name="notes" maxlength="5000"></textarea></label><button>Registrar actuación</button></form>';
  }
  $acts=rows('SELECT at,title,minutes,notes FROM case_actions WHERE case_id=? AND staff_id=? ORDER BY id DESC LIMIT 50',[$id,$staff]);
  table(['Fecha','Actuación','Minutos','Descripción'],$acts);
  echo '</details></article>';
 }
 echo '</section>';
}
function render_reception():void{
 echo '<section><h2>Agenda general · Recepción</h2><p class="muted">Solo citas de clientes existentes. Las solicitudes sin ficha vinculada requieren revisión administrativa.</p><h2>Nueva cita</h2>'.form('reception_book').selectField('client','Cliente',options(rows('SELECT id,name FROM clients ORDER BY name'))).selectField('staff','Profesional',options(rows('SELECT id,name FROM staff ORDER BY name'))).selectField('service','Servicio',options(rows('SELECT id,name FROM services ORDER BY name'))).field('date','Fecha','date',true,date('Y-m-d')).field('time','Hora','time').selectField('mode','Modalidad',enums(['Presencial','Telefónica','Videollamada'])).'<label class="check"><input type="checkbox" name="verified" value="yes" required> Identidad y solicitud comprobadas</label><button>Registrar cita</button></form></section><section><h2>Próximas citas</h2>';
 foreach(rows("SELECT a.*,t.name staff,s.name service,coalesce(c.name,a.contact_name) client FROM appointments a JOIN staff t ON t.id=a.staff_id JOIN services s ON s.id=a.service_id LEFT JOIN clients c ON c.id=a.client_id WHERE a.starts>=? AND a.status IN ('Pendiente','Confirmada') ORDER BY a.starts LIMIT 200",[date('Y-m-d H:i')]) as $r){
  echo '<article class="record"><strong>'.e($r['starts'].' · '.$r['service']).'</strong><p>'.e($r['staff'].' · '.$r['client'].' · '.$r['status']).'</p>';
  $states=($r['client_id']&&$r['status']==='Pendiente')?['Confirmada','Cancelada']:['Cancelada'];
  echo form('reception_status').'<input type="hidden" name="appointment_id" value="'.e($r['id']).'">'.selectField('status','Estado',enums($states)).'<label class="check"><input type="checkbox" name="verified" value="yes" required> Solicitud comprobada</label><button>Actualizar cita</button></form></article>';
 }
 echo '</section>';
}
function render_direction_summary():void{
 echo '<section><h2>Actividad por departamento</h2>';
 table(['Departamento','Profesionales','Expedientes abiertos'],rows("SELECT coalesce(nullif(s.department,''),'Sin departamento'),count(DISTINCT s.id),count(x.id) FROM staff s LEFT JOIN cases x ON x.staff_id=s.id AND x.status<>'Cerrado' GROUP BY coalesce(nullif(s.department,''),'Sin departamento') ORDER BY 1"));
 echo '</section><section><h2>Seguimiento económico interno</h2>';
 $total=0;$paid=0;foreach(rows("SELECT id FROM finance_docs WHERE kind='Borrador de factura' AND status='Registrado'") as $r){$t=finance_totals((int)$r['id']);$total+=$t['total'];$paid+=$t['paid'];}
 table(['Indicador','Importe'],[['Registrado',finance_money($total)],['Cobrado',finance_money($paid)],['Pendiente',finance_money($total-$paid)]]);
 echo '<p class="muted">Indicadores agregados; no constituyen contabilidad oficial ni conceden acceso a registros individuales.</p></section>';
}
