# Guía operativa de instalación y seguridad (piloto v0.16.0)

## 1. Instalación de prueba

Prepare un contenedor Ubuntu LXC dedicado en Proxmox, con conexión a Internet para APT y GitHub. No comparta el servicio PHP-FPM con otras aplicaciones. No utilice datos personales reales ni exponga todavía el portal públicamente.

Como root:
```bash
apt-get update
apt-get install -y git
git clone https://github.com/atreyu1968/Despacho360.git /tmp/despacho360-install
bash /tmp/despacho360-install/install.sh
```

Introduzca una contraseña administrativa larga, exclusiva y guárdela de forma segura. Abra el puerto 8080 desde la red privada. Compruebe el acceso, cree datos ficticios y verifique las funciones principales. El túnel Cloudflare debe configurarse y comprobarse separadamente, incluyendo HTTPS, cookies Secure y restricción del acceso directo.

## 2. Activar el doble factor de administración

1. Acceda con la contraseña administrativa.
2. En Administración → Seguridad, pulse Preparar clave de configuración e introduzca la contraseña.
3. En una aplicación autenticadora, añada manualmente una cuenta TOTP (SHA-1, seis dígitos, periodo de 30 segundos) con la clave temporal mostrada. No comparta ni fotografíe esa clave.
4. Introduzca un código válido y la contraseña para activar. Espere al siguiente código no utilizado antes de probar otro inicio de sesión.
5. Compruebe en una ventana privada que la contraseña por sí sola ya no permite entrar. Verifique también que las sesiones administrativas anteriores quedan revocadas.

La clave TOTP se conserva en SQLite y no está cifrada en reposo; por tanto las copias deben protegerse especialmente. Esta protección se aplica solo al administrador, no a las cuentas de personal y clientes. No es MFA resistente al phishing.

Si pierde el autenticador, el operador autorizado con acceso root al contenedor puede ejecutar:
```bash
sudo bash /opt/despacho360/reset-mfa.sh
```
Confirme escribiendo RESTABLECER. El procedimiento desactiva TOTP y revoca las sesiones administrativas. Configure inmediatamente un nuevo autenticador. Proteja el acceso root y revise la auditoría.

## 3. Activar análisis antivirus

```bash
sudo bash /opt/despacho360/enable-antivirus.sh
```

Instala ClamAV y el servicio de actualización de firmas. El script comprueba que el analizador puede procesar un archivo benigno antes de habilitar el modo obligatorio. Si falla, revise las firmas y los recursos del contenedor. ClamAV puede requerir memoria considerable y tardar en cargar las firmas; el análisis tiene un límite de tiempo. No se debe desactivar como solución a un fallo sin investigar la causa.

El modo obligatorio afecta a nuevas cargas, fotografías, logotipos y entregas de clientes; vuelve a analizar una entrega al aceptarla. Si el analizador detecta una amenaza o falla, se rechaza la operación. El estado se muestra en Administración → Seguridad. El archivo /etc/despacho360/scan-required controla la activación del modo obligatorio. Los archivos históricos no se analizan de forma retroactiva. No es un sistema de sanitización ni garantiza ausencia de malware. Verifique en un entorno desechable las firmas, el rechazo de un archivo de prueba oficial EICAR y el fallo cerrado con antivirus no disponible. Nunca use malware real.

## 4. Copias de seguridad

Copia manual:
```bash
sudo bash /opt/despacho360/backup.sh
```

Programación diaria a las 03:00 hora canaria:
```bash
sudo bash /opt/despacho360/enable-backup.sh
systemctl list-timers despacho360-backup.timer
journalctl -u despacho360-backup.service -n 30
```

Las copias quedan en /var/backups/despacho360. No hay borrado automático ni cifrado integrado. Supervise espacio disponible, traslade copias cifradas a almacenamiento independiente y establezca una política de retención. Las claves de IA y Resend, el hash de administrador y la configuración del servidor no están incluidos en SQLite; preserve o regenere estos elementos por separado de forma segura.

Pruebe la restauración en otro contenedor dedicado con datos ficticios; el script requiere confirmación RESTAURAR y desactiva las integraciones al terminar. No reanude el correo hasta revisar la cola. Compruebe el TOTP correspondiente a la copia restaurada; si no está disponible, utilice el procedimiento de recuperación desde consola.

## 5. Informes para Excel

En Economía → Informes de dirección, seleccione una exportación. Los CSV tienen codificación UTF-8 con BOM y separador punto y coma. En Excel utilice Datos → Desde texto/CSV y seleccione UTF-8 y delimitador punto y coma; configure NIF y teléfonos como texto. Proteja los archivos exportados. Las exportaciones económicas son registros internos, no libros contables ni facturas.

## 6. Validaciones pendientes antes de producción

- Instalación, actualización y restauración en Ubuntu/Proxmox reales.
- Pruebas completas de inicio de sesión TOTP, recuperación, rotación y revocación; prueba de antivirus con firmas vigentes y temporizador de copias.
- Revisión independiente de seguridad, protección de datos, permisos y HTTPS, y política de copias cifradas y conservación.
- Facturación fiscal y VERI*FACTU; los borradores existentes no son facturas válidas.
- Integraciones reales con credenciales autorizadas y manuales completos con capturas verificadas.

Este manual documenta una versión piloto. No certifica que los pasos hayan sido ejecutados en un servidor real.
