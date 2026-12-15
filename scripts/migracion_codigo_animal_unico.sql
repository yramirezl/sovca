-- =============================================================================
-- SOVCA · ÍNDICE ÚNICO DEL CÓDIGO DE ANIMAL POR FUNDO
-- -----------------------------------------------------------------------------
-- REGLA: un animal ACTIVO (status = 1) de un fundo no puede repetir el
-- código SOVCA-... de otro animal activo del mismo fundo. Es la última red de
-- seguridad para que ninguna vía de alta (web, importación Excel/CSV, PWA
-- offline o sincronización) pueda dejar dos animales con el mismo código.
--
-- Caso real (diciembre 2026, fundo 9 APRISCO SAN CIPRIANO): una importación /
-- reserva con el contador atrasado creó un segundo animal con SOVCA-09-074.
-- El duplicado rompió la vista vregservicios y vació Servicios y Gestación.
--
-- La generación de códigos usa lib/animal_codigo_helper.php (contador por
-- fundo con reserva atómica) y la importación de animales lo aplica fila a
-- fila. Este índice protege ante escrituras concurrentes.
--
-- Antes de crearlo se comprueban duplicados activos; si existen, la migración
-- se detiene con un mensaje claro para corregirlos primero.
--
-- Idempotente: se puede ejecutar varias veces.
-- Aplicar como dueño de la tabla (normalmente postgres):
--   psql -d sovca -f scripts/migracion_codigo_animal_unico.sql
-- =============================================================================

\set ON_ERROR_STOP on

BEGIN;

DO $$
DECLARE
    v_duplicados integer;
BEGIN
    SELECT COUNT(*) INTO v_duplicados
      FROM (
        SELECT mfundos_id, upper(btrim(codigo_rgb_id_animal::text)) AS codigo
          FROM public.manimales
         WHERE status = 1
           AND codigo_rgb_id_animal IS NOT NULL
           AND length(btrim(codigo_rgb_id_animal::text)) > 0
         GROUP BY 1, 2
        HAVING COUNT(*) > 1
      ) d;

    IF v_duplicados > 0 THEN
        RAISE EXCEPTION 'No se puede crear el índice único de código de animal: existen % códigos duplicados activos. Corríjalos antes de aplicar esta migración.', v_duplicados;
    END IF;
END
$$;

CREATE UNIQUE INDEX IF NOT EXISTS manimales_fundo_codigo_unico_idx
    ON public.manimales
    USING btree (mfundos_id, upper(btrim((codigo_rgb_id_animal)::text)))
    WHERE ((status = 1)
       AND (codigo_rgb_id_animal IS NOT NULL)
       AND (length(btrim((codigo_rgb_id_animal)::text)) > 0));

COMMENT ON INDEX public.manimales_fundo_codigo_unico_idx IS
    'El código de animal no puede repetirse entre animales activos del mismo fundo.';

COMMIT;

-- Verificación:
--   SELECT indexdef FROM pg_indexes
--    WHERE tablename = 'manimales'
--      AND indexname = 'manimales_fundo_codigo_unico_idx';
