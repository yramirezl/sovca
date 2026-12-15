-- =============================================================================
-- CORREGIR CÓDIGO DUPLICADO SOVCA-09-074 — FUNDO 9 (APRISCO SAN CIPRIANO)
--
-- CASO (diciembre 2026)
--   El 03-12-2026 la web creó la hembra SOVCA-09-074 (id 305, "CHIVA NEGRA
--   COLOR ROJA Y NEGRO"). El 04-12-2026 la PWA offline reservó el número 74
--   porque el contador `manimalxfundos_contador` estaba atrasado respecto de
--   los códigos ya usados, y creó el macho SOVCA-09-074 (id 521,
--   "S/C-ALP-02") con el mismo código.
--
--   La vista `vregservicios` resolvía `nombre_m` con una subconsulta escalar
--   por código; al haber dos animales con SOVCA-09-074, PostgreSQL fallaba
--   con "more than one row returned by a subquery used as an expression".
--   El listado de Servicios y Gestación quedaba vacío (error Ajax de
--   DataTables) y el Control de Servicio no cargaba.
--
-- QUÉ HACE
--   1. Localiza el macho activo duplicado (sexo = 2) del fundo 9 con código
--      SOVCA-09-074. La hembra conserva su código original.
--   2. Le asigna el siguiente código libre del fundo (SOVCA-09-0292).
--   3. Actualiza las referencias de padre/macho en servicios y nacimientos.
--   4. Bumps de versión/updated para que la PWA reciba el cambio.
--   5. Alinea el contador del fundo con el máximo real para que no vuelva a
--      repartir números ya usados.
--
-- Idempotente: si el duplicado ya no existe, no hace nada.
-- Uso:
--   psql -h 127.0.0.1 -U postgres -d sovca -f scripts/corregir_codigo_duplicado_san_cipriano.sql
-- =============================================================================

\set ON_ERROR_STOP on

BEGIN;

DO $$
DECLARE
    v_macho_id      integer;
    v_numero        integer;
    v_nuevo_codigo  text;
BEGIN
    SELECT id
      INTO v_macho_id
      FROM public.manimales
     WHERE mfundos_id = 9
       AND codigo_rgb_id_animal = 'SOVCA-09-074'
       AND sexo = 2
       AND status = 1
     ORDER BY id DESC
     LIMIT 1;

    IF v_macho_id IS NULL THEN
        RAISE NOTICE 'No existe el macho SOVCA-09-074 en el fundo 9; nada que corregir.';
        RETURN;
    END IF;

    IF (SELECT COUNT(*)
          FROM public.manimales
         WHERE mfundos_id = 9
           AND codigo_rgb_id_animal = 'SOVCA-09-074'
           AND status = 1) < 2 THEN
        RAISE NOTICE 'El código SOVCA-09-074 ya no está duplicado; nada que corregir.';
        RETURN;
    END IF;

    -- Siguiente número libre por encima del mayor código del fundo.
    SELECT COALESCE(MAX((SUBSTRING(codigo_rgb_id_animal FROM '([0-9]+)$'))::int), 0) + 1
      INTO v_numero
      FROM public.manimales
     WHERE mfundos_id = 9
       AND codigo_rgb_id_animal ~ '^SOVCA-09-[0-9]+$';

    LOOP
        v_nuevo_codigo := 'SOVCA-09-0' || v_numero;
        EXIT WHEN NOT EXISTS (
            SELECT 1
              FROM public.manimales
             WHERE codigo_rgb_id_animal = v_nuevo_codigo
        );
        v_numero := v_numero + 1;
    END LOOP;

    UPDATE public.manimales
       SET codigo_rgb_id_animal = v_nuevo_codigo,
           version = COALESCE(version, 0) + 1,
           updated = NOW()
     WHERE id = v_macho_id;

    -- Las referencias de MACHO del fundo apuntan al macho renumerado.
    UPDATE public.mregservicios
       SET codigo_rgb_id_animal_macho = v_nuevo_codigo,
           version = COALESCE(version, 0) + 1,
           updated = NOW()
     WHERE mfundos_id = 9
       AND codigo_rgb_id_animal_macho = 'SOVCA-09-074';

    UPDATE public.mregnacimientos
       SET codigo_rgb_id_animal_macho = v_nuevo_codigo,
           version = COALESCE(version, 0) + 1,
           updated = NOW()
     WHERE mfundos_id = 9
       AND codigo_rgb_id_animal_macho = 'SOVCA-09-074';

    -- Contador del fundo al día (nunca se baja).
    INSERT INTO public.manimalxfundos_contador (mfundos_id, ultimo_numero_asignado, updated)
    VALUES (9, v_numero, NOW())
    ON CONFLICT (mfundos_id) DO UPDATE
       SET ultimo_numero_asignado = GREATEST(public.manimalxfundos_contador.ultimo_numero_asignado,
                                             EXCLUDED.ultimo_numero_asignado),
           updated = NOW();

    RAISE NOTICE 'Macho id % renumerado de SOVCA-09-074 a %', v_macho_id, v_nuevo_codigo;
END
$$;

COMMIT;

-- Comprobación:
--   SELECT id, codigo_rgb_id_animal, nombre, sexo
--     FROM manimales
--    WHERE mfundos_id = 9 AND codigo_rgb_id_animal IN ('SOVCA-09-074', 'SOVCA-09-0292')
--    ORDER BY id;
--   SELECT id, codigo_servicio, codigo_rgb_id_animal_macho
--     FROM mregservicios WHERE mfundos_id = 9 ORDER BY id;
