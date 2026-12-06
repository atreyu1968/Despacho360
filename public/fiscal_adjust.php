<?php
// Separate simulation of rectification by differences/substitution and record cancellation.
// Not an official tax register. Original simulation snapshots are never modified.
function fiscal_adjust_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS fiscal_test_adjustments(id INTEGER PRIMARY KEY,original_id INTEGER NOT NULL UNIQUE REFERENCES fiscal_test_records(id),kind TEXT NOT NULL,reason TEXT NOT NULL,created TEXT NOT NULL,payload TEXT NOT NULL,previous_hash TEXT NOT NULL,local_hash TEXT NOT NULL);
 CREATE TRIGGER IF NOT EXISTS fiscal_adjust_no_update BEFORE UPDATE ON fiscal_test_adjustments BEGIN SELECT RAISE(ABORT,'Ajuste de simulación no editable'); END;
 CREATE TRIGGER IF NOT EXISTS fiscal_adjust_no_delete BEFORE DELETE ON fiscal_test_adjustments BEGIN SELECT RAISE(ABORT,'Ajuste de simulación no eliminable'); END;");
}
function fiscal_adjust_chain():bool{
 $previous='';
 foreach(rows('SELECT * FROM fiscal_test_adjustments ORDER BY id') as $r){
  if(!hash_equals($previous,$r['previous_hash'])||!hash_equals(hash('sha256',$previous."\n".$r['payload']),$r['local_hash']))return false;
  $previous=$r['local_hash'];
 }
 return true;
}
function fiscal_signed_money(string $value):int{
 $negative=str_starts_with($value,'-');
 $n=finance_decimal($negative?substr($value,1):$value);
 return $negative?-$n:$n;
}
function fiscal_adjust_action():never{
 global $db;$db->exec('BEGIN IMMEDIATE');
 try{
  if(val('confirm')!=='yes')throw new RuntimeException('Confirme que es una simulación sin efectos fiscales.');
  $id=ident('original_id');$r=q('SELECT r.*,s.code FROM fiscal_test_records r JOIN fiscal_test_series s ON s.id=r.series_id WHERE r.id=?',[$id])->fetch();
  if(!$r)throw new RuntimeException('Simulación original inexistente.');
  if(q('SELECT 1 FROM fiscal_test_adjustments WHERE original_id=?',[$id])->fetchColumn())throw new RuntimeException('La simulación ya tiene un ajuste. En este laboratorio solo se admite uno.');
  if(!fiscal_check_chain()||!fiscal_adjust_chain())throw new RuntimeException('Cadena local incoherente.');
  $original=json_decode($r['payload'],true,512,JSON_THROW_ON_ERROR);
  $data=$original['data'];$kind=choice('kind',['Diferencias','Sustitución','Anulación de registro']);
  $reason=req('reason',500);$at=date('c');$values=null;
  if($kind!=='Anulación de registro'){
   // Only single-tax-rate positive originals; no mixed-rate allocation or inferred tax treatment.
   if(count($data['groups'])!==1)throw new RuntimeException('Esta prueba solo admite originales con un único tipo de impuesto.');
   $g=$data['groups'][0];$base=fiscal_signed_money(req('base',20));
   $retention=fiscal_signed_money(req('retention',20));
   if($kind==='Sustitución'&&($base<0||$retention<0))throw new RuntimeException('Los importes sustitutivos deben ser no negativos.');
   $tax=($base<0?-1:1)*intdiv(abs($base)*(int)$g['rate_bp']+5000,10000);
   $old=['base'=>(int)$data['base'],'tax'=>(int)$data['tax'],'retention'=>(int)$data['retention']];
   $entered=['base'=>$base,'tax'=>$tax,'retention'=>$retention];
   $corrected=[];$difference=[];
   foreach($old as $k=>$v){
    $corrected[$k]=$kind==='Diferencias'?$v+$entered[$k]:$entered[$k];
    $difference[$k]=$corrected[$k]-$v;
   }
   if(min($corrected)<0||$corrected['retention']>$corrected['base']||$corrected['base']+$corrected['tax']-$corrected['retention']<0)throw new RuntimeException('El resultado corregido no es válido para este supuesto simplificado.');
   if(!array_filter($difference))throw new RuntimeException('No existe diferencia económica que registrar.');
   foreach(['old','entered','corrected','difference'] as $name){
    $v=&$$name;$v['gross']=$v['base']+$v['tax'];$v['payable']=$v['gross']-$v['retention'];unset($v);
   }
   $values=['tax_kind'=>$g['tax'],'rate_bp'=>$g['rate_bp'],'original'=>$old,'entered'=>$entered,'corrected'=>$corrected,'difference'=>$difference];
  }
  $payload=json_encode(['mode'=>'SIMULACION_AJUSTE_NO_FISCAL','original_reference'=>$original['reference'],'original_hash'=>$r['local_hash'],'kind'=>$kind,'reason'=>$reason,'created'=>$at,'values'=>$values],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  $previous=(string)(q('SELECT local_hash FROM fiscal_test_adjustments ORDER BY id DESC LIMIT 1')->fetchColumn()?:'');
  q('INSERT INTO fiscal_test_adjustments(original_id,kind,reason,created,payload,previous_hash,local_hash) VALUES(?,?,?,?,?,?,?)',[$id,$kind,$reason,$at,$payload,$previous,hash('sha256',$previous."\n".$payload)]);
  audit('fiscal_adjust','fiscal_test_adjustments',(int)$db->lastInsertId());$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Ajuste de simulación registrado.';redirect('fiscal-adjust');
}
function render_fiscal_adjust():void{
 echo '<h1>Rectificaciones y anulaciones de prueba</h1><div class="message fiscal-warning">SIMULACIÓN SIN EFECTOS FISCALES · NO EMITE NI REMITE REGISTROS</div><section><h2>Nuevo ajuste experimental</h2><p class="muted">Diferencias: introduzca la variación de base y retención, con signo. Sustitución: introduzca los importes correctos completos. La cuota se recalcula al tipo original. La anulación de registro es un evento distinto y no calcula abonos. Un ajuste por original; no se modifican los borradores, cobros ni registros originales.</p>'.form('fiscal_adjust').selectField('original_id','Simulación original',options(rows("SELECT r.id,'SIM-'||s.code||'-'||printf('%06d',r.number) name FROM fiscal_test_records r JOIN fiscal_test_series s ON s.id=r.series_id WHERE NOT EXISTS(SELECT 1 FROM fiscal_test_adjustments a WHERE a.original_id=r.id) ORDER BY r.id DESC"))).selectField('kind','Tipo de ajuste',enums(['Diferencias','Sustitución','Anulación de registro'])).field('reason','Motivo de prueba').field('base','Base (€), ignorada en anulación','text',false,'0').field('retention','Retención (€), ignorada en anulación','text',false,'0').'<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo el carácter exclusivamente ficticio</label><button>Registrar ajuste de prueba</button></form></section><section><h2>Historial de ajustes</h2><p>'.(fiscal_adjust_chain()?'Cadena local de ajustes coherente.':'Cadena local incoherente.').'</p>';
 foreach(rows('SELECT * FROM fiscal_test_adjustments ORDER BY id DESC LIMIT 100') as $r){
  $p=json_decode($r['payload'],true,512,JSON_THROW_ON_ERROR);
  echo '<article class="record"><strong>'.e('AJ-SIM-'.sprintf('%06d',$r['id']).' · '.$r['kind']).'</strong><p>'.e($p['original_reference'].' · '.$r['created'].' · '.$r['reason']).'</p>';
  if($p['values']){
   $v=$p['values'];$data=[];
   foreach(['original'=>'Original','corrected'=>'Corregido','difference'=>'Diferencia'] as $key=>$label){$x=$v[$key];$data[]=[$label,finance_money($x['base']),finance_money($x['tax']),finance_money($x['retention']),finance_money($x['payable'])];}
   table(['Importes','Base','Cuota','Retención','Líquido'],$data);
  }else echo '<p>Anulación experimental del registro, sin cambio económico ni abono automático.</p>';
  echo '</article>';
 }echo '</section>';
}
