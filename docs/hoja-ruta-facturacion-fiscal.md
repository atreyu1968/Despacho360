# Hoja de ruta de facturación fiscal — revisión 6 de diciembre de 2026

## Estado de la versión 0.20.0

La emisión de facturas fiscales permanece bloqueada. El laboratorio genera exclusivamente referencias SIM, independientes de los borradores económicos y de cualquier numeración fiscal futura. No contiene conectores de envío a la AEAT ni certificados electrónicos, ni se presenta como un sistema conforme.

## Fuentes oficiales consultadas

- Reglamento de facturación (Real Decreto 1619/2012): https://www.boe.es/eli/es/rd/2012/11/30/1619
- Reglamento de sistemas informáticos de facturación (Real Decreto 1007/2023): https://www.boe.es/eli/es/rd/2023/12/05/1007
- Real Decreto-ley 43/2026, de 24 de noviembre: https://www.boe.es/eli/es/rdl/2026/11/24/43
- Información técnica AEAT y entorno de pruebas externas: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html
- FAQ AEAT sobre ámbito de aplicación, incluidas las especialidades de Canarias: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/cuestiones-generales-ambitos-aplicacion.html
- FAQ AEAT sobre declaración responsable: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html

Según la información actualizada de la AEAT consultada en la fecha de esta revisión, el nuevo plazo de adaptación de los obligados tributarios afectados es anterior al 6 de octubre de 2028. Esta fecha no exime de comprobar el ámbito de aplicación, las obligaciones de productores y comercializadores ni las reglas de facturación electrónica B2B. Verificar de nuevo antes de publicar.

## Orden de implementación

1. Laboratorio local: datos ficticios del emisor, series SIM independientes, control de duplicados, desglose de bases y cuotas, separación de total antes de retenciones e importe a pagar, instantánea local y comprobación de secuencia. Implementado de forma preliminar.
2. Modelo fiscal completo: emisor y destinatario, domicilios, identificación nacional y extranjera, fechas de emisión y operación, series y numeración legal, clases de factura y supuestos tributarios. Validar IGIC, IVA, exención, no sujeción, inversión del sujeto pasivo, regímenes especiales, descuentos, anticipos y rectificaciones. No deducir automáticamente el tratamiento fiscal de la sede.
3. Registros oficiales de alta y anulación: campos, esquemas XML, reglas de validación, algoritmo oficial de huella, encadenamiento, zona horaria, información del sistema informático y conservación. Diferenciar anulación de registro de rectificación de factura.
4. Integración VERI*FACTU: portal externo de pruebas, autenticación autorizada, XML/SOAP y validación de esquemas, respuesta por registro, colas, recuperación de errores y contingencias, sin duplicar registros. No enviar datos reales durante desarrollo.
5. Documento fiscal: campos obligatorios, desglose correcto, QR reglamentario y leyenda VERI*FACTU cuando proceda. No mostrar QR o leyenda de conformidad en simulaciones.
6. Seguridad y conservación: controles de acceso, integridad, trazabilidad, copias, recuperación y pruebas de concurrencia. Una restauración no puede reiniciar la numeración ni perder registros ya remitidos.
7. Facturación electrónica B2B: análisis separado de los requisitos del RD 238/2026 y desarrollo de formatos e intercambio exigibles, cuando proceda.
8. Validación con documentación vigente, asesoramiento fiscal y revisión técnica; declaración responsable del productor para la versión exacta únicamente cuando se acredite el cumplimiento. Hasta entonces, mantener bloqueada la emisión.

## Límites del laboratorio

La huella SHA-256 local de una instantánea JSON no es el algoritmo oficial de la AEAT. Las restricciones y disparadores SQLite previenen cambios mediante el flujo ordinario, pero no garantizan inalterabilidad ante un administrador del servidor ni ante una restauración. El laboratorio se limita a borradores positivos de operaciones interiores ordinarias con tipo positivo; las reglas fiscales y el domicilio no se validan jurídicamente. No es un registro de facturación oficial, no produce factura fiscal ni genera numeración fiscal. No deben utilizarse datos personales o fiscales reales.
