# Diseño de despliegue multiempresa

## Decisión de arquitectura

La versión actual conserva una única empresa por instalación. Para varios despachos independientes se propone inicialmente una instancia por empresa, en contenedores LXC separados en Proxmox, cada uno con su propio dominio, base SQLite, directorio privado, sesiones PHP, credenciales de administrador, clave Resend y copias de seguridad. Las sedes dentro de una instancia no constituyen una frontera de seguridad.

No se añadirá un selector que permita cambiar de empresa en una base compartida sin implementar autorización y aislamiento íntegros.

## Configuración prevista

- Un contenedor Ubuntu dedicado por despacho, con Nginx/PHP-FPM propios y directorio de datos exclusivo.
- Un túnel o ruta de Cloudflare por dominio hacia el contenedor correspondiente, únicamente después de verificar seguridad, TLS y cookies seguras.
- Administrador, usuarios y clientes independientes por instalación.
- Copias cifradas fuera del contenedor, con restauración probada y credenciales gestionadas por empresa.
- Trabajador Resend independiente; no compartir claves ni colas.
- Actualizaciones coordinadas desde GitHub, con pruebas previas y copia de seguridad.

## Validación necesaria

Pruebas cruzadas de cookies, rutas, identificadores, documentos, sesiones, colas, copias y restauración. Verificación del aislamiento de red y almacenamiento, del acceso a los contenedores y de la exposición pública. No hay un panel central de aprovisionamiento ni se han ejecutado estas pruebas todavía.

Una futura arquitectura SaaS compartida requerirá un diseño específico de autorización por tenant y pruebas de aislamiento para cada consulta, descarga, tarea y proceso en segundo plano. Este documento es un diseño, no una implementación de multiempresa.
