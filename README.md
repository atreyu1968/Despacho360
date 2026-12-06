# Despacho360 · v0.1.0 piloto

Sistema propio de gestión de despachos profesionales. Interfaz en castellano, adaptable a móviles y con zona horaria Atlantic/Canary.

## Funciones disponibles

- Acceso de administrador con contraseña protegida mediante hash y sesiones.
- Directorios: alta de clientes, profesionales y servicios.
- Expedientes vinculados a cliente y profesional, notas, vencimiento y estados.
- Agenda cronológica filtrable por fecha; citas internas y solicitudes públicas.
- Duración por servicio, modalidades presencial, telefónica y videollamada (registro, no integración de vídeo).
- Validación de horario provisional L–V 09:00–17:00 y reservas hasta 90 días.
- Protección contra solapamientos por profesional mediante transacción SQLite.
- Confirmación y cancelación de solicitudes; la confirmación crea una ficha de cliente.
- Panel de indicadores y registro de actividad.

## Instalación piloto en Ubuntu LTS

En un contenedor Ubuntu dedicado con acceso a Internet, como root:

```bash
apt-get update
apt-get install -y git
git clone https://github.com/atreyu1968/Despacho360.git /tmp/despacho360-install
bash /tmp/despacho360-install/install.sh
```

El instalador solicita una contraseña y configura Nginx en el puerto 8080, PHP-FPM y SQLite. Acceder a http://IP_DEL_CONTENEDOR:8080/ desde una red privada. Portal de reservas: /?p=booking. Los datos se guardan fuera del directorio web en /var/lib/despacho360. No hay contraseña predeterminada.

## Actualización

```bash
sudo bash /opt/despacho360/update.sh
```

Se realiza una copia consistente de SQLite en /var/backups/despacho360 y se actualiza mediante avance rápido de Git. Conserve copias fuera del contenedor. No se actualizan automáticamente configuraciones de servidor.

## Prueba local

Con PHP 8.1+ y pdo_sqlite, y Python 3:

```bash
php -l public/index.php
python3 tests/smoke.py
```

La prueba crea una base temporal e inicia el servidor local de PHP; no utiliza datos reales.

## Primer recorrido

1. Crear profesional, cliente y servicio desde el menú.
2. Registrar una cita interna.
3. Abrir el portal de reservas en una ventana privada y solicitar otra cita.
4. Confirmar o cancelar la solicitud desde la agenda.
5. Abrir un expediente y cambiar su estado.

## Alcance y limitaciones

Esta versión piloto es **monodespacho y monousuario administrador**. Se ha elegido PHP sin framework y SQLite para reducir dependencias iniciales. No es aún una aplicación apta para datos personales reales ni para exposición pública. No hay calendario gráfico, disponibilidad individual, edición de fichas, deduplicación, expiración automática de pendientes, portal privado del cliente, archivos, facturación, Resend, roles, MFA, multiempresa ni integración de calendarios. El aviso de privacidad es provisional. La limitación de intentos por IP requiere ajuste para un proxy inverso. Antes de Cloudflare o producción deben validarse HTTPS, cookies seguras, políticas de privacidad, permisos, retención y seguridad. El instalador no habilita HTTPS por sí solo.

La prueba de integración se proporciona para ejecución local; su presencia no acredita que se haya ejecutado. Se recomienda probar en un contenedor dedicado.

## Próximos hitos

Calendario visual semanal/mensual, horarios y disponibilidad por profesional, edición y búsqueda, permisos, expediente documental, notificaciones Resend y portal privado. Facturación e IGIC sujetos a verificación normativa.
