<?php
// Document archive, stored in the same private SQLite database as the client.
function work_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS case_tasks(id INTEGER PRIMARY KEY,case_id INTEGER NOT NULL REFERENCES cases(id),staff_id INTEGER NOT NULL REFERENCES staff(id),title TEXT NOT NULL,due TEXT NOT NULL,priority TEXT NOT NULL,done INTEGER NOT NULL DEFAULT 0);
 CREATE TABLE IF NOT EXISTS case_actions(id INTEGER PRIMARY KEY,case_id INTEGER NOT NULL REFERENCES cases(id),staff_id INTEGER NOT NULL REFERENCES staff(id),at TEXT NOT NULL,title TEXT NOT NULL,notes TEXT,minutes INTEGER NOT NULL DEFAULT 0);
 CREATE TABLE IF NOT EXISTS documents(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),case_id INTEGER REFERENCES cases(id),title TEXT NOT NULL,category TEXT NOT NULL,created TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS document_versions(id INTEGER PRIMARY KEY,document_id INTEGER NOT NULL REFERENCES documents(id),version INTEGER NOT NULL,filename TEXT NOT NULL,mime TEXT NOT NULL,bytes INTEGER NOT NULL,sha256 TEXT NOT NULL,content BLOB NOT NULL,created TEXT NOT NULL,UNIQUE(document_id,version));
 CREATE TABLE IF NOT EXISTS document_requests(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),case_id INTEGER REFERENCES cases(id),title TEXT NOT NULL,due TEXT,status TEXT NOT NULL DEFAULT 'Pendiente');
 CREATE INDEX IF NOT EXISTS documents_client ON documents(client_id);
 CREATE INDEX IF NOT EXISTS tasks_due ON case_tasks(done,due);");
}
function work_case(int $id):array{
 $r=q('SELECT * FROM cases WHERE id=?',[$id])->fetch();if(!$r)throw new RuntimeException('Expediente inexistente.');return $r;
}
function work_due(bool $required=true):string{
 $d=$required?req('due',10):val('due',10);if($d!==''&&!day($d))throw new RuntimeException('Fecha no válida.');return $d;
}
function work_action(string $action):never{
 global $db;
 $db->exec('BEGIN IMMEDIATE');
 try{
  $case=ident('case_id');$r=work_case($case);
  if($action==='task_add'){
   if($r['status']==='Cerrado')throw new RuntimeException('Reabra el expediente antes de añadir tareas.');
   q('INSERT INTO case_tasks(case_id,staff_id,title,due,priority) VALUES(?,?,?,?,?)',[$case,ident('staff'),req('title'),work_due(),choice('priority',['Normal','Alta','Urgente'])]);
  }elseif($action==='task_toggle'){
   $id=ident('task_id');$done=choice('done',['0','1']);
   if($r['status']==='Cerrado'&&$done==='0')throw new RuntimeException('Reabra el expediente antes de reabrir tareas.');
   q('UPDATE case_tasks SET done=? WHERE id=? AND case_id=?',[(int)$done,$id,$case]);
  }elseif($action==='action_add'){
   if($r['status']==='Cerrado')throw new RuntimeException('Reabra el expediente antes de añadir actuaciones.');
   $minutes=filter_var(val('minutes'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1440]]);
   if($minutes===false)throw new RuntimeException('Indique minutos entre 0 y 1440.');
   q('INSERT INTO case_actions(case_id,staff_id,at,title,notes,minutes) VALUES(?,?,?,?,?,?)',[$case,ident('staff'),date('Y-m-d H:i'),req('title'),val('notes',5000),$minutes]);
  }elseif($action==='case_edit'){
   $status=choice('status',['Abierto','En tramitación','Pendiente de cliente','Cerrado']);
   if($status==='Cerrado'&&q('SELECT 1 FROM case_tasks WHERE case_id=? AND done=0',[$case])->fetchColumn())throw new RuntimeException('Complete las tareas pendientes antes de cerrar.');
   q('UPDATE cases SET title=?,staff_id=?,status=?,due=?,notes=? WHERE id=?',[req('title'),ident('staff'),$status,work_due(false),val('notes',5000),$case]);
  }else throw new RuntimeException('Operación no disponible.');
  audit($action,'cases',$case);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Expediente actualizado.';header('Location: ?p=cases&id='.$case,true,303);exit;
}
function work_client_case(int $client,?int $case):void{
 if(!q('SELECT 1 FROM clients WHERE id=?',[$client])->fetchColumn())throw new RuntimeException('Cliente inexistente.');
 if($case!==null&&(int)work_case($case)['client_id']!==$client)throw new RuntimeException('El expediente no pertenece al cliente.');
}
function work_optional_case():?int{$v=val('case_id',20);return $v===''?null:ident('case_id');}
function work_upload():array{
 $f=$_FILES['file']??null;
 if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))throw new RuntimeException('Seleccione un archivo válido de hasta 5 MB.');
 $size=filesize($f['tmp_name']);if(!$size||$size>5*1024*1024)throw new RuntimeException('Tamaño máximo: 5 MB.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 $allowed=['application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg'];
 if(!isset($allowed[$mime]))throw new RuntimeException('Solo se admiten PDF, PNG y JPEG.');
 $name=preg_replace('/[^a-zA-Z0-9._-]/','_',basename((string)$f['name']));
 $name=substr(pathinfo($name,PATHINFO_FILENAME),0,100).'.'.$allowed[$mime];
 scan_path($f['tmp_name']);
 $data=file_get_contents($f['tmp_name']);if($data===false)throw new RuntimeException('No se pudo leer el documento.');
 return [$name,$mime,$size,hash('sha256',$data),$data];
}
function document_action(string $action):never{
 global $db;
 // Expensive file analysis precedes the write lock; the object is validated again inside it.
 if($action==='doc_add'){work_client_case(ident('client_id'),work_optional_case());$file=work_upload();}
 elseif($action==='doc_version'){if(!q('SELECT 1 FROM documents WHERE id=?',[ident('document_id')])->fetchColumn())throw new RuntimeException('Documento inexistente.');$file=work_upload();}
 $db->exec('BEGIN IMMEDIATE');
 try{
  if(isset($file))access_assert_admin_current();
  if($action==='doc_add'){
   $client=ident('client_id');$case=work_optional_case();work_client_case($client,$case);
   q('INSERT INTO documents(client_id,case_id,title,category,created) VALUES(?,?,?,?,?)',[$client,$case,req('title'),choice('category',['Identificación','Fiscal','Laboral','Mercantil','Contable','Correspondencia','Otro']),date('c')]);
   $doc=(int)$db->lastInsertId();$version=1;
  }elseif($action==='doc_version'){
   $doc=ident('document_id');$r=q('SELECT * FROM documents WHERE id=?',[$doc])->fetch();if(!$r)throw new RuntimeException('Documento inexistente.');
   $client=(int)$r['client_id'];$version=(int)q('SELECT max(version) FROM document_versions WHERE document_id=?',[$doc])->fetchColumn()+1;
  }elseif($action==='request_add'){
   $client=ident('client_id');$case=work_optional_case();work_client_case($client,$case);
   q('INSERT INTO document_requests(client_id,case_id,title,due) VALUES(?,?,?,?)',[$client,$case,req('title'),work_due(false)]);mail_document((int)$db->lastInsertId());
   audit($action,'clients',$client);
  }elseif($action==='request_status'){
   $client=ident('client_id');work_client_case($client,null);
   q('UPDATE document_requests SET status=? WHERE id=? AND client_id=?',[choice('status',['Pendiente','Recibido','Cancelado']),ident('request_id'),$client]);audit($action,'clients',$client);
  }else throw new RuntimeException('Operación no disponible.');
  if(isset($file)){
   $s=$db->prepare('INSERT INTO document_versions(document_id,version,filename,mime,bytes,sha256,content,created) VALUES(?,?,?,?,?,?,?,?)');
   foreach([$doc,$version,$file[0],$file[1],$file[2],$file[3],$file[4],date('c')] as $i=>$v)$s->bindValue($i+1,$v,$i===6?PDO::PARAM_LOB:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR));
   $s->execute();audit($action,'documents',$doc);
  }
  $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Archivo documental actualizado.';header('Location: ?p=documents&client='.$client,true,303);exit;
}
// Validate stored bytes before exposing them or promoting an upload.
function document_verify(array $r):void{
 if(!is_string($r['content']??null)||strlen($r['content'])!==(int)$r['bytes']||!hash_equals((string)$r['sha256'],hash('sha256',$r['content'])))throw new RuntimeException('No coincide la integridad del archivo almacenado.');
}
function document_verify_download(array $r):void{
 try{document_verify($r);}catch(RuntimeException $ex){error_log('Despacho360: fallo de integridad de archivo');http_response_code(409);exit('Archivo no disponible: fallo de integridad. Contacte con administración.');}
}
function document_download(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 $id=filter_var($_GET['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $r=$id?q('SELECT * FROM document_versions WHERE id=?',[$id])->fetch():false;
 if(!$r){http_response_code(404);exit('Documento inexistente.');}
 document_verify_download($r);
 audit('download','documents',(int)$r['document_id']);
 $preview=($_GET['preview']??'')==='1'&&in_array($r['mime'],['image/png','image/jpeg'],true);
 header('Content-Type: '.$r['mime']);header('Content-Length: '.$r['bytes']);
 header('Content-Disposition: '.($preview?'inline':'attachment').'; filename="'.$r['filename'].'"');
 header("Content-Security-Policy: sandbox; default-src 'none'");
 echo $r['content'];exit;
}
function work_case_options(int $client,?int $selected=null):string{
 return lookup_field('case_id','Expediente','client-cases',$selected??0,false,$client,'Sin expediente');
}
function work_upload_form(string $action):string{return '<form method="post" enctype="multipart/form-data">'.csrf().'<input type="hidden" name="action" value="'.e($action).'">';}
function render_documents():void{
 $client=filter_var($_GET['client']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 $case=filter_var($_GET['case']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:null;
 echo '<h1>Archivo documental</h1><section><h2>Seleccionar cliente</h2><form method="get"><input type="hidden" name="p" value="documents">'.lookup_field('client','Cliente','clients',(int)$client).'<button>Abrir archivo</button></form></section>';
 if(!$client)return;
 if(!q('SELECT 1 FROM clients WHERE id=?',[$client])->fetchColumn()){echo '<section>Cliente inexistente.</section>';return;}
 if($case&&!q('SELECT 1 FROM cases WHERE id=? AND client_id=?',[$case,$client])->fetchColumn())$case=null;
 echo '<section><h2>Incorporar documento</h2>'.work_upload_form('doc_add').crm_hidden($client).work_case_options($client,$case).field('title','Título').selectField('category','Categoría',enums(['Identificación','Fiscal','Laboral','Mercantil','Contable','Correspondencia','Otro'])).'<label>Archivo (PDF, PNG o JPEG, hasta 5 MB)<input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg" required></label><button>Guardar documento</button></form></section><section><h2>Documentos registrados</h2>';
 foreach(rows('SELECT d.*,x.title expediente FROM documents d LEFT JOIN cases x ON x.id=d.case_id WHERE d.client_id=? ORDER BY d.id DESC',[$client]) as $r){
  echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e($r['category'].' · '.($r['expediente']??'Sin expediente')).'</p>';
  foreach(rows('SELECT id,version,filename,mime,bytes,created FROM document_versions WHERE document_id=? ORDER BY version DESC',[$r['id']]) as $v){
   echo '<p>Versión '.e($v['version']).' · '.e($v['filename']).' · '.e(round($v['bytes']/1024,1)).' KB · <a href="?p=download&amp;version='.e($v['id']).'">Descargar</a>';
   if(in_array($v['mime'],['image/png','image/jpeg'],true))echo ' · <a target="_blank" rel="noopener" href="?p=download&amp;version='.e($v['id']).'&amp;preview=1">Ver imagen</a>';
   echo '</p>';
  }
  echo '<details><summary>Subir nueva versión</summary>'.work_upload_form('doc_version').'<input type="hidden" name="document_id" value="'.e($r['id']).'"><label>Archivo<input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg" required></label><button>Guardar versión</button></form></details></article>';
 }
 echo '</section><section><h2>Documentación solicitada</h2>'.form('request_add').crm_hidden($client).work_case_options($client,$case).field('title','Documento requerido').field('due','Fecha límite','date',false).'<button>Añadir solicitud</button></form>';
 foreach(rows('SELECT * FROM document_requests WHERE client_id=? ORDER BY id DESC',[$client]) as $r)echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e($r['status'].' · '.$r['due']).'</p>'.form('request_status').crm_hidden($client).'<input type="hidden" name="request_id" value="'.e($r['id']).'">'.crm_select('status','Estado',['Pendiente','Recibido','Cancelado'],$r['status']).'<button>Actualizar</button></form></article>';
 echo '</section>';
}
function render_case_detail(int $id):void{
 $r=q('SELECT x.*,c.name client,s.name staff FROM cases x JOIN clients c ON c.id=x.client_id JOIN staff s ON s.id=x.staff_id WHERE x.id=?',[$id])->fetch();
 if(!$r){echo '<section>Expediente no encontrado.</section>';return;}
 $tasks=rows('SELECT t.*,s.name staff FROM case_tasks t JOIN staff s ON s.id=t.staff_id WHERE t.case_id=? ORDER BY t.done,t.due,t.id',[$id]);
 $done=count(array_filter($tasks,fn($t)=>(int)$t['done']===1));$total=count($tasks);
 $minutes=q('SELECT coalesce(sum(minutes),0) FROM case_actions WHERE case_id=?',[$id])->fetchColumn();
 echo '<p><a href="?p=cases">← Expedientes</a></p><section class="crm-hero"><div class="crm-avatar">E</div><div><span class="eyebrow">EXP-'.e(sprintf('%06d',$id)).' · '.e($r['status']).'</span><h1>'.e($r['title']).'</h1><p><a href="'.e(crm_url((int)$r['client_id'])).'">'.e($r['client']).'</a> · '.e($r['staff']).'</p></div><a class="button" href="?p=documents&amp;client='.e($r['client_id']).'&amp;case='.e($id).'">Documentación</a></section><div class="metrics"><article><small>Tareas completadas</small><strong>'.e($done.'/'.$total).'</strong></article><article><small>Tiempo registrado (min)</small><strong>'.e($minutes).'</strong></article><article><small>Vencimiento</small><strong class="metric-date">'.e($r['due']?:'—').'</strong></article></div>';
 echo '<section><h2>Herramientas del expediente</h2><a class="button" href="?p=case-pdf&amp;id='.e($id).'">Descargar ficha PDF</a> <a class="button" href="?p=procedures&amp;case='.e($id).'">Aplicar procedimiento</a></section>';
 $hidden='<input type="hidden" name="case_id" value="'.e($id).'">';
 echo '<section><h2>Datos del expediente</h2>'.form('case_edit').$hidden.field('title','Asunto','text',true,$r['title']).selectField('staff','Responsable',options(rows('SELECT id,name FROM staff ORDER BY name'),'name',(int)$r['staff_id'])).crm_select('status','Estado',['Abierto','En tramitación','Pendiente de cliente','Cerrado'],$r['status']).field('due','Vencimiento','date',false,$r['due']??'').'<label class="crm-wide">Notas<textarea name="notes">'.e($r['notes']).'</textarea></label><button>Guardar expediente</button></form></section><section><h2>Tareas y vencimientos</h2>'.form('task_add').$hidden.field('title','Tarea').selectField('staff','Responsable',options(rows('SELECT id,name FROM staff ORDER BY name'),'name',(int)$r['staff_id'])).field('due','Fecha límite','date').selectField('priority','Prioridad',enums(['Normal','Alta','Urgente'])).'<button>Añadir tarea</button></form>';
 foreach($tasks as $t){
  $overdue=!(int)$t['done']&&$t['due']<date('Y-m-d');
  echo '<article class="record"><strong>'.e($t['title']).'</strong><p>'.e($t['staff'].' · '.$t['due'].' · '.$t['priority']).' · <b class="'.($overdue?'overdue':'').'">'.e((int)$t['done']?'Completada':($overdue?'Vencida':'Pendiente')).'</b></p>'.form('task_toggle').$hidden.'<input type="hidden" name="task_id" value="'.e($t['id']).'"><input type="hidden" name="done" value="'.((int)$t['done']?'0':'1').'"><button>'.((int)$t['done']?'Reabrir':'Completar').'</button></form></article>';
 }
 echo '</section><section><h2>Actuaciones profesionales</h2>'.form('action_add').$hidden.field('title','Actuación').selectField('staff','Profesional',options(rows('SELECT id,name FROM staff ORDER BY name'),'name',(int)$r['staff_id'])).field('minutes','Minutos dedicados','number',true,'0').'<label class="crm-wide">Descripción<textarea name="notes"></textarea></label><button>Registrar actuación</button></form>';
 foreach(rows('SELECT a.*,s.name staff FROM case_actions a JOIN staff s ON s.id=a.staff_id WHERE a.case_id=? ORDER BY a.id DESC',[$id]) as $a)echo '<article class="record"><strong>'.e($a['title']).'</strong><p>'.e($a['at'].' · '.$a['staff'].' · '.$a['minutes'].' min').'</p><p>'.e($a['notes']).'</p></article>';
 echo '</section>';
}
function render_tasks():void{
 $taskCount=(int)q('SELECT count(*) FROM case_tasks WHERE done=0')->fetchColumn();[$page,$last,$offset]=bounded_page($taskCount);
 echo '<h1>Tareas y vencimientos</h1><section><h2>Trabajo pendiente</h2>';page_navigation($taskCount,$page,$last,['p'=>'tasks','duepg'=>filter_var($_GET['duepg']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1]);echo '<div class="table"><table><thead><tr><th>Tarea</th><th>Expediente</th><th>Responsable</th><th>Prioridad</th><th>Vencimiento</th></tr></thead><tbody>';
 foreach(rows('SELECT t.*,x.title expediente,s.name staff FROM case_tasks t JOIN cases x ON x.id=t.case_id JOIN staff s ON s.id=t.staff_id WHERE t.done=0 ORDER BY t.due,t.id LIMIT 50 OFFSET '.$offset) as $t)echo '<tr><td>'.e($t['title']).'</td><td><a href="?p=cases&amp;id='.e($t['case_id']).'">'.e($t['expediente']).'</a></td><td>'.e($t['staff']).'</td><td>'.e($t['priority']).'</td><td class="'.($t['due']<date('Y-m-d')?'overdue':'').'">'.e($t['due']).'</td></tr>';
 echo '</tbody></table></div></section><section><h2>Expedientes con vencimiento</h2>';
 $dueCount=(int)q("SELECT count(*) FROM cases WHERE status<>'Cerrado' AND due<>''")->fetchColumn();$dueLast=max(1,(int)ceil($dueCount/50));$duePage=min($dueLast,filter_var($_GET['duepg']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1);$dueOffset=($duePage-1)*50;
 echo '<div class="filter"><span class="muted">'.e($dueCount).' registros · página '.e($duePage).' de '.e($dueLast).'</span>';if($duePage>1)echo '<a href="?p=tasks&amp;pg='.e($page).'&amp;duepg='.e($duePage-1).'">← Anterior</a>';if($duePage<$dueLast)echo '<a href="?p=tasks&amp;pg='.e($page).'&amp;duepg='.e($duePage+1).'">Siguiente →</a>';echo '</div>';
 table(['Expediente','Cliente','Fecha','Estado'],rows("SELECT x.title,c.name,x.due,x.status FROM cases x JOIN clients c ON c.id=x.client_id WHERE x.status<>'Cerrado' AND x.due<>'' ORDER BY x.due,x.id LIMIT 50 OFFSET ".$dueOffset));echo '</section>';
}
