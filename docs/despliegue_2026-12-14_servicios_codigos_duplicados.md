# Corrección · Servicios y Gestación — códigos de animal duplicados

**Fecha:** 2026-12-14  
**Caso:** fundo 9 — APRISCO SAN CIPRIANO

## Síntoma

- El fundo tenía servicios registrados (`RSA-09-01` y `RSA-09-02`), pero la
  tabla de **Servicios y Gestación** se mostraba vacía con el aviso de
  DataTables *“Ajax error”* (`table id=tabla`). Ocurría igual con el usuario
  productor y en **Modo soporte**.
- Al intentar registrar de nuevo el servicio, el diagnóstico indicaba que la
  hembra ya tenía un servicio abierto y pedía ir a **Control**; pero Control
  no cargaba porque consulta la misma vista.
- En Control, la hembra `SOVCA-09-041` tampoco permitía guardar el estado:
  arrastraba como “último parto” un nacimiento **anulado** posterior a la
  fecha del servicio.

## Causa

1. En `manimales` existían **dos animales con el código `SOVCA-09-074`**:
   - hembra id 305 (alta web, 03-12-2026),
   - macho id 521 (alta PWA offline, 04-12-2026; la reserva usó el contador
     atrasado y repitió el número 74).
2. La vista `vregservicios` resolvía `nombre_h`, `nombre_m` y `aptitud_h` con
   subconsultas escalares por código. Con dos filas para el mismo código,
   PostgreSQL abortaba la consulta:
   `more than one row returned by a subquery used as an expression`.
   Ese error dejaba vacío el listado y rompía la carga del Control.
3. `search_control` tomaba el “último parto” de `mregnacimientos` sin filtrar
   `status = 1`, por lo que un parto anulado bloqueaba el guardado del Control.

## Cambios

### Base de datos (aplicar en este orden)

1. `scripts/migracion_vregservicios_codigos_duplicados.sql`
   Rehace `vregservicios` con `JOIN LATERAL` (hembra) y `LEFT JOIN LATERAL`
   filtrado por fundo y `sexo = 2` (macho). Mismas columnas, orden y tipos.
2. `scripts/corregir_codigo_duplicado_san_cipriano.sql`
   Renumera el macho duplicado al siguiente código libre
   (`SOVCA-09-0292`), actualiza servicios y nacimientos que lo referencian,
   sube `version/updated` y alinea `manimalxfundos_contador` (idempotente).
3. `scripts/migracion_reservar_rango_maximo.sql`
   Las funciones `reservar_rango_animal/servicio/ternero` ahora parten del
   mayor código realmente usado del fundo, nunca de un contador atrasado.
4. `scripts/migracion_codigo_animal_unico.sql`
   Índice único parcial `(mfundos_id, codigo_rgb_id_animal)` para animales
   activos. Si aún existiera algún código duplicado, la migración se detiene
   con un mensaje claro antes de crear el índice.

```bash
sudo -u postgres psql -d sovca -v ON_ERROR_STOP=1 -f scripts/migracion_vregservicios_codigos_duplicados.sql
sudo -u postgres psql -d sovca -v ON_ERROR_STOP=1 -f scripts/corregir_codigo_duplicado_san_cipriano.sql
sudo -u postgres psql -d sovca -v ON_ERROR_STOP=1 -f scripts/migracion_reservar_rango_maximo.sql
sudo -u postgres psql -d sovca -v ON_ERROR_STOP=1 -f scripts/migracion_codigo_animal_unico.sql
```

### Código

- `models/Vregservicio.php` y `models/Vcontrolservicio.php`: se declara
  `$table_name` y `$primary_key = 'id'` para evitar el warning de
  php-activerecord (`Undefined array key 0`) que podía ensuciar el JSON.
- `controllers/mservicios_controller.php`: el “último parto” del Control ahora
  ignora nacimientos y servicios con `status = 0` (anulados).
- `lib/animal_codigo_helper.php` (nuevo): generador único de código de animal
  basado en el contador por fundo (`reservar_rango_animal`), alineado con el
  máximo real y con comprobación de código libre.
- `controllers/manimales_controller.php`: las dos altas web usan el helper en
  lugar de `count() + 1` (que chocaba con la PWA y reutilizaba códigos).
- `api/sync_controller.php` (`resolver_correlativo`): si un código definitivo
  enviado por la PWA ya existe, se genera uno libre y se devuelve
  `codigo_anterior` para que la PWA remapee sus registros; además alinea el
  contador antes de reservar.
- `lib/importer/AnimalesImporter.php` (importación Excel/CSV): cada animal
  importado recibe su código con `bovs_codigo_animal_siguiente()` (reserva
  atómica y verificación de código libre) en lugar de un contador local
  calculado al inicio de la petición. Se eliminó el contador `proximo_codigo`
  que podía chocar con altas simultáneas de la web/PWA u otra importación.
  En la confirmación se revalida también el nombre y se capturan `Throwable`.

## Verificación

```sql
-- Debe devolver 2 servicios del fundo 9 sin error
SELECT id, codigo_servicio, nombre_h, nombre_m, estado_fisiologico
  FROM vregservicios WHERE mfundos_id = 9 ORDER BY id;

-- No debe haber códigos repetidos activos en el fundo 9
SELECT codigo_rgb_id_animal, COUNT(*)
  FROM manimales
 WHERE mfundos_id = 9 AND status = 1
 GROUP BY codigo_rgb_id_animal HAVING COUNT(*) > 1;
```

En la aplicación: entrar al fundo 9 (productor o Modo soporte) →
**Servicios y Gestación** debe listar `RSA-09-01` y `RSA-09-02`; al seleccionar
uno, **Control** debe cargar sus datos y permitir guardar el estado
fisiológico.
