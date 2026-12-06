<?php
// Economic pilot: documents are deliberately NOT fiscal invoices.
function finance_schema():void{
 global $db;
 $db->exec("CREATE TABLE IF NOT EXISTS finance_docs(id INTEGER PRIMARY KEY,client_id INTEGER NOT NULL REFERENCES clients(id),case_id INTEGER REFERENCES cases(id),kind TEXT NOT NULL,status TEXT NOT NULL,created TEXT NOT NULL,due TEXT,source_id INTEGER UNIQUE REFERENCES finance_docs(id),customer_name TEXT NOT NULL,customer_tax TEXT,customer_address TEXT);
 CREATE TABLE IF NOT EXISTS finance_lines(id INTEGER PRIMARY KEY,doc_id INTEGER NOT NULL REFERENCES finance_docs(id),description TEXT NOT NULL,quantity INTEGER NOT NULL,unit_cents INTEGER NOT NULL,tax_kind TEXT NOT NULL,tax_bp INTEGER NOT NULL,withholding_bp INTEGER NOT NULL,base_cents INTEGER NOT NULL,tax_cents INTEGER NOT NULL,withholding_cents INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS finance_payments(id INTEGER PRIMARY KEY,doc_id INTEGER NOT NULL REFERENCES finance_docs(id),amount_cents INTEGER NOT NULL,paid_on TEXT NOT NULL,method TEXT NOT NULL,reference TEXT);
 CREATE INDEX IF NOT EXISTS finance_client ON finance_docs(client_id);
 CREATE INDEX IF NOT EXISTS finance_payment_doc ON finance_payments(doc_id);");
}
function finance_money(int $c):string{return number_format($c/100,2,',','.').' €';}
function finance_decimal(string $value,int $max=100000000):int{
 $value=str_replace(',','.',$value);
 if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$value))throw new RuntimeException('Importe o porcentaje no válido; utilice hasta dos decimales.');
 $parts=explode('.',$value);$c=(int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
 if($c>$max)throw new RuntimeException('Valor fuera del límite permitido.');
 return $c;
}
// Integer-cent arithmetic, with explicit bounds matching the existing input limits.
function finance_line_amounts(int $quantity,int $unit,string $taxKind,int $tax,int $wh):array{
 if($quantity<1||$quantity>1000||$unit<0||$unit>100000000||$tax<0||$tax>10000||$wh<0||$wh>10000||!in_array($taxKind,['IGIC','IVA','Sin impuesto'],true))throw new RuntimeException('Concepto económico fuera de los límites permitidos.');
 if($taxKind==='Sin impuesto'&&$tax!==0)throw new RuntimeException('El tipo sin impuesto requiere porcentaje cero.');
 $base=$quantity*$unit;
 return ['base'=>$base,'tax'=>intdiv($base*$tax+5000,10000),'withholding'=>intdiv($base*$wh+5000,10000)];
}
// Only before irreversible status changes, conversion or collection; historical drafts remain editable.
function finance_validate_document(int $id):array{
 $doc=finance_doc($id);
 $lines=rows('SELECT * FROM finance_lines WHERE doc_id=? ORDER BY id',[$id]);
 if(!$lines||count($lines)>100)throw new RuntimeException('Revise el número de conceptos.');
 $base=0;$tax=0;$wh=0;
 foreach($lines as $l){
  $a=finance_line_amounts((int)$l['quantity'],(int)$l['unit_cents'],$l['tax_kind'],(int)$l['tax_bp'],(int)$l['withholding_bp']);
  if($a['base']!==(int)$l['base_cents']||$a['tax']!==(int)$l['tax_cents']||$a['withholding']!==(int)$l['withholding_cents'])throw new RuntimeException('Incoherencia aritmética en los conceptos. Revise el documento.');
  $base+=$a['base'];$tax+=$a['tax'];$wh+=$a['withholding'];
 }
 $total=$base+$tax-$wh;
 if($total<=0)throw new RuntimeException('Añada líneas con un total positivo.');
 $paid=0;
 foreach(rows('SELECT amount_cents,paid_on FROM finance_payments WHERE doc_id=?',[$id]) as $p){
  $amount=(int)$p['amount_cents'];
  if($doc['kind']!=='Borrador de factura'||$doc['status']!=='Registrado'||$amount<=0||$amount>100000000||!day($p['paid_on'])||$p['paid_on']>date('Y-m-d'))throw new RuntimeException('Incoherencia en los cobros registrados.');
  $paid+=$amount;
 }
 if($paid>$total)throw new RuntimeException('Incoherencia en el saldo pendiente.');
 return ['base'=>$base,'tax'=>$tax,'withholding'=>$wh,'total'=>$total,'paid'=>$paid,'pending'=>$total-$paid];
}
function finance_totals(int $id):array{
 $r=q('SELECT coalesce(sum(base_cents),0) base,coalesce(sum(tax_cents),0) tax,coalesce(sum(withholding_cents),0) withholding FROM finance_lines WHERE doc_id=?',[$id])->fetch();
 $paid=(int)q('SELECT coalesce(sum(amount_cents),0) FROM finance_payments WHERE doc_id=?',[$id])->fetchColumn();
 $total=(int)$r['base']+(int)$r['tax']-(int)$r['withholding'];
 return ['base'=>(int)$r['base'],'tax'=>(int)$r['tax'],'withholding'=>(int)$r['withholding'],'total'=>$total,'paid'=>$paid,'pending'=>$total-$paid];
}
function finance_doc(int $id):array{
 $r=q('SELECT * FROM finance_docs WHERE id=?',[$id])->fetch();if(!$r)throw new RuntimeException('Documento económico inexistente.');return $r;
}
function finance_action(string $action):never{
 global $db;
 $db->exec('BEGIN IMMEDIATE');
 try{
  if($action==='finance_new'){
   $client=ident('client_id');$case=work_optional_case();work_client_case($client,$case);
   $customer=q("SELECT c.name,c.tax_id,p.address,p.postal_code,p.city,p.province FROM clients c LEFT JOIN client_profiles p ON p.client_id=c.id WHERE c.id=?",[$client])->fetch();
   $kind=choice('kind',['Presupuesto','Borrador de factura']);
   q('INSERT INTO finance_docs(client_id,case_id,kind,status,created,due,customer_name,customer_tax,customer_address) VALUES(?,?,?,?,?,?,?,?,?)',[$client,$case,$kind,'Borrador',date('Y-m-d'),work_due(false),$customer['name'],$customer['tax_id'],implode(' ',array_filter([$customer['address'],$customer['postal_code'],$customer['city'],$customer['province']]))]);
   $id=(int)$db->lastInsertId();
  }else{
   $id=ident('doc_id');$doc=finance_doc($id);$tot=finance_totals($id);
   if($action==='finance_line'){
    if($doc['status']!=='Borrador')throw new RuntimeException('Solo se modifican documentos en borrador.');
    if((int)q('SELECT count(*) FROM finance_lines WHERE doc_id=?',[$id])->fetchColumn()>=100)throw new RuntimeException('Máximo de 100 líneas.');
    $quantity=ident('quantity');if($quantity>1000)throw new RuntimeException('Cantidad máxima: 1000.');
    $unit=finance_decimal(req('unit',20));$taxKind=choice('tax_kind',['IGIC','IVA','Sin impuesto']);$tax=finance_decimal(req('tax',10),10000);$wh=finance_decimal(req('withholding',10),10000);
    if($taxKind==='Sin impuesto'&&$tax!==0)throw new RuntimeException('El tipo sin impuesto requiere porcentaje cero.');
    $amounts=finance_line_amounts($quantity,$unit,$taxKind,$tax,$wh);$base=$amounts['base'];$taxC=$amounts['tax'];$whC=$amounts['withholding'];
    q('INSERT INTO finance_lines(doc_id,description,quantity,unit_cents,tax_kind,tax_bp,withholding_bp,base_cents,tax_cents,withholding_cents) VALUES(?,?,?,?,?,?,?,?,?,?)',[$id,req('description'),$quantity,$unit,$taxKind,$tax,$wh,$base,$taxC,$whC]);
   }elseif($action==='finance_remove_line'){
    if($doc['status']!=='Borrador')throw new RuntimeException('Documento bloqueado.');
    q('DELETE FROM finance_lines WHERE id=? AND doc_id=?',[ident('line_id'),$id]);
   }elseif($action==='finance_status'){
    $status=choice('status',['Presentado','Aceptado','Rechazado','Registrado','Anulado']);
    $allowed=$doc['kind']==='Presupuesto'?match($doc['status']){'Borrador'=>['Presentado'],'Presentado'=>['Aceptado','Rechazado'],default=>[]}:match($doc['status']){'Borrador'=>['Registrado','Anulado'],'Registrado'=>['Anulado'],default=>[]};
    if(!in_array($status,$allowed,true))throw new RuntimeException('Transición de estado no permitida.');
    if($status!=='Anulado')finance_validate_document($id);
    if($status==='Aceptado'&&!empty($doc['due'])&&$doc['due']<date('Y-m-d'))throw new RuntimeException('El presupuesto está caducado.');
    if($status==='Anulado'&&$tot['paid']>0)throw new RuntimeException('No puede anular un documento con cobros registrados.');
    q('UPDATE finance_docs SET status=? WHERE id=?',[$status,$id]);
   }elseif($action==='finance_convert'){
    if($doc['kind']!=='Presupuesto'||$doc['status']!=='Aceptado')throw new RuntimeException('Solo se convierten presupuestos aceptados.');
    finance_validate_document($id);
    if(q('SELECT 1 FROM finance_docs WHERE source_id=?',[$id])->fetchColumn())throw new RuntimeException('El presupuesto ya tiene un borrador de factura.');
    q("INSERT INTO finance_docs(client_id,case_id,kind,status,created,due,source_id,customer_name,customer_tax,customer_address) SELECT client_id,case_id,'Borrador de factura','Borrador',?,due,id,customer_name,customer_tax,customer_address FROM finance_docs WHERE id=?",[date('Y-m-d'),$id]);
    $new=(int)$db->lastInsertId();
    q('INSERT INTO finance_lines(doc_id,description,quantity,unit_cents,tax_kind,tax_bp,withholding_bp,base_cents,tax_cents,withholding_cents) SELECT ?,description,quantity,unit_cents,tax_kind,tax_bp,withholding_bp,base_cents,tax_cents,withholding_cents FROM finance_lines WHERE doc_id=?',[$new,$id]);$id=$new;
   }elseif($action==='finance_payment'){
    if($doc['kind']!=='Borrador de factura'||$doc['status']!=='Registrado')throw new RuntimeException('El documento debe estar registrado internamente.');
    $tot=finance_validate_document($id);
    $amount=finance_decimal(req('amount',20));$date=req('paid_on',10);
    if($amount<=0||$amount>$tot['pending'])throw new RuntimeException('El cobro debe ser positivo y no superar el pendiente.');
    if(!day($date)||$date>date('Y-m-d'))throw new RuntimeException('Fecha de cobro no válida.');
    q('INSERT INTO finance_payments(doc_id,amount_cents,paid_on,method,reference) VALUES(?,?,?,?,?)',[$id,$amount,$date,choice('method',['Transferencia','Tarjeta','Efectivo','Otro']),val('reference',100)]);
   }else throw new RuntimeException('Operación no disponible.');
  }
  audit($action,'finance_docs',$id);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['notice']='Documento económico actualizado.';header('Location: ?p=finance&id='.$id,true,303);exit;
}
function finance_hidden(int $id):string{return '<input type="hidden" name="doc_id" value="'.e($id).'">';}
function finance_code(array $r):string{return ($r['kind']==='Presupuesto'?'PRE-':'BOR-').sprintf('%06d',$r['id']);}
function render_finance():void{
 $id=crm_id();if($id){render_finance_detail($id);return;}
 $client=filter_var($_GET['client']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 $case=filter_var($_GET['case']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:null;
 echo '<h1>Gestión económica</h1><p class="muted">Entorno piloto · Los borradores de factura no son facturas fiscales. Tipos y retenciones introducidos por el usuario.</p>';
 $args=$client?[$client]:[];$where=$client?' AND d.client_id=?':'';
 $total=(int)q("SELECT coalesce(sum(l.base_cents+l.tax_cents-l.withholding_cents),0) FROM finance_lines l JOIN finance_docs d ON d.id=l.doc_id WHERE d.kind='Borrador de factura' AND d.status='Registrado'".$where,$args)->fetchColumn();
 $paid=(int)q("SELECT coalesce(sum(p.amount_cents),0) FROM finance_payments p JOIN finance_docs d ON d.id=p.doc_id WHERE d.kind='Borrador de factura' AND d.status='Registrado'".$where,$args)->fetchColumn();
 $quotes=(int)q("SELECT coalesce(sum(l.base_cents+l.tax_cents-l.withholding_cents),0) FROM finance_lines l JOIN finance_docs d ON d.id=l.doc_id WHERE d.kind='Presupuesto' AND d.status='Aceptado'".$where,$args)->fetchColumn();
 $count=(int)q('SELECT count(*) FROM finance_docs d WHERE 1=1'.$where,$args)->fetchColumn();[$page,$last,$offset]=bounded_page($count);
 $docs=rows('SELECT d.* FROM finance_docs d WHERE 1=1'.$where.' ORDER BY d.id DESC LIMIT 50 OFFSET '.$offset,$args);
 echo '<div class="metrics">';foreach(['Presupuestos aceptados'=>$quotes,'Importe registrado'=>$total,'Cobros registrados'=>$paid,'Pendiente de cobro'=>$total-$paid] as $label=>$value)echo '<article><small>'.e($label).'</small><strong>'.e(finance_money($value)).'</strong></article>';echo '</div><section><h2>Nuevo documento</h2>'.form('finance_new').lookup_field('client_id','Cliente','clients',(int)$client);
 echo work_case_options((int)$client,$case);
 echo selectField('kind','Tipo',enums(['Presupuesto','Borrador de factura'])).field('due','Validez / vencimiento','date',false).'<button>Crear documento</button></form></section><section><h2>Documentos económicos</h2><form method="get"><input type="hidden" name="p" value="finance">'.lookup_field('client','Cliente','clients',(int)$client,false,0,'Todos').'<button>Filtrar</button></form>';page_navigation($count,$page,$last,['p'=>'finance','client'=>$client]);echo '<div class="table"><table><thead><tr><th>Referencia</th><th>Cliente</th><th>Tipo</th><th>Estado</th><th>Total</th><th>Cobrado</th><th>Pendiente</th></tr></thead><tbody>';
 foreach($docs as $r){$t=finance_totals((int)$r['id']);$receivable=$r['kind']==='Borrador de factura'&&$r['status']==='Registrado';echo '<tr><td><a href="?p=finance&amp;id='.e($r['id']).'">'.e(finance_code($r)).'</a></td><td>'.e($r['customer_name']).'</td><td>'.e($r['kind']).'</td><td>'.e($r['status']).'</td><td>'.e(finance_money($t['total'])).'</td><td>'.e($receivable?finance_money($t['paid']):'—').'</td><td>'.e($receivable?finance_money($t['pending']):'—').'</td></tr>';}
 echo '</tbody></table></div></section>';
}
function render_finance_detail(int $id):void{
 try{$r=finance_doc($id);}catch(RuntimeException $ex){echo '<section>Documento no encontrado.</section>';return;}
 $t=finance_totals($id);$hidden=finance_hidden($id);
 echo '<p><a href="?p=finance">← Gestión económica</a></p><section class="crm-hero"><div class="crm-avatar">€</div><div><span class="eyebrow">'.e(finance_code($r).' · '.$r['status']).'</span><h1>'.e($r['kind']).'</h1><p>'.e($r['customer_name'].' · '.$r['created']).'</p></div><a class="button" href="?p=finance-print&amp;id='.e($id).'" target="_blank" rel="noopener">Vista imprimible</a><a class="button" href="?p=finance-pdf&amp;id='.e($id).'">Descargar PDF</a></section>';
 if($r['kind']==='Borrador de factura')echo '<div class="message fiscal-warning">DOCUMENTO INTERNO · NO VÁLIDO COMO FACTURA FISCAL</div>';
 echo '<section><h2>Conceptos</h2><div class="table"><table><thead><tr><th>Concepto</th><th>Cantidad</th><th>Precio unit.</th><th>Base</th><th>Impuesto</th><th>Retención</th><th>Total</th><th></th></tr></thead><tbody>';
 foreach(rows('SELECT * FROM finance_lines WHERE doc_id=? ORDER BY id',[$id]) as $l){
  echo '<tr><td>'.e($l['description']).'</td><td>'.e($l['quantity']).'</td><td>'.e(finance_money($l['unit_cents'])).'</td><td>'.e(finance_money($l['base_cents'])).'</td><td>'.e($l['tax_kind'].' '.number_format($l['tax_bp']/100,2,',','.').'% · '.finance_money($l['tax_cents'])).'</td><td>'.e(finance_money($l['withholding_cents'])).'</td><td>'.e(finance_money($l['base_cents']+$l['tax_cents']-$l['withholding_cents'])).'</td><td>';
  if($r['status']==='Borrador')echo form('finance_remove_line').$hidden.'<input type="hidden" name="line_id" value="'.e($l['id']).'"><button class="secondary-button">Quitar</button></form>';
  echo '</td></tr>';
 }
 echo '</tbody></table></div>';
 if($r['status']==='Borrador')echo form('finance_line').$hidden.field('description','Concepto').field('quantity','Cantidad entera','number',true,'1').field('unit','Precio unitario (€)','text',true,'0').selectField('tax_kind','Impuesto',enums(['IGIC','IVA','Sin impuesto'])).field('tax','Tipo (%)','text',true,'0').field('withholding','Retención (%)','text',true,'0').'<button>Añadir concepto</button></form>';
 echo '</section><section><h2>Resumen económico</h2><dl class="crm-details">';
 foreach(['Base'=>$t['base'],'Impuestos'=>$t['tax'],'Retenciones (-)'=>$t['withholding'],'Total antes de retenciones'=>$t['base']+$t['tax'],'Líquido a pagar'=>$t['total'],'Cobrado'=>$t['paid']] as $label=>$value)echo '<div><dt>'.e($label).'</dt><dd>'.e(finance_money($value)).'</dd></div>';
 echo '</dl></section><section><h2>Estado y operaciones</h2>';
 $states=$r['kind']==='Presupuesto'?match($r['status']){'Borrador'=>['Presentado'],'Presentado'=>['Aceptado','Rechazado'],default=>[]}:match($r['status']){'Borrador'=>['Registrado','Anulado'],'Registrado'=>['Anulado'],default=>[]};
 if($states)echo form('finance_status').$hidden.selectField('status','Nuevo estado',enums($states)).'<button>Actualizar</button></form>';
 if($r['kind']==='Presupuesto'&&$r['status']==='Aceptado'){
  $next=q('SELECT id FROM finance_docs WHERE source_id=?',[$id])->fetchColumn();
  if($next)echo '<a href="?p=finance&amp;id='.e($next).'">Abrir borrador derivado</a>';else echo form('finance_convert').$hidden.'<button>Convertir a borrador de factura</button></form>';
 }
 echo '</section>';
 if($r['kind']==='Borrador de factura'&&$r['status']==='Registrado'){
  echo '<section><h2>Cobros registrados · Pendiente: '.e(finance_money($t['pending'])).'</h2>';
  if($t['pending']>0)echo form('finance_payment').$hidden.field('amount','Importe (€)').field('paid_on','Fecha','date',true,date('Y-m-d')).selectField('method','Medio',enums(['Transferencia','Tarjeta','Efectivo','Otro'])).field('reference','Referencia','text',false).'<button>Registrar cobro</button></form>';
  echo '<div class="table"><table><thead><tr><th>Fecha</th><th>Importe</th><th>Medio</th><th>Referencia</th><th>Documento</th></tr></thead><tbody>';foreach(rows('SELECT * FROM finance_payments WHERE doc_id=? ORDER BY paid_on,id',[$id]) as $p)echo '<tr><td>'.e($p['paid_on']).'</td><td>'.e(finance_money($p['amount_cents'])).'</td><td>'.e($p['method']).'</td><td>'.e($p['reference']).'</td><td><a href="?p=payment-pdf&amp;id='.e($p['id']).'">Constancia PDF</a></td></tr>';echo '</tbody></table></div></section>';
 }
}
function finance_print(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 try{$r=finance_doc(crm_id());}catch(RuntimeException $ex){http_response_code(404);exit('Documento inexistente.');}
 $t=finance_totals((int)$r['id']);
 echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>'.e(finance_code($r)).'</title><link rel="stylesheet" href="style.css"><body class="print-document"><main><section><h1>Despacho360 · '.e($r['kind']).'</h1><p class="eyebrow">'.e(finance_code($r).' · '.$r['status']).'</p><h2>DOCUMENTO DE PRUEBA — NO VÁLIDO COMO FACTURA FISCAL</h2><p>'.e($r['customer_name']).'</p><p>'.e($r['customer_tax']).'</p><p>'.e($r['customer_address']).'</p><p>'.e('Fecha: '.$r['created'].' · Vencimiento: '.$r['due']).'</p>';
 table(['Concepto','Cantidad','Base','Impuesto','Retención'],array_map(fn($l)=>[$l['description'],$l['quantity'],finance_money($l['base_cents']),$l['tax_kind'].' '.finance_money($l['tax_cents']),finance_money($l['withholding_cents'])],rows('SELECT * FROM finance_lines WHERE doc_id=?',[$r['id']])));
 echo '<h2>Total: '.e(finance_money($t['total'])).'</h2><p>Utilice la función Imprimir del navegador para guardar una copia PDF de demostración.</p></section></main></body></html>';exit;
}
