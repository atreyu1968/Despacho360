# Documento y QR de laboratorio — v0.25.0

Referencia: AEAT, Detalle de las especificaciones técnicas del código QR y URL del servicio de cotejo, versión 0.5.0 (10/12/2025), secciones 2–6:
https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/DetalleEspecificacTecnCodigoQRfactura.pdf

El QR tributario de una factura en el ámbito aplicable debe cumplir las especificaciones de tamaño, corrección de errores M, ubicación y contenido. El símbolo se sitúa al inicio y una sola vez. La URL contiene NIF del emisor, serie/número, fecha e importe total, con codificación URL de caracteres especiales.

## Alcance implementado

- Función offline vf_qr_test_url: construye exclusivamente la URL del entorno de pruebas y valida longitud/formato básico de campos. No valida jurídicamente el NIF ni realiza consultas. El ejemplo contiene un ampersand codificado como %26.
- PDF con datos ficticios fijos, concepto de servicio profesional, base 100 euros, IGIC 7 euros y total 107 euros, coherente con el primer registro del lote sintético.
- El QR del PDF NO es tributario: contiene texto fijo DESPACHO360:SIMULACION:SIM-XML-000001:NO-REMITIR, sin URL. El símbolo tiene dimensión activa nominal de 35 mm, contraste blanco/negro, nivel M, zona de silencio de cuatro módulos y aparece al inicio de la primera página. No se imprime leyenda que afirme que la factura es verificable.
- La prueba tests/vf_qr_test.py genera el PDF, rasteriza la primera página, decodifica el QR con zbarimg y compara literalmente el contenido. Comprueba también los avisos y el importe. La revisión visual y las pruebas de impresión física siguen pendientes.
- Instalaciones existentes: ejecutar enable-pdf.sh, que incorpora python3-qrcode además de ReportLab. No se requiere ningún proveedor QR externo.

## Certificado

check-vf-certificate.sh recibe exclusivamente un certificado público PEM y muestra fechas y huella SHA-256 mediante OpenSSL. Rechaza archivos que contengan claves privadas PEM. No pide contraseñas, no extrae claves, no se conecta a servicios externos. La comprobación de caducidad no verifica el inicio de vigencia, la cadena de confianza, revocación, capacidad de representación ni correspondencia con una clave privada.

El cliente de red, la identificación autorizada de pruebas externas, el almacenamiento seguro de credenciales, las pruebas de conexión y la remisión efectiva siguen pendientes. No se debe subir ningún certificado privado a GitHub ni compartir contraseñas en el chat.

El documento es una demostración técnica, no una factura fiscal. No es apto para envío ni cotejo ante la AEAT.
