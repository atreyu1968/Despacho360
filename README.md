# Despacho360 · 1.0.0-rc.2 (piloto)

Sistema propio de gestión de despachos profesionales. Interfaz en castellano, adaptable a móviles y con zona horaria Atlantic/Canary.

## Funciones disponibles (1.0.0-rc.2)

- CRM: fichas de clientes, contactos, interacciones, expedientes y archivo documental con versiones.
- Agenda gráfica diaria, semanal y mensual, disponibilidad individual, bloqueos, reservas públicas y reprogramación.
- Personal: perfiles Profesional, Recepción y Dirección con permisos fijos, fotografías y registro de actuaciones.
- Portal privado: citas, expedientes, documentos compartidos, entregas para revisión y decisiones sobre presupuestos.
- Presupuestos, borradores económicos, cobros internos, contratos e igualas, margen estimado e informes CSV, XLSX y PDF.
- Resend opcional y asistente IA opcional (modo sin API o OpenAI), con configuración administrativa.
- Identidad corporativa, tareas, plantillas reutilizables, auditoría, TOTP administrativo opcional, copias y antivirus opcional.
- Laboratorio fiscal: simulaciones IGIC/IVA, rectificaciones, vectores de huella, XML sintético validado estructuralmente, cola SOAP simulada y PDF con QR no tributario. **No emite facturas fiscales ni transmite registros a AEAT.**
- Ayuda integrada y diagnóstico de instalación.

## Instalación piloto en Ubuntu LTS

En un contenedor Ubuntu dedicado con acceso a Internet, como root:

```bash
apt-get update
apt-get install -y git
git clone https://github.com/atreyu1968/Despacho360.git /tmp/despacho360-install
bash /tmp/despacho360-install/install.sh
```

El instalador solicita una contraseña y configura Nginx en el puerto 8080, PHP-FPM y SQLite. Acceder a http://IP_DEL_CONTENEDOR:8080/ desde una red privada. Portal de reservas: /?p=booking. Los datos se guardan fuera del directorio web en /var/lib/despacho360. No hay contraseña predeterminada.

## Actualización

```bash
sudo bash /opt/despacho360/update.sh
```

Se realiza una copia consistente de SQLite en /var/backups/despacho360 y se actualiza mediante avance rápido de Git. Conserve copias fuera del contenedor. No se actualizan automáticamente configuraciones de servidor.

## Prueba local

Con PHP 8.1+ y pdo_sqlite, y Python 3:

```bash
php -l public/index.php
python3 tests/smoke.py
```

La prueba crea una base temporal e inicia el servidor local de PHP; no utiliza datos reales.

## Primer recorrido

1. Crear profesional, cliente y servicio desde el menú.
2. Registrar una cita interna.
3. Abrir el portal de reservas en una ventana privada y solicitar otra cita.
4. Confirmar o cancelar la solicitud desde la agenda.
5. Abrir un expediente y cambiar su estado.

## Alcance actual y límites

Piloto de un único despacho con administrador y cuentas individuales de personal y clientes. PHP sin framework y SQLite. No es apto todavía para datos personales reales ni exposición pública. No hay base de datos multiempresa compartida, editor de permisos arbitrarios, MFA para personal/clientes ni integración de calendarios externos. Facturación fiscal y B2B pendientes; el laboratorio no sustituye un sistema de facturación conforme.

La instalación nueva incluye los motores PDF, QR y XLSX, pero no activa ClamAV, Resend, IA ni copias programadas automáticamente. Se requiere revisión independiente de seguridad, HTTPS y cookies Secure, privacidad y retención, gestión de credenciales, copias externas cifradas y prueba real de las integraciones. Consulte el diagnóstico administrativo y las guías. El instalador no configura un túnel Cloudflare ni habilita HTTPS por sí solo.

## Documentación de usuario

- [Manual de administración](docs/manual-administracion.md)
- [Manual del personal](docs/manual-personal.md)
- [Manual del cliente](docs/manual-cliente.md)
- [Guía operativa de instalación y seguridad](docs/guia-operativa-seguridad.md)
- [Galería de capturas reales](docs/capturas/)
- [Hoja de ruta fiscal](docs/hoja-ruta-facturacion-fiscal.md)

## Historial de desarrollo

Los apartados siguientes son notas históricas por versión. Sus limitaciones y resultados pendientes corresponden al momento de cada entrega; consulte las notas más recientes y GitHub Actions para el estado actual.

## Galería de pantallas reales

