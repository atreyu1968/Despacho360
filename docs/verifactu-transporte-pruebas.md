# VERI*FACTU — transporte y respuestas de laboratorio (v0.24.0)

## Alcance

La pantalla Economía → Cola de remisión · pruebas no conecta con la AEAT. El adaptador solo prepara un sobre SOAP 1.1 con el lote fijo de v0.23.0. No hay URL configurable, cliente HTTP, certificado cargado, trabajador en segundo plano ni envío real. Se conservan el mensaje y las respuestas exclusivamente sintéticas en SQLite.

1. Preparar lote SOAP y confirmar el carácter local.
2. Descargar el mensaje de prueba si se desea inspeccionar.
3. Elegir un escenario y simular un intento.
4. Consultar el estado global, los estados de cada registro, el CSV ficticio, los errores y el XML de respuesta.
5. Ante falta de respuesta, respuesta inesperada o fallo de servidor, respetar el tiempo de espera del laboratorio y reintentar el mismo mensaje. No se repite automáticamente una respuesta final.

Solo se admite el lote fijo una vez por base de datos. Para ensayar escenarios finales diferentes se utilizan bases de datos de prueba separadas o las pruebas unitarias. No borrar registros históricos para liberar la cola.

## Seguridad y correspondencia

El analizador usa DOM con LIBXML_NONET, rechaza DTD y entidades, limita el tamaño y exige el espacio de nombres esperado. Correlaciona emisor, número, fecha y tipo de operación, pues alta y anulación pueden compartir identificador. Rechaza resultados incompletos, duplicados dentro de la respuesta o incoherentes con el resultado global. No interpreta un rechazo por duplicidad como aceptación del registro actual: conserva el estado previo comunicado para revisión. El XML de respuesta simulado no está validado contra el XSD de respuesta oficial.

Los mensajes y resultados de intentos se conservan; se verifica la huella del mensaje antes de simular un reintento. El control de tiempo es una simplificación local, no un motor completo de remisión reglamentario. El límite de 20 intentos es exclusivo del laboratorio; no se debe trasladar a producción como límite definitivo de reenvío. Los registros no se modifican por este procedimiento, y no se envían notificaciones.

## Preparación de una prueba externa futura

Fuente oficial: descripción de servicios web y documentación técnica:
https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html
https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica/wsdl-servicios-web.html

Para avanzar a una prueba real será preciso verificar las direcciones del WSDL oficial con acceso autorizado, disponer de un certificado electrónico y facultades de representación válidas, y preparar identidades y datos de prueba admitidos por la AEAT. No usar la identidad de los ejemplos públicos como si correspondiera al titular del certificado.

La futura configuración de certificados debe gestionarse en el servidor, fuera de la raíz web y del repositorio, con permisos mínimos, verificación TLS y política de rotación. No compartir certificados o contraseñas en chats, GitHub ni registros. No se ha implementado el almacenamiento ni el uso del certificado en esta versión. Los destinos de producción deben permanecer bloqueados durante las pruebas.

Quedan pendientes el cliente de red, el esquema de respuesta, pruebas externas con credenciales autorizadas, gestión de subsanaciones, conciliación de duplicados, control de flujo completo, integración con registros reales, QR y declaración responsable. La conformidad XSD de los registros de prueba de v0.23.0 no supone autorización de emisión.

## Validación adicional de respuestas frente al XSD

El flujo de validación descarga además RespuestaSuministro.xsd desde el mismo origen público de los esquemas de suministro, conserva su SHA-256 y valida fuera de línea cuatro respuestas sintéticas. La [documentación oficial de esquemas](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica/esquemas.html) remite al portal de desarrolladores con acceso por certificado; el origen público alternativo ya utilizado por CI permitió obtener el archivo en la ejecución 47710250633.

El primer ensayo validó aceptación total, parcial y rechazo, y rechazó un estado de envío inválido. Detectó que los campos IdPeticionRegistroDuplicado y EstadoRegistroDuplicado debían pertenecer al espacio de nombres SuministroInformacion.xsd. Se corrigen tanto la respuesta sintética como el lector. La nueva [ejecución 47710346592](https://github.com/atreyu1968/Despacho360/actions/runs/47710346592) concluyó correctamente: cuatro escenarios de respuesta validados frente al XSD oficial y rechazo de enumeración inválida.

Se valida el elemento de respuesta dentro del cuerpo SOAP, no la autenticación, el transporte TLS ni las reglas de negocio reales. Los errores sintéticos no son códigos oficiales para cada supuesto. No se realiza ninguna remisión ni se carga certificado.
