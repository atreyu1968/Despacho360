<?php
// Internal module; called by the authenticated application router.
function availability_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS staff_hours(staff_id INTEGER NOT NULL REFERENCES staff(id),weekday INTEGER NOT NULL CHECK(weekday BETWEEN 1 AND 7),opens TEXT NOT NULL,closes TEXT NOT NULL,PRIMARY KEY(staff_id,weekday,opens));
 CREATE TABLE IF NOT EXISTS staff_schedule_custom(staff_id INTEGER PRIMARY KEY REFERENCES staff(id));
 CREATE TABLE IF NOT EXISTS staff_blocks(id INTEGER PRIMARY KEY,staff_id INTEGER NOT NULL REFERENCES staff(id),starts TEXT NOT NULL,ends TEXT NOT NULL,kind TEXT NOT NULL,notes TEXT);
 CREATE INDEX IF NOT EXISTS blocks_staff_time ON staff_blocks(staff_id,starts,ends);");
}
function hours_for(int $staff,int $weekday):array{
 if(!q('SELECT 1 FROM staff_schedule_custom WHERE staff_id=?',[$staff])->fetchColumn())return $weekday<=5?[['opens'=>'09:00','closes'=>'17:00']]:[];
 return rows('SELECT opens,closes FROM staff_hours WHERE staff_id=? AND weekday=? ORDER BY opens',[$staff,$weekday]);
}
function available(int $staff,DateTimeImmutable $start,DateTimeImmutable $end):bool{
 if($start->format('Y-m-d')!==$end->format('Y-m-d'))return false;
 $inside=false;
 foreach(hours_for($staff,(int)$start->format('N')) as $h)
  if($start->format('H:i') >= $h['opens'] && $end->format('H:i') <= $h['closes']){$inside=true;break;}
 if(!$inside)return false;
 return !q('SELECT 1 FROM staff_blocks WHERE staff_id=? AND starts<? AND ends>? LIMIT 1',[$staff,$end->format('Y-m-d H:i'),$start->format('Y-m-d H:i')])->fetchColumn();
}
function slot_time(string $v):bool{return preg_match('/^(?:[01][0-9]|2[0-3]):(?:00|15|30|45)$/D',$v)===1;}
function local_datetime(string $v):DateTimeImmutable{
 $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v);
 if(!$d||$d->format('Y-m-d\TH:i')!==$v||!slot_time($d->format('H:i')))throw new RuntimeException('Fecha y hora no válidas: utilice intervalos de 15 minutos.');
 return $d;
}
function availability_action(string $action):void{
 global $db;
 $db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='schedule_save'){
   $staff=ident('staff');
   if(!q('SELECT 1 FROM staff WHERE id=?',[$staff])->fetchColumn())throw new RuntimeException('Profesional inexistente.');
   $schedule=[];
   for($i=1;$i<=7;$i++){
    foreach(['a','b'] as $part){
     $open=val("open_{$i}_{$part}",5);$close=val("close_{$i}_{$part}",5);
     if($open===''&&$close==='')continue;
     if(!slot_time($open)||!slot_time($close)||$open >= $close)throw new RuntimeException('Revise las franjas horarias del día '.$i.'.');
     $schedule[$i][]=[$open,$close];
    }
    if(count($schedule[$i]??[])===2&&$schedule[$i][0][1]>$schedule[$i][1][0])throw new RuntimeException('Las dos franjas deben estar ordenadas y no solaparse.');
   }
   q('INSERT OR IGNORE INTO staff_schedule_custom VALUES(?)',[$staff]);
   q('DELETE FROM staff_hours WHERE staff_id=?',[$staff]);
   foreach($schedule as $weekday=>$ranges)foreach($ranges as [$open,$close])
    q('INSERT INTO staff_hours VALUES(?,?,?,?)',[$staff,$weekday,$open,$close]);
   // Do not silently invalidate existing future appointments.
   foreach(rows("SELECT starts,ends FROM appointments WHERE staff_id=? AND starts>=? AND status IN ('Pendiente','Confirmada')",[$staff,date('Y-m-d H:i')]) as $a)
    if(!available($staff,new DateTimeImmutable($a['starts']),new DateTimeImmutable($a['ends'])))throw new RuntimeException('El nuevo horario afecta a citas futuras. Reprográmelas o cancélelas antes.');
   audit($action,'staff',$staff);
  }elseif($action==='block_add'){
   $staff=ident('staff');$start=local_datetime(req('starts',16));$end=local_datetime(req('ends',16));
   if($start >= $end || $end <= new DateTimeImmutable())throw new RuntimeException('El bloqueo debe terminar en el futuro y después de su inicio.');
   $a=$start->format('Y-m-d H:i');$b=$end->format('Y-m-d H:i');
   if(q("SELECT 1 FROM appointments WHERE staff_id=? AND status IN ('Pendiente','Confirmada') AND starts<? AND ends>? LIMIT 1",[$staff,$b,$a])->fetchColumn())throw new RuntimeException('El bloqueo coincide con citas activas. Reprográmelas o cancélelas antes.');
   q('INSERT INTO staff_blocks(staff_id,starts,ends,kind,notes) VALUES(?,?,?,?,?)',[$staff,$a,$b,choice('kind',['Vacaciones','Ausencia','Formación','Reunión','Festivo','Otro']),val('notes',500)]);
   audit($action,'staff_blocks',(int)$db->lastInsertId());
  }elseif($action==='block_remove'){
   $id=ident('id');q('DELETE FROM staff_blocks WHERE id=?',[$id]);audit($action,'staff_blocks',$id);
  }else throw new RuntimeException('Operación no válida.');
  $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
}
function render_availability():void{
 $staff=filter_var($_GET['staff']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 $people=rows('SELECT id,name FROM staff ORDER BY name');
 if(!$staff&&$people)$staff=(int)$people[0]['id'];
 if(!$staff||!q('SELECT 1 FROM staff WHERE id=?',[$staff])->fetchColumn()){echo '<section>Registre primero un profesional.</section>';return;}
 echo '<section><h2>Horario semanal individual</h2><form method="get"><input type="hidden" name="p" value="availability"><label>Profesional<select name="staff">';
 foreach($people as $p)echo '<option value="'.e($p['id']).'" '.($staff===(int)$p['id']?'selected':'').'>'.e($p['name']).'</option>';
 echo '</select></label><button>Seleccionar</button></form><p class="muted">Hasta dos franjas por día. Deje ambas vacías para marcar un día no laborable. Los cambios no pueden invalidar citas activas.</p>'.form('schedule_save').'<input type="hidden" name="staff" value="'.e($staff).'"><div class="table schedule-table"><table><thead><tr><th>Día</th><th>Inicio 1</th><th>Fin 1</th><th>Inicio 2</th><th>Fin 2</th></tr></thead><tbody>';
 foreach(['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'] as $k=>$label){
  $i=$k+1;$h=hours_for($staff,$i);echo '<tr><th>'.e($label).'</th>';
  foreach(['a','b'] as $j=>$part)foreach(['open'=>'opens','close'=>'closes'] as $key=>$column)
   echo '<td><input aria-label="'.e($label.' '.$key.' '.$part).'" type="time" step="900" name="'.e($key.'_'.$i.'_'.$part).'" value="'.e($h[$j][$column]??'').'"></td>';
  echo '</tr>';
 }
 echo '</tbody></table></div><button>Guardar horario</button></form></section><section><h2>Vacaciones y bloqueos</h2>'.form('block_add').'<input type="hidden" name="staff" value="'.e($staff).'">'.field('starts','Desde','datetime-local').field('ends','Hasta','datetime-local').selectField('kind','Motivo',enums(['Vacaciones','Ausencia','Formación','Reunión','Festivo','Otro'])).field('notes','Observaciones internas','text',false).'<button>Añadir bloqueo</button></form>';
 foreach(rows('SELECT * FROM staff_blocks WHERE staff_id=? ORDER BY starts DESC',[$staff]) as $r){
  echo '<article class="record"><strong>'.e($r['kind']).'</strong><p>'.e($r['starts'].' – '.$r['ends'].' · '.$r['notes']).'</p>'.form('block_remove').'<input type="hidden" name="staff" value="'.e($staff).'"><input type="hidden" name="id" value="'.e($r['id']).'"><button>Retirar bloqueo</button></form></article>';
 }
 echo '</section>';
}
function render_free_slots():void{
 $staff=filter_var($_GET['staff']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $service=filter_var($_GET['service']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $date=is_string($_GET['date']??null)?$_GET['date']:'';
 $people=rows('SELECT id,name FROM staff ORDER BY name');$services=rows('SELECT id,name FROM services ORDER BY name');
 echo '<section class="auth"><h2>Consultar horas disponibles</h2><form method="get"><input type="hidden" name="p" value="booking">';
 foreach(['staff'=>['Profesional',$people,$staff],'service'=>['Servicio',$services,$service]] as $key=>[$label,$list,$chosen]){
  echo '<label>'.e($label).'<select name="'.e($key).'" required><option value="">Seleccione…</option>';
  foreach($list as $r)echo '<option value="'.e($r['id']).'" '.($chosen===(int)$r['id']?'selected':'').'>'.e($r['name']).'</option>';
  echo '</select></label>';
 }
 echo field('date','Fecha','date',true,day($date)?$date:date('Y-m-d')).'<button>Consultar disponibilidad</button></form>';
 if($staff&&$service&&day($date)&&$date>=date('Y-m-d')&&$date<=date('Y-m-d',strtotime('+90 days'))&&q('SELECT 1 FROM staff WHERE id=?',[$staff])->fetchColumn()){
  $duration=q('SELECT duration FROM services WHERE id=?',[$service])->fetchColumn();
  if($duration){
   $slots=[];$now=new DateTimeImmutable();
   foreach(hours_for($staff,(int)(new DateTimeImmutable($date))->format('N')) as $h){
    $start=new DateTimeImmutable($date.' '.$h['opens']);$limit=new DateTimeImmutable($date.' '.$h['closes']);
    for(;$start<$limit;$start=$start->modify('+15 minutes')){
     $end=$start->modify('+'.(int)$duration.' minutes');
     if($start<=$now||$start>$now->modify('+90 days')||$end>$limit||!available($staff,$start,$end))continue;
     if(!q("SELECT 1 FROM appointments WHERE staff_id=? AND status IN ('Pendiente','Confirmada') AND starts<? AND ends>? LIMIT 1",[$staff,$end->format('Y-m-d H:i'),$start->format('Y-m-d H:i')])->fetchColumn())$slots[]=$start->format('H:i');
    }
   }
   echo '<p class="muted">Disponibilidad orientativa: se verifica de nuevo al enviar la solicitud.</p><div class="slot-grid">';
   foreach($slots as $slot)echo '<a class="cal-tab" href="?'.e(http_build_query(['p'=>'booking','staff'=>$staff,'service'=>$service,'date'=>$date,'time'=>$slot])).'#booking-form">'.e($slot).'</a>';
   if(!$slots)echo '<p>No hay horas disponibles para esta fecha.</p>';
   echo '</div>';
  }
 }
 echo '</section>';
}
