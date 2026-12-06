# Protocolo de aceptación — Despacho360 1.0.0-rc.1 (piloto)

## Objetivo y alcance
Comprobar el núcleo de gestión de un único despacho en un contenedor Ubuntu dedicado, con datos ficticios. La candidatura no autoriza el tratamiento de datos reales, la publicación abierta ni la emisión fiscal. La versión estable de producción exige una revisión independiente y los controles pendientes indicados abajo. No activar integraciones externas sin autorización.

## Registro de ejecución
- Versión y commit exactos:
- Fecha y operador:
- Entorno (Ubuntu, PHP, Nginx, SQLite, Proxmox):
- Dominio privado de prueba:
- Evidencias (capturas y resultados, sin credenciales):
- Resultado por caso: Conforme / No conforme / No ejecutado.
- Incidencias, responsable y decisión:

## A. Aceptación funcional del piloto
| ID | Acción | Resultado esperado |
|---|---|---|
| A01 | Instalar en contenedor nuevo | Nginx y FPM activos; login HTTP privado; dependencias PDF/XLSX disponibles. |
| A02 | Crear dos clientes ficticios, tres perfiles de personal y un servicio | Fichas y roles correctos; no compartir cuenta de administrador. |
| A03 | Configurar horario y bloqueo; reservar dos citas incompatibles | Una reserva válida; rechazo del solapamiento. |
| A04 | Solicitar cita pública y vincular identidad comprobada | Solicitud pendiente y posterior confirmación; no duplicar cliente. |
| A05 | Reprogramar y cancelar | Se conserva historial y se libera franja; conflicto no altera original. |
| A06 | Crear expediente y aplicar procedimiento | Tareas y documentos previstos, vencimientos relativos y rechazo de duplicados. |
| A07 | Acceder como profesional, recepción y dirección | Solo funciones autorizadas; expediente ajeno inaccesible. |
| A08 | Cargar dos versiones de un documento y compartir una | Solo la versión autorizada es descargable por su cliente. |
| A09 | Enviar una solicitud documental desde el portal y revisar entrega | Cuarentena lógica, comprobación de integridad, aceptación o rechazo. |
| A10 | Acceder como el segundo cliente | No puede consultar documentación ni expedientes ajenos. |
| A11 | Presentar presupuesto y aceptar desde portal | Decisión registrada; conversión única en borrador interno. |
| A12 | Registrar cobro y generar iguala mensual | Rechazo de sobrecobro y de periodo duplicado. |
| A13 | Descargar CSV/XLSX y PDF | Importes numéricos, identificadores como texto; documentos internos. |
| A14 | Preparar prompt de IA sin API | Borrador revisable sin comunicación externa. |
| A15 | Consultar laboratorio fiscal | Solo referencias SIM; no facturas fiscales, no remisión. |
| A16 | Activar TOTP administrativo | Acceso con segundo factor y revocación de sesiones previas. |
| A17 | Copiar, actualizar y restaurar en entorno de ensayo | Datos conservados en actualización; restauración revoca sesiones y desactiva integraciones. |
| A18 | Comprobar ClamAV | Archivo limpio admitido; marcador de prueba rechazado; fallo bloqueado. |
| A19 | Navegar a 1280×720 y móvil | Menús utilizables; revisar legibilidad y acciones principales. |

## B. Aceptación de la instalación concreta
| ID | Prueba | Criterio |
|---|---|---|
| B01 | Proxmox y Cloudflare Access | Solo cuentas autorizadas acceden; origen restringido mediante firewall. |
| B02 | HTTPS | Certificado válido en navegador, cookies Secure, sesión y cierre correctos. |
| B03 | ClamAV | Firmas oficiales actualizadas, recursos y tiempos adecuados; prueba con archivos de laboratorio. |
| B04 | Resend | Remitente verificado, un correo ficticio autorizado a un buzón controlado, comprobar ID y recepción; revisar cola antes de habilitar temporizador. |
| B05 | OpenAI | Proyecto y clave autorizados, límites de gasto; una solicitud ficticia y revisión humana; sin datos de clientes. |
| B06 | Copias externas | Copia cifrada, ubicación separada, política de conservación y restauración probada. |
| B07 | Actualización | Copia previa, commit conocido, actualización y verificación de servicios. |

B04 y B05 son pruebas opcionales para un piloto sin integraciones; si no se ejecutan, mantenerlas desactivadas. No se deben incluir las claves en evidencias, chats, ZIP o repositorio.

## C. Bloqueos para producción

- Auditoría independiente de seguridad y privacidad, incluyendo autorización por objeto, sesiones, dependencias, datos, retención y respuesta a incidentes.
- Aceptación de la instalación concreta y medidas de protección de datos, contratos con proveedores y controles operativos.
- Fiscal: modelo completo, rectificaciones oficiales, comunicación autorizada con entorno AEAT, gestión de subsanaciones y registros reales, conservación y recuperación fiscal, QR fiscal, declaración responsable, facturación electrónica B2B cuando proceda. No emitir con el laboratorio.
- No declarar conformidad legal, seguridad garantizada ni versión 1.0 estable de producción a partir de pruebas sintéticas.

## Evidencias previas verificadas
- Instalación y recuperación Ubuntu: ejecución 47705374704.
- TOTP y servicio de copia programada: ejecución 47705733327.
- Suite acumulada v0.27.0 e integridad documental: ejecución 47705788553.
- ClamAV con marcador local inofensivo: ejecución 47706311954.
- XML sintético frente a XSD oficial: ejecución 47703837098.

Las evidencias anteriores corresponden a sus commits, no certifican automáticamente el commit candidato. Repetir las suites para el candidato y conservar el resultado.

## Decisión de aceptación
Piloto: se acepta únicamente cuando A01–A19 y las condiciones B aplicables se comprueban en el entorno previsto. Las incidencias bloqueantes deben corregirse o impedir el uso de la función. Producción: no autorizada hasta cerrar C y realizar evaluación técnica y jurídica de la versión exacta.
