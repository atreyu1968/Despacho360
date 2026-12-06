<?php
// Corporate identity: the logo and commercial name are intentionally public.
function brand_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS brand_settings(id INTEGER PRIMARY KEY CHECK(id=1),commercial_name TEXT NOT NULL DEFAULT 'Despacho360',tagline TEXT NOT NULL DEFAULT 'Gestión profesional',palette TEXT NOT NULL DEFAULT 'classic',logo BLOB,logo_mime TEXT);
 INSERT OR IGNORE INTO brand_settings(id) VALUES(1);");
}
function brand_palettes():array{return ['classic'=>'Grafito y azul (original)','atlantic'=>'Azul atlántico','forest'=>'Verde petróleo','slate'=>'Pizarra y violeta'];}
function brand_info():array{return q('SELECT commercial_name,tagline,palette,logo IS NOT NULL has_logo FROM brand_settings WHERE id=1')->fetch();}
function brand_action(string $action):never{
 global $db;
 if($action==='brand_save'){
  q('UPDATE brand_settings SET commercial_name=?,tagline=?,palette=? WHERE id=1',[req('commercial_name',80),val('tagline',100),choice('palette',array_keys(brand_palettes()))]);
 }elseif($action==='brand_logo'){
  $file=work_upload();$size=@getimagesizefromstring($file[4]);
  if(!in_array($file[1],['image/png','image/jpeg'],true)||$file[2]>1024*1024||!$size||$size[0]>2000||$size[1]>2000)throw new RuntimeException('Seleccione un logotipo PNG o JPEG de hasta 1 MB y 2000 píxeles por lado.');
  $s=$db->prepare('UPDATE brand_settings SET logo=?,logo_mime=? WHERE id=1');$s->bindValue(1,$file[4],PDO::PARAM_LOB);$s->bindValue(2,$file[1]);$s->execute();
 }elseif($action==='brand_remove'){q('UPDATE brand_settings SET logo=NULL,logo_mime=NULL WHERE id=1');}
 else throw new RuntimeException('Operación no disponible.');
 audit($action,'brand',1);$_SESSION['notice']='Identidad corporativa actualizada.';redirect('branding');
}
function brand_logo():never{
 $r=q('SELECT logo,logo_mime FROM brand_settings WHERE id=1')->fetch();
 if(!$r||!$r['logo']){http_response_code(404);exit('Logotipo no configurado.');}
 header('Content-Type: '.$r['logo_mime']);header('Content-Length: '.strlen($r['logo']));header("Content-Security-Policy: sandbox; default-src 'none'");echo $r['logo'];exit;
}
function render_branding():void{
 $b=brand_info();echo '<h1>Identidad corporativa</h1><section><h2>Nombre y apariencia</h2><p class="muted">El nombre, lema, logotipo y colores se muestran también en los portales públicos. No alteran los datos fiscales del despacho.</p>'.form('brand_save').field('commercial_name','Nombre comercial','text',true,$b['commercial_name']).field('tagline','Lema','text',false,$b['tagline']).'<label>Paleta<select name="palette">';
 foreach(brand_palettes() as $key=>$name)echo '<option value="'.e($key).'" '.($key===$b['palette']?'selected':'').'>'.e($name).'</option>';
 echo '</select></label><button>Guardar apariencia</button></form></section><section><h2>Logotipo público</h2>';
 if($b['has_logo'])echo '<img class="brand-preview" src="?p=brand-logo" alt="Logotipo actual">';
 echo work_upload_form('brand_logo').'<label>PNG o JPEG, hasta 1 MB<input type="file" name="file" accept=".png,.jpg,.jpeg" required></label><button>Guardar logotipo</button></form>';
 if($b['has_logo'])echo form('brand_remove').'<button>Retirar logotipo</button></form>';
 echo '</section><section><h2>Paletas disponibles</h2><div class="palette-grid">';
 foreach(brand_palettes() as $key=>$name)echo '<div class="palette-sample palette-'.e($key).'"><div class="swatch-nav"></div><div class="swatch-accent"></div><div class="swatch-gold"></div><p>'.e($name).'</p></div>';
 echo '</div></section>';
}
function render_navigation(array $nav,string $page,array $b):void{
 echo '<aside class="nav-sidebar"><a class="brand corporate-brand" href="?p=home">';
 if($b['has_logo'])echo '<img src="?p=brand-logo" alt="">';else echo '<span class="brand-mark">D360</span>';
 echo '<span class="brand-name">'.e($b['commercial_name']).'<small>ESPACIO PROFESIONAL</small></span></a><button type="button" class="mobile-menu-toggle" aria-controls="sidebar-content" aria-expanded="true" hidden>Menú de gestión</button><div id="sidebar-content"><nav aria-label="Menú principal">';
 $groups=['Inicio'=>['home'],'Atención al cliente'=>['agenda','availability','clients','portal-admin'],'Trabajo profesional'=>['cases','tasks','procedures','documents','services','assistant'],'Economía'=>['finance','fiscal','fiscal-adjust','vf-technical','vf-queue','contracts','reports'],'Administración'=>['staff','organization','branding','mail','security','readiness','audit']];
 foreach($groups as $title=>$keys){
  echo '<details class="nav-group" '.(in_array($page,$keys,true)?'open':'').'><summary>'.e($title).'</summary>';
  foreach($keys as $k)if(isset($nav[$k]))echo '<a '.($page===$k?'class="active" aria-current="page"':'').' href="?p='.e($k).'">'.e($nav[$k]).'</a>';
  echo '</details>';
 }
 echo '</nav><div class="nav-external"><a href="?p=booking">Reservas públicas ↗</a><a href="?p=portal">Portal del cliente ↗</a><a href="?p=help">Ayuda ↗</a>'.form('logout').'<button class="logout">Cerrar sesión</button></form></div></div></aside>';
}
function dashboard_metric(string $label,string $sql,array $args,string $link):void{
 echo '<article><a class="metric-link" href="?p='.e($link).'"><small>'.e($label).'</small><strong>'.e(q($sql,$args)->fetchColumn()).'</strong><span>Consultar →</span></a></article>';
}
function render_dashboard():void{
 $today=date('Y-m-d');$now=date('Y-m-d H:i');$week=date('Y-m-d',strtotime('+7 days'));
 echo '<div class="dashboard-title"><div><span class="eyebrow">PANEL DE CONTROL</span><h1>Actividad del despacho</h1><p class="muted">'.e(date('d/m/Y')).' · Hora de Canarias</p></div><div class="dashboard-actions"><a class="button" href="?p=agenda">Nueva cita</a><a class="button secondary-button" href="?p=cases">Nuevo expediente</a></div></div><div class="metrics dashboard-metrics">';
 dashboard_metric('Citas de hoy',"SELECT count(*) FROM appointments WHERE starts>=? AND starts<? AND status IN ('Pendiente','Confirmada')",[$today,date('Y-m-d',strtotime('+1 day'))],'agenda');
 dashboard_metric('Clientes','SELECT count(*) FROM clients',[],'clients');
 dashboard_metric('Expedientes abiertos',"SELECT count(*) FROM cases WHERE status<>'Cerrado'",[],'cases');
 dashboard_metric('Reservas pendientes',"SELECT count(*) FROM appointments WHERE status='Pendiente'",[],'agenda');
 dashboard_metric('Tareas vencidas',"SELECT count(*) FROM case_tasks WHERE done=0 AND due<?",[$today],'tasks');
 dashboard_metric('Documentos por revisar',"SELECT count(*) FROM portal_uploads WHERE status='Pendiente de revisión'",[],'portal-admin');
 echo '</div><div class="dashboard-columns"><section><div class="section-head"><h2>Próximas citas</h2><a href="?p=agenda">Ver agenda →</a></div>';
 table(['Fecha','Cliente','Servicio','Estado'],rows("SELECT a.starts,coalesce(c.name,a.contact_name),s.name,a.status FROM appointments a LEFT JOIN clients c ON c.id=a.client_id JOIN services s ON s.id=a.service_id WHERE a.starts>=? AND a.status IN ('Pendiente','Confirmada') ORDER BY a.starts LIMIT 10",[$now]));
 echo '</section><section><div class="section-head"><h2>Vencimientos próximos</h2><a href="?p=tasks">Ver tareas →</a></div>';
 $tasks=rows("SELECT t.title,t.due,x.id case_id,x.title expediente FROM case_tasks t JOIN cases x ON x.id=t.case_id WHERE t.done=0 AND t.due<=? ORDER BY t.due LIMIT 8",[$week]);
 foreach($tasks as $r)echo '<div class="dashboard-item"><a href="?p=cases&amp;id='.e($r['case_id']).'"><strong>'.e($r['title']).'</strong><small>'.e($r['expediente']).'</small></a><span class="'.($r['due']<$today?'overdue':'').'">'.e($r['due']).'</span></div>';
 if(!$tasks)echo '<p class="muted">No hay tareas próximas o vencidas.</p>';
 echo '</section></div><div class="dashboard-columns"><section><h2>Seguimiento económico</h2><p class="muted">Documentos internos registrados · no fiscales</p>';
 [$total,$paid]=registered_economy();
 echo '<div class="dashboard-item"><span>Importes registrados</span><strong>'.e(finance_money($total)).'</strong></div><div class="dashboard-item"><span>Cobros registrados</span><strong>'.e(finance_money($paid)).'</strong></div><div class="dashboard-item"><span>Pendiente de cobro</span><strong>'.e(finance_money($total-$paid)).'</strong></div><a href="?p=finance">Abrir gestión económica →</a></section><section><h2>Accesos rápidos</h2><div class="quick-links">';
 foreach(['clients'=>'Clientes','documents'=>'Archivo documental','contracts'=>'Contratos e igualas','reports'=>'Informes','mail'=>'Comunicaciones','assistant'=>'Asistente IA','branding'=>'Identidad corporativa'] as $k=>$label)echo '<a href="?p='.e($k).'">'.e($label).' →</a>';
 echo '</div></section></div>';
}
