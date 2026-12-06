# Auditoría visual y usabilidad — RC1

## Alcance y cambios
Revisión de la interfaz existente, sin añadir nuevos módulos ni cambiar la identidad corporativa. Se mantienen los colores y la estructura del despacho. Las pruebas utilizan Chromium y datos ficticios, sin instalar Despacho360 en el Proxmox del usuario.

- En pantallas de hasta 640 px el menú administrativo se pliega por defecto cuando JavaScript está disponible. El botón indica si está abierto mediante aria-expanded; sin JavaScript sigue visible la navegación.
- En escritorio y tableta se mantiene la barra lateral. Las cuadrículas utilizan columnas que pueden reducirse sin provocar desbordamiento de la página.
- Los controles de formulario en móvil tienen una altura mínima de 44 px y texto de 16 px. Se ajustan los selectores de búsqueda, tarjetas, etiquetas y botones.
- Las tablas y el calendario semanal/mensual conservan toda su información mediante desplazamiento horizontal dentro de sus contenedores. No se ocultan columnas para superar las pruebas.
- Los contenedores con desplazamiento horizontal reciben una etiqueta y foco para navegación por teclado. Se añade enlace de salto al contenido y contorno visible de foco.
- Los nombres, referencias, textos largos y previsualizaciones quedan limitados al ancho disponible.

## Resoluciones
| Entorno | Ventana |
|---|---:|
| Escritorio | 1440 × 900 |
| Portátil de 13 pulgadas (simulación de ventana) | 1280 × 720 |
| Tableta vertical | 768 × 1024 |
| Móvil | 390 × 844 |
| Móvil estrecho | 360 × 800 |

El ensayo recorre las rutas administrativas principales, las reservas y ayuda públicas, las seis pestañas de cliente, recepción y dirección. Comprueba que se cargan correctamente, que la sesión administrativa no se pierde, que la anchura del documento no supera la ventana, y que el menú móvil permite abrir un módulo y volver a plegarse. Permite desplazamiento interno deliberado en tablas y calendarios.

## Evidencias
El flujo de capturas ejecuta tests/responsive_audit.py desde tests/capture_screens.py. Se registra responsive-results.json con medidas por ruta y resolución, y se capturan vistas representativas del panel y agenda en los cuatro formatos no destinados a escritorio, menú móvil, portal y reservas. Consulte la ejecución 47709336345. No se declara superado el ensayo hasta verificar su resultado.

## Límites
Las resoluciones representan ventanas virtuales de Chromium, no pruebas en dispositivos físicos, Safari o Firefox. No se ha certificado conformidad con WCAG, contraste completo, lector de pantalla ni usabilidad mediante participantes reales. La comprobación de anchura no sustituye la inspección visual humana de todos los elementos. El módulo fiscal sigue en simulación y el piloto no está autorizado para datos reales.

## Resultado final verificado

La [ejecución 47709912925](https://github.com/atreyu1968/Despacho360/actions/runs/47709912925) superó 205 comprobaciones de página/resolución sin desbordamientos horizontales del documento. Capturas publicadas: [portátil](capturas/76-panel-portatil13.png), [tableta](capturas/76-panel-tableta.png), [móvil](capturas/76-panel-movil.png), [menú](capturas/78-menu-movil.png), [portal](capturas/79-portal-movil.png) y [reservas](capturas/80-reservas-movil.png). La prueba no equivale a una certificación WCAG.
