<?php
// Operational checklist: local capability checks, not a certificate of production readiness.
function readiness_rows():array{
 global $db,$dir;
 $checks=[];
 $add=function($label,$ok,$note)use(&$checks){$checks[]=[$label,$ok?'Disponible':'Revisar',$note];};
 $add('SQLite',q('PRAGMA quick_check')->fetchColumn()==='ok'&&!q('PRAGMA foreign_key_check')->fetch(),'Integridad local y claves foráneas.');
 $add('PHP XML',class_exists('DOMDocument'),'Analizador SOAP de laboratorio.');
 $add('PHP cURL',function_exists('curl_init'),'Necesario para las integraciones externas opcionales.');
 $add('PDF',pdf_available(),'Motor local; comprobar descarga real.');
 $add('Excel',is_file('/usr/lib/python3/dist-packages/openpyxl/__init__.py'),'Motor local; comprobar descarga real.');
 $add('QR de demostración',is_file('/usr/lib/python3/dist-packages/qrcode/__init__.py'),'No es un QR fiscal.');
 $add('Doble factor administrativo',mfa_info()['secret']!=='','Opcional; no se aplica al personal ni clientes.');
 $add('Análisis obligatorio',scanner_required()&&is_executable('/usr/bin/clamscan'),'No comprueba firmas ni funcionamiento efectivo.');
 $add('Cookie Secure',!empty(session_get_cookie_params()['secure']),'Verificar HTTPS y restricción de acceso directo.');
 $add('Sesiones dedicadas',session_save_path()===$dir.'/sessions','Compruebe permisos y caducidad.');
 return $checks;
}
function render_readiness():void{
 echo '<h1>Comprobaciones de instalación</h1><div class="message fiscal-warning">VERSIÓN PILOTO · SOLO DATOS FICTICIOS · EMISIÓN FISCAL BLOQUEADA</div><section><h2>Capacidades locales</h2><p class="muted">Diagnóstico de esta instancia, no prueba de funcionamiento de servicios externos ni auditoría de seguridad.</p>';
 table(['Componente','Estado','Observaciones'],readiness_rows());
 echo '</section><section><h2>Comprobaciones que debe realizar el operador</h2><p>Instalación, actualización y restauración en un contenedor dedicado; HTTPS y aislamiento de red; copias externas cifradas y restauración de prueba; ClamAV y sus firmas; autenticación y permisos; servicios Resend y OpenAI con credenciales autorizadas; cumplimiento de protección de datos. El diagnóstico no habilita ninguna función fiscal.</p></section>';
}
function render_help(bool $admin):void{
 echo '<h1>Ayuda y primeros pasos</h1><section><h2>Guías de utilización</h2><p>La aplicación es un piloto. Utilice datos ficticios. El despacho debe confirmar los procedimientos y permisos antes de utilizar información real.</p>';
 if($admin){
  echo '<h3>Administración</h3><p>Configure organización, profesionales, catálogo de servicios y disponibilidad. Cree clientes, expedientes y tareas. Active el portal de cada cliente y comparta únicamente las versiones documentales autorizadas. Compruebe los importes y permisos antes de guardar.</p><p><a href="?p=readiness">Comprobar instalación</a> · <a href="?p=security">Seguridad</a> · <a href="?p=mail">Comunicaciones</a></p><h3>Economía</h3><p>Los presupuestos, borradores económicos y cobros son registros internos. El laboratorio fiscal no emite facturas ni remite registros.</p>';
 }
 echo '<h3>Personal</h3><p>Utilice su cuenta individual. El profesional registra actuaciones y tareas asignadas; recepción gestiona citas de clientes existentes; dirección consulta indicadores agregados.</p><p><a href="?p=team">Acceso del personal</a></p><h3>Clientes</h3><p>Solicite una cita o acceda al portal privado con las credenciales facilitadas por el despacho. Desde el portal puede consultar expedientes, cambiar citas futuras, aportar documentación solicitada y revisar presupuestos. No comparta contraseñas.</p><p><a href="?p=booking">Reservas</a> · <a href="?p=portal">Portal privado</a></p></section>';
}
