-- Revertir una corrección de numeración de servicios.
--
-- Uso:
--   psql -h HOST -U USUARIO -d BASE -v lote="20261210_120000" \
--        -f scripts/corregir_numeracion_servicios_revertir.sql
--
-- Restaura ciclo_reproductivo y nro_servicio desde la auditoría. No toca
-- fechas, partos, estados ni la vigencia de los servicios.

BEGIN;

UPDATE mregservicios s
   SET ciclo_reproductivo = l.ciclo_anterior,
       nro_servicio = l.nro_anterior
  FROM correccion_numeracion_servicios_log l
 WHERE l.lote = :'lote'
   AND s.id = l.mregservicios_id
   AND s.mfundos_id = l.mfundos_id;

COMMIT;
