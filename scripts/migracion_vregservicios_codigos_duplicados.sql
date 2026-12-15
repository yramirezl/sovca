-- =============================================================================
-- VISTA vregservicios RESISTENTE A CÓDIGOS DE ANIMAL DUPLICADOS
--
-- PROBLEMA
--   La vista vregservicios calculaba `nombre_h`, `nombre_m` y `aptitud_h`
--   con subconsultas escalares por `codigo_rgb_id_animal`:
--
--       (SELECT c.nombre FROM manimales c
--         WHERE c.codigo_rgb_id_animal = a.codigo_rgb_id_animal_macho)
--
--   Si un mismo código quedaba repetido en `manimales` (por ejemplo, una
--   reserva offline que colisionó con un alta de la web), la subconsulta
--   devolvía 2 filas y PostgreSQL abortaba TODA la consulta con:
--
--       ERROR: more than one row returned by a subquery used as an expression
--
--   Consecuencia: el listado de Servicios y Gestación (DataTables) recibía
--   un error Ajax y se mostraba vacío, y el Control de Servicio no podía
--   cargar el registro. Caso real: fundo 9 (APRISCO SAN CIPRIANO), código
--   SOVCA-09-074 repetido en una hembra y un macho (2026-12).
--
-- QUÉ HACE
--   Reemplaza la definición de la vista manteniendo exactamente las mismas
--   columnas, orden y tipos:
--     · La hembra sale del JOIN lateral que ya exige animal ACTIVO del
--       mismo fundo (igual que antes), así que se reutiliza su nombre y su
--       aptitud en lugar de volver a buscarla por código.
--     · El macho se resuelve con un LEFT JOIN LATERAL que filtra por el
--       mismo fundo y sexo = 2 (macho) y toma como máximo una fila.
--     · Si hubiera más de un animal activo con el mismo código, se elige
--       uno solo (el de menor id), sin romper la consulta ni duplicar
--       filas del servicio.
--
-- Idempotente: se puede ejecutar varias veces.
-- Uso:
--   psql -h 127.0.0.1 -U postgres -d sovca -f scripts/migracion_vregservicios_codigos_duplicados.sql
-- =============================================================================

\set ON_ERROR_STOP on

BEGIN;

CREATE OR REPLACE VIEW public.vregservicios AS
 SELECT a.id,
    a.codigo_servicio,
    a.codigo_rgb_id_animal_macho,
    a.codigo_rgb_id_animal_hembra,
    a.codigo_rgb_id_animal_dona,
    a.f_servicio,
    a.f_ultimo_parto,
    a.mservicios_id,
    a.aptitud,
    a.mrazas_id AS raza,
    a.f_probable_palpacion,
    a.f_palpacion,
    a.parto,
    a.fecha_parto,
    a.f_probable_parto,
    a.medofisiologicos_id,
    ( SELECT k.nombre
           FROM public.mestadofisiologicos k
          WHERE k.id = a.medofisiologicos_id) AS estado_fisiologico,
    b.aptitud AS aptitud_h,
    a.status AS estatus_servicio,
    a.dnp,
    a.nro_servicio,
    a.nro_terneros,
    a.mfundos_id,
    a.observaciones,
    b.status AS estatus_animal,
    b.nro_arete,
    a.estatus_ciclo,
    a.ciclo_reproductivo,
    a.estado_servicio,
    b.aptitud AS aptitud_hembra,
    b.nombre AS nombre_h,
    macho.nombre AS nombre_m
   FROM public.mregservicios a
   JOIN LATERAL (
        SELECT m.status, m.nro_arete, m.aptitud, m.nombre
          FROM public.manimales m
         WHERE m.mfundos_id = a.mfundos_id
           AND m.codigo_rgb_id_animal::text = a.codigo_rgb_id_animal_hembra::text
           AND m.status = 1
           AND m.mestatus_id = 1
         ORDER BY m.id ASC
         LIMIT 1
   ) b ON true
   LEFT JOIN LATERAL (
        SELECT m.nombre
          FROM public.manimales m
         WHERE m.codigo_rgb_id_animal::text = a.codigo_rgb_id_animal_macho::text
           AND m.mfundos_id = a.mfundos_id
           AND m.sexo = 2
         ORDER BY (m.status = 1) DESC, m.id ASC
         LIMIT 1
   ) macho ON true
  WHERE a.status = 1;

COMMIT;

-- Comprobación rápida:
--   SELECT id, codigo_servicio, nombre_h, nombre_m
--     FROM vregservicios WHERE mfundos_id = 9 ORDER BY id;
