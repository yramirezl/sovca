-- =============================================================================
-- scripts/migracion_importacion_animales_log.sql
-- -----------------------------------------------------------------------------
-- REGISTRO DE LOTES DE IMPORTACIÓN DE ANIMALES (importador Excel/CSV)
--
-- Permite revisar lo que cargó una importación y, si hubo fallos, revertir
-- el proceso para corregir el archivo y volver a intentarlo.
--
--   · `manimales_importacion`         → una fila por importación confirmada
--     (usuario, fundo, archivo, cuántas filas entraron, estado y quién/cuándo
--     la revirtió).
--   · `manimales_importacion_detalle` → los registros que creó esa importación:
--     las fichas de `manimales` y los catálogos nuevos (mrazas, mcategorias,
--     mlotes) elegidos como "Crear nuevo" durante la validación.
--
-- Al revertir se marcan con status = 0 (igual que el borrado del módulo de
-- Animales) los animales y las relaciones de `manimalxfundos` del lote; los
-- catálogos creados solo se dan de baja si ya no los usa ningún registro vivo.
--
-- Idempotente: se puede ejecutar varias veces.
-- Aplicar como dueño de las tablas (normalmente postgres):
--   psql -d sovca -v ON_ERROR_STOP=1 -f scripts/migracion_importacion_animales_log.sql
-- Y en la demo (opcional, misma estructura):
--   php scripts/demo_actualizar_esquema.php --aplicar --sql=scripts/migracion_importacion_animales_log.sql
-- =============================================================================

\set ON_ERROR_STOP on

BEGIN;

CREATE TABLE IF NOT EXISTS public.manimales_importacion (
    id              bigserial PRIMARY KEY,
    mfundos_id      integer NOT NULL,
    musuarios_id    integer NOT NULL,
    archivo         character varying(255) NOT NULL DEFAULT '',
    total_filas     integer NOT NULL DEFAULT 0,
    insertados      integer NOT NULL DEFAULT 0,
    fallidas        integer NOT NULL DEFAULT 0,
    -- importando | importada | revertida
    estado          character varying(15) NOT NULL DEFAULT 'importada',
    revertida_por   integer,
    revertida_fecha timestamp without time zone,
    created         timestamp without time zone NOT NULL DEFAULT now()
);

COMMENT ON TABLE public.manimales_importacion IS
    'Lote de una importación de animales desde CSV: quién la hizo, cuántas filas entraron y si se revirtió.';
COMMENT ON COLUMN public.manimales_importacion.estado IS
    'importando = en curso · importada = terminada (se puede revisar/revertir) · revertida = los animales del lote se dieron de baja';
COMMENT ON COLUMN public.manimales_importacion.fallidas IS
    'Filas que no se pudieron insertar (errores devueltos al usuario al confirmar).';

CREATE INDEX IF NOT EXISTS manimales_importacion_fundo_idx
    ON public.manimales_importacion (mfundos_id, id DESC);

CREATE TABLE IF NOT EXISTS public.manimales_importacion_detalle (
    id                        bigserial PRIMARY KEY,
    manimales_importacion_id  bigint NOT NULL,
    -- manimales | mrazas | mcategorias | mlotes
    tabla                     character varying(40) NOT NULL,
    registro_id               integer NOT NULL,
    created                   timestamp without time zone NOT NULL DEFAULT now()
);

COMMENT ON TABLE public.manimales_importacion_detalle IS
    'Registros creados por un lote de importación de animales (fichas y catálogos nuevos).';

CREATE INDEX IF NOT EXISTS manimales_importacion_detalle_lote_idx
    ON public.manimales_importacion_detalle (manimales_importacion_id, tabla);

CREATE UNIQUE INDEX IF NOT EXISTS manimales_importacion_detalle_unico_idx
    ON public.manimales_importacion_detalle (manimales_importacion_id, tabla, registro_id);

CREATE INDEX IF NOT EXISTS manimales_importacion_detalle_registro_idx
    ON public.manimales_importacion_detalle (tabla, registro_id);

COMMIT;
