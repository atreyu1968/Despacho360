<?php
require __DIR__.'/../public/vf_technical.php';
require __DIR__.'/../public/vf_xml.php';
require __DIR__.'/../public/vf_soap.php';
require __DIR__.'/../public/vf_review.php';
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
verify(str_contains(vf_soap_wrap(),'<s:Body><sfLR:RegFactuSistemaFacturacion'),'SOAP envelope');
foreach(['correct'=>'Correcto','mixed'=>'ParcialmenteCorrecto','rejected'=>'Incorrecto','duplicate'=>'ParcialmenteCorrecto','server'=>'Fallo servidor','client'=>'Fallo cliente o desconocido','timeout'=>'Sin respuesta'] as $scenario=>$state){
 $r=vf_soap_parse(vf_soap_response_fixture($scenario));
 verify($r['state']===$state,$scenario);
 verify($r['retry']===in_array($scenario,['server','timeout'],true),'retry '.$scenario);
}
$m=vf_soap_parse(vf_soap_response_fixture('mixed'));
verify(array_column($m['lines'],'status')===['Correcto','AceptadoConErrores','Incorrecto'],'individual outcomes');
verify($m['lines'][1]['operation']==='Alta'&&$m['lines'][2]['operation']==='Anulacion','operation matching');
$d=vf_soap_parse(vf_soap_response_fixture('duplicate'));
verify($d['lines'][0]['duplicate']==='Correcta'&&$d['lines'][0]['status']==='Incorrecto','duplicate reconciliation');
$correct=vf_soap_response_fixture('correct');
foreach(['<unexpected/>',str_replace('SIM-XML-000001','OTHER',$correct),str_replace('SIM-XML-000001','SIM-XML-000002',$correct),str_replace('<r:EstadoEnvio>Correcto','<r:EstadoEnvio>Incorrecto',$correct),str_replace('<r:RespuestaRegFactuSistemaFacturacion>','<r:RespuestaRegFactuSistemaFacturacion><r:EstadoEnvio>Correcto</r:EstadoEnvio>',$correct),'<!DOCTYPE foo [<!ENTITY x SYSTEM "file:///etc/passwd">]><foo>&x;</foo>'] as $bad){
 $rejected=false;try{vf_soap_parse($bad);}catch(RuntimeException $ex){$rejected=true;}
 verify($rejected,'unexpected response was accepted');
}
verify(array_column(vf_review_lines($m),'classification')===['Aceptado en simulación','Aceptado con incidencias','Rechazado'],'review mixed');
verify(vf_review_lines($d)[0]['classification']==='Contrastar duplicado','duplicate not automatically accepted');
verify(vf_review_lines(vf_soap_parse(''))===[],'timeout not reviewable');
echo "OK: SOAP fixture, response correlation, partial acceptance, duplicate, faults and malformed responses.\n";
