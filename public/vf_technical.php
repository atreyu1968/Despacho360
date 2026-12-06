<?php
// AEAT hash algorithm v0.1.2 (27-08-2024). Technical test vectors only.
// This does not emit, register or transmit invoices.
function vf_fields(string $kind):array{
 return match($kind){
  'alta'=>['IDEmisorFactura','NumSerieFactura','FechaExpedicionFactura','TipoFactura','CuotaTotal','ImporteTotal','Huella','FechaHoraHusoGenRegistro'],
  'anulacion'=>['IDEmisorFacturaAnulada','NumSerieFacturaAnulada','FechaExpedicionFacturaAnulada','Huella','FechaHoraHusoGenRegistro'],
  default=>throw new InvalidArgumentException('Tipo de registro desconocido.')
 };
}
function vf_hash_input(string $kind,array $fields):string{
 $items=[];
 foreach(vf_fields($kind) as $key){
  if(!array_key_exists($key,$fields)||!is_string($fields[$key]))throw new InvalidArgumentException('Campo requerido: '.$key);
  $v=trim($fields[$key]);
  if(preg_match('//u',$v)!==1||preg_match('/[\x00-\x1F\x7F]/',$v))throw new InvalidArgumentException('Texto no válido.');
  if($key!=='Huella'&&$v==='')throw new InvalidArgumentException('Campo vacío: '.$key);
  if(in_array($key,['CuotaTotal','ImporteTotal'],true)&&!preg_match('/^-?\d+(?:\.\d{1,2})?$/D',$v))throw new InvalidArgumentException('Importe decimal no válido.');
  if($key==='Huella'&&$v!==''&&!preg_match('/^[A-F0-9]{64}$/D',$v))throw new InvalidArgumentException('Huella anterior inválida.');
  $items[]=$key.'='.$v;
 }
 return implode('&',$items);
}
function vf_hash(string $kind,array $fields):string{return strtoupper(hash('sha256',vf_hash_input($kind,$fields)));}
function vf_examples():array{
 $a=['IDEmisorFactura'=>'89890001K','NumSerieFactura'=>'12345678/G33','FechaExpedicionFactura'=>'01-01-2024','TipoFactura'=>'F1','CuotaTotal'=>'12.35','ImporteTotal'=>'123.45','Huella'=>'','FechaHoraHusoGenRegistro'=>'2024-01-01T19:20:30+01:00'];
 $b=$a;$b['NumSerieFactura']='12345679/G34';$b['Huella']='3C464DAF61ACB827C65FDA19F352A4E3BDC2C640E9E9FC4CC058073F38F12F60';$b['FechaHoraHusoGenRegistro']='2024-01-01T19:20:35+01:00';
 $c=['IDEmisorFacturaAnulada'=>'89890001K','NumSerieFacturaAnulada'=>'12345679/G34','FechaExpedicionFacturaAnulada'=>'01-01-2024','Huella'=>'F7B94CFD8924EDFF273501B01EE5153E4CE8F259766F88CF6ACB8935802A2B97','FechaHoraHusoGenRegistro'=>'2024-01-01T19:20:40+01:00'];
 return [
 ['label'=>'Primera alta','kind'=>'alta','fields'=>$a,'expected'=>$b['Huella']],
 ['label'=>'Alta sucesiva','kind'=>'alta','fields'=>$b,'expected'=>$c['Huella']],
 ['label'=>'Anulación','kind'=>'anulacion','fields'=>$c,'expected'=>'177547C0D57AC74748561D054A9CEC14B4C4EA23D1BEFD6F2E69E3A388F90C68']
 ];
}
function vf_example_xml():string{
 // Deliberately use a private namespace; cannot be mistaken for an AEAT submission.
 $xml="<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<PruebasHuella xmlns=\"urn:despacho360:simulacion:huella:1\" envio=\"bloqueado\">\n";
 foreach(vf_examples() as $r){
  $xml.='  <Caso tipo="'.$r['kind']."\">\n";
  foreach($r['fields'] as $k=>$v)$xml.='    <Campo nombre="'.$k.'">'.htmlspecialchars($v,ENT_XML1|ENT_QUOTES,'UTF-8')."</Campo>\n";
  $xml.='    <HuellaCalculada>'.vf_hash($r['kind'],$r['fields'])."</HuellaCalculada>\n  </Caso>\n";
 }
 return $xml."</PruebasHuella>\n";
}
function vf_download(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 audit('vf_test_xml','fiscal_test');
 header('Content-Type: application/xml; charset=UTF-8');
 header('Content-Disposition: attachment; filename="SIM-pruebas-huella.xml"');
 echo vf_example_xml();exit;
}
function render_vf_technical():void{
 echo '<h1>Laboratorio técnico VERI*FACTU</h1><div class="message fiscal-warning">PRUEBAS LOCALES · SIN FACTURACIÓN NI REMISIÓN</div><section><h2>Algoritmo de huella AEAT</h2><p>Especificación 0.1.2 de 27/08/2024. Se reproducen sus ejemplos públicos; los datos no proceden de clientes del despacho.</p>';
 foreach(vf_examples() as $r){
  $actual=vf_hash($r['kind'],$r['fields']);$ok=hash_equals($r['expected'],$actual);
  echo '<article class="record"><h3>'.e($r['label']).' · '.($ok?'Coincide con el ejemplo':'No coincide').'</h3><details><summary>Campos de entrada y resultado</summary>';
  table(['Campo','Valor'],array_map(fn($k,$v)=>[$k,$v],array_keys($r['fields']),array_values($r['fields'])));
  echo '<p>Calculada: <code style="overflow-wrap:anywhere">'.e($actual).'</code></p><p>Esperada: <code style="overflow-wrap:anywhere">'.e($r['expected']).'</code></p></details></article>';
 }
 echo '<a class="button" href="?p=vf-test-xml">Descargar XML local de pruebas</a><p class="muted">XML de diagnóstico con espacio de nombres propio, no un registro oficial ni un fichero validado por XSD AEAT. No contiene conectores de envío. La cadena experimental de simulaciones anterior permanece separada.</p></section><section><h2>Registros XML de ejemplo</h2><p>Dos altas F1 y una anulación con datos de prueba, IGIC y huellas encadenadas. No utiliza datos de clientes. La validación XSD se realiza por separado y no acredita aceptación fiscal.</p><a class="button" href="?p=vf-fixture-xml">Descargar lote XML de prueba — NO REMITIR</a></section>';
 render_vf_corrections();
 render_vf_qr();
}
