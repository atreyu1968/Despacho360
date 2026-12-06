<?php
// Monthly service agreements and internal management reports, not fiscal billing.
function recurring_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS service_contracts(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),case_id INTEGER REFERENCES cases(id),title TEXT NOT NULL,first_month TEXT NOT NULL,last_month TEXT,amount_cents INTEGER NOT NULL,tax_kind TEXT NOT NULL,tax_bp INTEGER NOT NULL,withholding_bp INTEGER NOT NULL,status TEXT NOT NULL DEFAULT 'Activo',created TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS contract_periods(contract_id INTEGER NOT NULL REFERENCES service_contracts(id),period TEXT NOT NULL,doc_id INTEGER NOT NULL UNIQUE REFERENCES finance_docs(id),created TEXT NOT NULL,PRIMARY KEY(contract_id,period));
 CREATE TABLE IF NOT EXISTS staff_costs(staff_id INTEGER PRIMARY KEY REFERENCES staff(id),hourly_cents INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS case_expenses(id INTEGER PRIMARY KEY,case_id INTEGER NOT NULL REFERENCES cases(id),incurred_on TEXT NOT NULL,description TEXT NOT NULL,amount_cents INTEGER NOT NULL);
 CREATE INDEX IF NOT EXISTS contract_client ON service_contracts(client_id);");
}
function contract_month(string $s):bool{return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$s)===1&&day($s.'-01');}
function contract_get(int $id):array{
 $r=q('SELECT * FROM service_contracts WHERE id=?',[$id])->fetch();if(!$r)throw new RuntimeException('Contrato inexistente.');return $r;
}
function contract_generate(array $r,string $period):int{
 global $db;
 if($r['status']!=='Activo'||$period<$r['first_month']||(!empty($r['last_month'])&&$period>$r['last_month']))throw new RuntimeException('Contrato no activo en el periodo.');
 if(q('SELECT 1 FROM contract_periods WHERE contract_id=? AND period=?',[$r['id'],$period])->fetchColumn())throw new RuntimeException('La cuota del periodo ya existe.');
 $customer=q("SELECT c.name,c.tax_id,p.address,p.postal_code,p.city,p.province FROM clients c LEFT JOIN client_profiles p ON p.client_id=c.id WHERE c.id=?",[$r['client_id']])->fetch();
 $due=(new DateTimeImmutable($period.'-01'))->modify('last day of this month')->format('Y-m-d');
 q('INSERT INTO finance_docs(client_id,case_id,kind,status,created,due,customer_name,customer_tax,customer_address) VALUES(?,?,?,?,?,?,?,?,?)',[$r['client_id'],$r['case_id'],'Borrador de factura','Borrador',date('Y-m-d'),$due,$customer['name'],$customer['tax_id'],implode(' ',array_filter([$customer['address'],$customer['postal_code'],$customer['city'],$customer['province']]))]);
 $doc=(int)$db->lastInsertId();$base=(int)$r['amount_cents'];$a=finance_line_amounts(1,$base,$r['tax_kind'],(int)$r['tax_bp'],(int)$r['withholding_bp']);$tax=$a['tax'];$wh=$a['withholding'];if($base<=0||$base+$tax-$wh<=0)throw new RuntimeException('Revise importe e impuestos del contrato.');
 q('INSERT INTO finance_lines(doc_id,description,quantity,unit_cents,tax_kind,tax_bp,withholding_bp,base_cents,tax_cents,withholding_cents) VALUES(?,?,?,?,?,?,?,?,?,?)',[$doc,$r['title'].' · '.$period,1,$base,$r['tax_kind'],$r['tax_bp'],$r['withholding_bp'],$base,$tax,$wh]);
 q('INSERT INTO contract_periods VALUES(?,?,?,?)',[$r['id'],$period,$doc,date('c')]);audit('contract_generate','finance_docs',$doc);return $doc;
}
function recurring_action(string $action):never{
 global $db;$target='contracts';$id=null;$db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='contract_new'){
   $client=ident('client_id');$case=work_optional_case();work_client_case($client,$case);
   $first=req('first_month',7);$last=val('last_month',7);
   if(!contract_month($first)||($last!==''&&(!contract_month($last)||$last<$first)))throw new RuntimeException('Revise los meses de vigencia.');
   $amount=finance_decimal(req('amount',20));$taxKind=choice('tax_kind',['IGIC','IVA','Sin impuesto']);$tax=finance_decimal(req('tax',10),10000);$wh=finance_decimal(req('withholding',10),10000);
   $a=finance_line_amounts(1,$amount,$taxKind,$tax,$wh);
   if($amount<=0||$amount+$a['tax']-$a['withholding']<=0)throw new RuntimeException('Revise importe e impuestos.');
   q('INSERT INTO service_contracts(client_id,case_id,title,first_month,last_month,amount_cents,tax_kind,tax_bp,withholding_bp,created) VALUES(?,?,?,?,?,?,?,?,?,?)',[$client,$case,req('title'),$first,$last,$amount,$taxKind,$tax,$wh,date('c')]);$id=(int)$db->lastInsertId();
  }elseif($action==='contract_status'){
   $id=ident('contract_id');$r=contract_get($id);$status=choice('status',['Activo','Suspendido','Finalizado']);
   if($r['status']==='Finalizado')throw new RuntimeException('Contrato finalizado. Cree uno nuevo para reanudar.');
   q('UPDATE service_contracts SET status=? WHERE id=?',[$status,$id]);
  }elseif($action==='contract_generate'||$action==='contract_batch'){
   $period=req('period',7);
   if(!contract_month($period)||$period>date('Y-m'))throw new RuntimeException('Seleccione un mes actual o anterior.');
   if($action==='contract_generate'){$id=ident('contract_id');contract_generate(contract_get($id),$period);}
   else{
    $eligible=rows("SELECT c.* FROM service_contracts c WHERE c.status='Activo' AND c.first_month<=? AND (c.last_month='' OR c.last_month IS NULL OR c.last_month>=?) AND NOT EXISTS(SELECT 1 FROM contract_periods p WHERE p.contract_id=c.id AND p.period=?) ORDER BY c.id LIMIT 501",[$period,$period,$period]);
    if(count($eligible)>500)throw new RuntimeException('Hay más de 500 contratos; genere las cuotas individualmente.');
    foreach($eligible as $r)contract_generate($r,$period);
   }
  }elseif($action==='staff_cost'){
   $staff=ident('staff_id');$cost=finance_decimal(req('hourly',20),1000000);
   q('INSERT INTO staff_costs VALUES(?,?) ON CONFLICT(staff_id) DO UPDATE SET hourly_cents=excluded.hourly_cents',[$staff,$cost]);$target='reports';$id=$staff;
  }elseif($action==='case_expense'){
   $case=ident('case_id');work_case($case);$date=req('incurred_on',10);$amount=finance_decimal(req('amount',20));
   if(!day($date)||$date>date('Y-m-d')||$amount<=0)throw new RuntimeException('Revise fecha e importe del coste.');
   q('INSERT INTO case_expenses(case_id,incurred_on,description,amount_cents) VALUES(?,?,?,?)',[$case,$date,req('description'),$amount]);$target='reports';$id=$case;
  }else throw new RuntimeException('Operación no disponible.');
  audit($action,$target,$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Gestión recurrente actualizada.';redirect($target);
}
function render_contracts():void{
 $client=filter_var($_GET['client']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 echo '<h1>Contratos e igualas mensuales</h1><p class="muted">Generación de borradores internos, sin emisión fiscal ni cobro automático. Los importes son los acordados por mes completo, sin prorrateo.</p><section><h2>Nuevo contrato</h2>'.form('contract_new').lookup_field('client_id','Cliente','clients',(int)$client);
 echo work_case_options((int)$client);
 echo field('title','Servicio contratado').field('first_month','Primer mes','month',true,date('Y-m')).field('last_month','Último mes (opcional)','month',false).field('amount','Cuota base mensual (€)').selectField('tax_kind','Impuesto',enums(['IGIC','IVA','Sin impuesto'])).field('tax','Tipo (%)','text',true,'0').field('withholding','Retención (%)','text',true,'0').'<button>Crear contrato</button></form></section><section><h2>Generación mensual</h2>'.form('contract_batch').field('period','Periodo','month',true,date('Y-m')).'<label class="check"><span>Se omiten contratos suspendidos, finalizados o periodos ya generados.</span></label><button>Generar borradores del periodo</button></form></section><section><h2>Contratos registrados</h2>';
 $where=$client?' WHERE c.client_id=?':'';$args=$client?[$client]:[];$count=(int)q('SELECT count(*) FROM service_contracts c'.$where,$args)->fetchColumn();[$page,$last,$offset]=bounded_page($count);page_navigation($count,$page,$last,['p'=>'contracts','client'=>$client]);
 foreach(rows('SELECT c.*,cl.name client FROM service_contracts c JOIN clients cl ON cl.id=c.client_id'.$where.' ORDER BY c.id DESC LIMIT 50 OFFSET '.$offset,$args) as $r){
  echo '<article class="record"><strong>'.e($r['title']).'</strong><p>'.e($r['client'].' · '.$r['status'].' · '.$r['first_month'].' a '.($r['last_month']?:'indefinido').' · '.finance_money($r['amount_cents']).' / mes').'</p>';
  echo '<p><a class="button" href="?p=contract-pdf&amp;id='.e($r['id']).'">Ficha de contrato PDF</a></p>';
  $h='<input type="hidden" name="contract_id" value="'.e($r['id']).'">';
  if($r['status']!=='Finalizado')echo form('contract_status').$h.crm_select('status','Estado',['Activo','Suspendido','Finalizado'],$r['status']).'<button>Actualizar</button></form>';
  if($r['status']==='Activo')echo form('contract_generate').$h.field('period','Periodo','month',true,date('Y-m')).'<button>Generar cuota</button></form>';
  echo '<details><summary>Historial de cuotas</summary>';
  foreach(rows('SELECT p.period,d.* FROM contract_periods p JOIN finance_docs d ON d.id=p.doc_id WHERE p.contract_id=? ORDER BY p.period DESC',[$r['id']]) as $d)echo '<p>'.e($d['period']).' · <a href="?p=finance&amp;id='.e($d['id']).'">'.e(finance_code($d)).'</a> · '.e($d['status']).'</p>';
  echo '</details></article>';
 }echo '</section>';
}
function report_rows(?int $limit=null,int $offset=0):array{
 // Aggregate by case and employee independently, preserving the original per-employee rounding.
 $sql="WITH revenue AS (
  SELECT d.case_id,sum(l.base_cents) cents FROM finance_docs d JOIN finance_lines l ON l.doc_id=d.id
  WHERE d.kind='Borrador de factura' AND d.status='Registrado' AND d.case_id IS NOT NULL GROUP BY d.case_id
 ), hours AS (
  SELECT a.case_id,a.staff_id,sum(a.minutes) minutes,s.hourly_cents FROM case_actions a
  LEFT JOIN staff_costs s ON s.staff_id=a.staff_id GROUP BY a.case_id,a.staff_id,s.hourly_cents
 ), labor AS (
  SELECT case_id,sum(minutes) minutes,sum(CASE WHEN hourly_cents IS NULL THEN 0 ELSE (minutes*hourly_cents+30)/60 END) cents,
  max(CASE WHEN hourly_cents IS NULL AND minutes>0 THEN 1 ELSE 0 END) missing FROM hours GROUP BY case_id
 ), expenses AS (SELECT case_id,sum(amount_cents) cents FROM case_expenses GROUP BY case_id)
 SELECT x.title,c.name client,coalesce(r.cents,0) revenue,coalesce(l.minutes,0) minutes,
 coalesce(l.cents,0) labor,coalesce(l.missing,0) missing,coalesce(e.cents,0) expenses
 FROM cases x JOIN clients c ON c.id=x.client_id LEFT JOIN revenue r ON r.case_id=x.id
 LEFT JOIN labor l ON l.case_id=x.id LEFT JOIN expenses e ON e.case_id=x.id ORDER BY x.id DESC";
 if($limit!==null)$sql.=' LIMIT '.max(1,$limit).' OFFSET '.max(0,$offset);
 return array_map(fn($r)=>[$r['title'],$r['client'],finance_money((int)$r['revenue']),(int)$r['minutes'],
 $r['missing']?'Incompleto':finance_money((int)$r['labor']),finance_money((int)$r['expenses']),
 $r['missing']?'Sin estimar':finance_money((int)$r['revenue']-(int)$r['labor']-(int)$r['expenses'])],rows($sql));
}
function render_reports():void{
 echo '<h1>Informes de dirección</h1><section><h2>Margen estimado por expediente</h2><a class="button" href="?p=margin-pdf">Descargar informe PDF</a><p class="muted">Base de documentos internos registrados menos costes directos y coste laboral estimado con las tarifas actuales. No incluye impuestos, retenciones, gastos generales ni ingresos no vinculados. No representa beneficio contable ni flujo de caja. Si falta alguna tarifa, no se calcula el margen.</p>';
 $count=(int)q('SELECT count(*) FROM cases')->fetchColumn();[$page,$last,$offset]=bounded_page($count);page_navigation($count,$page,$last,['p'=>'reports']);
 table(['Expediente','Cliente','Base registrada','Minutos','Coste laboral estimado','Otros costes','Margen estimado'],report_rows(50,$offset));
 echo '</section><section><h2>Tarifas internas de coste</h2>'.form('staff_cost').selectField('staff_id','Profesional',options(rows('SELECT id,name FROM staff ORDER BY name'))).field('hourly','Coste por hora (€)').'<button>Guardar tarifa</button></form>';
 table(['Profesional','Coste por hora'],array_map(fn($r)=>[$r['name'],$r['hourly_cents']===null?'Sin configurar':finance_money($r['hourly_cents'])],rows('SELECT s.name,c.hourly_cents FROM staff s LEFT JOIN staff_costs c ON c.staff_id=s.id ORDER BY s.name')));
 echo '</section><section><h2>Otros costes directos</h2>'.form('case_expense').lookup_field('case_id','Expediente','cases').field('incurred_on','Fecha','date',true,date('Y-m-d')).field('description','Concepto').field('amount','Importe (€)').'<button>Registrar coste</button></form>';
 table(['Expediente','Fecha','Concepto','Importe'],array_map(fn($r)=>[$r['title'],$r['incurred_on'],$r['description'],finance_money($r['amount_cents'])],rows('SELECT x.title,e.incurred_on,e.description,e.amount_cents FROM case_expenses e JOIN cases x ON x.id=e.case_id ORDER BY e.id DESC LIMIT 100')));
 echo '</section>';
}
