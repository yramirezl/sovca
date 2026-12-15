-- =============================================================================
-- RESERVA DE RANGOS SIEMPRE POR ENCIMA DEL MAYOR CÓDIGO USADO
--
-- PROBLEMA
--   Las funciones reservar_rango_animal(), reservar_rango_servicio() y
--   reservar_rango_ternero() entregan el número siguiente según la tabla
--   <modulo>xfundos_contador, sin mirar qué códigos existen realmente.
--   Si el contador quedó atrás (altas web con su propio correlativo,
--   importaciones, restauraciones), la PWA reserva un número ya usado y
--   crea un registro duplicado.
--
--   Caso real: fundo 9 (APRISCO SAN CIPRIANO), diciembre 2026. La web creó
--   la hembra SOVCA-09-074 y después la PWA reservó el número 74 y creó el
--   macho con el mismo código. El duplicado rompió la vista vregservicios
--   y dejó vacío el módulo de Servicios y Gestación.
--
-- QUÉ HACE
--   Antes de entregar el rango, cada función sube el contador (nunca lo
--   baja) al máximo número ya usado del fundo. Así la reserva nunca pisa
--   un código existente, aunque el contador esté desfasado.
--
-- Idempotente: se puede ejecutar varias veces.
-- Uso:
--   psql -h 127.0.0.1 -U postgres -d sovca -f scripts/migracion_reservar_rango_maximo.sql
-- =============================================================================

\set ON_ERROR_STOP on

BEGIN;

CREATE OR REPLACE FUNCTION public.reservar_rango_animal(p_fundo_id integer, p_cantidad integer DEFAULT 1)
    RETURNS TABLE(desde integer, hasta integer)
    LANGUAGE plpgsql
    AS $$
DECLARE
    v_actual integer;
BEGIN
    IF p_cantidad < 1 THEN
        RAISE EXCEPTION 'La cantidad a reservar debe ser mayor a 0';
    END IF;

    INSERT INTO public.manimalxfundos_contador (mfundos_id, ultimo_numero_asignado)
    VALUES (p_fundo_id, 0)
    ON CONFLICT (mfundos_id) DO NOTHING;

    SELECT ultimo_numero_asignado INTO v_actual
    FROM public.manimalxfundos_contador
    WHERE mfundos_id = p_fundo_id
    FOR UPDATE;

    SELECT GREATEST(
        v_actual,
        COALESCE((
            SELECT MAX((SUBSTRING(codigo_rgb_id_animal FROM '([0-9]+)$'))::int)
              FROM public.manimales
             WHERE mfundos_id = p_fundo_id
               AND codigo_rgb_id_animal ~ '^SOVCA-[0-9]+-[0-9]+$'
        ), 0)
    ) INTO v_actual;

    UPDATE public.manimalxfundos_contador
       SET ultimo_numero_asignado = v_actual + p_cantidad,
           updated = now()
     WHERE mfundos_id = p_fundo_id;

    RETURN QUERY SELECT v_actual + 1, v_actual + p_cantidad;
END;
$$;

CREATE OR REPLACE FUNCTION public.reservar_rango_servicio(p_fundo_id integer, p_cantidad integer DEFAULT 1)
    RETURNS TABLE(desde integer, hasta integer)
    LANGUAGE plpgsql
    AS $$
DECLARE
    v_actual integer;
BEGIN
    IF p_cantidad < 1 THEN
        RAISE EXCEPTION 'La cantidad a reservar debe ser mayor a 0';
    END IF;

    INSERT INTO public.mserviciosxfundos_contador (mfundos_id, ultimo_numero_asignado)
    VALUES (p_fundo_id, 0)
    ON CONFLICT (mfundos_id) DO NOTHING;

    SELECT ultimo_numero_asignado INTO v_actual
    FROM public.mserviciosxfundos_contador
    WHERE mfundos_id = p_fundo_id
    FOR UPDATE;

    SELECT GREATEST(
        v_actual,
        COALESCE((
            SELECT MAX((SUBSTRING(codigo_servicio FROM '([0-9]+)$'))::int)
              FROM public.mregservicios
             WHERE mfundos_id = p_fundo_id
               AND codigo_servicio ~ '^RSA-[0-9]+-[0-9]+$'
        ), 0)
    ) INTO v_actual;

    UPDATE public.mserviciosxfundos_contador
       SET ultimo_numero_asignado = v_actual + p_cantidad,
           updated = now()
     WHERE mfundos_id = p_fundo_id;

    RETURN QUERY SELECT v_actual + 1, v_actual + p_cantidad;
END;
$$;

CREATE OR REPLACE FUNCTION public.reservar_rango_ternero(p_fundo_id integer, p_cantidad integer DEFAULT 1)
    RETURNS TABLE(desde integer, hasta integer)
    LANGUAGE plpgsql
    AS $$
DECLARE
    v_actual integer;
BEGIN
    IF p_cantidad < 1 THEN
        RAISE EXCEPTION 'La cantidad a reservar debe ser mayor a 0';
    END IF;

    INSERT INTO public.mnacimientoxfundos_contador (mfundos_id, ultimo_numero_asignado)
    VALUES (p_fundo_id, 0)
    ON CONFLICT (mfundos_id) DO NOTHING;

    SELECT ultimo_numero_asignado INTO v_actual
    FROM public.mnacimientoxfundos_contador
    WHERE mfundos_id = p_fundo_id
    FOR UPDATE;

    SELECT GREATEST(
        v_actual,
        COALESCE((
            SELECT MAX((SUBSTRING(codigo_ternero FROM '([0-9]+)$'))::int)
              FROM public.mregnacimientos
             WHERE mfundos_id = p_fundo_id
               AND codigo_ternero ~ '^MA-[0-9]+-[0-9]+$'
        ), 0)
    ) INTO v_actual;

    UPDATE public.mnacimientoxfundos_contador
       SET ultimo_numero_asignado = v_actual + p_cantidad,
           updated = now()
     WHERE mfundos_id = p_fundo_id;

    RETURN QUERY SELECT v_actual + 1, v_actual + p_cantidad;
END;
$$;

COMMIT;
