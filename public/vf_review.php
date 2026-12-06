<?php
// Interpretation of synthetic results only. Review does not change fiscal state or resend.
function vf_review_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS vf_lab_reviews(attempt_id INTEGER PRIMARY KEY REFERENCES vf_lab_attempts(id),created TEXT NOT NULL,note TEXT NOT NULL,result_hash TEXT NOT NULL,summary_json TEXT NOT NULL);
 CREATE TRIGGER IF NOT EXISTS vf_lab_review_immutable BEFORE UPDATE ON vf_lab_reviews BEGIN SELECT RAISE(ABORT,'Revisión de laboratorio inmutable'); END;
 CREATE TRIGGER IF NOT EXISTS vf_lab_review_no_delete BEFORE DELETE ON vf_lab_reviews BEGIN SELECT RAISE(ABORT,'Revisión de laboratorio no eliminable'); END;");
}
function vf_review_lines(array $result):array{
 $out=[];
 foreach($result['lines']??[] as $l){
  $status=$l['status']??'';$duplicate=$l['duplicate']??'';
  if($duplicate!==''){
   $label='Contrastar duplicado';
   $next='Verificar identidad, estado previo y evidencia de presentación. No reenviar ni dar por aceptado automáticamente.';
  }elseif($status==='Correcto'){
   $label='Aceptado en simulación';$next='Conservar evidencia. No reiterar el registro.';
  }elseif($status==='AceptadoConErrores'){
   $label='Aceptado con incidencias';$next='Revisar el error y determinar si corresponde subsanación, rectificación u otra actuación. No reiterar el original.';
  }elseif($status==='Incorrecto'){
   $label='Rechazado';$next='Revisar causa y existencia del registro en AEAT antes de decidir el procedimiento. No corregir el original.';
  }else throw new RuntimeException('Estado desconocido.');
  $out[]=['number'=>$l['number'],'operation'=>$l['operation'],'status'=>$status,'duplicate'=>$duplicate,'classification'=>$label,'next'=>$next];
 }
 return $out;
}
function vf_review_action():never{
 global $db;
 $id=ident('attempt_id');$note=req('note',500);
 if(val('confirm')!=='yes')throw new RuntimeException('Confirme la revisión de laboratorio.');
 $db->exec('BEGIN IMMEDIATE');
 try{
  $a=q("SELECT a.* FROM vf_lab_attempts a JOIN vf_lab_queue q ON q.id=a.queue_id WHERE a.id=? AND q.state='Revisión final' AND a.id=(SELECT max(id) FROM vf_lab_attempts WHERE queue_id=q.id)",[$id])->fetch();
  if(!$a)throw new RuntimeException('Solo se puede revisar el último intento final.');
  if(q('SELECT 1 FROM vf_lab_reviews WHERE attempt_id=?',[$id])->fetchColumn())throw new RuntimeException('El intento ya tiene una revisión registrada.');
  $result=json_decode($a['result_json'],true,512,JSON_THROW_ON_ERROR);
  if(!empty($result['retry']))throw new RuntimeException('El intento aún no es final.');
  $summary=vf_review_lines($result);
  if(!$summary)throw new RuntimeException('Sin resultados individuales; revisar manualmente el fallo de transporte.');
  q('INSERT INTO vf_lab_reviews(attempt_id,created,note,result_hash,summary_json) VALUES(?,?,?,?,?)',[$id,date('c'),$note,hash('sha256',$a['response_xml']."\n".$a['result_json']),json_encode($summary,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  audit('vf_lab_review','vf_lab_attempts',$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Revisión de laboratorio registrada. No se ha remitido ningún dato.';redirect('vf-queue');
}
function render_vf_review(array $a,array $result,bool $final):void{
 $lines=vf_review_lines($result);if(!$lines)return;
 echo '<h4>Conciliación de respuestas · solo simulación</h4>';
 table(['Referencia','Operación','Clasificación','Actuación a valorar'],array_map(fn($l)=>[$l['number'],$l['operation'],$l['classification'],$l['next']],$lines));
 $saved=q('SELECT * FROM vf_lab_reviews WHERE attempt_id=?',[$a['id']])->fetch();
 if($saved){$valid=hash_equals($saved['result_hash'],hash('sha256',$a['response_xml']."\n".$a['result_json']));echo '<p>'.e($valid?'Revisión registrada · '.$saved['created']:'Advertencia: huella de revisión no coincide.').'</p><p>'.e($saved['note']).'</p>';}
 elseif($final)echo form('vf_lab_review').'<input type="hidden" name="attempt_id" value="'.e($a['id']).'">'.field('note','Conclusión de la revisión','text',true).'<label class="check"><input type="checkbox" name="confirm" value="yes" required> Registrar revisión exclusivamente local</label><button>Registrar revisión</button></form>';
 echo '<p class="muted">La revisión no autoriza reenvíos, no genera registros nuevos y no cambia los resultados originales.</p>';
}
