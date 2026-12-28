# Port de mejoras de BOVS (2026-12-28)

Se portaron a SOVCA los cambios recientes de BOVS sobre importación de fichas
animales, migración de cuentas demo y administración de dispositivos offline.

## Qué se incorporó

- **Importador de animales: revisar y revertir**
  - Cada confirmación crea un lote en `manimales_importacion` y registra las
    fichas y catálogos nuevos en `manimales_importacion_detalle`.
  - Después de confirmar se muestra una pantalla de revisión con los animales
    cargados y las filas con error; desde ahí o desde el panel de importaciones
    recientes se puede revertir el lote (baja lógica de animales/relaciones y
    de los catálogos creados que ya no estén en uso).
  - El importador queda solo para el perfil administrador (roles 1 y 4) y
    únicamente en Modo Soporte; el botón, la vista y los endpoints lo exigen.
  - Migración requerida: `scripts/migracion_importacion_animales_log.sql`.
- **Migración demo → oficial**
  - Se corrige el ajuste de secuencias al terminar la importación (el bloque SQL
    usaba heredoc y PHP interpretaba `\1` como escape octal, por lo que las
    secuencias quedaban atrás).
  - Los códigos de animal se renumeran con el estándar del fundo destino
    (`SOVCA-0<fundo>-0<n>`, activos primero y luego dados de baja); el mapa
    código viejo → código nuevo se aplica a las referencias por código en
    servicios, nacimientos, leches, pesos, controles, desincorporaciones y
    movimientos de rebaño, y se actualiza `manimalxfundos_contador`.
  - Si falla el guardado de `manimalxfundos` se deshace la ficha recién creada.
- **Dispositivos conectados**
  - El detalle de sincronizaciones permite desvincular el equipo desde cada
    fila activa y, para la fila `(equipo sin identificar)`, desvincular los
    equipos activos del usuario con confirmación explícita.
  - La pantalla inicial permite abrir el resumen de sincronizaciones del usuario
    seleccionado (`Sync del usuario seleccionado`).

## Adaptaciones propias de SOVCA

- Los códigos usan el prefijo `SOVCA-` (`bovs_codigo_animal_formatear`).
- El conteo de animales activos del plan usa el criterio propio del importador
  de SOVCA (`status = 1 AND mfundos_id = ?`).
- No se copiaron los scripts de reparación de datos del fundo 80 de BOVS
  (`punto_reversion_fundo_80.sql`, `ajustar_codigo_animal_demo_fundo_80.sql`):
  son datos concretos de otro sistema.

## Base de datos

Se aplicó `scripts/migracion_importacion_animales_log.sql` en las bases locales
`sovca_espejo` y `sovca_demo`. En producción corresponde aplicarla en `sovca` y
`sovca_demo`:

```bash
psql -d sovca -v ON_ERROR_STOP=1 -f scripts/migracion_importacion_animales_log.sql
php scripts/demo_actualizar_esquema.php --aplicar --sql=scripts/migracion_importacion_animales_log.sql
```

## Verificación local

- `php -l` sobre todos los PHP modificados y `node --check` sobre los scripts
  inline de las vistas: sin errores.
- Importador y reversión probados en una copia temporal de `sovca_espejo`:
  dos fichas creadas con su lote, catálogo nuevo dado de baja al revertir y
  contadores recalculados.
- Permisos del importador probados con sesión simulada: rol 1/4 sin soporte,
  con soporte de otro fundo o con soporte vencido responde 403; con soporte
  vigente del fundo responde OK; rol 2 responde 403.
- Migración demo probada en copias temporales: tres animales demo
  (`SOVCA-01-07`, `SOVCA-01-03`, `SOVCA-01-02`) quedaron como
  `SOVCA-04-01`, `SOVCA-04-02` (activos) y `SOVCA-04-03` (baja), el pesaje
  referenciado se actualizó a `SOVCA-04-02`, el contador quedó en 3 y las
  secuencias quedaron por encima del máximo importado.
- Resumen de sincronizaciones y desvinculación por usuario probados contra
  `sovca_espejo` (lectura) y una copia temporal (escritura).
