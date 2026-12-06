<?php
// Synthetic fixtures only, never populated from customer records or transmitted.
function vf_xml_value(string $tag,string $value):string{
 return '<sf:'.$tag.'>'.htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8').'</sf:'.$tag.'>';
}
function vf_xml_values(array $fields):string{
 $xml='';foreach($fields as $tag=>$value)$xml.=vf_xml_value($tag,$value);return $xml;
}
function vf_xml_fixture():string{
 $namespace='https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/';
 $issuer='89890001K';$date='01-01-2024';
 $name='EMISOR DE PRUEBA SIN EFECTOS FISCALES';
 $xml='<?xml version="1.0" encoding="UTF-8"?>'."\n<!-- SIMULACION LOCAL. NO REMITIR. -->\n";
 $xml.='<sfLR:RegFactuSistemaFacturacion xmlns:sfLR="'.$namespace.'SuministroLR.xsd" xmlns:sf="'.$namespace.'SuministroInformacion.xsd">';
 $xml.='<sfLR:Cabecera><sf:ObligadoEmision>'.vf_xml_values(['NombreRazon'=>$name,'NIF'=>$issuer]).'</sf:ObligadoEmision></sfLR:Cabecera>';
 $previous=null;
 foreach([['alta','SIM-XML-000001','2024-01-01T10:00:00+00:00'],['alta','SIM-XML-000002','2024-01-01T10:00:01+00:00'],['anulacion','SIM-XML-000002','2024-01-01T10:00:02+00:00']] as [$kind,$number,$timestamp]){
  $alta=$kind==='alta';$suffix=$alta?'':'Anulada';
  $id=['IDEmisorFactura'.$suffix=>$issuer,'NumSerieFactura'.$suffix=>$number,'FechaExpedicionFactura'.$suffix=>$date];
  $tag=$alta?'RegistroAlta':'RegistroAnulacion';
  $xml.='<sfLR:RegistroFactura><sf:'.$tag.'>'.vf_xml_value('IDVersion','1.0').'<sf:IDFactura>'.vf_xml_values($id).'</sf:IDFactura>';
  $hashFields=$id;
  if($alta){
   $xml.=vf_xml_values(['NombreRazonEmisor'=>$name,'TipoFactura'=>'F1','DescripcionOperacion'=>'Servicio profesional ficticio de prueba']);
   $xml.='<sf:Destinatarios><sf:IDDestinatario>'.vf_xml_values(['NombreRazon'=>'DESTINATARIO FICTICIO DE PRUEBA','NIF'=>'00000000T']).'</sf:IDDestinatario></sf:Destinatarios>';
   $xml.='<sf:Desglose><sf:DetalleDesglose>'.vf_xml_values(['Impuesto'=>'03','CalificacionOperacion'=>'S1','TipoImpositivo'=>'7.00','BaseImponibleOimporteNoSujeto'=>'100.00','CuotaRepercutida'=>'7.00']).'</sf:DetalleDesglose></sf:Desglose>';
   $xml.=vf_xml_values(['CuotaTotal'=>'7.00','ImporteTotal'=>'107.00']);
   $hashFields+=['TipoFactura'=>'F1','CuotaTotal'=>'7.00','ImporteTotal'=>'107.00'];
  }
  $xml.='<sf:Encadenamiento>';
  $xml.=$previous===null?vf_xml_value('PrimerRegistro','S'):'<sf:RegistroAnterior>'.vf_xml_values($previous).'</sf:RegistroAnterior>';
  $xml.='</sf:Encadenamiento><sf:SistemaInformatico>'.vf_xml_values(['NombreRazon'=>'PRODUCTOR FICTICIO DE PRUEBA','NIF'=>$issuer,'NombreSistemaInformatico'=>'Despacho360 laboratorio','IdSistemaInformatico'=>'D3','Version'=>'0.23.0-SIM','NumeroInstalacion'=>'SIM-001','TipoUsoPosibleSoloVerifactu'=>'S','TipoUsoPosibleMultiOT'=>'N','IndicadorMultiplesOT'=>'N']).'</sf:SistemaInformatico>';
  $hashFields+=['Huella'=>$previous['Huella']??'','FechaHoraHusoGenRegistro'=>$timestamp];
  $hash=vf_hash($kind,$hashFields);
  $xml.=vf_xml_values(['FechaHoraHusoGenRegistro'=>$timestamp,'TipoHuella'=>'01','Huella'=>$hash]).'</sf:'.$tag.'></sfLR:RegistroFactura>';
  $previous=['IDEmisorFactura'=>$issuer,'NumSerieFactura'=>$number,'FechaExpedicionFactura'=>$date,'Huella'=>$hash];
 }
 return $xml.'</sfLR:RegFactuSistemaFacturacion>';
}
function vf_fixture_download(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 audit('vf_fixture_xml','fiscal_test');
 header('Content-Type: application/xml; charset=UTF-8');
 header('Content-Disposition: attachment; filename="SIM-NO-REMITIR-registros.xml"');
 echo vf_xml_fixture();exit;
}
