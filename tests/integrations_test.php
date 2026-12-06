<?php
require __DIR__.'/../public/mail.php';
require __DIR__.'/../public/assistant.php';
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
verify(mail_response_id(true,200,'{"id":"fixture-id"}')==='fixture-id','mail valid');
foreach([[false,200,'{"id":"fixture-id"}'],[true,429,'{"id":"fixture-id"}'],[true,200,'{"id":""}'],[true,200,'{"id":12}'],[true,200,'{"id":"\n"}'],[true,200,'null'],[true,200,'{'],[true,200,str_repeat('x',262145)]] as [$received,$http,$raw]){
 verify(mail_response_id($received,$http,$raw)===null,'mail invalid');
}
$message=['type'=>'message','role'=>'assistant','status'=>'completed','content'=>[['type'=>'output_text','text'=>'Borrador ficticio de prueba.']]];
$payload=['status'=>'completed','output'=>[$message]];
verify(assistant_parse_response(json_encode($payload))==='Borrador ficticio de prueba.','AI valid');
$refusal=$message;$refusal['content']=[['type'=>'refusal','refusal'=>'Prueba']];
$partial=$message;$partial['status']='incomplete';
$wrong=$message;$wrong['role']='user';
$long=$message;$long['content'][0]['text']=str_repeat('a',30001);
foreach(['null','{',json_encode(['status'=>'incomplete','output'=>[$message]]),json_encode(['status'=>'completed','output'=>[]]),json_encode(['status'=>'completed','output'=>[$refusal]]),json_encode(['status'=>'completed','output'=>[$partial]]),json_encode(['status'=>'completed','output'=>[$wrong]]),json_encode(['status'=>'completed','output'=>[$long]]),str_repeat('x',1048577)] as $raw){
 $rejected=false;try{assistant_parse_response($raw);}catch(RuntimeException $ex){$rejected=true;}
 verify($rejected,'AI invalid');
}
echo "OK: Resend and OpenAI response fixtures, malformed, incomplete and oversized responses rejected; no network.\n";
