# Rectificaciones y subsanaciones XML — laboratorio RC1

## Alcance

Cuatro escenarios independientes con referencias SIM y datos fijos ficticios. El módulo no toma datos de la contabilidad ni modifica registros económicos. No genera facturas fiscales, no remite XML, no usa certificados. No se debe presentar ninguno de estos archivos. Cada escenario reproduce la secuencia cronológica local de dos registros; **no constituye un lote destinado a enviarse junto a la AEAT**. En particular, el segundo registro de subsanación presupone un resultado de aceptación o rechazo del primero que aquí se simula, no se ha recibido.

## Casos

| Caso | Base original | Cuota IGIC original | Base del segundo registro | Cuota del segundo registro | Total del segundo registro |
|---|---:|---:|---:|---:|---:|
| Diferencias (R1/I) | 1000,00 | 70,00 | -200,00 | -14,00 | -214,00 |
| Sustitución (R1/S) | 1000,00 | 70,00 | 800,00 | 56,00 | 856,00 |
| Subsanación (F1/S/N) | 1000,00 | 70,00 | 1000,00 | 70,00 | 1070,00 |
| Subsanación tras rechazo inicial (F1/S/X) | 1000,00 | 70,00 | 1000,00 | 70,00 | 1070,00 |

Los ejemplos de rectificación presuponen una causa compatible con R1, un único tipo positivo del 7 %, sin retenciones, recargo ni supuestos especiales. Se usa una nueva referencia y fecha para la rectificativa; se identifica la factura original. Por diferencias se refleja la variación con signo y no se añade ImporteRectificacion. Por sustitución se refleja el nuevo importe y se informan la base y cuota anteriores. Ambos ejemplos llegan a un resultado económico corregido de 856,00 €.

La subsanación conserva la clave de la factura, modifica únicamente RefExterna como ejemplo de dato del registro, y genera una nueva huella y fecha de generación. No es una rectificación económica ni sustituye una factura cuando la normativa exige rectificarla. Para un alta inicial previamente rechazada que no existe en la AEAT se ensaya RechazoPrevio X, no S. Se conserva el registro original.

## Acceso

Economía → VERI*FACTU · laboratorio → Rectificaciones y subsanaciones. Cada caso incluye una tabla y descarga XML exclusiva para administración. Se limita la descarga a GET y a cuatro nombres de escenario predefinidos.

## Comprobaciones

tests/vf_corrections_xml_test.py comprueba los cuatro casos, la identidad y referencias, la aritmética decimal, las banderas y las huellas SHA-256 recalculadas independientemente. El workflow verifactu-xsd.yml descarga los esquemas públicos oficiales y valida cada documento, incluido el rechazo de un tipo de rectificativa inválido. El workflow de accesos comprueba autorización y parámetros. El resultado depende de las ejecuciones de CI.

## Referencias

- AEAT, [preguntas frecuentes sobre procedimientos de facturación](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html), consultadas el 06/12/2026.
- AEAT, [descripción de servicios web v1.0.3, 28/07/2025](https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf), apartados 9.1.2 y 9.1.3.

Quedan fuera de esta revisión la selección jurídica automática del motivo R1–R5, el cálculo de supuestos tributarios complejos, la corrección de anulaciones, la asociación con respuestas reales, la emisión de facturas, la remisión y la conformidad legal. El XSD no valida por sí solo todos los requisitos materiales ni las reglas de negocio.

## Resultado verificado

La [ejecución 47710800477](https://github.com/atreyu1968/Despacho360/actions/runs/47710800477) superó la validación de los cuatro casos, incluyendo la comprobación independiente de huellas, referencias, IGIC y banderas; el XSD rechazó el tipo de rectificativa Z. La [auditoría de accesos 47710806617](https://github.com/atreyu1968/Despacho360/actions/runs/47710806617) también terminó correctamente. No se realizó ninguna remisión.
