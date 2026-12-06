# Laboratorio técnico VERI*FACTU — v0.22.0

## Huella

Implementación aislada en public/vf_technical.php basada en la especificación AEAT 0.1.2 de 27/08/2024: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica/algoritmo-calculo-codificacion-huella-hash.html

Los tres casos públicos (primera alta, alta sucesiva, anulación) están en tests/vf_hash.php. El módulo concatena los campos en el orden descrito, conserva la representación decimal de entrada, elimina espacios periféricos y calcula SHA-256 hexadecimal en mayúsculas. No sustituye una validación de los campos, importes, fechas, identidad o reglas de negocio. La cadena JSON del laboratorio fiscal previo sigue siendo una cadena de simulación independiente, no una cadena oficial.

En Economía → VERI*FACTU · laboratorio se visualizan los resultados y se descarga XML de diagnóstico con un espacio de nombres propio. No es un registro de alta o anulación oficial ni puede remitirse a la AEAT.

## Validación de esquemas fuera de línea

La página oficial de esquemas es https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica/esquemas.html

Los XSD no se han incorporado porque no se pudo recuperar su contenido desde esta sesión. El operador de pruebas deberá descargar el conjunto oficial completo, guardar su versión, fecha y hashes, y conservar sus dependencias locales. No utilice esquemas de terceros no verificados. Las referencias externas deben prepararse y revisarse localmente antes de validar; el validador rechaza dependencias remotas o fuera del directorio. No se descargan esquemas en cada petición web.

En un contenedor de pruebas, instale python3-lxml y ejecute:
    /usr/bin/python3 /opt/despacho360/ops/validate_xml.py --bundle /ruta/xsd-oficial --schema SuministroLR.xsd --xml /ruta/registro-ficticio.xml

La herramienta solo comprueba la conformidad estructural frente al XSD proporcionado. No acredita la validez jurídica, la corrección de los datos o la aceptación por la AEAT. El XML de diagnóstico del laboratorio no está diseñado para pasar el XSD oficial. Falta construir el registro completo conforme al esquema vigente, incluyendo el sistema informático, desglose tributario, destinatarios y encadenamiento de altas y anulaciones. No se ha habilitado SOAP, autenticación, certificados, QR fiscal, ni transmisión de registros.
