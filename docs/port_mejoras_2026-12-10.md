# Port de mejoras de BOVS a SOVCA (2026-12-10)

Este documento resume las tres entregas recientes de BOVS que se portaron a
SOVCA sin modificar `/var/www/html/bovs`:

| BOVS | Contenido |
|---|---|
| `9f4a2f8` | Tablero de gráficas, análisis productivo, correo de alertas y resumen offline |
| `0d5ae8d` | Ciclo reproductivo y numeración de servicios desde el historial |
| `d6b1e04` | Desplazador horizontal y etiquetas cortas en gráficas con muchas categorías |

## Qué se incorporó

- **Tablero web:** sección **Señales productivas**, detalle de animales por
  señal, partos y litros dentro de **Actividad del Fundo**, y barra de
  desplazamiento cuando hay más de 8 categorías.
- **Correo:** `alertas/controlador_analisis_productivo.php` y
  `alertas/enviar_analisis_productivo.php`, con deduplicación por fundo y
  señal.
- **Base de datos:** `scripts/migracion_analisis_productivo.sql`.
- **Offline:** `app_offline/js/tablero-productivo.js`, índices por fecha en
  IndexedDB y resumen productivo en Inicio.
- **Servicios:** `lib/servicio_ciclo_helper.php`, formulario con **Ciclo
  reproductivo**, listado, reportes PDF/Excel y sincronización.
- **Herramientas:** `scripts/corregir_numeracion_servicios.php` y su reversión
  SQL.

## Adaptaciones propias de SOVCA

- Los textos visibles usan **cría/crías** y **hembra**, no terminología bovina.
- Se conserva el prefijo `SOVCA-` con el formato real del código
  `SOVCA-0{fundo}-` (por ejemplo `SOVCA-05-`).
- La aptitud **Lana (4)** se agregó al análisis de peso y se excluye de las
  alertas de leche, junto con Carne.
- Las validaciones de fechas usan **120 días** como mínimo entre partos y entre
  servicio y parto, acorde a la gestación ovina/caprina.
- Las rutas de cron apuntan a `/var/www/html/sovca` y
  `/opt/backups/script/sovca/`.
- La PWA pasa a `1.00051` y `sovca-shell-v9`.

## Verificación local

- `php -l` sobre todos los PHP modificados: sin errores.
- `node --check` sobre los JS modificados y los scripts inline del dashboard:
  sin errores.
- `data_dashboard_bundle.php` y `data_dashboard_analisis_productivo.php`
  ejecutados contra `sovca_espejo`: JSON válido.
- `scripts/cron/analisis_productivo.sh --dry-run`: 6 fundos revisados, sin
  señales nuevas.
- `scripts/corregir_numeracion_servicios.php --limite=5`: simulación correcta
  (no escribe).
- La migración de análisis productivo se aplicó en `sovca_espejo`.

## Puesta en producción

1. Desplegar SOVCA por su canal habitual.
2. Aplicar `scripts/migracion_analisis_productivo.sql` en `sovca` y
   `sovca_demo`.
3. Ejecutar el cron en simulación:
   `scripts/cron/analisis_productivo.sh --dry-run --html`.
4. Programar el cron diario a las 06:30.
5. Para normalizar servicios históricos, primero ejecutar
   `php scripts/corregir_numeracion_servicios.php` y revisar la simulación;
   después repetir con `--aplicar`.

## Reversión

- Código: revertir el commit del port y desplegar de nuevo.
- Numeración de servicios: `scripts/corregir_numeracion_servicios_revertir.sql`
  usando el lote registrado en `correccion_numeracion_servicios_log`.
- Análisis productivo: la tabla de estado se puede dejar; si se elimina, el
  próximo envío vuelve a notificar las señales vigentes.
