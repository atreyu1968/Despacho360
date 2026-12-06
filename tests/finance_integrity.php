<?php
require __DIR__.'/../public/finance.php';
require __DIR__.'/../public/export.php';
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
foreach([
 [1,10000,'IGIC',700,1500,[10000,700,1500]],
 [3,5,'IVA',2100,0,[15,3,0]],
 [1,50,'IGIC',700,1500,[50,4,8]],
 [3,3333,'IGIC',700,1500,[9999,700,1500]],
 [1,100,'Sin impuesto',0,1500,[100,0,15]],
 [1000,100000000,'IVA',10000,10000,[100000000000,100000000000,100000000000]],
 [1,0,'IGIC',700,0,[0,0,0]]
] as [$n,$unit,$kind,$tax,$wh,$expected])verify(array_values(finance_line_amounts($n,$unit,$kind,$tax,$wh))===$expected,'integer amounts');
foreach([[0,100,'IGIC',700,0],[1001,100,'IGIC',700,0],[1,-1,'IGIC',700,0],[1,100000001,'IGIC',700,0],[1,100,'Otro',0,0],[1,100,'Sin impuesto',700,0],[1,100,'IVA',10001,0],[1,100,'IVA',0,-1]] as $args){
 $blocked=false;try{finance_line_amounts(...$args);}catch(RuntimeException $ex){$blocked=true;}verify($blocked,'invalid concept');
}
foreach(['0'=>0,'1,2'=>120,'10.01'=>1001,'1000000'=>100000000] as $input=>$expected)verify(finance_decimal((string)$input)===$expected,'decimal input');
foreach(['-1','1.001','1e3','1.000,00','1000000.01','NaN'] as $input){$blocked=false;try{finance_decimal($input);}catch(RuntimeException $ex){$blocked=true;}verify($blocked,'invalid decimal');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function q(string $sql,array $args=[]):PDOStatement{global $db;$s=$db->prepare($sql);$s->execute($args);return $s;}
function rows(string $sql,array $args=[]):array{return q($sql,$args)->fetchAll();}
function day(string $date):bool{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);return $d&&$d->format('Y-m-d')===$date;}
$db->exec('CREATE TABLE clients(id INTEGER PRIMARY KEY); CREATE TABLE cases(id INTEGER PRIMARY KEY);');
finance_schema();
q("INSERT INTO finance_docs(id,client_id,kind,status,created,customer_name) VALUES(1,1,'Borrador de factura','Registrado','2024-01-01','Cliente ficticio')");
foreach([[1,10000,'IGIC',700,1500],[3,3333,'IGIC',700,1500]] as [$n,$u,$kind,$t,$w]){
 $a=finance_line_amounts($n,$u,$kind,$t,$w);
 q("INSERT INTO finance_lines(doc_id,description,quantity,unit_cents,tax_kind,tax_bp,withholding_bp,base_cents,tax_cents,withholding_cents) VALUES(1,'Prueba',?,?,?,?,?,?,?,?)",[$n,$u,$kind,$t,$w,$a['base'],$a['tax'],$a['withholding']]);
}
foreach([1000,2000] as $amount)q("INSERT INTO finance_payments(doc_id,amount_cents,paid_on,method) VALUES(1,?,'2024-01-01','Otro')",[$amount]);
$t=finance_validate_document(1);
verify($t===['base'=>19999,'tax'=>1400,'withholding'=>3000,'total'=>18399,'paid'=>3000,'pending'=>15399],'totals');
verify($t===finance_totals(1),'read and validate match');
[, $data]=csv_data('finance');
verify(count($data)===1&&array_slice($data[0],5)===['199,99','14,00','30,00','183,99','30,00','153,99'],'export not multiplied by joins');
q('UPDATE finance_lines SET tax_cents=tax_cents+1 WHERE id=1');
$blocked=false;try{finance_validate_document(1);}catch(RuntimeException $ex){$blocked=true;}verify($blocked,'stored arithmetic mismatch');
q('UPDATE finance_lines SET tax_cents=tax_cents-1 WHERE id=1');
q("INSERT INTO finance_payments(doc_id,amount_cents,paid_on,method) VALUES(1,20000,'2024-01-01','Otro')");
$blocked=false;try{finance_validate_document(1);}catch(RuntimeException $ex){$blocked=true;}verify($blocked,'stored overpayment');
echo "OK: integer rounding, bounds, stored integrity and economic export aggregation.\n";
