-- Seguimiento de señales ya notificadas por fundo para evitar correos diarios repetidos.
CREATE TABLE IF NOT EXISTS public.malertas_analisis_productivo_estado (
    mfundos_id integer NOT NULL,
    clave varchar(255) NOT NULL,
    huella varchar(32) NOT NULL,
    notificado_en timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (mfundos_id, clave)
);

CREATE INDEX IF NOT EXISTS malertas_analisis_productivo_notificado_idx
    ON public.malertas_analisis_productivo_estado (notificado_en);
