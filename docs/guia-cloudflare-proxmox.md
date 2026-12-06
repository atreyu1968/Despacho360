# Despliegue piloto con Cloudflare Tunnel en Proxmox

## Alcance y arquitectura

Cloudflared permanece en el host Proxmox; Despacho360 se instala en un contenedor Ubuntu dedicado. El tráfico llega al origen por la red privada de virtualización. No es necesario instalar otro cloudflared en el contenedor. No abra el puerto 8080 a Internet ni publique servicios de administración de Proxmox.

El piloto requiere protección de acceso (Cloudflare Access o red privada equivalente). Incluso tras configurar el túnel se deben usar únicamente datos ficticios. El salto HTTP entre el host y el contenedor no está cifrado: aísle esa red y limite el acceso. Para producción, considere TLS de origen con verificación de certificado y una revisión independiente.

## Pasos

1. Instale Despacho360 según README y compruebe su acceso por la IP privada del contenedor.
2. En la consola Cloudflare, configure una aplicación protegida por Access, con una política limitada a usuarios de prueba. Habilite HTTPS en el extremo público. No use una política pública de bypass para el piloto.
3. En el túnel que ya utiliza cloudflared, añada la ruta del nombre DNS elegido hacia http://IP_DEL_CONTENEDOR:8080. Si necesita definir Host header, conserve el nombre DNS elegido. Compruebe que el conector conserva la cabecera CF-Connecting-IP y que no hay reglas que la eliminen o alteren. Valide la configuración del túnel antes de recargarlo.
4. Determine la IPv4 exacta desde la que el host cloudflared alcanza el contenedor. Debe ser una dirección exclusiva de un host de confianza; no use una subred compartida ni la IP de un proxy desconocido. Reserve esa IP. No confunda la IP del conector privado con las redes de Cloudflare en Internet.
5. En la consola del contenedor, como root, ejecute:
       bash /opt/despacho360/configure-tunnel.sh DOMINIO IP_DEL_HOST_CLOUDFLARED
   El script exige confirmación, conserva la configuración anterior y verifica Nginx antes de recargar. Rechaza conexiones cuyo peer real no sea el conector, Host incorrecto o falta de HTTPS en el extremo. Confía en CF-Connecting-IP únicamente desde el peer indicado y configura cookies Secure. No modifica DNS, firewall, túnel ni credenciales.
6. En el firewall de Proxmox restrinja 8080/TCP al host conector. No permita acceso directo desde otros equipos de la red. Esta protección de red es imprescindible: las cabeceras por sí solas no autentican al conector.
7. Compruebe desde un navegador autorizado: HTTPS, desafío de Access, inicio de sesión, cookie Secure y cierre de sesión. Compruebe que una petición desde otro equipo hacia la IP del contenedor no llega a la aplicación. Verifique que las reservas y el portal permanecen detrás de Access durante el piloto.

## Recuperación

El script muestra el fichero de copia de la configuración Nginx. Si pierde acceso, entre por la consola de Proxmox, restablezca esa copia en /etc/nginx/sites-available/despacho360, ejecute nginx -t y recargue nginx. Mantenga restringido el acceso al origen durante la recuperación. No quite la protección Access como solución a una incidencia.

## Verificación pendiente

La configuración se ha publicado, pero todavía no se ha probado en el Proxmox del usuario ni en un túnel real. La prueba automatizada de cabeceras y aislamiento no se ha incorporado por un bloqueo de la herramienta. No se afirma que la red, Cloudflare Access o las cookies hayan sido validadas en esta configuración.

Referencias oficiales:
- https://developers.cloudflare.com/tunnel/concepts/
- https://developers.cloudflare.com/fundamentals/reference/http-headers/
- https://developers.cloudflare.com/reference-architecture/design-guides/identity-gated-edge/
- https://nginx.org/en/docs/http/ngx_http_realip_module.html
