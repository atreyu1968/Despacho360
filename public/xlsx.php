<?php
function xlsx_data(string $kind):array{
 [$columns,$data]=csv_data($kind);
 $numeric=match($kind){'finance'=>[5,6,7,8,9,10],'contracts'=>[5],'margin'=>[2,3,4,5,6],default=>[]};
 $money=array_values(array_filter($numeric,fn($i)=>!($kind==='margin'&&$i===3)));
 $rows=[];
 foreach($data as $r){
  $r=array_values($r);
  foreach($numeric as $i){
   if($r[$i]===''||$r[$i]===null)continue;
   if($kind==='margin'&&$i===3){$r[$i]=(int)$r[$i];continue;}
   $v=(string)$r[$i];
   if($kind==='margin')$v=str_replace(['.',' €'],['',''],$v);
   if(preg_match('/^-?\d+,\d{2}$/D',$v))$r[$i]=(float)str_replace(',','.',$v);
  }
  $rows[]=$r;
 }
 return ['columns'=>$columns,'rows'=>$rows,'numeric'=>$numeric,'money'=>$money];
}
function export_xlsx(bool $admin):never{
 if(!$admin){http_response_code(403);exit('Acceso restringido.');}
 $kind=is_string($_GET['kind']??null)?$_GET['kind']:'';
 if(!isset(csv_exports()[$kind])){http_response_code(404);exit('Informe no disponible.');}
 if(!is_file('/usr/lib/python3/dist-packages/openpyxl/__init__.py')||!function_exists('proc_open')||!is_executable('/usr/bin/timeout')){http_response_code(503);exit('Motor Excel no instalado. Ejecute enable-xlsx.sh.');}
 $data=xlsx_data($kind);
 if(count($data['rows'])>10000){http_response_code(413);exit('Informe superior a 10.000 registros. Utilice CSV.');}
 $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
 if(strlen($json)>8388608){http_response_code(413);exit('Informe demasiado extenso.');}
 $proc=proc_open(['/usr/bin/timeout','--kill-after=3s','30s','/usr/bin/python3',dirname(__DIR__).'/ops/render_xlsx.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
 if(!is_resource($proc)){http_response_code(503);exit('No se pudo iniciar Excel.');}
 $n=0;while($n<strlen($json)){$written=fwrite($pipes[0],substr($json,$n));if(!$written)break;$n+=$written;}
 fclose($pipes[0]);$result=stream_get_contents($pipes[1],16777217);fclose($pipes[1]);$rc=proc_close($proc);
 if($rc!==0||$n!==strlen($json)||!is_string($result)||strlen($result)>16777216||!str_starts_with($result,"PK\x03\x04")){http_response_code(503);exit('No se pudo generar el archivo Excel.');}
 audit('xlsx_export',$kind);
 header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="despacho360-'.$kind.'-'.date('Y-m-d').'.xlsx"');header('Content-Length: '.strlen($result));echo $result;exit;
}
