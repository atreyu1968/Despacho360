<?php
// SOAP 1.1 laboratory adapter. No network transport or certificate loading.
function vf_soap_ns():array{
 $base='https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/';
 return ['s'=>'http://schemas.xmlsoap.org/soap/envelope/','r'=>$base.'RespuestaSuministro.xsd','i'=>$base.'SuministroInformacion.xsd'];
}
function vf_soap_wrap():string{
 $xml=vf_xml_fixture();$start=strpos($xml,'<sfLR:RegFactuSistemaFacturacion');
 if($start===false)throw new RuntimeException('Lote de prueba no disponible.');
 return '<?xml version="1.0" encoding="UTF-8"?>'."\n<!-- SIMULACION LOCAL. NO REMITIR. -->\n".'<s:Envelope xmlns:s="'.vf_soap_ns()['s'].'"><s:Body>'.substr($xml,$start).'</s:Body></s:Envelope>';
}
function vf_soap_expected():array{
 return [
 ['issuer'=>'89890001K','number'=>'SIM-XML-000001','date'=>'01-01-2024','operation'=>'Alta'],
 ['issuer'=>'89890001K','number'=>'SIM-XML-000002','date'=>'01-01-2024','operation'=>'Alta'],
 ['issuer'=>'89890001K','number'=>'SIM-XML-000002','date'=>'01-01-2024','operation'=>'Anulacion']
 ];
}
function vf_soap_response_fixture(string $scenario):string{
 if(!in_array($scenario,['correct','mixed','rejected','duplicate','server','client','timeout','invalid'],true))throw new RuntimeException('Escenario no válido.');
 if($scenario==='timeout')return '';
 if($scenario==='invalid')return '<unexpected/>';
 $n=vf_soap_ns();$xml='<?xml version="1.0" encoding="UTF-8"?>'.'<s:Envelope xmlns:s="'.$n['s'].'" xmlns:r="'.$n['r'].'" xmlns:i="'.$n['i'].'"><s:Body>';
 if(in_array($scenario,['server','client'],true))return $xml.'<s:Fault><faultcode>s:'.($scenario==='server'?'Server':'Client').'</faultcode><faultstring>Fallo sintético de laboratorio</faultstring></s:Fault></s:Body></s:Envelope>';
 $states=match($scenario){'correct'=>['Correcto','Correcto','Correcto'],'mixed'=>['Correcto','AceptadoConErrores','Incorrecto'],'rejected'=>['Incorrecto','Incorrecto','Incorrecto'],default=>['Incorrecto','Correcto','Correcto']};
 $global=$scenario==='correct'?'Correcto':($scenario==='rejected'?'Incorrecto':'ParcialmenteCorrecto');
 $xml.='<r:RespuestaRegFactuSistemaFacturacion>'.($scenario==='rejected'?'':'<r:CSV>SIM-CSV-00000001</r:CSV>').'<r:Cabecera><i:ObligadoEmision><i:NombreRazon>EMISOR DE PRUEBA</i:NombreRazon><i:NIF>89890001K</i:NIF></i:ObligadoEmision></r:Cabecera><r:TiempoEsperaEnvio>60</r:TiempoEsperaEnvio><r:EstadoEnvio>'.$global.'</r:EstadoEnvio>';
 foreach(vf_soap_expected() as $j=>$id){
  $xml.='<r:RespuestaLinea><r:IDFactura><i:IDEmisorFactura>'.$id['issuer'].'</i:IDEmisorFactura><i:NumSerieFactura>'.$id['number'].'</i:NumSerieFactura><i:FechaExpedicionFactura>'.$id['date'].'</i:FechaExpedicionFactura></r:IDFactura><r:Operacion><i:TipoOperacion>'.$id['operation'].'</i:TipoOperacion></r:Operacion><r:EstadoRegistro>'.$states[$j].'</r:EstadoRegistro>';
  if($states[$j]!=='Correcto')$xml.='<r:CodigoErrorRegistro>'.($scenario==='duplicate'?'3000':'99999').'</r:CodigoErrorRegistro><r:DescripcionErrorRegistro>Incidencia exclusivamente simulada</r:DescripcionErrorRegistro>';
  if($scenario==='duplicate'&&$j===0)$xml.='<r:RegistroDuplicado><i:IdPeticionRegistroDuplicado>SIM-PREVIO</i:IdPeticionRegistroDuplicado><i:EstadoRegistroDuplicado>Correcta</i:EstadoRegistroDuplicado></r:RegistroDuplicado>';
  $xml.='</r:RespuestaLinea>';
 }
 return $xml.'</r:RespuestaRegFactuSistemaFacturacion></s:Body></s:Envelope>';
}
function vf_soap_parse(string $raw):array{
 if($raw==='')return ['state'=>'Sin respuesta','retry'=>true,'wait'=>60,'csv'=>'','lines'=>[]];
 if(strlen($raw)>1048576||preg_match('/<!DOCTYPE|<!ENTITY/i',$raw))throw new RuntimeException('Respuesta XML bloqueada.');
 if(!class_exists('DOMDocument'))throw new RuntimeException('Falta la extensión PHP XML.');
 $doc=new DOMDocument();
 if(!@$doc->loadXML($raw,LIBXML_NONET)||$doc->doctype)throw new RuntimeException('XML de respuesta no válido.');
 $xp=new DOMXPath($doc);foreach(vf_soap_ns() as $p=>$uri)$xp->registerNamespace($p,$uri);
 $get=function(string $path,?DOMNode $context=null)use($xp):string{
  $nodes=$xp->query($path,$context);if($nodes===false||$nodes->length>1)throw new RuntimeException('Campo ambiguo en respuesta.');
  return $nodes->length?trim($nodes->item(0)->textContent):'';
 };
 $body=$xp->query('/s:Envelope/s:Body');
 if($body->length!==1||$xp->query('*',$body->item(0))->length!==1)throw new RuntimeException('Sobre SOAP inesperado.');
 $fault=$xp->query('/s:Envelope/s:Body/s:Fault');
 if($fault->length===1){
  $code=$get('faultcode',$fault->item(0));$retry=str_ends_with($code,':Server');
  return ['state'=>$retry?'Fallo servidor':'Fallo cliente o desconocido','retry'=>$retry,'wait'=>60,'csv'=>'','lines'=>[],'fault'=>substr($get('faultstring',$fault->item(0)),0,500)];
 }
 $response=$xp->query('/s:Envelope/s:Body/r:RespuestaRegFactuSistemaFacturacion');
 if($response->length!==1)throw new RuntimeException('Respuesta de suministro inesperada.');
 $root=$response->item(0);$global=$get('r:EstadoEnvio',$root);$wait=$get('r:TiempoEsperaEnvio',$root);$csv=$get('r:CSV',$root);
 if(!in_array($global,['Correcto','ParcialmenteCorrecto','Incorrecto'],true)||!preg_match('/^\d{1,5}$/D',$wait))throw new RuntimeException('Estado o tiempo de espera inválido.');
 if(strlen($csv)>60)throw new RuntimeException('CSV inválido.');
 $expected=vf_soap_expected();$matched=[];$lines=[];
 foreach($xp->query('r:RespuestaLinea',$root) as $line){
  $id=['issuer'=>$get('r:IDFactura/i:IDEmisorFactura',$line),'number'=>$get('r:IDFactura/i:NumSerieFactura',$line),'date'=>$get('r:IDFactura/i:FechaExpedicionFactura',$line),'operation'=>$get('r:Operacion/i:TipoOperacion',$line)];
  $index=array_search($id,$expected,true);
  if($index===false||isset($matched[$index]))throw new RuntimeException('Respuesta no corresponde unívocamente al lote.');
  $matched[$index]=true;
  $status=$get('r:EstadoRegistro',$line);$duplicate=$get('r:RegistroDuplicado/i:EstadoRegistroDuplicado',$line);
  if(!in_array($status,['Correcto','AceptadoConErrores','Incorrecto'],true)||($duplicate!==''&&(!in_array($duplicate,['Correcta','AceptadaConErrores','Anulada'],true)||$status!=='Incorrecto')))throw new RuntimeException('Estado de registro desconocido.');
  $lines[$index]=$id+['status'=>$status,'error'=>substr($get('r:CodigoErrorRegistro',$line),0,20),'description'=>substr($get('r:DescripcionErrorRegistro',$line),0,500),'duplicate'=>$duplicate,'duplicate_request'=>substr($get('r:RegistroDuplicado/i:IdPeticionRegistroDuplicado',$line),0,60)];
 }
 if(count($lines)!==count($expected))throw new RuntimeException('Respuesta incompleta.');
 ksort($lines);$states=array_column($lines,'status');
 $computed=count(array_filter($states,fn($x)=>$x==='Correcto'))===count($states)?'Correcto':(count(array_filter($states,fn($x)=>$x==='Incorrecto'))===count($states)?'Incorrecto':'ParcialmenteCorrecto');
 if($computed!==$global||($global!=='Incorrecto'&&$csv===''))throw new RuntimeException('Resultado global incoherente.');
 return ['state'=>$global,'retry'=>false,'wait'=>(int)$wait,'csv'=>$csv,'lines'=>array_values($lines)];
}
