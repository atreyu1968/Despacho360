<?php
// Included only from authenticated agenda.
function calendar_url(string $view, DateTimeImmutable $day, int $staff):string{
 return '?'.http_build_query(['p'=>'agenda','view'=>$view,'day'=>$day->format('Y-m-d'),'staff'=>$staff]);
}
function render_calendar():void{
 $view=is_string($_GET['view']??null)&&in_array($_GET['view'],['day','week','month'],true)?$_GET['view']:'week';
 $anchor=is_string($_GET['day']??null)&&day($_GET['day'])?new DateTimeImmutable($_GET['day']):new DateTimeImmutable('today');
 $staff=filter_var($_GET['staff']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
 $first=match($view){'day'=>$anchor,'month'=>$anchor->modify('first day of this month')->modify('monday this week'),default=>$anchor->modify('monday this week')};
 $count=match($view){'day'=>1,'month'=>42,default=>7};
 $last=$first->modify("+$count days");
 $step=match($view){'day'=>'1 day','month'=>'1 month',default=>'7 days'};
 $base=$view==='month'?$anchor->modify('first day of this month'):$anchor;
 $events=rows("SELECT a.id,a.starts,a.ends,a.status,a.staff_id,coalesce(c.name,a.contact_name) client,s.name service,t.name staff FROM appointments a LEFT JOIN clients c ON c.id=a.client_id JOIN services s ON s.id=a.service_id JOIN staff t ON t.id=a.staff_id WHERE a.starts>=? AND a.starts<? AND a.status<>'Cancelada'".($staff?' AND a.staff_id=?':'')." ORDER BY a.starts",$staff?[$first->format('Y-m-d'),$last->format('Y-m-d'),$staff]:[$first->format('Y-m-d'),$last->format('Y-m-d')]);
 $days=[];foreach($events as $a)$days[substr($a['starts'],0,10)][]=$a;
 $names=['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'];
 echo '<section class="calendar"><div class="calendar-head"><div><span class="eyebrow">PLANIFICACIÓN</span><h2>'.e($view==='month'?$anchor->format('m/Y'):$first->format('d/m/Y').' – '.$last->modify('-1 day')->format('d/m/Y')).'</h2></div><div class="calendar-actions">';
 foreach(['day'=>'Día','week'=>'Semana','month'=>'Mes'] as $v=>$label)echo '<a class="cal-tab '.($view===$v?'selected':'').'" href="'.e(calendar_url($v,$anchor,$staff)).'">'.e($label).'</a>';
 echo '</div></div><div class="calendar-toolbar"><a class="cal-tab" href="'.e(calendar_url($view,$base->modify('-'.$step),$staff)).'">← Anterior</a><a class="cal-tab" href="'.e(calendar_url($view,new DateTimeImmutable('today'),$staff)).'">Hoy</a><a class="cal-tab" href="'.e(calendar_url($view,$base->modify('+'.$step),$staff)).'">Siguiente →</a><form method="get"><input type="hidden" name="p" value="agenda"><input type="hidden" name="view" value="'.e($view).'"><input type="hidden" name="day" value="'.e($anchor->format('Y-m-d')).'"><label>Profesional<select name="staff"><option value="0">Todos</option>';
 foreach(rows('SELECT id,name FROM staff ORDER BY name') as $s)echo '<option value="'.e($s['id']).'" '.($staff===(int)$s['id']?'selected':'').'>'.e($s['name']).'</option>';
 echo '</select></label><button>Aplicar</button></form></div><div class="calendar-scroll"><div class="calendar-grid '.e($view).'">';
 for($i=0;$i<$count;$i++){
  $d=$first->modify("+$i days");$key=$d->format('Y-m-d');
  echo '<div class="calendar-day '.($key===date('Y-m-d')?'today ':'').($view==='month'&&$d->format('m')!==$anchor->format('m')?'outside':'').'"><a class="day-head" href="'.e(calendar_url('day',$d,$staff)).'">'.e($names[(int)$d->format('N')-1].' '.$d->format('d')).'</a>';
  $dayEvents=$days[$key]??[];
  foreach(array_slice($dayEvents,0,20) as $a){
   $color=(int)$a['staff_id']%6;
   echo '<a class="cal-event staff-'.$color.($a['status']==='Pendiente'?' pending':'').'" href="'.e(calendar_url($view,$anchor,$staff).'&appointment='.$a['id']).'#cita-'.e($a['id']).'"><strong>'.e(substr($a['starts'],11).'–'.substr($a['ends'],11)).'</strong><span>'.e($a['service']).'</span><small>'.e($a['client']).' · '.e($a['staff']).'</small><small>'.e($a['status']).'</small></a>';
  }
  if(count($dayEvents)>20)echo '<a class="cal-tab" href="'.e(calendar_url('day',$d,$staff).'&date='.$key).'#agenda-list">Ver todas las '.e(count($dayEvents)).' citas</a>';
  if(empty($days[$key]))echo '<small class="calendar-empty">Sin citas</small>';
  echo '</div>';
 }
 echo '</div></div><p class="muted">Colores por profesional · borde discontinuo: solicitud pendiente · seleccione una cita para abrir su ficha.</p></section>';
}
