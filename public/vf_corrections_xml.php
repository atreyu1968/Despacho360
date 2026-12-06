<?php
// Fixed, independent fictional scenarios. Never read invoices, clients or certificates.
function vf_correction_scenarios():array{
 return [
 'difference'=>['label'=>'Rectificativa por diferencias','prefix'=>'SIM-DIF','records'=>[
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Servicio ficticio inicial'],
 ['number'=>'R01','type'=>'R1','rect'=>'I','base'=>-20000,'tax'=>-1400,'description'=>'Disminución ficticia de base','target'=>'01']]],
 'replacement'=>['label'=>'Rectificativa por sustitución','prefix'=>'SIM-SUS','records'=>[
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Servicio ficticio inicial'],
 ['number'=>'R01','type'=>'R1','rect'=>'S','base'=>80000,'tax'=>5600,'description'=>'Importe corregido ficticio','target'=>'01','prior_base'=>100000,'prior_tax'=>7000]]],
 'correction'=>['label'=>'Subsanación de alta aceptada','prefix'=>'SIM-SUB','records'=>[
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Servicio ficticio','external'=>'SIM-REF-ERRATA'],
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Servicio ficticio','external'=>'SIM-REF-CORREGIDA','sub'=>'S','rejected'=>'N']]],
 'rejected'=>['label'=>'Subsanación tras rechazo de alta inicial','prefix'=>'SIM-REC','records'=>[
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Servicio ficticio','external'=>'SIM-REF-ERRATA'],
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Servicio ficticio','external'=>'SIM-REF-CORREGIDA','sub'=>'S','rejected'=>'X']]]
 ,
 'cancel-rejected'=>['label'=>'Anulación tras rechazo previo','prefix'=>'SIM-ANR','records'=>[
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Alta ficticia aceptada'],
 ['number'=>'01','type'=>'Anulación','cancel'=>true],
 ['number'=>'01','type'=>'Anulación','cancel'=>true,'no_prior'=>'N','rejected'=>'S']]],
 'cancel-absent'=>['label'=>'Anulación sin registro previo en AEAT','prefix'=>'SIM-ANA','records'=>[
 ['number'=>'01','type'=>'F1','base'=>100000,'tax'=>7000,'description'=>'Alta ficticia rechazada'],
 ['number'=>'01','type'=>'Anulación','cancel'=>true,'no_prior'=>'S','rejected'=>'N']]]
 ];
}
function vf_correction_amount(int $c):string{
 return ($c<0?'-':'').intdiv(abs($c),100).'.'.str_pad((string)(abs($c)%100),2,'0',STR_PAD_LEFT);
}
function vf_correction_fixture(string $scenario):string{
 $s=vf_correction_scenarios()[$scenario]??null;
 if(!$s)throw new InvalidArgumentException('Escenario no disponible.');
 $ns='https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/';
 $issuer='89890001K';$name='EMISOR DE PRUEBA SIN EFECTOS FISCALES';
 $xml='<?xml version="1.0" encoding="UTF-8"?>'."\n<!-- SIMULACION LOCAL. NO REMITIR. ESCENARIO INDEPENDIENTE. -->\n";
 $xml.='<sfLR:RegFactuSistemaFacturacion xmlns:sfLR="'.$ns.'SuministroLR.xsd" xmlns:sf="'.$ns.'SuministroInformacion.xsd"><sfLR:Cabecera><sf:ObligadoEmision>'.vf_xml_values(['NombreRazon'=>$name,'NIF'=>$issuer]).'</sf:ObligadoEmision></sfLR:Cabecera>';
 $previous=null;
 foreach($s['records'] as $i=>$r){
  $number=$s['prefix'].'-'.$r['number'];
  $date=isset($r['rect'])?'02-01-2024':'01-01-2024';
  $timestamp=sprintf('2024-01-%02dT10:00:00+00:00',$i+1);
  $id=['IDEmisorFactura'=>$issuer,'NumSerieFactura'=>$number,'FechaExpedicionFactura'=>$date];
  if(!empty($r['cancel'])){
   $cancelId=['IDEmisorFacturaAnulada'=>$issuer,'NumSerieFacturaAnulada'=>$number,'FechaExpedicionFacturaAnulada'=>$date];
   $xml.='<sfLR:RegistroFactura><sf:RegistroAnulacion>'.vf_xml_value('IDVersion','1.0').'<sf:IDFactura>'.vf_xml_values($cancelId).'</sf:IDFactura>';
   if(isset($r['no_prior']))$xml.=vf_xml_values(['SinRegistroPrevio'=>$r['no_prior'],'RechazoPrevio'=>$r['rejected']]);
   $xml.='<sf:Encadenamiento><sf:RegistroAnterior>'.vf_xml_values($previous).'</sf:RegistroAnterior></sf:Encadenamiento>';
   $xml.='<sf:SistemaInformatico>'.vf_xml_values(['NombreRazon'=>'PRODUCTOR FICTICIO DE PRUEBA','NIF'=>$issuer,'NombreSistemaInformatico'=>'Despacho360 laboratorio','IdSistemaInformatico'=>'D3','Version'=>'1.0.0-RC1-SIM','NumeroInstalacion'=>'SIM-'.$scenario,'TipoUsoPosibleSoloVerifactu'=>'S','TipoUsoPosibleMultiOT'=>'N','IndicadorMultiplesOT'=>'N']).'</sf:SistemaInformatico>';
   $hash=vf_hash('anulacion',$cancelId+['Huella'=>$previous['Huella'],'FechaHoraHusoGenRegistro'=>$timestamp]);
   $xml.=vf_xml_values(['FechaHoraHusoGenRegistro'=>$timestamp,'TipoHuella'=>'01','Huella'=>$hash]).'</sf:RegistroAnulacion></sfLR:RegistroFactura>';
   $previous=$id+['Huella'=>$hash];continue;
  }
  $xml.='<sfLR:RegistroFactura><sf:RegistroAlta>'.vf_xml_value('IDVersion','1.0').'<sf:IDFactura>'.vf_xml_values($id).'</sf:IDFactura>';
  if(isset($r['external']))$xml.=vf_xml_value('RefExterna',$r['external']);
  $xml.=vf_xml_value('NombreRazonEmisor',$name);
  if(isset($r['sub']))$xml.=vf_xml_values(['Subsanacion'=>$r['sub'],'RechazoPrevio'=>$r['rejected']]);
  $xml.=vf_xml_value('TipoFactura',$r['type']);
  if(isset($r['rect'])){
   $xml.=vf_xml_value('TipoRectificativa',$r['rect']);
   $xml.='<sf:FacturasRectificadas><sf:IDFacturaRectificada>'.vf_xml_values(['IDEmisorFactura'=>$issuer,'NumSerieFactura'=>$s['prefix'].'-'.$r['target'],'FechaExpedicionFactura'=>'01-01-2024']).'</sf:IDFacturaRectificada></sf:FacturasRectificadas>';
   if($r['rect']==='S')$xml.='<sf:ImporteRectificacion>'.vf_xml_values(['BaseRectificada'=>vf_correction_amount($r['prior_base']),'CuotaRectificada'=>vf_correction_amount($r['prior_tax'])]).'</sf:ImporteRectificacion>';
   $xml.=vf_xml_value('FechaOperacion','01-01-2024');
  }
  $xml.=vf_xml_value('DescripcionOperacion',$r['description']);
  $xml.='<sf:Destinatarios><sf:IDDestinatario>'.vf_xml_values(['NombreRazon'=>'DESTINATARIO FICTICIO DE PRUEBA','NIF'=>'00000000T']).'</sf:IDDestinatario></sf:Destinatarios>';
  $base=vf_correction_amount($r['base']);$tax=vf_correction_amount($r['tax']);$total=vf_correction_amount($r['base']+$r['tax']);
  $xml.='<sf:Desglose><sf:DetalleDesglose>'.vf_xml_values(['Impuesto'=>'03','CalificacionOperacion'=>'S1','TipoImpositivo'=>'7.00','BaseImponibleOimporteNoSujeto'=>$base,'CuotaRepercutida'=>$tax]).'</sf:DetalleDesglose></sf:Desglose>'.vf_xml_values(['CuotaTotal'=>$tax,'ImporteTotal'=>$total]);
  $xml.='<sf:Encadenamiento>'.($previous===null?vf_xml_value('PrimerRegistro','S'):'<sf:RegistroAnterior>'.vf_xml_values($previous).'</sf:RegistroAnterior>').'</sf:Encadenamiento>';
  $xml.='<sf:SistemaInformatico>'.vf_xml_values(['NombreRazon'=>'PRODUCTOR FICTICIO DE PRUEBA','NIF'=>$issuer,'NombreSistemaInformatico'=>'Despacho360 laboratorio','IdSistemaInformatico'=>'D3','Version'=>'1.0.0-RC1-SIM','NumeroInstalacion'=>'SIM-'.$scenario,'TipoUsoPosibleSoloVerifactu'=>'S','TipoUsoPosibleMultiOT'=>'N','IndicadorMultiplesOT'=>'N']).'</sf:SistemaInformatico>';
  $hash=vf_hash('alta',$id+['TipoFactura'=>$r['type'],'CuotaTotal'=>$tax,'ImporteTotal'=>$total,'Huella'=>$previous['Huella']??'','FechaHoraHusoGenRegistro'=>$timestamp]);
  $xml.=vf_xml_values(['FechaHoraHusoGenRegistro'=>$timestamp,'TipoHuella'=>'01','Huella'=>$hash]).'</sf:RegistroAlta></sfLR:RegistroFactura>';
  $previous=$id+['Huella'=>$hash];
 }
 return $xml.'</sfLR:RegFactuSistemaFacturacion>';
}
function vf_correction_download(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 $scenario=is_string($_GET['scenario']??null)?$_GET['scenario']:'';
 if(!isset(vf_correction_scenarios()[$scenario])){http_response_code(400);exit('Escenario no disponible.');}
 audit('vf_correction_xml','fiscal_test');
 header('Content-Type: application/xml; charset=UTF-8');
 header('Content-Disposition: attachment; filename="SIM-NO-REMITIR-'.$scenario.'.xml"');
 echo vf_correction_fixture($scenario);exit;
}
function render_vf_corrections():void{
 echo '<section><h2>Rectificaciones y subsanaciones · ejemplos XML</h2><p class="muted">Seis escenarios independientes con IGIC del 7 %, datos ficticios y encadenamiento propio. Los estados de aceptación y rechazo son hipótesis, no respuestas reales. No se modifican facturas ni registros económicos. NO REMITIR.</p>';
 foreach(vf_correction_scenarios() as $key=>$s){
  echo '<article class="record"><h3>'.e($s['label']).'</h3>';
  table(['Referencia','Tipo','Base','Cuota','Total'],array_map(fn($r)=>[$s['prefix'].'-'.$r['number'],$r['type'].(isset($r['rect'])?' / '.$r['rect']:''),isset($r['base'])?finance_money($r['base']):'—',isset($r['tax'])?finance_money($r['tax']):'—',isset($r['base'])?finance_money($r['base']+$r['tax']):'—'],$s['records']));
  echo '<a class="button" href="?p=vf-correction-xml&amp;scenario='.e($key).'">Descargar XML de laboratorio</a></article>';
 }
 echo '</section>';
}
