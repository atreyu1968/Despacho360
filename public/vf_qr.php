<?php
// QR test adapter; builds a URL string but never opens it or embeds it in a document.
function vf_qr_test_url(string $nif,string $serial,string $date,string $amount):string{
 if(!preg_match('/^[A-Z0-9]{9}$/D',$nif)||!preg_match('/^[\x20-\x7E]{1,60}$/D',$serial)||trim($serial)==='')throw new InvalidArgumentException('Identificación de prueba inválida.');
 $d=DateTimeImmutable::createFromFormat('!d-m-Y',$date);
 if(!$d||$d->format('d-m-Y')!==$date)throw new InvalidArgumentException('Fecha no válida.');
 if(!preg_match('/^-?(?:0|[1-9]\d{0,11})(?:\.\d{1,2})?$/D',$amount))throw new InvalidArgumentException('Importe no válido.');
 return 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR?'.http_build_query(['nif'=>$nif,'numserie'=>$serial,'fecha'=>$date,'importe'=>$amount],'','&',PHP_QUERY_RFC3986);
}
function vf_demo_data():array{
 return ['office'=>'Despacho360 · Laboratorio','title'=>'Documento de facturación de prueba','warning'=>'SIMULACIÓN — NO ES FACTURA FISCAL — NO REMITIDA A LA AEAT',
 'demo_qr'=>'DESPACHO360:SIMULACION:SIM-XML-000001:NO-REMITIR',
 'details'=>['Referencia: SIM-XML-000001','Fecha de expedición simulada: 01/01/2024','Emisor: DESPACHO FICTICIO DE PRUEBA','Domicilio de demostración: Canarias','Destinatario: CLIENTE FICTICIO DE PRUEBA','Operación: servicio profesional de demostración'],
 'columns'=>['Concepto','Cant.','Base','IGIC 7 %','Total'],'rows'=>[['Servicio profesional ficticio','1','100,00 €','7,00 €','107,00 €']],
 'summary'=>['Base: 100,00 €','IGIC: 7,00 €','Total antes de retenciones: 107,00 €','Importe a pagar: 107,00 €']];
}
function vf_demo_pdf(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 audit('vf_demo_pdf','fiscal_test');
 pdf_send(vf_demo_data(),'SIM-NO-REMITIR-documento.pdf');
}
function render_vf_qr():void{
 echo '<section><h2>Documento y QR de laboratorio</h2><p>El PDF de demostración contiene un QR local de texto, no una URL tributaria. Se identifica expresamente como simulación y no incluye una leyenda de factura verificable.</p><a class="button" href="?p=vf-demo-pdf">Descargar documento PDF de prueba</a><details><summary>Formato de URL del entorno de pruebas</summary><p>Ejemplo de la especificación AEAT 0.5.0. Solo se muestra como texto; no se consulta ni se incorpora al QR del PDF.</p><pre style="white-space:pre-wrap;overflow-wrap:anywhere">'.e(vf_qr_test_url('89890001K','12345678&G33','01-01-2024','241.4')).'</pre></details><p class="muted">Dimensión nominal del símbolo de demostración: 35 mm, corrección M y margen blanco. No acredita conformidad fiscal.</p></section>';
}
