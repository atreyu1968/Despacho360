# Estabilidad y contención de escritura — RC1

## Ensayo inicial verificado
[Ejecución 47709720512](https://github.com/atreyu1968/Despacho360/actions/runs/47709720512), satisfactoria. Seis sesiones independientes, 80 rondas por sesión, 480 consultas, 48 actuaciones y 48 cobros: 576 operaciones en 4,08 s. El ensayo comprueba los resultados y la integridad de SQLite. No equivale a una prueba prolongada.

| Operación | Mediana | P95 | Máximo |
|---|---:|---:|---:|
| Consulta | 6,51 ms | 26,75 ms | 50,85 ms |
| Actuación | 6,82 ms | 20,88 ms | 22,54 ms |
| Cobro | 6,48 ms | 15,88 ms | 34,39 ms |

RSS agregado de los procesos PHP: inicio 163608 KiB, pico 165412 KiB, final 163624 KiB (16 muestras). RSS puede contabilizar memoria compartida más de una vez; no demuestra ausencia de fugas. El ensayo usa el servidor PHP CLI multiproceso en localhost, no Nginx/PHP-FPM bajo carga ni Cloudflare.

## Ensayo ampliado
Se ha aumentado la pausa por ronda a 0,75 s para exigir una duración mínima de 60 s. Se mantienen los 576 resultados verificados. El workflow endurance.yml conserva los resultados JSON. La nueva ejecución deberá comprobarse; incluso un minuto no constituye un ensayo de horas ni una garantía de capacidad de producción.

## Reducción de bloqueos
Se desplaza el análisis de archivos de doc_add, doc_version, portal_upload y portal_upload_accept fuera de la transacción de escritura BEGIN IMMEDIATE. Antes de escribir se revalidan los objetos, el ámbito del cliente y, en las operaciones administrativas de incorporación, la sesión. Al aceptar una entrega se vuelve a verificar la integridad y se compara la huella con la del archivo analizado. Si otro usuario cambia el estado de la entrega o solicitud durante el análisis, se rechaza la operación. El antivirus sigue siendo obligatorio cuando está configurado. No se altera el archivo ni se rebaja la protección para mejorar tiempos.

Queda pendiente medir la contención durante análisis reales, revisar las cargas de fotografía y marca (también realizan análisis), y comprobar regresiones y concurrencia de entregas. No se ha medido el impacto de esta modificación en tiempos de ClamAV.

## Auditoría visual
La ejecución 47709336345 superó la integración pero falló por exigir menú administrativo en la ruta pública de ayuda. Se corrige el listado de rutas y se guarda el diagnóstico de forma incremental. Las ejecuciones intermedias se cancelaron al publicarse cambios. Se debe confirmar una ejecución completa antes de declarar superada la auditoría visual.

El piloto sigue destinado a datos ficticios. La facturación fiscal real y la publicación abierta permanecen fuera del alcance validado.

## Ensayo ampliado verificado

[Ejecución 47709912968](https://github.com/atreyu1968/Despacho360/actions/runs/47709912968): 60,91 segundos, seis sesiones, 576 operaciones y cero errores. 480 consultas, 48 actuaciones y 48 cobros verificados en SQLite.

| Operación | Mediana | P95 | Máximo |
|---|---:|---:|---:|
| Consulta | 6,71 ms | 24,59 ms | 44,62 ms |
| Actuación | 8,50 ms | 26,94 ms | 32,32 ms |
| Cobro | 6,93 ms | 16,44 ms | 30,13 ms |

RSS agregado: inicio 161980 KiB, pico 168216 KiB, final 165096 KiB, 240 muestras. El ensayo no demuestra estabilidad durante horas ni bajo PHP-FPM en producción. Las modificaciones de contención documental no se han medido con archivos y ClamAV simultáneos.
