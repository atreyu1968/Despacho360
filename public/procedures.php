<?php
// Reusable procedure templates. Relative offsets are calendar days, not statutory deadlines.
function procedures_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS procedure_templates(id INTEGER PRIMARY KEY,name TEXT NOT NULL,description TEXT,active INTEGER NOT NULL DEFAULT 1,created TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS procedure_items(id INTEGER PRIMARY KEY,template_id INTEGER NOT NULL REFERENCES procedure_templates(id),kind TEXT NOT NULL,title TEXT NOT NULL,offset_days INTEGER NOT NULL,priority TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS procedure_applications(case_id INTEGER NOT NULL REFERENCES cases(id),template_id INTEGER NOT NULL REFERENCES procedure_templates(id),base_date TEXT NOT NULL,applied TEXT NOT NULL,PRIMARY KEY(case_id,template_id));");
}
function procedure_get(int $id):array{
 $r=q('SELECT * FROM procedure_templates WHERE id=?',[$id])->fetch();if(!$r)throw new RuntimeException('Plantilla inexistente.');return $r;
}
function procedure_action(string $action):never{
 global $db;$db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='procedure_new'){
   q('INSERT INTO procedure_templates(name,description,created) VALUES(?,?,?)',[req('name'),val('description',1000),date('c')]);$id=(int)$db->lastInsertId();
  }else{
   $id=ident('template_id');$r=procedure_get($id);
   if($action==='procedure_item'){
    if(!(int)$r['active'])throw new RuntimeException('Plantilla archivada.');
    if((int)q('SELECT count(*) FROM procedure_items WHERE template_id=?',[$id])->fetchColumn()>=50)throw new RuntimeException('Máximo de 50 elementos por plantilla.');
    $days=filter_var(req('offset_days',4),FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>365]]);
    if($days===false)throw new RuntimeException('Indique entre 0 y 365 días.');
    q('INSERT INTO procedure_items(template_id,kind,title,offset_days,priority) VALUES(?,?,?,?,?)',[$id,choice('kind',['Tarea','Documento']),req('title'),$days,choice('priority',['Normal','Alta','Urgente'])]);
   }elseif($action==='procedure_remove'){
    if(!(int)$r['active'])throw new RuntimeException('Plantilla archivada.');
    q('DELETE FROM procedure_items WHERE id=? AND template_id=?',[ident('item_id'),$id]);
   }elseif($action==='procedure_archive'){
    q('UPDATE procedure_templates SET active=0 WHERE id=?',[$id]);
   }elseif($action==='procedure_apply'){
    if(!(int)$r['active'])throw new RuntimeException('Plantilla archivada.');
    $case=ident('case_id');$c=work_case($case);
    if($c['status']==='Cerrado')throw new RuntimeException('No se aplica a expedientes cerrados.');
    if(q('SELECT 1 FROM procedure_applications WHERE case_id=? AND template_id=?',[$case,$id])->fetchColumn())throw new RuntimeException('La plantilla ya se aplicó a este expediente.');
    $base=req('base_date',10);if(!day($base))throw new RuntimeException('Fecha de referencia no válida.');
    if(val('confirm')!=='yes')throw new RuntimeException('Confirme los plazos y elementos antes de aplicar.');
    $items=rows('SELECT * FROM procedure_items WHERE template_id=? ORDER BY id',[$id]);
    if(!$items)throw new RuntimeException('Añada elementos a la plantilla.');
    foreach($items as $item){
     $due=(new DateTimeImmutable($base))->modify('+'.(int)$item['offset_days'].' days')->format('Y-m-d');
     if($item['kind']==='Tarea')q('INSERT INTO case_tasks(case_id,staff_id,title,due,priority) VALUES(?,?,?,?,?)',[$case,$c['staff_id'],$item['title'],$due,$item['priority']]);
     else q('INSERT INTO document_requests(client_id,case_id,title,due) VALUES(?,?,?,?)',[$c['client_id'],$case,$item['title'],$due]);
    }
    q('INSERT INTO procedure_applications VALUES(?,?,?,?)',[$case,$id,$base,date('c')]);audit($action,'cases',$case);
   }else throw new RuntimeException('Operación no disponible.');
  }
  audit($action,'procedure_templates',$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Plantilla de procedimiento actualizada.';
 if($action==='procedure_apply'){header('Location: ?p=cases&id='.$case,true,303);exit;}
 redirect('procedures');
}
function render_procedures():void{
 $selected=filter_var($_GET['case']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 echo '<h1>Plantillas de procedimientos</h1><p class="muted">Defina tareas y documentos reutilizables. Los desplazamientos son días naturales de organización interna, no plazos legales. Revise las fechas antes de aplicar. No se envían correos automáticamente.</p><section><h2>Nueva plantilla</h2>'.form('procedure_new').field('name','Nombre').field('description','Descripción','text',false).'<button>Crear plantilla</button></form></section>';
 foreach(rows('SELECT * FROM procedure_templates ORDER BY active DESC,id DESC') as $r){
  $id=(int)$r['id'];$h='<input type="hidden" name="template_id" value="'.e($id).'">';
  echo '<section><h2>'.e($r['name']).' · '.($r['active']?'Activa':'Archivada').'</h2><p>'.e($r['description']).'</p>';
  foreach(rows('SELECT * FROM procedure_items WHERE template_id=? ORDER BY id',[$id]) as $item){
   echo '<article class="record"><strong>'.e($item['kind'].' · '.$item['title']).'</strong><p>'.e('Día +'.$item['offset_days'].' · '.$item['priority']).'</p>';
   if($r['active'])echo form('procedure_remove').$h.'<input type="hidden" name="item_id" value="'.e($item['id']).'"><button class="secondary-button">Quitar de la plantilla</button></form>';
   echo '</article>';
  }
  if($r['active']){
   echo '<h2>Añadir elemento</h2>'.form('procedure_item').$h.selectField('kind','Tipo',enums(['Tarea','Documento'])).field('title','Denominación').field('offset_days','Días naturales desde la fecha base','number',true,'0').selectField('priority','Prioridad (tareas)',enums(['Normal','Alta','Urgente'])).'<button>Añadir</button></form><h2>Aplicar a expediente</h2>'.form('procedure_apply').$h.selectField('case_id','Expediente',options(rows("SELECT id,title FROM cases WHERE status<>'Cerrado' ORDER BY id DESC"),'title',(int)$selected)).field('base_date','Fecha de referencia','date',true,date('Y-m-d')).'<label class="check"><input type="checkbox" name="confirm" value="yes" required> He revisado la plantilla y sus fechas</label><button>Generar tareas y solicitudes</button></form>'.form('procedure_archive').$h.'<button class="secondary-button">Archivar plantilla</button></form>';
  }
  echo '<details><summary>Historial de aplicaciones</summary>';
  table(['Expediente','Fecha base','Aplicación'],rows('SELECT c.title,a.base_date,a.applied FROM procedure_applications a JOIN cases c ON c.id=a.case_id WHERE a.template_id=? ORDER BY a.applied DESC',[$id]));
  echo '</details></section>';
 }
}
