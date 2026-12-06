<?php
// Isolated simulation register. Never emits invoices, sends tax data or reserves real numbering.
function fiscal_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS fiscal_test_config(id INTEGER PRIMARY KEY CHECK(id=1),issuer_name TEXT NOT NULL DEFAULT '',issuer_tax TEXT NOT NULL DEFAULT '',issuer_address TEXT NOT NULL DEFAULT '',territory TEXT NOT NULL DEFAULT 'Canarias');
 INSERT OR IGNORE INTO fiscal_test_config(id) VALUES(1);
 CREATE TABLE IF NOT EXISTS fiscal_test_series(id INTEGER PRIMARY KEY,code TEXT NOT NULL UNIQUE COLLATE NOCASE,next_number INTEGER NOT NULL DEFAULT 1,active INTEGER NOT NULL DEFAULT 1);
 CREATE TABLE IF NOT EXISTS fiscal_test_records(id INTEGER PRIMARY KEY,series_id INTEGER NOT NULL REFERENCES fiscal_test_series(id),number INTEGER NOT NULL,doc_id INTEGER NOT NULL UNIQUE REFERENCES finance_docs(id),created TEXT NOT NULL,payload TEXT NOT NULL,previous_hash TEXT NOT NULL,local_hash TEXT NOT NULL,UNIQUE(series_id,number));
 CREATE TRIGGER IF NOT EXISTS fiscal_test_no_update BEFORE UPDATE ON fiscal_test_records BEGIN SELECT RAISE(ABORT,'Registro de simulación no editable'); END;
 CREATE TRIGGER IF NOT EXISTS fiscal_test_no_delete BEFORE DELETE ON fiscal_test_records BEGIN SELECT RAISE(ABORT,'Registro de simulación no eliminable'); END;");
}
function fiscal_config():array{return q('SELECT * FROM fiscal_test_config WHERE id=1')->fetch();}
function fiscal_preflight(int $id):array{
 $r=finance_doc($id);$cfg=fiscal_config();$lines=rows('SELECT * FROM finance_lines WHERE doc_id=? ORDER BY id',[$id]);$errors=[];
 if($r['kind']!=='Borrador de factura'||!in_array($r['status'],['Borrador','Registrado'],true))$errors[]='Seleccione un borrador de factura activo.';
 foreach(['issuer_name','issuer_tax','issuer_address'] as $k)if(trim($cfg[$k])===''){$errors[]='Complete los datos del emisor de simulación.';break;}
 foreach(['customer_name','customer_tax','customer_address'] as $k)if(trim((string)$r[$k])===''){$errors[]='El borrador no contiene todos los datos del destinatario.';break;}
 if(!$lines)$errors[]='Añada conceptos.';
 $groups=[];$base=0;$tax=0;$ret=0;
 foreach($lines as $l){
  $b=(int)$l['unit_cents']*(int)$l['quantity'];$t=intdiv($b*(int)$l['tax_bp']+5000,10000);$w=intdiv($b*(int)$l['withholding_bp']+5000,10000);
  if($b!==(int)$l['base_cents']||$t!==(int)$l['tax_cents']||$w!==(int)$l['withholding_cents'])$errors[]='Incoherencia aritmética en concepto '.$l['id'].'.';
  if($l['tax_kind']==='Sin impuesto'||(int)$l['tax_bp']===0)$errors[]='Las operaciones exentas, no sujetas o a tipo cero requieren clasificación fiscal adicional, todavía no disponible.';
  if(($cfg['territory']==='Canarias'&&$l['tax_kind']!=='IGIC')||($cfg['territory']==='Territorio IVA'&&$l['tax_kind']!=='IVA'))$errors[]='El impuesto no corresponde al territorio configurado para esta simulación básica.';
  $key=$l['tax_kind'].':'.$l['tax_bp'];if(!isset($groups[$key]))$groups[$key]=['tax'=>$l['tax_kind'],'rate_bp'=>(int)$l['tax_bp'],'base_cents'=>0,'tax_cents'=>0];
  $groups[$key]['base_cents']+=$b;$groups[$key]['tax_cents']+=$t;$base+=$b;$tax+=$t;$ret+=$w;
 }
 if($base+$tax-$ret<=0)$errors[]='El importe a pagar debe ser positivo en este supuesto de prueba.';
 return ['errors'=>array_values(array_unique($errors)),'issuer'=>$cfg,'document'=>$r,'lines'=>$lines,'groups'=>array_values($groups),'base'=>$base,'tax'=>$tax,'retention'=>$ret,'gross'=>$base+$tax,'payable'=>$base+$tax-$ret];
}
function fiscal_check_chain():bool{
 $previous='';$next=[];
 foreach(rows('SELECT * FROM fiscal_test_records ORDER BY id') as $r){
  $sid=(int)$r['series_id'];$expected=$next[$sid]??1;
  if((int)$r['number']!==$expected||!hash_equals($previous,$r['previous_hash'])||!hash_equals(hash('sha256',$previous."\n".$r['payload']),$r['local_hash']))return false;
  $previous=$r['local_hash'];$next[$sid]=$expected+1;
 }
 foreach(rows('SELECT id,next_number FROM fiscal_test_series') as $s)if((int)$s['next_number']!==($next[(int)$s['id']]??1))return false;
 return true;
}
function fiscal_action(string $action):never{
 global $db;$db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='fiscal_config'){
   q('UPDATE fiscal_test_config SET issuer_name=?,issuer_tax=?,issuer_address=?,territory=? WHERE id=1',[req('issuer_name',160),req('issuer_tax',30),req('issuer_address',300),choice('territory',['Canarias','Territorio IVA'])]);
   audit($action,'fiscal_test',1);
  }elseif($action==='fiscal_series'){
   $code=strtoupper(req('code',16));if(!preg_match('/^[A-Z0-9][A-Z0-9-]{0,15}$/D',$code))throw new RuntimeException('Código de serie no válido.');
   q('INSERT INTO fiscal_test_series(code) VALUES(?)',[$code]);audit($action,'fiscal_test_series',(int)$db->lastInsertId());
  }elseif($action==='fiscal_simulate'){
   if(val('confirm')!=='yes')throw new RuntimeException('Confirme que se trata de una simulación sin efectos fiscales.');
   $doc=ident('doc_id');$series=ident('series_id');
   if(q('SELECT 1 FROM fiscal_test_records WHERE doc_id=?',[$doc])->fetchColumn())throw new RuntimeException('Este borrador ya tiene una simulación.');
   $r=fiscal_preflight($doc);if($r['errors'])throw new RuntimeException(implode(' ',$r['errors']));
   $s=q('SELECT * FROM fiscal_test_series WHERE id=? AND active=1',[$series])->fetch();
   if(!$s)throw new RuntimeException('Serie de simulación inexistente.');
   if(!fiscal_check_chain())throw new RuntimeException('Registro de simulación incoherente. Revise las copias.');
   $n=(int)$s['next_number'];$at=date('c');$previous=(string)(q('SELECT local_hash FROM fiscal_test_records ORDER BY id DESC LIMIT 1')->fetchColumn()?:'');
   $payload=json_encode(['mode'=>'SIMULACION_LOCAL_NO_FISCAL','reference'=>'SIM-'.$s['code'].'-'.sprintf('%06d',$n),'created'=>$at,'data'=>$r],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   $digest=hash('sha256',$previous."\n".$payload);
   q('INSERT INTO fiscal_test_records(series_id,number,doc_id,created,payload,previous_hash,local_hash) VALUES(?,?,?,?,?,?,?)',[$series,$n,$doc,$at,$payload,$previous,$digest]);
   $record=(int)$db->lastInsertId();q('UPDATE fiscal_test_series SET next_number=next_number+1 WHERE id=?',[$series]);audit($action,'fiscal_test_records',$record);
  }else throw new RuntimeException('La emisión fiscal no está habilitada.');
  $db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Configuración o simulación registrada.';redirect('fiscal');
}
function render_fiscal():void{
 $cfg=fiscal_config();$id=filter_var($_GET['doc']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 echo '<h1>Laboratorio de facturación fiscal</h1><div class="message fiscal-warning">SOLO SIMULACIÓN · EMISIÓN FISCAL BLOQUEADA · SIN ENVÍO A LA AEAT</div><section><h2>Datos del emisor de prueba</h2><p class="muted">Utilice exclusivamente identidades ficticias. La configuración no altera la identidad corporativa ni habilita la facturación.</p>'.form('fiscal_config').field('issuer_name','Razón social ficticia','text',true,$cfg['issuer_name']).field('issuer_tax','Identificador fiscal de prueba','text',true,$cfg['issuer_tax']).field('issuer_address','Domicilio de prueba','text',true,$cfg['issuer_address']).crm_select('territory','Territorio',['Canarias','Territorio IVA'],$cfg['territory']).'<button>Guardar datos de prueba</button></form></section><section><h2>Series de simulación</h2>'.form('fiscal_series').field('code','Código de serie de prueba').'<button>Añadir serie</button></form>';
 table(['Serie','Siguiente número de prueba'],rows("SELECT 'SIM-'||code,next_number FROM fiscal_test_series ORDER BY code"));echo '</section><section><h2>Comprobación previa de borradores</h2><form method="get"><input type="hidden" name="p" value="fiscal">'.selectField('doc','Borrador económico',options(rows("SELECT id,'BOR-'||printf('%06d',id)||' · '||customer_name name FROM finance_docs WHERE kind='Borrador de factura' AND status IN ('Borrador','Registrado') ORDER BY id DESC"),'name',(int)$id)).'<button>Comprobar</button></form>';
 if($id){
  try{$r=fiscal_preflight($id);}catch(RuntimeException $ex){echo '<p>Documento inexistente.</p></section>';return;}
  foreach($r['errors'] as $error)echo '<p class="overdue">'.e($error).'</p>';
  table(['Impuesto','Tipo','Base','Cuota'],array_map(fn($x)=>[$x['tax'],number_format($x['rate_bp']/100,2,',','.').' %',finance_money($x['base_cents']),finance_money($x['tax_cents'])],$r['groups']));
  table(['Concepto','Importe'],[['Base',finance_money($r['base'])],['Cuotas',finance_money($r['tax'])],['Total antes de retenciones',finance_money($r['gross'])],['Retenciones',finance_money($r['retention'])],['Importe a pagar',finance_money($r['payable'])]]);
  if(!$r['errors'])echo '<p>Comprobación aritmética básica superada. No acredita cumplimiento fiscal.</p>'.form('fiscal_simulate').'<input type="hidden" name="doc_id" value="'.e($id).'">'.selectField('series_id','Serie de prueba',options(rows("SELECT id,'SIM-'||code name FROM fiscal_test_series WHERE active=1 ORDER BY code"))).'<label class="check"><input type="checkbox" name="confirm" value="yes" required> Solo datos ficticios; no emitir factura</label><button>Registrar simulación</button></form>';
 }
 echo '</section><section><h2>Registro local de simulaciones</h2><p>'.(fiscal_check_chain()?'Comprobación local de secuencia y huella correcta.':'Se ha detectado una incoherencia local.').'</p><p class="muted">Huella propia de prueba, no algoritmo oficial VERI*FACTU. No constituye un registro fiscal, firma electrónica o declaración responsable.</p>';
 table(['Referencia de prueba','Borrador','Fecha','Huella local'],rows("SELECT 'SIM-'||s.code||'-'||printf('%06d',r.number),'BOR-'||printf('%06d',r.doc_id),r.created,substr(r.local_hash,1,16)||'…' FROM fiscal_test_records r JOIN fiscal_test_series s ON s.id=r.series_id ORDER BY r.id DESC LIMIT 100"));
 echo '</section>';
}