Las capturas de esta galería se generan automáticamente con Chromium y Playwright, utilizando exclusivamente datos ficticios y una base de datos temporal. Se actualizan al modificar la interfaz y también se pueden regenerar desde [GitHub Actions](https://github.com/atreyu1968/Despacho360/actions/workflows/capturas.yml).

| Pantalla | Captura |
| --- | --- |
| Acceso | [Ver PNG](docs/capturas/01-acceso.png) |
| Panel de control | [Ver PNG](docs/capturas/02-panel.png) |
| Clientes | [Ver PNG](docs/capturas/03-clientes.png) |
| Profesionales | [Ver PNG](docs/capturas/04-profesionales.png) |
| Servicios | [Ver PNG](docs/capturas/05-servicios.png) |
| Agenda | [Ver PNG](docs/capturas/06-agenda.png) |
| Expedientes | [Ver PNG](docs/capturas/07-expedientes.png) |
| Auditoría | [Ver PNG](docs/capturas/08-auditoria.png) |
| Reserva pública | [Ver PNG](docs/capturas/09-reserva-publica.png) |
| Reserva móvil | [Ver PNG](docs/capturas/10-reserva-movil.png) |

**Nota:** los PNG aparecerán después de la primera ejecución correcta del flujo de trabajo. Hasta entonces los enlaces de la galería pueden no estar disponibles.

### Regeneración local

Con PHP CLI, PDO SQLite y Python:

```bash
python3 -m pip install playwright
python3 -m playwright install chromium
python3 tests/capture_screens.py
```

Cada nueva pantalla o modificación sustancial de la interfaz deberá acompañarse de una captura real actualizada en `docs/capturas/`. No utilizar datos personales reales, credenciales ni montajes gráficos como evidencia de funcionamiento.

### Estética v0.2.0

Diseño propio inspirado en las pantallas públicas de [SuDespacho.net](https://www.sudespacho.net/funcionalidades/agenda): grafito, azul, ámbar, fondos grises, tablas compactas y colores por profesional. No se reutiliza su código ni sus logotipos.

- [Calendario diario](docs/capturas/11-calendario-day.png)
- [Calendario semanal](docs/capturas/11-calendario-week.png)
- [Calendario mensual](docs/capturas/11-calendario-month.png)

## Disponibilidad v0.3.0

Cada profesional comienza con un horario de lunes a viernes de 09:00 a 17:00. El administrador puede configurar dos franjas por día, días no laborables y bloqueos por vacaciones, formación, reuniones, festivos o ausencia. Las modificaciones que invaliden citas activas se rechazan. El portal público permite consultar horas libres por servicio, profesional y fecha; la disponibilidad se verifica nuevamente dentro de la transacción de reserva.

- [Horario y bloqueos](docs/capturas/12-disponibilidad.png)
- [Horas libres en el portal](docs/capturas/13-horas-libres.png)

Las capturas se publican tras una ejecución correcta de las pruebas. Pendiente: reprogramación directa, servicios específicos por profesional, festivos automáticos y avisos de Resend.

## CRM v0.4.0

Directorio con búsqueda y paginación, ficha individual con datos identificativos y fiscales editables (IGIC, IVA u otro), validación básica de duplicados por NIF, contactos editables, historial de citas y expedientes, y registro manual de comunicaciones. Desde la ficha se puede iniciar una cita o expediente con el cliente preseleccionado. Los datos se conservan al actualizar.

### Capturas del CRM

- [Resumen](docs/capturas/14-crm-summary.png)
- [Datos y fiscalidad](docs/capturas/14-crm-data.png)
- [Contactos](docs/capturas/14-crm-contacts.png)
- [Citas](docs/capturas/14-crm-appointments.png)
- [Expedientes](docs/capturas/14-crm-cases.png)
- [Comunicaciones](docs/capturas/14-crm-interactions.png)

Las capturas se generan cuando pasan las pruebas. Pendientes: fotografía o logotipo real, archivo documental, correo automático, facturación, deduplicación avanzada y permisos multiusuario. Las comunicaciones de esta versión son anotaciones internas, no correos enviados.

## Archivo documental y expedientes v0.5.0

- Archivo por cliente y expediente, categorías, versiones numeradas, SHA-256 y descarga autenticada; PDF, PNG y JPEG hasta 5 MB por archivo. Vista directa de imágenes; los PDF se descargan para abrirlos en un visor.
- Archivos almacenados como BLOB en SQLite privada, incluidos en la copia de seguridad de la base de datos. No hay análisis antivirus ni política automatizada de retención; solo datos ficticios en esta fase.
- Solicitudes internas de documentos con fechas límite y estados. No se envían automáticamente al cliente.
- Ficha de expediente editable, tareas con prioridad y responsable, control de cierre con tareas pendientes, actuaciones y minutos registrados, listado de vencimientos.
- El instalador nuevo configura los límites de subida. En instalaciones previas, ajustar upload_max_filesize=5M, post_max_size=6M en el pool PHP-FPM y client_max_body_size 6m en Nginx y recargar servicios; update.sh no modifica la configuración de servidor.

### Nuevas capturas

- [Archivo documental](docs/capturas/15-archivo-documental.png)
- [Expediente avanzado](docs/capturas/16-expediente-detalle.png)
- [Tareas y plazos](docs/capturas/17-tareas-plazos.png)
- [Documentos en CRM](docs/capturas/18-crm-documentos.png)

Pendientes: fotografías, plantillas de procedimientos, avisos automáticos, portal privado, permisos multiusuario, facturación y Resend. Capturas nuevas condicionadas a la ejecución correcta de CI.

## Comunicaciones v0.6.0 — Resend

En el menú **Comunicaciones**, configure el correo remitente de un dominio verificado en Resend, el nombre del despacho, la clave API y la antelación de los recordatorios. Los envíos permanecen desactivados de forma predeterminada. La clave se guarda en `/var/lib/despacho360/resend.key` con permisos 0600, fuera de la raíz web y fuera del repositorio. La copia SQLite no incluye la clave; reconfigúrela tras restaurar. No se cifra en reposo en esta versión.

Las confirmaciones, cancelaciones, solicitudes de cita y de documentación se registran en una cola transaccional. Los recordatorios de citas confirmadas se programan para la antelación configurada, si todavía queda tiempo suficiente. Las plantillas se pueden editar. Se pueden cancelar mensajes pendientes.

### Activar el trabajador de correo

Tras instalar o actualizar la aplicación:

```bash
sudo bash /opt/despacho360/enable-mail.sh
```

Instala PHP cURL y el temporizador systemd de cinco minutos. Para comprobar:

```bash
systemctl status despacho360-mail.timer
journalctl -u despacho360-mail.service -n 30
```

El temporizador no envía nada mientras la opción de correo permanezca desactivada. Activar únicamente con autorización, dominio verificado y destinatarios de prueba propios. Los mensajes pendientes se pueden cancelar desde el panel antes de activar el trabajador. Desactivar la opción detiene nuevos envíos del trabajador, pero conserva la cola.

La aceptación por Resend no equivale a entrega al destinatario. No hay webhooks ni recepción de mensajes en esta versión. Los estados inciertos quedan para revisión manual, sin reintento automático para evitar duplicados. Se usa una clave de idempotencia por evento. Puede existir una carrera si una cita cambia mientras el mensaje ya está siendo enviado. Los avisos de vencimientos de tareas, fotografías, portal privado y facturación quedan pendientes.

No se realizan envíos reales durante las pruebas de integración.

### Capturas
- [Configuración Resend](docs/capturas/19-configuracion-resend.png)
- [Plantillas de correo](docs/capturas/20-plantillas-correo.png)

Las nuevas capturas estarán disponibles tras superar la ejecución de GitHub Actions.

## Gestión económica v0.7.0

- Presupuestos con líneas de servicio, cantidades enteras, precio unitario y porcentajes de impuesto y retención introducidos por el administrador.
- Importes calculados en céntimos enteros y redondeo por línea. Se admiten IGIC, IVA y sin impuesto; no se determina automáticamente el régimen fiscal aplicable.
- Estados de presupuesto: borrador, presentado, aceptado y rechazado. La aceptación se registra manualmente por el administrador.
- Conversión única de un presupuesto aceptado en borrador de factura, conservando los conceptos y los datos identificativos del cliente.
- Registro interno de cobros totales o parciales con fecha, medio y referencia; control de sobrecobros y bloqueo de anulación con cobros.
- Panel económico, filtrado por cliente y acceso desde el CRM.
- Vista imprimible HTML; el navegador permite guardarla como PDF.

**No emite facturas fiscales.** Todos los borradores y vistas imprimibles se identifican como documentos internos de prueba. Los identificadores PRE y BOR son referencias internas, no series fiscales. No se ha implementado ni verificado el cumplimiento de los requisitos de facturación españoles, sistemas informáticos de facturación, rectificación, conservación o VERI*FACTU. No utilizar esta versión para emitir facturas reales ni llevar contabilidad oficial. Los porcentajes de impuestos y retenciones son entradas manuales, no recomendaciones fiscales.

Pendientes: facturación recurrente, cuotas, PDF generado en servidor, conciliación bancaria, reversión de cobros, cálculo de costes y rentabilidad, permisos multiusuario y verificación normativa.

### Capturas económicas

- [Presupuesto](docs/capturas/21-presupuesto.png)
- [Borrador y cobros](docs/capturas/22-borrador-cobros.png)
- [Panel económico](docs/capturas/23-gestion-economica.png)
- [Documento imprimible](docs/capturas/24-documento-imprimible.png)
- [Economía en la ficha CRM](docs/capturas/25-crm-economia.png)

Las nuevas capturas se publican tras superar CI.

## Portal privado v0.8.0

- Acceso en `/?p=portal`, separado del área de administración.
- En **Portal clientes**, seleccionar un cliente, indicar correo de acceso y contraseña inicial de al menos 12 bytes, y habilitar la cuenta. Comunicar credenciales por un canal seguro; no se envían automáticamente.
- Las contraseñas se guardan mediante password_hash. Cambio de contraseña y revocación de sesiones mediante revisión de cuenta. Caducidad absoluta de sesión del cliente: 8 horas. Limitación de intentos.
- Consulta de citas propias, expedientes (asunto, estado y vencimiento, sin notas internas), solicitudes documentales y presupuestos presentados, aceptados o rechazados.
- Los documentos requieren autorización expresa de cada versión desde el panel de administración. La descarga comprueba identidad y titularidad en cada petición; las versiones no compartidas permanecen privadas.
- Las solicitudes de cita desde una cuenta autenticada se vinculan al cliente correspondiente.
- Los borradores de facturas y comunicaciones internas no aparecen en el portal.
- Pendiente: subida documental por el cliente, cancelación/reprogramación autónoma, aceptación de presupuestos desde el portal, recuperación automática de contraseña, segundo factor, revisión independiente de seguridad y RGPD, HTTPS obligatorio antes de exposición pública.

### Galería
- [Administración de cuentas y documentos compartidos](docs/capturas/26-administracion-portal.png)
- [Acceso al portal](docs/capturas/27-acceso-portal.png)
- [Inicio](docs/capturas/28-portal-summary.png)
- [Mis citas](docs/capturas/28-portal-appointments.png)
- [Mis expedientes](docs/capturas/28-portal-cases.png)
- [Mis documentos](docs/capturas/28-portal-documents.png)
- [Mis presupuestos](docs/capturas/28-portal-finance.png)
- [Mi contraseña](docs/capturas/28-portal-password.png)

**Corrección v0.7.0:** las pruebas funcionales económicas pasaron; la generación de capturas falló al interpretar la advertencia fiscal como un error del formulario. Se ha separado su clase CSS. Las nuevas capturas y pruebas de aislamiento se verifican en CI.

## Organización y cuentas profesionales v0.9.0

- Configuración de datos corporativos de un único despacho, departamentos y sedes organizativas.
- Fichas de profesionales editables, con teléfono, puesto, departamento, sede y fotografía privada PNG/JPEG de hasta 2 MB y 3000 píxeles por lado.
- Cuenta individual del personal en `/?p=team`, con contraseña inicial de al menos 12 bytes, hash, caducidad absoluta de sesión de 8 horas, revocación al cambiar credenciales o permisos y registro de actividad.
- Profesional: consulta de citas, expedientes y tareas asignadas, y finalización/reapertura de sus tareas en expedientes abiertos.
- Recepción: consulta de agenda general futura del despacho.
- Dirección: indicadores agregados del despacho.
- El administrador conserva el acceso completo a los módulos existentes. Las cuentas profesionales no acceden a ellos ni a documentos privados de clientes.
- Las fotografías se almacenan en SQLite y se sirven mediante una ruta autenticada. Solo el administrador o el titular de la cuenta profesional pueden acceder a su imagen.

**Límites:** las sedes no son empresas independientes ni establecen aislamiento de datos; no existe todavía multiempresa, gestión completa delegada por rol, cartera de clientes, responsables de departamento, personalización de logotipo o segundo factor. Los perfiles de recepción y dirección son principalmente de consulta. No utilizar con datos reales antes de una auditoría de seguridad y privacidad.

### Capturas
- [Ficha profesional](docs/capturas/29-ficha-profesional.png)
- [Organización](docs/capturas/30-organizacion.png)
- [Acceso individual](docs/capturas/31-acceso-personal.png)
- [Área profesional](docs/capturas/32-personal-profesional.png)
- [Área de recepción](docs/capturas/32-personal-recepcion.png)

Las capturas nuevas quedan condicionadas al resultado de CI. Se utilizan exclusivamente imágenes y datos ficticios.

## Autoservicio del cliente v0.10.0

- Cancelación de citas propias futuras con confirmación expresa; reprogramación atómica: conserva la cita original si la nueva franja no está disponible. Si el cambio se realiza, cancela la anterior y crea una nueva solicitud pendiente de confirmación con el mismo profesional y servicio. Las notificaciones se incorporan a la cola Resend si está activada.
- Entrega de archivos PDF/PNG/JPEG de hasta 5 MB vinculados a una solicitud documental propia pendiente. Se reciben en una cola privada, con revisión administrativa antes de su incorporación al archivo. El rechazo exige motivo. La aceptación marca la solicitud como recibida. No se comparten automáticamente los documentos aceptados.
- Cuarentena lógica, descarga forzada de archivos pendientes y revisión externa obligatoria antes de incorporarlos. **No hay antivirus ni sanitización de PDF integrada; no equivale a una cuarentena de seguridad completa.** Solo usar datos de prueba hasta implantar controles de producción.
- Aceptación o rechazo de presupuestos propios presentados y vigentes, con confirmación explícita, registro de fecha, importe y hash del contenido. No es firma electrónica cualificada ni certificación de identidad.
- [Diseño de despliegue multiempresa](docs/arquitectura-multiempresa.md): instancias aisladas por despacho; no se ha implementado el aprovisionamiento ni verificado el aislamiento entre instalaciones.

### Capturas
- [Cambio de cita](docs/capturas/33-portal-cambio-cita.png)
- [Entrega documental](docs/capturas/34-portal-entrega-documental.png)
- [Revisión documental](docs/capturas/35-revision-documental.png)
- [Aceptación de presupuesto](docs/capturas/36-portal-aceptacion-presupuesto.png)

Las nuevas capturas y pruebas requieren ejecución satisfactoria de CI.

## Contratos, igualas e informes v0.11.0

- Contratos mensuales vinculados a un cliente y opcionalmente a un expediente, con fecha de vigencia por meses, cuota base, impuesto y retención manuales.
- Estados activo, suspendido y finalizado. Los términos económicos se conservan; para cambiar condiciones se crea un contrato nuevo, evitando solapamientos de vigencia mediante revisión administrativa.
- Generación individual o por lote de borradores del mes seleccionado. Un índice único por contrato y periodo y una transacción evitan duplicar cuotas; un periodo ya generado no se vuelve a crear aunque se anule su borrador. Sin prorrateo, cobros automáticos ni temporizador de generación.
- Informe de margen por expediente: base de documentos internos registrados menos costes laborales estimados según horas registradas y tarifas actuales y otros costes directos. Si faltan tarifas no se calcula el margen. No es contabilidad oficial, beneficio neto ni tesorería.
- Tarifas internas configurables y registro de costes directos.
- Los borradores siguen sin validez fiscal; pendiente facturación normativa y VERI*FACTU.

### Capturas
- [Contratos e igualas](docs/capturas/37-contratos-igualas.png)
- [Cuota mensual](docs/capturas/38-cuota-mensual.png)
- [Rentabilidad por expediente](docs/capturas/39-rentabilidad-expedientes.png)

Pruebas y publicación de capturas pendientes de CI.

## Identidad corporativa y navegación v0.12.0

- Configuración administrativa de nombre comercial, lema y cuatro paletas predefinidas. La paleta original grafito, azul y ámbar sigue siendo la predeterminada.
- Logotipo PNG/JPEG público de hasta 1 MB y 2000 píxeles por lado, almacenado en SQLite, con retirada desde administración. No subir fotografías personales o documentos privados como logotipo.
- Cabecera corporativa en los portales, menú lateral desplegable agrupado y panel principal compacto con accesos rápidos, citas, tareas vencidas, documentación por revisar y resumen económico interno.
- El nombre comercial no sustituye los datos fiscales del despacho ni modifica documentos fiscales.
- Sin CSS arbitrario ni SVG cargado por el usuario. Las operaciones de edición son administrativas.

### Capturas previstas
- [Panel rediseñado](docs/capturas/40-panel-redisenado.png)
- [Identidad corporativa](docs/capturas/41-identidad-corporativa.png)
- [Panel personalizado](docs/capturas/42-panel-personalizado.png)
- [Reservas corporativas](docs/capturas/43-reservas-corporativas.png)
- [Panel compacto 1280 × 720](docs/capturas/44-panel-1280x720.png)

La publicación de estas capturas requiere una ejecución satisfactoria de CI. La aplicación continúa siendo un piloto para datos ficticios, sin facturación fiscal ni auditoría integral de seguridad.

## Asistente de inteligencia artificial v0.13.0

- Acceso administrativo desde Trabajo profesional → Asistente IA.
- Siete tareas: correo profesional, resumen de expediente, propuesta de presupuesto, procedimientos y tareas, clasificación documental por descripción, informe de gestión y respuesta al cliente.
- Modo sin API: prepara un prompt copiable; no realiza solicitudes externas. Se puede sustituir el texto por una respuesta revisada y guardar el borrador.
- Modo API OpenAI opcional mediante Responses API, con modelo configurable, límite de salida de 256–4000 tokens y hasta diez solicitudes por hora y dirección IP. Desactivado inicialmente. No realiza reintentos automáticos ni llamadas a herramientas.
- Requiere PHP cURL (`apt-get install php-curl` y reiniciar el servicio PHP-FPM correspondiente). Configure una clave de proyecto y un modelo disponible para su cuenta. La clave se guarda en `/var/lib/despacho360/openai.key` con permisos 0600 fuera de la raíz web; no se cifra en reposo ni se incluye en la copia SQLite. Puede retirarse desde la interfaz.
- Solo contexto ficticio o anonimizado, introducido y confirmado manualmente. No se consultan automáticamente datos de clientes, archivos, expedientes ni comunicaciones. El envío externo requiere confirmación explícita de los datos y del posible coste de cada solicitud. `store:false` no garantiza ausencia de retención por el proveedor. Antes de usar datos reales, evaluar condiciones de tratamiento y protección de datos.
- La biblioteca guarda únicamente borradores que el administrador decide guardar. El estado Revisado exige confirmación humana. No envía correos, no cambia expedientes, no crea facturas ni ejecuta instrucciones producidas por la IA.
- Las pruebas usan claves ficticias y nunca realizan llamadas reales. La integración con API requiere validación con credenciales autorizadas. No se admiten proveedores compatibles alternativos en esta versión.

### Capturas previstas
- [Configuración del asistente](docs/capturas/45-asistente-configuracion.png)
- [Preparación de prompt](docs/capturas/46-asistente-prompt.png)
- [Borrador revisado](docs/capturas/47-asistente-borrador.png)

La publicación depende de CI. La aplicación sigue siendo un piloto para datos ficticios.

## Consolidación y mantenimiento v0.14.0

[Revisión interna de seguridad y requisitos pendientes](docs/revision-seguridad-v0.14.md).

### Copia manual

```bash
sudo bash /opt/despacho360/backup.sh
```

Genera una copia SQLite consistente y verificada en `/var/backups/despacho360`, con permisos privados y fichero SHA-256. Incluye documentos almacenados en SQLite. No incluye credenciales API, configuración del servidor ni contraseña de administración. Conserve copias externas cifradas y controle acceso y retención.

### Restauración (solo instancia de pruebas/dedicada)

```bash
sudo bash /opt/despacho360/restore.sh /var/backups/despacho360/NOMBRE-DE-COPIA.sqlite
```

Requiere introducir RESTAURAR, comprueba el hash y crea una copia de rescate si existen datos. Detiene PHP-FPM y el temporizador de correo; comprueba el esquema sobre una copia de la restauración. Revoca sesiones, desactiva Resend e IA y deja mensajes pendientes para revisión. No reactiva el temporizador automáticamente. El hash permite detectar cambios accidentales, no acredita autenticidad.

### Actualización

```bash
sudo bash /opt/despacho360/update.sh
```

El nuevo actualizador valida el código y una copia de la base antes de activar mantenimiento. Realiza una copia previa, actualiza mediante fast-forward y ejecuta el diagnóstico con el usuario www-data. Ante un fallo posterior a activar mantenimiento, deja la instancia cerrada; no reabre ni revierte cambios de datos automáticamente. Revisar la copia y el servicio antes de recuperar. No usar sobre un servidor PHP-FPM compartido.

**Primera transición desde una versión anterior:** el actualizador anterior no contiene estas comprobaciones. Haga una copia manual consistente y pruebe primero en una instancia desechable. Para instalaciones nuevas, install.sh configura el directorio de sesiones dedicado y PHP cURL; en instalaciones existentes, revise manualmente el pool FPM y la extensión cURL. Antes de exposición pública, configure HTTPS y cookies Secure.

El ciclo completo con systemd/Ubuntu está pendiente de prueba real. Las nuevas comprobaciones de CI no sustituyen esa prueba. La aplicación sigue siendo un piloto para datos ficticios.

## Revisión funcional de agenda y catálogo v0.15.0

- Edición de denominación, duración y tarifa de servicios. Los importes admiten coma o punto decimal y se almacenan en céntimos. La duración de las reservas ya registradas no se recalcula. El nombre del catálogo es compartido con el historial.
- Si una solicitud pública sin cliente asociado coincide por correo con una ficha existente, se exige revisión y vinculación explícita por el administrador antes de confirmar. No se asigna automáticamente a partir del correo ni se considera que el correo pruebe identidad. No es una fusión general de duplicados.
- Reprogramación administrativa de citas pendientes o confirmadas futuras: conserva servicio, duración y estado, permite cambiar profesional, fecha y hora, registra el motivo, conserva la cita original cancelada y crea otra enlazada. Si existe conflicto no modifica la cita original. Se generan notificaciones en la cola si Resend está habilitado.
- El portal también conserva la duración original al cambiar una cita. Las reservas verifican la duración del catálogo y la vigencia de la sesión dentro de la transacción.

### Capturas previstas
- [Edición de servicios](docs/capturas/48-edicion-servicio.png)
- [Reprogramación administrativa](docs/capturas/49-reprogramacion-administrativa.png)

Pruebas funcionales y capturas condicionadas a CI. No se ha realizado una prueba real de instalación en Proxmox ni validado correo con credenciales reales. Sigue siendo un piloto para datos ficticios.

## Seguridad y exportaciones v0.16.0

- Doble factor TOTP opcional del administrador, configuración manual, caducidad de clave de configuración, bloqueo de repetición de códigos y revocación de sesiones al cambiar el factor. Recuperación exclusiva mediante consola autorizada (`reset-mfa.sh`). La clave TOTP se almacena en SQLite sin cifrado en reposo. No se ha ampliado TOTP a personal ni clientes.
- `enable-antivirus.sh`: instalación opcional de ClamAV; activa análisis obligatorio solo después de comprobar el analizador. Ante detección, error o tiempo excedido, se bloquea la carga. Los documentos históricos no se analizan automáticamente.
- `enable-backup.sh`: temporizador systemd de copia verificada diaria a las 03:00 hora de Canarias. No borra copias ni incorpora cifrado; supervise el espacio y proteja las copias externas.
- Exportaciones CSV administrativas de clientes, agenda, tareas, documentos económicos internos, contratos y margen estimado. UTF-8 con BOM y punto y coma. Neutralización básica de fórmulas en valores de texto. No sustituye una auditoría de seguridad.
- [Guía operativa de instalación y seguridad](docs/guia-operativa-seguridad.md).
- [Captura de seguridad](docs/capturas/50-seguridad.png) y [exportaciones](docs/capturas/51-exportacion-informes.png), pendientes de CI.

La prueba unitaria de TOTP utiliza un vector público y comprueba el rechazo de repetición. Las pruebas HTTP completas de alta y acceso TOTP, el funcionamiento real de ClamAV y los temporizadores systemd quedan pendientes de validación. No utilizar datos reales ni emitir facturas fiscales hasta completar los requisitos de producción.

## Plantillas de procedimientos y PDF v0.17.0

- Biblioteca de plantillas reutilizables con tareas y solicitudes de documentación, prioridades y vencimientos relativos a una fecha base.
- Desde un expediente abierto puede seleccionar una plantilla y confirmar la generación. Las tareas se asignan al responsable del expediente, las solicitudes se vinculan al cliente correspondiente y la aplicación impide aplicar dos veces la misma plantilla al mismo expediente.
- Los plazos son días naturales de organización interna, no vencimientos legales. Las solicitudes generadas no envían correo automáticamente.
- Las plantillas archivadas no pueden aplicarse a nuevos expedientes. Los cambios no modifican tareas y solicitudes ya generadas.
- Descarga directa de PDF de presupuestos, borradores económicos y fichas de expedientes con tareas, mediante un renderizador local ReportLab. No se envían datos a servicios externos. La exportación queda restringida al administrador.
- Para habilitar el motor PDF en Ubuntu:
```bash
sudo bash /opt/despacho360/enable-pdf.sh
```
- Los PDF económicos llevan una advertencia visible de documento interno de prueba sin validez como factura fiscal. No incluyen firma electrónica, facturación fiscal ni VERI*FACTU.
- Las pruebas añadidas comprueban la aplicación única de plantillas, fechas, permisos y generación de PDF multipágina con caracteres españoles. La validación queda condicionada al resultado de GitHub Actions. Las nuevas capturas y la revisión visual de los PDF quedan pendientes.

La aplicación sigue siendo un piloto para datos ficticios. Falta validar la instalación real, las integraciones externas, el ciclo completo de doble factor y los controles de seguridad y facturación antes de producción.

## Operativa del personal v0.18.0

- Profesional: registro de actuaciones y tiempo dedicado en expedientes asignados, avance de estado sin cierre, historial propio y tareas asignadas. Se comprueba la titularidad y el rol dentro de cada transacción.
- Recepción: registro de citas de clientes existentes, confirmación de solicitudes vinculadas y cancelación de citas futuras, con verificación explícita de identidad y disponibilidad. Las solicitudes sin vincular y las reprogramaciones administrativas quedan reservadas al administrador.
- Dirección: actividad por departamento e importes económicos internos agregados, sin acceso a registros privados.
- [Manual del personal](docs/manual-personal.md).
- Las capturas 32-personal-profesional y 32-personal-recepcion se regeneran. Se añaden las capturas pendientes de procedimientos y las imágenes de las primeras páginas de PDF reales:
  - [Plantillas](docs/capturas/52-plantillas-procedimientos.png)
  - [Expediente con procedimiento aplicado](docs/capturas/53-expediente-procedimiento.png)
  - [Presupuesto PDF](docs/capturas/54-presupuesto-pdf.png)
  - [Expediente PDF](docs/capturas/55-expediente-pdf.png)

El desarrollo mantiene perfiles fijos de un único despacho. No habilita documentos privados ni administración general al personal. La suite y capturas nuevas quedan pendientes de CI. Las pruebas v0.17.0 de procedimientos y PDF pasaron.

## Exportaciones Excel y documentación adicional v0.19.0

- Los seis informes existentes se descargan en CSV o Excel nativo (.xlsx): clientes, agenda, tareas, documentos económicos internos, contratos y margen estimado.
- El libro Excel incluye cabecera, filtros, fila inmovilizada, formatos monetarios, una hoja informativa y texto literal para identificadores, NIF, teléfonos y referencias. Los importes se exportan como números y no como textos con símbolos de moneda. Los valores de texto no se interpretan como fórmulas.
- Límite XLSX: 10.000 registros y 8 MiB de datos de entrada. En informes mayores use CSV.
- Nuevos PDF locales: ficha de contrato con vigencia y cuota, informe de margen estimado y constancia interna de cada cobro registrado. La ficha de contrato no es un contrato firmado y la constancia de cobro no acredita una operación bancaria. Los informes económicos no sustituyen libros contables ni facturas fiscales.
- Para habilitar las exportaciones Excel en Ubuntu:
```bash
sudo bash /opt/despacho360/enable-xlsx.sh
```
- Para los PDF:
```bash
sudo bash /opt/despacho360/enable-pdf.sh
```
- Las descargas están restringidas al administrador y se registran en auditoría.
- Las pruebas comprueban apertura de XLSX, tipos numéricos, texto literal, permisos y generación de PDF.

### Capturas previstas

- [Informes Excel](docs/capturas/56-informes-excel.png)
- [Ficha de contrato PDF](docs/capturas/57-contrato-pdf.png)
- [Rentabilidad PDF](docs/capturas/58-rentabilidad-pdf.png)
- [Constancia de cobro PDF](docs/capturas/59-cobro-pdf.png)

La ejecución anterior de v0.18.0 fue cancelada por la concurrencia de nuevos commits. La suite acumulada de v0.19.0 vuelve a comprobar sus operaciones y capturas. No dar por validadas las nuevas funciones hasta obtener un resultado satisfactorio. Sigue siendo un piloto para datos ficticios: facturación fiscal, revisión independiente y pruebas reales de instalación pendientes.

## Laboratorio de facturación v0.20.0

- Configuración ficticia de emisor y territorio (Canarias/IVA); no modifica los datos corporativos.
- Series independientes con prefijo SIM y numeración secuencial transaccional, sin asignar números fiscales.
- Comprobación aritmética de borradores y datos básicos; agrupación por impuesto y tipo, total antes de retenciones e importe a pagar.
- Instantáneas JSON locales encadenadas mediante una huella propia, con restricciones de actualización y borrado en SQLite. No es la huella reglamentaria VERI*FACTU.
- Solo simulación básica positiva con tipo de impuesto positivo. Exenciones, no sujeción, tipos cero, rectificaciones y regímenes especiales no implementados.
- Sin emisión fiscal, envío a la AEAT, QR fiscal, firma o declaración responsable.
- [Hoja de ruta fiscal y fuentes oficiales](docs/hoja-ruta-facturacion-fiscal.md).

### Corrección de v0.19.0
La ejecución 47701340809 falló en una descarga XLSX con HTTP 503. Se corrigieron las columnas SQL con nombres repetidos en los informes de agenda y tareas y se añadió información diagnóstica en las pruebas. La suite acumulada deberá confirmar que todas las exportaciones funcionan.

Las nuevas comprobaciones de simulación quedan pendientes del resultado de CI. Las capturas nuevas del laboratorio no se han incorporado todavía. La aplicación sigue siendo un piloto para datos ficticios.

## Rectificaciones y anulaciones simuladas v0.21.0

- Laboratorio de ajustes independiente: rectificación por diferencias (variación con signo), rectificación por sustitución (importes corregidos completos) y anulación experimental de registro. No confunde una anulación de registro con un abono o una rectificación económica.
- Conserva la instantánea original; los ajustes tienen identificador AJ-SIM, motivo, fecha, referencia y huella local propia encadenada. No modifica borradores ni cobros, ni reserva numeración fiscal.
- Alcance deliberadamente limitado: un ajuste por original, una única tasa impositiva original para rectificaciones económicas, sin cambio de tipo, sin códigos fiscales oficiales, sin regímenes especiales. Se recalcula la cuota de los importes introducidos al tipo original. La distribución y el redondeo por líneas y los casos multitarifa deberán implementarse antes de una emisión real.
- La cadena local no equivale al algoritmo oficial de VERI*FACTU, no contiene XML oficial ni se remite a la AEAT.
- Fuentes: [procedimientos de facturación AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html) y [registros de alta AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/registros-facturacion-alta.html).

### Capturas previstas
- [Comprobación de borrador](docs/capturas/60-facturacion-prevalidacion.png)
- [Registro de simulación](docs/capturas/61-registro-simulacion.png)
- [Rectificación simulada](docs/capturas/62-rectificaciones-simuladas.png)

La ejecución 47702245557 de la v0.20.0 concluyó satisfactoriamente, incluida la corrección XLSX. Las pruebas nuevas de rectificación y las capturas quedan pendientes de CI. No se ha implementado la facturación fiscal ni autorizado el uso con datos reales.

## Laboratorio técnico VERI*FACTU v0.22.0

- Cálculo SHA-256 de alta y anulación conforme al orden de campos, codificación UTF-8 y salida hexadecimal en mayúsculas de la especificación AEAT 0.1.2 de 27/08/2024.
- Tres vectores oficiales de referencia y pruebas de espacios periféricos y modificación de importes. La cadena JSON experimental de versiones anteriores permanece independiente.
- Pantalla de diagnóstico y descarga XML de pruebas con espacio de nombres propio, **no remitible a la AEAT**.
- Validador XSD local con python3-lxml y un conjunto de esquemas de confianza previamente descargado; bloquea dependencias remotas. No se han recuperado los XSD oficiales en esta sesión y no se afirma haber validado registros contra ellos.
- [Documentación técnica, fuentes y procedimiento](docs/verifactu-laboratorio-tecnico.md).
- [Laboratorio técnico](docs/capturas/63-verifactu-laboratorio.png) y [detalle de huella](docs/capturas/64-verifactu-huella.png), pendientes de CI.

La ejecución 47702780269 de v0.21.0 concluyó satisfactoriamente. La v0.22.0 sigue pendiente de confirmación de CI. No se emiten facturas fiscales, no se genera XML oficial completo ni se transmiten datos. No hay certificación de cumplimiento.

## Registros XML de prueba v0.23.0

- Lote fijo de dos altas F1 y una anulación, con referencias SIM-XML, IGIC y huellas encadenadas, construido con los espacios de nombres y el orden de elementos consultados en los XSD oficiales.
- Datos sintéticos fijos, sin acceso a fichas reales, sin certificado ni conexión SOAP. Descarga exclusiva del administrador con advertencia NO REMITIR.
- Verificación independiente de contenido y huellas en la suite local. Validación XSD separada en GitHub Actions (verifactu-xsd.yml), con obtención HTTPS de esquemas públicos, conservación de originales y SHA-256, copia local de dependencias y rechazo de un caso inválido.
- Fuentes: [esquemas AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica/esquemas.html), [SuministroLR.xsd](https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tikeV1.0/cont/ws/SuministroLR.xsd) y [SuministroInformacion.xsd](https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tikeV1.0/cont/ws/SuministroInformacion.xsd).
- La descarga de esquemas no transmite facturas. Puede fallar por disponibilidad de las fuentes externas; revisar los registros de CI. No se afirma conformidad XSD hasta superar esa prueba.
- [Captura del lote XML](docs/capturas/65-verifactu-lote-xml.png), pendiente de CI.

El resultado de v0.22.0 (47703232660) fue satisfactorio. La v0.23.0 sigue siendo un laboratorio: no genera registros a partir de facturas reales, no implementa XML de rectificación, no tiene conector SOAP, no genera QR fiscal y no habilita emisión fiscal. La conformidad XSD, incluso si se obtiene, no acredita las reglas tributarias ni el cumplimiento integral.

## Cola de remisión y respuestas SOAP — v0.24.0

- Laboratorio exclusivamente local, sin transporte de red: preparación de sobre SOAP 1.1 con el lote sintético, huella del mensaje, prevención de lotes duplicados y cola persistente.
- Analizador de respuestas sintéticas basado en la descripción oficial de servicios web: estado global, estados por registro, CSV ficticio, tiempo de espera, errores y datos de duplicidad. Correspondencia por emisor, número, fecha y operación. Se conservan el mensaje original y cada intento.
- Ocho escenarios de prueba, incluidos falta de respuesta, fallos SOAP y respuesta inválida. El reintento conserva el mensaje original y espera al menos 60 segundos en el laboratorio.
- No se solicita ni almacena el certificado electrónico. No se conecta a ningún entorno AEAT, no se remiten registros y no se habilita facturación fiscal. El control de flujo completo, subsanaciones y conciliación real siguen pendientes.
- Requisito para instalaciones existentes: `apt-get install php-xml` y reiniciar el servicio PHP-FPM correspondiente. Las instalaciones nuevas incluyen la dependencia.
- [Manual de transporte y pruebas](docs/verifactu-transporte-pruebas.md).
- Capturas previstas: [cola](docs/capturas/66-verifactu-cola.png), [lote pendiente](docs/capturas/67-verifactu-lote-pendiente.png), [respuesta parcial](docs/capturas/68-verifactu-respuesta-parcial.png).

La ejecución XSD 47703837098 de v0.23.0 fue satisfactoria. Las nuevas pruebas del analizador y la cola se ejecutan mediante CI. Las respuestas son sintéticas y no han sido contrastadas con el XSD de respuesta oficial ni con un servicio real. El programa sigue siendo un piloto para datos ficticios.

## Documento fiscal y QR de laboratorio — v0.25.0

- Consulta de la especificación técnica QR AEAT 0.5.0 (10/12/2025). Constructor offline de URL de cotejo de pruebas con NIF, serie, fecha e importe y codificación de caracteres especiales. No abre ninguna URL ni genera códigos para facturas reales.
- PDF de demostración con IGIC, datos ficticios y QR de texto fijo no tributario, símbolo de 35 mm y corrección de errores M. Advertencias de simulación y ausencia de remisión; no incorpora leyenda de factura verificable.
- Prueba automatizada que decodifica el QR desde el PDF rasterizado. En instalaciones existentes ejecutar `sudo bash /opt/despacho360/enable-pdf.sh` para incorporar la dependencia python3-qrcode.
- `check-vf-certificate.sh` permite inspeccionar fechas de caducidad y huella SHA-256 de un certificado público PEM sin clave privada y sin conexión. No verifica confianza, representación ni revocación.
- [Documentación de QR y certificado](docs/verifactu-qr-y-certificado.md).
- Capturas previstas: [laboratorio QR](docs/capturas/69-verifactu-qr-laboratorio.png) y [PDF de demostración](docs/capturas/70-documento-fiscal-demo.png).

La ejecución 47704413973 de v0.24.0 concluyó satisfactoriamente. La v0.25.0 queda pendiente de confirmación de CI y de inspección visual. No hay cliente de red, certificado privado almacenado, cotejo real ni emisión fiscal.

## Preparación de instalación y manuales — v0.26.0

- Instalación nueva con PDF, QR y XLSX incluidos, comprobación HTTP de Nginx/PHP-FPM y protección contra sobrescritura de directorios existentes. Opción de origen local de confianza para pruebas reproducibles; la instalación normal usa GitHub.
- Diagnóstico administrativo de capacidades locales y ayuda integrada para personal y clientes. No acredita ejecución de ClamAV, seguridad ni funcionamiento externo.
- Manuales de administración y cliente publicados; revisión de la introducción del README para reflejar las funciones actuales.
- Flujo independiente `deployment.yml`: prueba en runner desechable Ubuntu 24.04 de instalación real, acceso HTTP, creación de cliente, descarga PDF/XLSX, actualización fast-forward, copia y restauración con revocación de sesiones. No ejecutar el ensayo destructivo en una instalación existente. El resultado depende de CI.
- La conexión real a AEAT, el tratamiento de datos reales y la emisión fiscal permanecen bloqueados. Faltan credenciales autorizadas, validación externa y revisión normativa/técnica; no subir secretos al repositorio.


## Consolidación y paquete piloto — v0.27.0

- Comprobación de longitud y SHA-256 antes de descargar documentos o aceptar aportaciones. Un fallo de integridad bloquea la operación; la huella no protege frente a un operador que pueda modificar simultáneamente los datos y la huella.
- El ensayo de instalación Ubuntu se amplía al ciclo completo TOTP (alta, acceso, repetición, revocación y recuperación root) y al temporizador systemd de copias.
- Flujo independiente `package.yml`: ZIP del commit exacto con código, scripts, pruebas, documentación y capturas ya presentes en dicho commit. Incluye COMMIT.txt y SHA-256 del ZIP. Comprueba los nombres de archivos para excluir bases de datos y formatos de credenciales; no equivale a una auditoría de secretos. Descarga desde GitHub Actions → Paquete de distribución piloto → Artifacts (30 días de retención).
- El ZIP es una copia de revisión del código, no un instalador autónomo: la instalación habitual sigue siendo desde GitHub con install.sh. No contiene datos de ninguna instalación.
- La prueba de instalación, actualización y restauración de v0.26.0 (47705374704) concluyó correctamente. Las nuevas comprobaciones deben confirmarse en sus ejecuciones correspondientes. El proyecto no se declara apto para producción: siguen pendientes ClamAV real, Resend/OpenAI autorizados, HTTPS/Cloudflare, auditoría independiente y facturación fiscal completa.


## Despliegue restringido e integraciones — v0.28.0

- Configuración opcional `configure-tunnel.sh` para restringir el origen Nginx a una IPv4 de confianza del host cloudflared, al nombre DNS elegido y a peticiones HTTPS en el extremo. Conserva copia anterior y valida Nginx; no configura Access, DNS, túnel ni firewall. Solo para red privada aislada y piloto protegido. Consulte [la guía Proxmox y Cloudflare](docs/guia-cloudflare-proxmox.md).
- Las pruebas de cabeceras y aislamiento del túnel siguen pendientes; la herramienta bloqueó la incorporación de ese ensayo automatizado. No se ha conectado al servidor del usuario.
- Resend: límite de 256 KiB en la respuesta, rechazo de respuestas incompletas o identificador vacío, sin reintento automático de un envío incierto.
- Ensayo ClamAV separado con firma local de un marcador de texto inofensivo, aceptación de archivo limpio y bloqueo ante fallo de análisis. No emplea malware ni demuestra actualización de firmas oficiales. Su resultado debe verificarse en Actions.
- La ejecución acumulada 47705788553 de v0.27.0 superó las pruebas, incluida la comprobación de integridad documental.
- Las pruebas reales de Resend, OpenAI, Cloudflare y AEAT requieren autorización/configuración externa. La aplicación sigue siendo un piloto para datos ficticios y no emite facturas fiscales.


## Primera candidatura a estable del núcleo de gestión — 1.0.0-rc.1

- Sin ampliación de módulos: se refuerza el procesamiento de respuestas de Resend y OpenAI, con pruebas locales de respuestas válidas, erróneas, incompletas y excesivas.
- ClamAV: ejecución 47706311954 satisfactoria con motor real y firma local de marcador inofensivo; quedan pendientes firmas oficiales y configuración en el servidor definitivo.
- [Protocolo de aceptación del piloto](docs/protocolo-aceptacion-piloto.md): 19 casos funcionales, siete comprobaciones del entorno concreto y condiciones de exclusión de producción.
- Pruebas generales del candidato y generación del paquete: consultar GitHub Actions. No se publica como 1.0 estable de producción. Mantener el entorno privado y usar exclusivamente datos ficticios.
- Resend/OpenAI requieren pruebas externas autorizadas. Cloudflare requiere comprobación en Proxmox; la prueba automatizada de cabeceras no se incorporó. Facturación real y remisión AEAT bloqueadas; no se ha emitido declaración responsable. La revisión de seguridad independiente sigue pendiente.


### Cierre de la documentación RC1

- Pruebas generales RC1: [ejecución 47706645698](https://github.com/atreyu1968/Despacho360/actions/runs/47706645698), satisfactoria.
- [Paquete RC1](https://github.com/atreyu1968/Despacho360/actions/runs/47706678085/artifacts/16011685639), generado antes de esta revisión documental; caduca el 05/01/2027.
- Manuales alineados con RC1, captura adicional del perfil Dirección y pruebas de acceso e integridad en el portal.
- Se añade comprobación automática de enlaces locales después de generar las capturas. Consultar el resultado de la nueva ejecución; no se presume superada.
- [Diagnóstico de instalación](docs/capturas/71-diagnostico-instalacion.png), [ayuda integrada](docs/capturas/72-ayuda-integrada.png) y [perfil Dirección](docs/capturas/73-personal-direccion.png), generados por CI.

La validación de la RC1 no elimina los bloqueos del protocolo de aceptación: instalación concreta en Proxmox, pruebas externas autorizadas, revisión independiente y finalización fiscal.

## Auditoría de escala del candidato RC1

- Paginación de 50 registros en agenda cronológica, expedientes e informe de margen; acceso a cita concreta desde calendario; 20 tarjetas diarias y enlace al día completo.
- Índices y agregados SQL para mejorar consultas de disponibilidad, relaciones y paneles económicos. Sin alterar el criterio de cálculo del margen.
- [Auditoría de escala y concurrencia](docs/auditoria-escala-rc1.md). Ensayo aislado con 5.000 clientes, 20 profesionales, 50.000 citas y 10.000 expedientes, comprobaciones económicas y solicitudes simultáneas. [Resultado de carga](https://github.com/atreyu1968/Despacho360/actions/runs/47707691329).
- Pendiente confirmación de las nuevas pruebas acumuladas y de carga. El paquete RC1 anterior no contiene estos cambios. No es una versión estable de producción.

## Optimización de formularios y listados RC1

- Selectores con búsqueda de clientes y expedientes, 30 resultados por página, ámbito por cliente y permisos explícitos. Sin JavaScript se limita la selección inicial a 30 registros y al elemento preseleccionado.
- Listados de economía, contratos, tareas y vencimientos paginados. Los totales económicos se calculan sobre el conjunto filtrado.
- [Informe técnico y resultados](docs/selectores-y-listados.md). La [prueba de carga 47708371307](https://github.com/atreyu1968/Despacho360/actions/runs/47708371307) fue satisfactoria: reducción de HTML del 87,1 % en expedientes, 92,7 % en agenda y 95,2 % en rentabilidad. Se mantuvieron las garantías de concurrencia ensayadas.
- Capturas [74: selector de clientes](docs/capturas/74-selector-clientes.png) y [75: expedientes del cliente](docs/capturas/75-selector-expedientes-cliente.png) publicadas y verificadas; pruebas de navegador superadas. El paquete RC1 anterior no contiene estos cambios.

## Revisión de permisos y trazabilidad RC1

- Caducidad de sesión uniforme (8 horas máximas, 30 minutos de inactividad); limitación de intentos de cambio de contraseña del personal.
- Auditoría con tipo de actor e identificador cuando procede; registros antiguos sin atribuir. Rutas privadas de lectura limitadas a GET.
- [Matriz de permisos y auditoría interna](docs/auditoria-accesos-rc1.md). Nuevo workflow de regresión de autorizaciones, revocación, integridad de objetos y caducidad.
- Las pruebas visuales de los selectores de la revisión anterior superaron la ejecución 47708444951. La [auditoría de accesos 47708943518](https://github.com/atreyu1968/Despacho360/actions/runs/47708943518) concluyó correctamente: 208 comprobaciones contabilizadas de perfil/objeto, más ensayos de caducidad, revocación, métodos y trazabilidad.
- No se declara seguridad integral ni aptitud para producción. El paquete RC1 anterior no contiene los cambios recientes.

## Revisión visual adaptable RC1

- Menú administrativo plegable en móvil, navegación por teclado, salto al contenido, formularios táctiles y contenedores de desplazamiento interno para tablas y calendarios.
- [Auditoría visual y usabilidad](docs/auditoria-visual-rc1.md). Nuevo ensayo Chromium en 1440×900, 1280×720, 768×1024, 390×844 y 360×800, con medición de anchuras y comprobación del menú móvil.
- [Ejecución de pruebas 47709336345](https://github.com/atreyu1968/Despacho360/actions/runs/47709336345). Capturas 76–80 previstas en el flujo automático. Resultado pendiente de confirmación.
- Las pruebas no equivalen a certificación de accesibilidad ni a validación en dispositivos físicos. El paquete RC1 anterior no contiene estas mejoras.

## Estabilidad y contención de escritura RC1

- [Auditoría de estabilidad](docs/auditoria-estabilidad-rc1.md): [ejecución 47709720512](https://github.com/atreyu1968/Despacho360/actions/runs/47709720512), seis sesiones y 576 operaciones sin errores en 4,08 segundos. Se amplía la duración mínima a un minuto; nueva prueba pendiente.
- Análisis documental fuera del bloqueo de escritura, revalidando estado, ámbito, sesión y huella cuando procede. Pendiente comprobar las regresiones y medir análisis reales concurrentes.
- Auditoría visual: se corrige una expectativa incorrecta del menú administrativo en la ayuda pública y se conserva el diagnóstico incremental; pendiente una ejecución completa.
- No se ha validado una instalación de producción, un túnel real ni la emisión fiscal.

## Consolidación de pruebas RC1

- [Estabilidad durante 60,91 s](https://github.com/atreyu1968/Despacho360/actions/runs/47709912968): seis sesiones, 576 operaciones, cero errores; integridad verificada. No representa funcionamiento de jornada completa.
- [Auditoría visual](https://github.com/atreyu1968/Despacho360/actions/runs/47709912925): 205 comprobaciones de página/resolución sin desbordamientos del documento. Capturas publicadas en la galería.
- [Validación oficial XSD de entrada y respuestas](https://github.com/atreyu1968/Despacho360/actions/runs/47710346592): lote sintético y cuatro escenarios de respuesta validados; casos inválidos rechazados. Corrección del espacio de nombres de registro duplicado. Sin remitir datos ni utilizar certificados.
- [Informe visual](docs/auditoria-visual-rc1.md) · [Informe de estabilidad](docs/auditoria-estabilidad-rc1.md) · [Laboratorio de transporte](docs/verifactu-transporte-pruebas.md).
- Pendiente repetir la suite general con la corrección SOAP, completar rectificaciones/subsanaciones y pruebas autorizadas de integración, revisar seguridad de forma independiente y actualizar el paquete. El piloto no emite facturas fiscales.

## Rectificaciones y subsanaciones XML RC1

- Cuatro casos independientes de laboratorio: R1/I, R1/S, subsanación de alta aceptada y subsanación tras rechazo inicial. IGIC 7 %, referencias SIM, huellas encadenadas, descargas administrativas. No se usan datos de clientes ni se remite XML.
- [Manual de casos](docs/verifactu-rectificaciones-xml.md) · [Validación oficial XSD 47710800477](https://github.com/atreyu1968/Despacho360/actions/runs/47710800477) · [Regresión de permisos 47710806617](https://github.com/atreyu1968/Despacho360/actions/runs/47710806617): satisfactorias.
- La validación no equivale a conformidad fiscal ni a aceptación en la AEAT. El módulo fiscal sigue bloqueado para emisión real. Pendientes: subsanaciones de anulaciones, reconciliación de respuestas reales, flujo de remisión, revisión independiente y paquete actualizado.

## Anulaciones y conciliación RC1

- Seis casos XML de laboratorio: los cuatro anteriores y anulación por rechazo previo y sin registro previo en AEAT. [Validación oficial XSD 47711212195](https://github.com/atreyu1968/Despacho360/actions/runs/47711212195) satisfactoria, incluidas huellas independientes.
- Conciliación individual de resultados sintéticos y revisión única del último intento final con nota y huella de evidencia. No modifica resultados, no convierte duplicados en aceptados automáticamente, no genera nuevos registros reales y no realiza remisiones.
- [Manual de anulaciones y conciliación](docs/verifactu-anulaciones-conciliacion.md). Pruebas generales y capturas de la nueva revisión: [47711433561](https://github.com/atreyu1968/Despacho360/actions/runs/47711433561); conclusión pendiente de confirmación.
- El laboratorio es local y no fiscal. La conexión autorizada, el flujo productivo y la revisión independiente siguen pendientes.

## Segunda candidatura RC2

- [Notas de distribución RC2](docs/notas-rc2.md), con las evidencias previas y condiciones de aceptación.
- Revisión económica: cálculo en céntimos compartido, validación de conceptos y saldo antes de registrar operaciones, protección de presupuestos caducados y exportación con agregados independientes.
- Conciliación fiscal y pruebas visuales: [47711433561](https://github.com/atreyu1968/Despacho360/actions/runs/47711433561) satisfactoria. Capturas [81](docs/capturas/81-verifactu-rectificaciones-xml.png), [82](docs/capturas/82-verifactu-conciliacion.png) y [83](docs/capturas/83-verifactu-revision-registrada.png) publicadas.
- La RC2 se prepara como piloto, no versión definitiva de producción. Las pruebas nuevas de revisión económica y del paquete deben confirmarse en Actions. Se mantienen bloqueados la emisión fiscal y el tratamiento de datos reales.
