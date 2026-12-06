# Manual de administración — Despacho360 1.0.0-RC1

## Finalidad y alcance

Organizar la atención al cliente, expedientes y trabajo profesional de un único despacho. Es una versión piloto: utilice exclusivamente datos ficticios. El módulo fiscal es un laboratorio sin emisión ni remisión real.

## 1. Preparación inicial

Instale en un contenedor Ubuntu dedicado conforme a [la guía operativa](guia-operativa-seguridad.md). Acceda con la contraseña administrativa creada durante la instalación. Desde Administración → Comprobar instalación revise las capacidades locales; un resultado Disponible no certifica el funcionamiento de los servicios externos. Active el segundo factor desde Seguridad y conserve un procedimiento de recuperación root. Configure la identidad corporativa en Organización e Identidad corporativa. Defina departamentos, sedes, profesionales y cuentas individuales.

[Captura del panel](capturas/40-panel-redisenado.png) · [Identidad corporativa](capturas/41-identidad-corporativa.png) · [Ficha profesional](capturas/29-ficha-profesional.png)

[Diagnóstico de instalación](capturas/71-diagnostico-instalacion.png) · [Ayuda integrada](capturas/72-ayuda-integrada.png).

## 2. Organización y catálogo

En Profesionales, cree la ficha, asigne departamento y sede, y opcionalmente incorpore fotografía. Configure el perfil Profesional, Recepción o Dirección. No comparta la cuenta administrativa. En Servicios, defina denominación, duración en múltiplos de 15 minutos y tarifa orientativa. En Disponibilidad, configure el horario de cada profesional y sus bloqueos. Los cambios de duración no recalculan citas ya registradas.

[Disponibilidad](capturas/12-disponibilidad.png) · [Edición de servicios](capturas/48-edicion-servicio.png)

## 3. Atención y CRM

Cree la ficha de cliente con identificación, datos de contacto y régimen tributario orientativo. Complete los contactos y registre las interacciones pertinentes. No introduzca datos reales durante el piloto.

En Agenda consulte el calendario diario, semanal o mensual. Cree citas internas o revise solicitudes públicas pendientes. Si el correo coincide con una ficha existente, compruebe la identidad antes de vincularla. Confirme, cancele o reprograme desde la cita. Un conflicto conserva el registro original. La modalidad de videollamada es informativa; no crea una reunión de vídeo.

[Calendario semanal](capturas/11-calendario-week.png) · [Reprogramación](capturas/49-reprogramacion-administrativa.png)

## 4. Expedientes y procedimientos

Abra un expediente, vincúlelo al cliente y al responsable e indique vencimiento y asunto. Cree tareas, registre actuaciones y minutos, y solicite documentos. Las plantillas generan tareas y peticiones a partir de una fecha de referencia; revise los plazos, pues son días naturales de organización interna, no vencimientos legales. No puede cerrar un expediente con tareas pendientes.

[Detalle de expediente](capturas/16-expediente-detalle.png) · [Plantillas](capturas/52-plantillas-procedimientos.png)

## 5. Documentación y portal

En Documentos, seleccione cliente y, en su caso, expediente. Suba PDF, PNG o JPEG de hasta 5 MB. Se conserva el historial de versiones. En Portal clientes, habilite la cuenta del cliente y seleccione explícitamente las versiones que puede descargar. No comparta automáticamente todas las versiones.

Las entregas del cliente quedan pendientes de revisión. Use un entorno seguro, compruebe el antivirus cuando esté habilitado y acepte o rechace con motivo. La protección no garantiza ausencia de malware. Deshabilitar una cuenta revoca sus sesiones. No envíe contraseñas por canales inseguros.

[Archivo documental](capturas/15-archivo-documental.png) · [Administración del portal](capturas/26-administracion-portal.png) · [Revisión de entregas](capturas/35-revision-documental.png)

## 6. Economía

Cree presupuestos, añada conceptos e indique tipo de impuesto y retención bajo supervisión profesional. Presente el presupuesto; cuando se acepte, conviértalo en borrador económico interno. Registre cobros sin superar el saldo pendiente. Las igualas generan borradores mensuales sin duplicar periodo. Los informes de rentabilidad utilizan minutos y tarifas actuales y costes directos; no representan una cuenta de resultados oficial.

Descargue informes CSV o XLSX y documentos PDF. Los documentos económicos son internos: no emitirlos como facturas fiscales. El laboratorio VERI*FACTU usa datos sintéticos, sin comunicación con AEAT.

[Presupuesto](capturas/21-presupuesto.png) · [Contratos](capturas/37-contratos-igualas.png) · [Rentabilidad](capturas/39-rentabilidad-expedientes.png)

## 7. Comunicaciones e IA

Configure Resend con un remitente verificado y una clave autorizada fuera del repositorio. Antes de activar el temporizador, compruebe el dominio, destinatarios y contenido de plantillas; un mensaje aceptado por Resend no implica entrega. Consulte la cola.

El asistente de IA permite preparar prompts sin API y, opcionalmente, generar borradores con OpenAI. Introduzca solo información ficticia o anonimizada, autorice cada solicitud externa y revise el resultado. No hay acciones automáticas, acceso a archivos del cliente ni envío autónomo.

## 8. Mantenimiento

Realice copias con backup.sh y programe el temporizador si procede. Conserve copias externas cifradas y pruebe restauración en otra instancia. Actualice desde GitHub con update.sh; si el mantenimiento queda activo tras un fallo, no lo retire sin revisar los datos y servicios. Las claves API y la configuración externa deben protegerse aparte. Consulte [la guía operativa](guia-operativa-seguridad.md) y [la revisión de seguridad](revision-seguridad-v0.14.md).

## 9. Incidencias frecuentes

- Cita no disponible: revisar horario, duración, bloqueos y conflictos.
- Cliente duplicado: verificar la identidad y utilizar la ficha correspondiente.
- Documento rechazado: revisar formato, tamaño, estado de solicitud y antivirus.
- PDF/XLSX no disponible: comprobar dependencias y acceso desde Comprobar instalación.
- Correo pendiente: comprobar configuración y temporizador; no repetir envíos a ciegas.
- Facturación: la emisión está bloqueada de forma deliberada; no existe activación fiscal en esta versión.

La galería [de capturas](capturas/) se genera con datos ficticios. Consulte los resultados de CI correspondientes a su versión; el manual no sustituye una auditoría ni una prueba de instalación.
