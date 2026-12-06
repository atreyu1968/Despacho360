# Anulaciones y conciliación — laboratorio RC1

## Escenarios independientes

El módulo de laboratorio incluye seis escenarios fijos con referencias SIM. Los dos últimos son:

- Anulación por rechazo: alta ficticia aceptada, anulación ficticia rechazada y nueva anulación con SinRegistroPrevio=N y RechazoPrevio=S.
- Anulación sin registro previo en AEAT: alta ficticia rechazada y anulación con SinRegistroPrevio=S y RechazoPrevio=N.

La aceptación o rechazo previo es una hipótesis del ejemplo, no una respuesta obtenida. Los XML son secuencias locales de estudio; no son lotes que deban remitirse juntos. Las anulaciones no llevan desglose económico de alta. Se conserva la clave de la factura anulada y se recalcula la huella enlazada con el registro inmediatamente anterior.

Referencia: AEAT, descripción de servicios web v1.0.3, apartados 9.2.2 y 9.2.3, https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf .

## Conciliación

En Cola de remisión · laboratorio, los resultados individuales se clasifican como aceptados en simulación, aceptados con incidencias, rechazados o duplicados por contrastar. No se convierte automáticamente un duplicado en un registro aceptado. Los fallos de transporte no ofrecen conciliación individual. La revisión no implica subsanar, rectificar, remitir o aceptar fiscalmente.

El administrador puede registrar una única conclusión del último intento final con resultados individuales. Se conserva la nota, la fecha, la clasificación y SHA-256 de la respuesta XML y el JSON original. Se rechazan revisiones duplicadas y de intentos anteriores; los registros de revisión tienen triggers de inmutabilidad. No es una protección ante un administrador del servidor con acceso directo a la base de datos. Se conserva el estado original de la cola.

## Evidencias

La ejecución [47711212195](https://github.com/atreyu1968/Despacho360/actions/runs/47711212195) ha validado los seis escenarios de rectificación, subsanación y anulación con el XSD oficial de suministro, las huellas recalculadas independientemente y las referencias. También superó los cuatro escenarios de respuesta. El ensayo no verifica reglas materiales ni aceptación efectiva.

Se han añadido pruebas de clasificación, acceso, revisión única y rechazo de intentos previos, así como capturas 82 y 83 de conciliación y revisión registrada. Su publicación depende del resultado del flujo general de pruebas.

## Límites

No hay transporte AEAT, certificados ni conexión externa. No se genera una nueva factura ni un registro fiscal real desde una incidencia. Las correcciones permanecen aisladas de los datos del despacho. Sigue pendiente el tratamiento de respuestas reales, el flujo productivo y la revisión jurídica y de seguridad independiente.
