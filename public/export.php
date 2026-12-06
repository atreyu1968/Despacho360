<?php
// CSV exports only for the administrator. Never interpret text as spreadsheet formulas.
function csv_safe($value):string{
 $s=(string)$value;
 if(preg_match('/^[\x00-\x20]*[=+\-@]/u',$s)||preg_match('/^[\t\r\n]/',$s))return "'".$s;
 return $s;
}
function csv_exports():array{return ['clients'=>'Directorio de clientes','agenda'=>'Agenda de citas','tasks'=>'Tareas y plazos','finance'=>'Documentos económicos internos','contracts'=>'Contratos e igualas','margin'=>'Margen estimado'];}
function csv_money(int $c):string{return number_format($c/100,2,',','');}
function csv_data(string $kind):array{
 switch($kind){
  case 'clients':return [['Código','Nombre','NIF','Correo','Teléfono'],rows('SELECT id,name,tax_id,email,phone FROM clients ORDER BY name,id')];
  case 'agenda':return [['Código','Inicio','Fin','Cliente','Profesional','Servicio','Estado'],rows('SELECT a.id,a.starts,a.ends,coalesce(c.name,a.contact_name) client_name,t.name staff_name,s.name service_name,a.status FROM appointments a LEFT JOIN clients c ON c.id=a.client_id JOIN staff t ON t.id=a.staff_id JOIN services s ON s.id=a.service_id ORDER BY a.starts')];
  case 'tasks':return [['Expediente','Tarea','Responsable','Fecha límite','Prioridad','Completada'],rows("SELECT c.title case_title,t.title task_title,s.name staff_name,t.due,t.priority,CASE WHEN t.done=1 THEN 'Sí' ELSE 'No' END FROM case_tasks t JOIN cases c ON c.id=t.case_id JOIN staff s ON s.id=t.staff_id ORDER BY t.due")];
  case 'finance':
   $data=[];foreach(rows("WITH amounts AS (SELECT doc_id,sum(base_cents) base,sum(tax_cents) tax,sum(withholding_cents) withholding FROM finance_lines GROUP BY doc_id), paid AS (SELECT doc_id,sum(amount_cents) paid FROM finance_payments GROUP BY doc_id) SELECT d.*,coalesce(a.base,0) base,coalesce(a.tax,0) tax,coalesce(a.withholding,0) withholding,coalesce(p.paid,0) paid FROM finance_docs d LEFT JOIN amounts a ON a.doc_id=d.id LEFT JOIN paid p ON p.doc_id=d.id ORDER BY d.id") as $r){$t=['base'=>(int)$r['base'],'tax'=>(int)$r['tax'],'withholding'=>(int)$r['withholding'],'paid'=>(int)$r['paid']];$t['total']=$t['base']+$t['tax']-$t['withholding'];$t['pending']=$t['total']-$t['paid'];$receivable=$r['kind']==='Borrador de factura'&&$r['status']==='Registrado';$data[]=[finance_code($r),$r['customer_name'],$r['kind'],$r['status'],$r['created'],csv_money($t['base']),csv_money($t['tax']),csv_money($t['withholding']),csv_money($t['total']),$receivable?csv_money($t['paid']):'',$receivable?csv_money($t['pending']):''];}
   return [['Referencia interna','Cliente','Tipo','Estado','Fecha','Base EUR','Impuesto EUR','Retención EUR','Total EUR','Cobrado EUR','Pendiente EUR'],$data];
  case 'contracts':return [['Cliente','Servicio','Primer mes','Último mes','Estado','Cuota base EUR'],array_map(fn($r)=>[$r['client'],$r['title'],$r['first_month'],$r['last_month'],$r['status'],csv_money((int)$r['amount_cents'])],rows('SELECT c.*,cl.name client FROM service_contracts c JOIN clients cl ON cl.id=c.client_id ORDER BY c.id'))];
  case 'margin':return [['Expediente','Cliente','Base registrada','Minutos','Coste laboral estimado','Otros costes','Margen estimado'],report_rows()];
  default:throw new RuntimeException('Informe no disponible.');
 }
}
function export_csv(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 $kind=is_string($_GET['kind']??null)?$_GET['kind']:'';
 if(!isset(csv_exports()[$kind])){http_response_code(404);exit('Informe no disponible.');}
 [$columns,$data]=csv_data($kind);audit('csv_export',$kind);
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="despacho360-'.$kind.'-'.date('Y-m-d').'.csv"');
 $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,$columns,';','"','');
 foreach($data as $row)fputcsv($out,array_map('csv_safe',$row),';','"','');
 fclose($out);exit;
}
function render_exports():void{
 echo '<section><h2>Exportación de informes</h2><p class="muted">Descargue CSV UTF-8 o Excel nativo (.xlsx). Los ficheros pueden contener datos confidenciales; guárdelos de forma segura. No constituyen libros contables ni facturas fiscales.</p><div class="quick-links">';
 foreach(csv_exports() as $key=>$name)echo '<article class="record"><strong>'.e($name).'</strong><p><a href="?p=export-csv&amp;kind='.e($key).'">CSV ↓</a> · <a href="?p=export-xlsx&amp;kind='.e($key).'">Excel XLSX ↓</a></p></article>';
 echo '</div></section>';
}
