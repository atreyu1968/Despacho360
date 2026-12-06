# Despacho360 1.0.0-rc.2 — Distribución del piloto

## Alcance
Segunda candidatura del núcleo de gestión profesional, no versión estable de producción. Utilizar solo datos ficticios en un entorno restringido. No habilita facturación fiscal ni envíos a la AEAT.

## Mejoras respecto a RC1 inicial
- Índices, consultas agregadas, paginación y selectores de búsqueda.
- Auditoría de accesos, caducidad de sesiones y atribución de acciones.
- Interfaz adaptable, menú móvil y regiones desplazables.
- Pruebas de carga con 5.000 clientes y 50.000 citas, operaciones simultáneas y ensayo mixto de 60,91 segundos.
- Reducción de bloqueos de escritura al analizar documentos.
- Seis casos XML de rectificación, subsanación y anulación; cuatro respuestas SOAP sintéticas validadas frente a esquemas oficiales; conciliación local.
- Revisión económica: cálculo compartido por línea en céntimos, comprobación de importes almacenados y cobros antes de transiciones, conversiones y cobros; validación en portal y contratos; rechazo de aceptación administrativa de presupuesto caducado. Distinción del importe antes de retenciones y del líquido a pagar. Exportación económica mediante agregados separados.

## Criterios de validación económica
El cálculo usa cantidades enteras, dos decimales en precio y porcentaje y redondeo por concepto. No es un motor de liquidación tributaria universal. Se comprueba que la base, impuesto y retención almacenados coinciden con el cálculo y que el saldo no es negativo. No se corrigen registros silenciosamente; un documento incoherente debe revisarse antes de operar. El criterio de cálculo de importes no determina el régimen tributario aplicable. Se mantienen los límites actuales de importes y tipos.

## Evidencias previas
| Prueba | Ejecución |
|---|---|
| Instalación, actualización y restauración | [47705374704](https://github.com/atreyu1968/Despacho360/actions/runs/47705374704) |
| TOTP y copias programadas | [47705733327](https://github.com/atreyu1968/Despacho360/actions/runs/47705733327) |
| ClamAV con marcador benigno | [47706311954](https://github.com/atreyu1968/Despacho360/actions/runs/47706311954) |
| Carga y concurrencia | [47708371307](https://github.com/atreyu1968/Despacho360/actions/runs/47708371307) |
| Estabilidad durante un minuto | [47709912968](https://github.com/atreyu1968/Despacho360/actions/runs/47709912968) |
| 215 comprobaciones de accesos | [47710806617](https://github.com/atreyu1968/Despacho360/actions/runs/47710806617) |
| XSD de entradas, respuestas y seis escenarios | [47711212195](https://github.com/atreyu1968/Despacho360/actions/runs/47711212195) |
| Integración, conciliación, 205 comprobaciones visuales y 153 enlaces | [47711433561](https://github.com/atreyu1968/Despacho360/actions/runs/47711433561) |

Estas ejecuciones corresponden a commits anteriores; deben repetirse las pruebas pertinentes para el candidato exacto. No son una auditoría independiente.

## Distribución y recuperación
El ZIP contiene el código de un commit identificado, manuales, pruebas, scripts y capturas ya presentes en dicho commit. La huella SHA-256 permite verificar integridad de la descarga, no autenticidad criptográfica de origen. El workflow de distribución conserva la referencia exacta; el archivo caduca según la retención de Actions. La instalación normal usa GitHub y el instalador, no el ZIP autónomo. Consulte el protocolo de aceptación.

## Bloqueos de producción
Instalación real Proxmox/Cloudflare, configuración segura del origen, pruebas de integraciones externas autorizadas, actualización de firmas ClamAV y carga documental concurrente, estabilidad de jornada completa, evaluación de privacidad y auditoría independiente. Fiscal: reglas de negocio, emisión real, remisión autorizada, declaraciones responsables y requisitos de facturación electrónica aplicables. No debe tratarse información real ni emitir facturas con esta candidatura.
