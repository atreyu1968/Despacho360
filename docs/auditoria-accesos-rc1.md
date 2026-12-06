# Auditoría de accesos y separación de datos — RC1

## Alcance
Revisión interna de permisos de una única instancia con datos sintéticos. No es una auditoría independiente ni certificación de seguridad. Las sedes no aíslan datos entre empresas.

## Matriz
| Función | Administración | Profesional | Recepción | Dirección | Cliente | Anónimo |
|---|---|---|---|---|---|---|
| CRM y expedientes generales | Sí | No | No | No | No | No |
| Citas | Todas | Asignadas | Gestión de citas | Agregados | Propias | Solicitud pública |
| Tareas | Todas | Asignadas | No | Agregados | No | No |
| Actuaciones | Todas | Expediente asignado abierto | No | No | No | No |
| Buscador de clientes | Sí | No | Sí | No | No | No |
| Buscador de expedientes | Sí | No | No | No | No | No |
| Documentos privados | Todos | No | No | No | Versión propia compartida | No |
| Presupuestos | Todos | No | No | Agregados económicos | Propios presentados/aceptados/rechazados | No |
| Exportaciones y configuración | Sí | No | No | No | No | No |
| Laboratorio fiscal | Sí | No | No | No | No | No |

El personal puede descargar su propia fotografía. Recepción puede ver información necesaria para gestionar citas generales y los nombres de clientes. Las solicitudes públicas están disponibles a cualquier visitante del piloto autorizado por la protección perimetral. Las tareas asignadas a un profesional pueden pertenecer a expedientes de otro responsable.

## Correcciones
- Caducidad absoluta de 8 horas e inactividad superior a 30 minutos para las tres clases de sesión; se rechazan marcas temporales faltantes, futuras o incoherentes. Las sesiones antiguas de personal/clientes sin marca de actividad se invalidan al actualizar.
- Limitación de intentos de cambio de contraseña del personal. Longitud de contraseña de acceso del cliente coherente con la creación de la cuenta.
- Las rutas de lectura privada solo aceptan GET, evitando ejecutar descargas/auditorías mediante POST.
- Registro general de auditoría con tipo de actor e identificador de cuenta de cliente/personal cuando procede. Se registran inicios/cierres de sesión y operaciones individuales adicionales. Historial previo: Sin atribuir; no se reconstruye retrospectivamente. Administrador único sin identificador individual. Los registros directos de scripts antiguos pueden seguir sin atribuir. No es un registro inmutable frente a acceso directo al servidor.

## Pruebas
Workflow access.yml: pruebas deterministas de límites de caducidad y casos HTTP en base temporal con dos clientes, dos profesionales, recepción, dirección y visitante. Se comprueba acceso a rutas privadas, aislamiento de documentos/expedientes/presupuestos, rechazo de cambios ajenos, ámbito de consultas, métodos, revocación de cuenta y compartición, ausencia de cambios en registros tras rechazos, y atribución de operaciones autorizadas. Las pruebas no usan información real ni servicios externos.

## Pendientes
Pruebas prolongadas, inspección visual multirresolución, auditoría independiente de vulnerabilidades, revisión de controles de proxy y autorización concurrente durante revocación, protección de datos, firma y conservación de auditoría. La caducidad temporal se verifica mediante pruebas unitarias deterministas; no mediante espera real de ocho horas. No se garantiza el aislamiento entre sedes o múltiples despachos en una misma instancia.

## Resultado comprobado

La [ejecución 47708943518](https://github.com/atreyu1968/Despacho360/actions/runs/47708943518) concluyó satisfactoriamente. El registro del trabajo 146269854975 confirma las 208 comprobaciones contabilizadas de perfiles y objetos, las pruebas adicionales de métodos, conservación de registros tras rechazos, revocación y atribución de actores, y los límites temporales deterministas. No se ha ejecutado una auditoría independiente ni una instalación en Proxmox.
