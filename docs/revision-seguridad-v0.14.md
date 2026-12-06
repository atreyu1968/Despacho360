# Consolidación y revisión de seguridad — v0.14.0

## Alcance

Revisión de los puntos de entrada, autenticación, permisos, carga de archivos, claves de proveedores y scripts de instalación/mantenimiento. Se trata de una revisión interna del desarrollo, no de una auditoría independiente ni de una certificación RGPD.

## Cambios realizados

| Hallazgo | Medida |
|---|---|
| Sesión del administrador sin caducidad explícita | Caducidad absoluta de 8 horas e inactividad de 30 minutos. Las sesiones antiguas deben volver a iniciar sesión. |
| Restaurar datos podía dejar sesiones antiguas válidas | Generación de sesión externa a SQLite, renovada al restaurar, y comprobada en cada petición. |
| El actualizador solo validaba index.php | Validación de todos los archivos PHP y diagnóstico de esquema en una copia de la base de datos antes de modificar la instalación. |
| Riesgo de actualización mientras se escriben datos | Bloqueo de mantenimiento, detención del servicio PHP-FPM dedicado al contenedor y del temporizador de correo. Si hay un envío en curso, no continúa. |
| Copia sin comprobación de integridad | SQLite online backup, integridad, referencias y permisos 0600; SHA-256 como control de corrupción accidental. |
| Riesgo de reenviar mensajes al restaurar una copia | Resend e IA desactivados y mensajes pendientes/en proceso marcados para revisión. |
| Instalador sin comprobación completa de esquema | Diagnóstico CLI con usuario www-data, PHP cURL, sesiones propias en instalaciones nuevas. |

## Pendientes críticos antes de producción

- Realizar una prueba real de instalación, actualización, interrupción y restauración en un contenedor Ubuntu de pruebas. Los scripts detienen el servicio PHP-FPM; solo deben utilizarse en un contenedor dedicado.
- Comprobar HTTPS extremo cliente/proxy y cookies Secure mediante DESPACHO_HTTPS=1 cuando se configura el túnel. No confiar en cabeceras de proxy no verificadas. Limitar acceso directo al backend.
- Revisión independiente de autorización, CSRF, sesiones, carga de archivos y dependencias; permisos de empleados todavía limitados y sin MFA.
- Antivirus/sanitización y límites de almacenamiento para archivos procedentes del portal. Las subidas se validan por tipo y tamaño y se mantienen en revisión, pero no se certifica ausencia de malware.
- Cifrado de copias externas, gestión y rotación de claves, política de conservación y borrado. Las claves API no están cifradas en reposo. Las copias locales contienen datos y documentos; su hash no prueba autenticidad frente a un atacante.
- Validar tratamiento de datos, información de privacidad, contratos de proveedores y respuesta ante incidencias. No usar datos personales reales hasta completar estos controles.
- Facturación fiscal y VERI*FACTU siguen pendientes. Los documentos económicos son borradores internos.
- Pruebas reales de Resend y OpenAI con credenciales autorizadas; no se realizan envíos en CI.
- Multiempresa: diseño de instancias independientes, sin aprovisionamiento ni prueba cruzada de aislamiento.

## Pruebas previstas en CI

Sintaxis PHP y Bash, copia SQLite verificada (incluye detección de referencias inválidas y protección contra sobrescritura), mantenimiento HTTP 503, revocación global de sesiones, diagnóstico de esquema, suite funcional acumulada y capturas reales en Chromium.

No se ejecuta systemd ni se realiza una restauración destructiva sobre instalaciones reales en estas pruebas. Consultar el resultado de GitHub Actions correspondiente al commit.
