# Manual del personal — Despacho360 1.0.0-RC1

## 1. Acceso individual
El administrador debe habilitar una cuenta desde Profesionales, seleccionar el perfil e indicar el correo de acceso y una contraseña inicial. Comunique la contraseña por un canal seguro y cámbiela al iniciar sesión.

Acceda a la dirección del despacho con la ruta `/?p=team`. No utilice las credenciales de administración. La sesión individual tiene una duración máxima de ocho horas. Cierre sesión al terminar, especialmente en equipos compartidos.

[Pantalla de acceso individual](capturas/31-acceso-personal.png).

## 2. Profesional

[Área de trabajo del profesional](capturas/32-personal-profesional.png).
### Consultar la agenda
En Mis citas se muestran las citas asignadas a su cuenta. Las reservas se gestionan por recepción o administración.
### Gestionar expedientes
En Mis expedientes asignados, abra Actuaciones y seguimiento. Puede modificar el estado entre Abierto, En tramitación y Pendiente de cliente. El cierre y la reasignación quedan reservados al administrador.
### Registrar una actuación
Indique título, minutos dedicados y descripción. El profesional queda identificado automáticamente por su sesión; no puede registrar actuaciones en nombre de otra persona ni en expedientes ajenos o cerrados. Sus actuaciones aparecen en su historial y se integran en el cálculo de costes laborales estimados.
### Completar tareas
En Mis tareas, pulse Completar o Reabrir. Solo se modifican tareas asignadas a su cuenta. El responsable del expediente puede ser otro profesional.
### Restricciones
No se conceden permisos sobre el archivo documental, notas internas de administración, facturación, claves API, gestión de clientes ni configuración general.

## 3. Recepción

[Área de recepción](capturas/32-personal-recepcion.png).
### Registrar citas
Abra Nueva cita, seleccione un cliente ya registrado, profesional, servicio, fecha, hora y modalidad. Compruebe la identidad y solicitud del cliente antes de marcar la confirmación. El sistema verifica horario, bloqueos y conflictos en el servidor. La cita queda confirmada.
### Confirmar solicitudes
En Próximas citas, elija Confirmada para una solicitud pendiente que tenga cliente vinculado. Si aún no existe vinculación, debe revisarla el administrador. No vincule identidades basándose únicamente en una coincidencia de correo.
### Cancelar citas
Seleccione Cancelada y confirme haber comprobado la solicitud. Se conserva el registro histórico y se libera la franja. Si Resend está configurado, se prepara la notificación; el envío efectivo depende de la cola y del proveedor.
### Restricciones
No puede abrir fichas completas, modificar expedientes, asignar profesionales a expedientes, crear cuentas, consultar documentos económicos o acceder a archivos privados. La reprogramación administrativa sigue reservada al administrador; también existe autoservicio del cliente.

## 4. Dirección

[Indicadores de dirección](capturas/73-personal-direccion.png).
El perfil Dirección presenta indicadores agregados del despacho, expedientes abiertos por departamento y seguimiento económico interno (importes registrados, cobrados y pendientes). No muestra registros individuales ni sustituye la contabilidad oficial.

## 5. Seguridad
Use contraseñas exclusivas, no comparta credenciales y cierre sesión. Si cambia un permiso o se desactiva la cuenta, la sesión anterior queda revocada. El doble factor de administración todavía no se aplica a cuentas del personal. Consulte al administrador ante errores de acceso o solicitudes de información no autorizadas.

## 6. Matriz de permisos

| Operación | Profesional | Recepción | Dirección |
|---|---|---|---|
| Citas propias | Consulta | Agenda general | No |
| Registrar citas de clientes existentes | No | Sí | No |
| Confirmar/cancelar citas | No | Sí, con límites | No |
| Expedientes propios | Consulta y avance | No | Agregado |
| Registrar actuaciones propias | Sí | No | No |
| Completar tareas asignadas | Sí | No | No |
| Cerrar o reasignar expediente | No | No | No |
| Documentos privados | No | No | No |
| Indicadores económicos agregados | No | No | Sí |
| Administración general | No | No | No |

Este manual describe el alcance de la versión candidata 1.0.0-RC1. Las cuentas profesionales tienen perfiles fijos, no un editor arbitrario de permisos. Consulte la galería de capturas reales en el repositorio y utilice datos ficticios hasta finalizar la auditoría de seguridad.
