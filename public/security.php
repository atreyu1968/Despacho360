<?php
// TOTP administrator authentication; no external QR-code service or secret transmission.
function security_schema():void{
 global $db;$db->exec("CREATE TABLE IF NOT EXISTS admin_mfa(id INTEGER PRIMARY KEY CHECK(id=1),secret TEXT NOT NULL DEFAULT '',last_step INTEGER NOT NULL DEFAULT -1,revision INTEGER NOT NULL DEFAULT 1); INSERT OR IGNORE INTO admin_mfa(id) VALUES(1);");
}
function mfa_info():array{return q('SELECT * FROM admin_mfa WHERE id=1')->fetch();}
function mfa_base32(string $bytes):string{
 $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';foreach(str_split($bytes) as $b)$bits.=str_pad(decbin(ord($b)),8,'0',STR_PAD_LEFT);
 $out='';foreach(str_split($bits,5) as $chunk)$out.=$alphabet[bindec(str_pad($chunk,5,'0'))];return $out;
}
function mfa_decode(string $secret):string{
 $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';
 foreach(str_split($secret) as $b){$i=strpos($alphabet,$b);if($i===false)throw new RuntimeException('Clave TOTP inválida.');$bits.=str_pad(decbin($i),5,'0',STR_PAD_LEFT);}
 $out='';foreach(str_split($bits,8) as $chunk)if(strlen($chunk)===8)$out.=chr(bindec($chunk));return $out;
}
function mfa_code(string $secret,int $step):string{
 $h=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),mfa_decode($secret),true);
 $offset=ord($h[19])&15;$n=unpack('N',substr($h,$offset,4))[1]&0x7fffffff;
 return str_pad((string)($n%1000000),6,'0',STR_PAD_LEFT);
}
function mfa_match(string $secret,string $code,int $last=-1,?int $now=null):?int{
 if(!preg_match('/^\d{6}$/D',$code))return null;
 $step=intdiv($now??time(),30);
 foreach([$step,$step-1,$step+1] as $i)if($i>$last&&$i>=0&&hash_equals(mfa_code($secret,$i),$code))return $i;
 return null;
}
function mfa_login(string $code):int{
 global $db;$db->exec('BEGIN IMMEDIATE');
 try{
  $r=mfa_info();if($r['secret']!==''){
   $step=mfa_match($r['secret'],$code,(int)$r['last_step']);
   if($step===null)throw new RuntimeException('Credenciales incorrectas o código de verificación ya utilizado.');
   q('UPDATE admin_mfa SET last_step=? WHERE id=1',[$step]);
  }
  $db->exec('COMMIT');return (int)$r['revision'];
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
}
function security_action(string $action):never{
 global $hash,$db;
 throttle('mfa-settings',10,900);
 if(!password_verify(req('password',1024),$hash))throw new RuntimeException('Contraseña incorrecta.');
 $db->exec('BEGIN IMMEDIATE');
 try{
  $r=mfa_info();
  if((int)$r['revision']!==(int)($_SESSION['mfa_revision']??1))throw new RuntimeException('Sesión revocada.');
  if($action==='mfa_prepare'){
   if($r['secret']!=='')throw new RuntimeException('Desactive el doble factor antes de configurar otro.');
   $_SESSION['mfa_pending']=['secret'=>mfa_base32(random_bytes(20)),'expires'=>time()+600];
  }elseif($action==='mfa_enable'){
   $p=$_SESSION['mfa_pending']??[];
   if($r['secret']!==''||($p['expires']??0)<time())throw new RuntimeException('Prepare una nueva clave.');
   $step=mfa_match($p['secret'],req('code',6));
   if($step===null)throw new RuntimeException('Código de verificación incorrecto.');
   q('UPDATE admin_mfa SET secret=?,last_step=?,revision=revision+1 WHERE id=1',[$p['secret'],$step]);unset($_SESSION['mfa_pending']);
  }elseif($action==='mfa_disable'){
   if($r['secret']===''||mfa_match($r['secret'],req('code',6),(int)$r['last_step'])===null)throw new RuntimeException('Código incorrecto o ya utilizado.');
   q("UPDATE admin_mfa SET secret='',last_step=-1,revision=revision+1 WHERE id=1");
  }else throw new RuntimeException('Operación no disponible.');
  audit($action,'security',1);$db->exec('COMMIT');
 }catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
 $_SESSION['mfa_revision']=(int)mfa_info()['revision'];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['notice']='Seguridad actualizada.';redirect('security');
}
function scanner_required():bool{return getenv('DESPACHO_SCAN_REQUIRED')==='1'||is_file('/etc/despacho360/scan-required');}
function scan_path(string $path):void{
 if(!scanner_required())return;
 if(!function_exists('proc_open')||!is_executable('/usr/bin/clamscan')||!is_executable('/usr/bin/timeout'))throw new RuntimeException('Antivirus no disponible. Carga bloqueada.');
 $p=proc_open(['/usr/bin/timeout','--kill-after=5s','45s','/usr/bin/clamscan','--no-summary','--infected','--alert-exceeds-max=yes','--',$path],[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('No se pudo iniciar el antivirus. Carga bloqueada.');
 $rc=proc_close($p);
 if($rc===1)throw new RuntimeException('Archivo rechazado por el antivirus.');
 if($rc!==0)throw new RuntimeException('No se pudo completar el análisis antivirus. Carga bloqueada.');
}
function scan_content(string $bytes):void{
 if(!scanner_required())return;
 $path=tempnam(sys_get_temp_dir(),'d360-scan-');if(!$path)throw new RuntimeException('No se pudo preparar el análisis.');
 try{if(!chmod($path,0600)||file_put_contents($path,$bytes)===false)throw new RuntimeException('No se pudo preparar el análisis.');scan_path($path);}
 finally{unlink($path);}
}
function render_security():void{
 $r=mfa_info();echo '<h1>Seguridad y protección de datos</h1><section><h2>Doble factor del administrador (TOTP)</h2><p>'.($r['secret']!==''?'Activado':'Desactivado').'</p><p class="muted">Use una aplicación autenticadora, con códigos de seis dígitos cada 30 segundos. No comparta la clave. En caso de pérdida, el operador del servidor puede restablecer el factor desde la consola.</p>';
 if($r['secret']===''){
  $p=$_SESSION['mfa_pending']??[];
  if(($p['expires']??0)>time()){
   echo '<p>Introduzca manualmente esta clave en su autenticador (TOTP, SHA-1, 6 dígitos, 30 segundos):</p><p><code>'.e($p['secret']).'</code></p>'.form('mfa_enable').field('password','Contraseña administrativa','password').field('code','Código de verificación').'<button>Activar doble factor</button></form>';
  }else echo form('mfa_prepare').field('password','Contraseña administrativa','password').'<button>Preparar clave de configuración</button></form>';
 }else echo form('mfa_disable').field('password','Contraseña administrativa','password').field('code','Código nuevo de verificación').'<button>Desactivar doble factor</button></form>';
 echo '</section><section><h2>Protección antivirus</h2><p>'.(scanner_required()?'Análisis obligatorio para nuevas cargas':'No activada: entorno de prueba').'</p><p class="muted">El modo obligatorio rechaza archivos detectados o cuando el análisis falla. No certifica ausencia de malware. Los archivos antiguos requieren revisión separada.</p></section><section><h2>Copias de seguridad</h2><p>El operador puede activar el temporizador diario con enable-backup.sh. Consulte el registro del servidor y mantenga copias externas cifradas.</p></section>';
}
