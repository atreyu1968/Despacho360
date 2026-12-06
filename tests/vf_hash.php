<?php
require __DIR__.'/../public/vf_technical.php';
foreach(vf_examples() as $r){
 if(!hash_equals($r['expected'],vf_hash($r['kind'],$r['fields'])))throw new RuntimeException($r['label'].' incorrecta');
 $trim=$r['fields'];foreach($trim as $k=>$v)$trim[$k]=' '.$v.' ';
 if(vf_hash($r['kind'],$trim)!==$r['expected'])throw new RuntimeException('Error de espacios');
}
$examples=vf_examples();
$changed=$examples[0]['fields'];$changed['ImporteTotal']='123.46';
if(vf_hash('alta',$changed)===$examples[0]['expected'])exit(1);
if(!str_contains(vf_example_xml(),'urn:despacho360:simulacion:huella:1'))exit(1);
echo "OK: tres vectores de huella AEAT, espacios y modificación de importes.\n";
