# Selectores y listados paginados — revisión RC1

## Cambios
- Selectores de cliente en agenda, expedientes, recepción, archivo documental, portal administrativo, vinculación de citas, economía y contratos.
- Selectores de expedientes en procedimientos, costes y documentos vinculados. Se muestran 30 resultados por página; un elemento previamente seleccionado se conserva como opción adicional cuando no aparece en los resultados.
- Búsqueda por denominación o identificador mediante consultas parametrizadas. La respuesta solo incluye identificador y nombre/título. Administrador: clientes y expedientes; recepción: clientes. Usuarios públicos, clientes y otros perfiles no disponen de la consulta. Las validaciones de las operaciones POST no se relajan.
- Cuando cambia el cliente en economía o contratos se descarta la selección previa de expediente y se consulta el nuevo ámbito. Los documentos conservan el filtro de cliente. La búsqueda de expedientes abiertos excluye los cerrados.
- Los listados de economía, contratos, tareas y vencimientos muestran 50 registros por página. Los indicadores económicos se calculan sobre todos los documentos del filtro, no solo sobre los visibles.
- JavaScript local sin CDN. Se usa select nativo y controles de teclado; no se envían datos a terceros. Sin JavaScript se ofrecen los primeros 30 registros y el seleccionado, si procede; para acceder a otros registros se requiere JavaScript o abrir el contexto del cliente desde el CRM.

## Pruebas
El ensayo de carga conserva 5.000 clientes y 10.000 expedientes, además del resto de datos de la auditoría anterior. Comprueba límites, páginas distintas, búsqueda del cliente 5000, conservación de selección, ámbito de cliente y acceso anónimo denegado. Se amplía la medición a economía y tareas, con un límite de tamaño HTML de 150.000 bytes en los listados evaluados. Los ensayos de navegador comprueban búsqueda, ausencia de coincidencias, conservación de selección, permisos y cambio de cliente.

Las capturas 74-selector-clientes.png y 75-selector-expedientes-cliente.png se generan con datos ficticios en CI. No se afirma que estén publicadas hasta verificarlo.

La aplicación sigue siendo un piloto para datos ficticios. El trabajo no altera la emisión fiscal, ni valida integraciones externas. No se ha realizado todavía un ensayo prolongado de carga.

## Resultados de carga verificados

[Ejecución 47708371307](https://github.com/atreyu1968/Despacho360/actions/runs/47708371307): satisfactoria.

| Pantalla | HTML anterior | HTML optimizado | Tiempo actual |
|---|---:|---:|---:|
| Expedientes | 311769 B | 40099 B | 7,9 ms |
| Agenda | 292942 B | 21272 B | 6,6 ms |
| Rentabilidad | 605758 B | 29248 B | 29,4 ms |
| Economía | No medido | 19270 B | 8,7 ms |
| Tareas | No medido | 17455 B | 10,7 ms |

Se verificaron selección de cliente 5000, páginas sin solapamiento, conservación de selección, ámbito de cliente, respuesta con campos mínimos y rechazo de acceso anónimo. Se mantuvo una única reserva de ocho solicitudes concurrentes y un único cobro de dos simultáneos. Son mediciones puntuales de HTTP local en runner Ubuntu, no de navegador ni producción. Las pruebas nuevas de Chromium y sus capturas deben confirmarse por separado.
