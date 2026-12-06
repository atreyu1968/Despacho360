<?php
function pdf_available():bool{return is_executable('/usr/bin/python3')&&is_executable('/usr/bin/timeout')&&function_exists('proc_open')&&is_file('/usr/lib/python3/dist-packages/reportlab/__init__.py');}
function pdf_send(array $payload,string $filename):never{
 if(!pdf_available()){http_response_code(503);exit('Generador PDF no instalado. Ejecute enable-pdf.sh en el servidor.');}
 $json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
 if(strlen($json)>262144){http_response_code(413);exit('Documento demasiado extenso.');}
 $p=proc_open(['/usr/bin/timeout','--kill-after=3s','20s','/usr/bin/python3',dirname(__DIR__).'/ops/render_pdf.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
 if(!is_resource($p)){http_response_code(503);exit('No se pudo iniciar el generador PDF.');}
 $written=0;while($written<strlen($json)){ $n=fwrite($pipes[0],substr($json,$written));if(!$n)break;$written+=$n;}
 fclose($pipes[0]);$result=stream_get_contents($pipes[1],4194305);fclose($pipes[1]);$rc=proc_close($p);
 if($rc!==0||$written!==strlen($json)||!is_string($result)||strlen($result)>4194304||!str_starts_with($result,'%PDF-')){http_response_code(503);exit('No se pudo generar el PDF.');}
 header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$filename.'"');header('Content-Length: '.strlen($result));echo $result;exit;
}
function finance_pdf(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 try{$r=finance_doc(crm_id());}catch(RuntimeException $ex){http_response_code(404);exit('Documento inexistente.');}
 $t=finance_totals((int)$r['id']);$office=brand_info()['commercial_name'];
 $data=['office'=>$office,'title'=>$r['kind'].' · '.finance_code($r),'warning'=>'DOCUMENTO INTERNO DE PRUEBA — NO VÁLIDO COMO FACTURA FISCAL',
 'details'=>['Cliente: '.$r['customer_name'],'NIF: '.$r['customer_tax'],'Dirección: '.$r['customer_address'],'Fecha: '.$r['created'].' · Vencimiento: '.$r['due'].' · Estado: '.$r['status']],
 'columns'=>['Concepto','Cant.','Base','Impuesto','Retención','Total'],
 'rows'=>array_map(fn($l)=>[$l['description'],$l['quantity'],finance_money($l['base_cents']),$l['tax_kind'].' '.finance_money($l['tax_cents']),finance_money($l['withholding_cents']),finance_money($l['base_cents']+$l['tax_cents']-$l['withholding_cents'])],rows('SELECT * FROM finance_lines WHERE doc_id=? ORDER BY id',[$r['id']])),
 'summary'=>['Base: '.finance_money($t['base']),'Impuestos: '.finance_money($t['tax']),'Retenciones: '.finance_money($t['withholding']),'Total: '.finance_money($t['total'])]];
 audit('pdf_export','finance_docs',(int)$r['id']);pdf_send($data,finance_code($r).'.pdf');
}
function case_pdf(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 $id=crm_id();$r=q('SELECT x.*,c.name client,s.name staff FROM cases x JOIN clients c ON c.id=x.client_id JOIN staff s ON s.id=x.staff_id WHERE x.id=?',[$id])->fetch();
 if(!$r){http_response_code(404);exit('Expediente inexistente.');}
 $tasks=rows('SELECT t.title,t.due,t.priority,t.done,s.name staff FROM case_tasks t JOIN staff s ON s.id=t.staff_id WHERE t.case_id=? ORDER BY t.due,t.id LIMIT 101',[$id]);
 if(count($tasks)>100){http_response_code(413);exit('El informe supera 100 tareas. Consulte el listado completo en la aplicación.');}
 $data=['office'=>brand_info()['commercial_name'],'title'=>'Ficha de expediente EXP-'.sprintf('%06d',$id),'warning'=>'INFORME INTERNO CONFIDENCIAL','details'=>['Asunto: '.$r['title'],'Cliente: '.$r['client'],'Responsable: '.$r['staff'],'Estado: '.$r['status'].' · Vencimiento: '.$r['due']],
 'columns'=>['Tarea','Responsable','Fecha','Prioridad','Estado'],'rows'=>array_map(fn($t)=>[$t['title'],$t['staff'],$t['due'],$t['priority'],$t['done']?'Completada':'Pendiente'],$tasks),'summary'=>['Tareas: '.count($tasks)]];
 audit('pdf_export','cases',$id);pdf_send($data,'EXP-'.sprintf('%06d',$id).'.pdf');
}
