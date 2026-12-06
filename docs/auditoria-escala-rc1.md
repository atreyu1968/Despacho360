# Auditoría de escala y concurrencia — RC1

## Hallazgos corregidos
- Agenda cronológica y listado de expedientes sin límite de registros: páginas de 50, acceso individual desde el calendario y búsqueda de expedientes. En el calendario se muestran hasta 20 tarjetas diarias, con acceso al listado completo del día. El listado de clientes ya estaba paginado.
- Consultas por expediente en el margen estimado: sustituidas por agregaciones SQL independientes que preservan el redondeo por profesional y la indicación de tarifas ausentes. Vista de 50 expedientes; CSV completo.
- Panel administrativo y Dirección: totales de líneas y cobros calculados por separado, evitando multiplicar registros en joins y consultas por documento.
- Índices adicionales sobre relaciones, fechas y estados de citas, expedientes, tareas, actuaciones, finanzas, peticiones documentales y cola de correo.
- Enlace histórico de GitHub Actions fuera del repositorio: reemplazado por URL absoluta. La ejecución 47707075608 falló únicamente en la comprobación de enlaces; sus pruebas de integración y capturas habían superado las comprobaciones.

## Ensayo reproducible
Workflow load.yml y tests/load_test.py crean una SQLite desechable y lanzan PHP CLI con cuatro trabajadores adicionales, en localhost. Datos: 5.000 clientes, 20 profesionales, 50.000 citas históricas, 10.000 expedientes, 10.000 documentos económicos internos, 10.000 tareas, 10.000 actuaciones y 10.000 costes directos. No se conectan servicios externos.

Se miden los tiempos y tamaños de respuesta en las pantallas principales, segunda página y CSV de margen. Se comprueba aritmética (incluida tarifa ausente), límites de listados y acceso directo a cita histórica. Ocho sesiones independientes solicitan la misma cita simultáneamente; solo una debe registrarse. Dos sesiones administrativas compiten por registrar el saldo completo de un documento: solo una debe aceptarse. Se verifica el estado final directamente en SQLite y las claves foráneas.

El ensayo [47707691329](https://github.com/atreyu1968/Despacho360/actions/runs/47707691329) terminó satisfactoriamente; se verificaron los registros finales y las métricas publicadas. El ensayo no mide saturación prolongada, capacidad de usuarios concurrentes de producción, TLS/Cloudflare, cargas de archivos grandes, recuperación en caso de caída ni rendimiento en el Proxmox del usuario.

## Pendientes de auditoría
- Formularios con selectores que incluyen todos los clientes o expedientes: medir tamaños y sustituir por búsqueda selectiva si la evidencia lo aconseja.
- Otros listados y exportaciones sin paginación/streaming: tareas, economía, contratos y documentos por cliente. CSV utiliza memoria para construir filas; XLSX tiene un límite explícito de 10.000 filas, PDF de 100.
- Calendario consulta el intervalo completo antes de limitar tarjetas; medir semanas de alta ocupación.
- Análisis antivirus dentro de algunas transacciones: medir contención y considerar análisis previo con revalidación de estado y huella.
- Revisión sistemática de autorización, gestión de sesiones, concurrencia de cambios de estado, integridad, privacidad y recuperación.

El piloto sigue restringido a datos ficticios. El módulo fiscal no emite facturas ni remite registros.

## Resultados observados

| Operación | Tiempo HTTP local | Tamaño HTML/CSV |
|---|---:|---:|
| Panel | 12,1 ms | 6.448 B |
| Clientes | 2,6 ms | 11.789 B |
| Expedientes | 11,3 ms | 311.769 B |
| Agenda | 13,2 ms | 292.942 B |
| Rentabilidad | 30,4 ms | 605.758 B |
| CSV de 10.000 expedientes | 87,5 ms | 1.080.606 B |
| Ocho reservas concurrentes | 39,8 ms | 1 aceptada, 7 rechazadas |
| Dos cobros concurrentes | 6,4 ms | 1 aceptado, 1 rechazado |

Medición individual en runner Ubuntu, sin TLS ni red externa, no es un percentil ni una garantía de capacidad de producción. El peso de los selectores completos sigue siendo un candidato claro a optimización.
