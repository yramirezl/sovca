<?php

/**
 * lib/nacimiento_codigo_helper.php
 *
 * Generación del código de la cría (`mregnacimientos.codigo_ternero`),
 * compartida por la web y la sincronización offline.
 *
 * PROBLEMA QUE RESUELVE
 *   La web generaba el código con `count(mnacimientoxfundos) + 1`. Ese
 *   conteo solo mira los partos con relación activa, así que cualquier
 *   parto anulado (o un registro sin fila en mnacimientoxfundos) dejaba
 *   el contador por detrás del último código real. Al siguiente alta se
 *   repetía un código y PostgreSQL rechazaba el INSERT:
 *
 *     duplicate key value violates unique constraint "Código del Ternero"
 *
 *   La PWA ya usaba la función SQL `reservar_rango_ternero()`, pero el
 *   formato del número no coincidía con la web para los valores 1–9
 *   (`MA-02-001` frente a `MA-02-01`) y el contador podía quedar atrás.
 *
 * REGLA ÚNICA
 *   - Formato: `MA-0<fundo>-0<número>` (sin relleno; 1 → MA-02-01,
 *     10 → MA-02-010, 100 → MA-02-0100), el mismo de todos los códigos
 *     que ya existen en producción.
 *   - El número sale del contador por fundo, que antes se sincroniza con
 *     el máximo código real (incluidos los anulados). Así nunca se
 *     reutiliza un número aunque el parto se haya dado de baja.
 *   - El índice de `codigo_ternero` es único GLOBAL: se comprueba que el
 *     código no exista antes de devolverlo.
 */

if (!function_exists('bovs_codigo_ternero_formatear')) {
    /**
     * Arma el código canónico de una cría.
     *
     * @param  int $mfundos_id
     * @param  int $numero
     * @return string
     */
    function bovs_codigo_ternero_formatear($mfundos_id, $numero)
    {
        return 'MA-0' . (int) $mfundos_id . '-0' . (int) $numero;
    }
}

if (!function_exists('bovs_codigo_ternero_siguiente')) {
    /**
     * Devuelve un código de cría libre para el fundo.
     *
     * @param  int                          $mfundos_id
     * @param  Connection|object|null       $conexion   Conexión de php-activerecord.
     * @return string
     *
     * @throws RuntimeException cuando no se puede reservar ningún número.
     */
    function bovs_codigo_ternero_siguiente($mfundos_id, $conexion = null)
    {
        $fundo = (int) $mfundos_id;
        if ($fundo <= 0) {
            throw new RuntimeException('Fundo inválido para generar el código de la cría.');
        }

        if ($conexion === null) {
            if (!class_exists('Mregnacimiento')) {
                require_once __DIR__ . '/../models/Mregnacimiento.php';
            }
            $conexion = Mregnacimiento::connection();
        }

        /* El máximo se calcula sobre TODOS los partos del fundo, no solo
           los activos: un parto anulado conserva su código y no debe
           reutilizarse. Se restringe al formato canónico para no tomar
           números de códigos provisionales («-PEND-…»). */
        $filaMax = $conexion->query(
            "SELECT COALESCE(MAX((SUBSTRING(codigo_ternero FROM '([0-9]+)$'))::int), 0) AS maximo
               FROM public.mregnacimientos
              WHERE mfundos_id = ?
                AND codigo_ternero ~ '^MA-[0-9]+-[0-9]+$'",
            array($fundo)
        )->fetch();
        $maximo = (int) ($filaMax['maximo'] ?? 0);

        /* El contador por fundo es el mismo que reserva la PWA. Se crea si
           falta y se sube hasta el máximo real, sin bajarlo nunca: así web
           y dispositivos comparten una única secuencia. */
        try {
            $conexion->query(
                "INSERT INTO public.mnacimientoxfundos_contador (mfundos_id, ultimo_numero_asignado)
                 VALUES (?, ?)
                 ON CONFLICT (mfundos_id) DO NOTHING",
                array($fundo, $maximo)
            );
            $conexion->query(
                "UPDATE public.mnacimientoxfundos_contador
                    SET ultimo_numero_asignado = GREATEST(ultimo_numero_asignado, ?),
                        updated = NOW()
                  WHERE mfundos_id = ?",
                array($maximo, $fundo)
            );

            /* La función SQL incrementa el contador de forma atómica (FOR
               UPDATE), así que dos altas simultáneas nunca reciben el mismo
               número. El bucle cubre códigos históricos fuera de secuencia. */
            for ($intento = 0; $intento < 100; $intento++) {
                $reserva = $conexion->query(
                    'SELECT * FROM public.reservar_rango_ternero(?, 1)',
                    array($fundo)
                )->fetch();
                $numero = (int) ($reserva['desde'] ?? 0);
                if ($numero <= 0) {
                    break;
                }

                $codigo = bovs_codigo_ternero_formatear($fundo, $numero);
                $ocupado = $conexion->query(
                    'SELECT 1 FROM public.mregnacimientos WHERE codigo_ternero = ? LIMIT 1',
                    array($codigo)
                )->fetch();

                if (!$ocupado) {
                    return $codigo;
                }

                error_log('[NAC codigo] ' . $codigo . ' ya existe; se reserva el siguiente.');
            }
        } catch (Throwable $e) {
            /* Instalaciones que todavía no aplicaron la migración de
               contadores: se sigue con el máximo real. */
            error_log('[NAC codigo] contador no disponible: ' . $e->getMessage());
        }

        /* Último recurso (sin contador): primer hueco desde el máximo. */
        for ($numero = $maximo + 1; $numero <= $maximo + 1000; $numero++) {
            $codigo = bovs_codigo_ternero_formatear($fundo, $numero);
            $ocupado = $conexion->query(
                'SELECT 1 FROM public.mregnacimientos WHERE codigo_ternero = ? LIMIT 1',
                array($codigo)
            )->fetch();
            if (!$ocupado) {
                return $codigo;
            }
        }

        throw new RuntimeException('No se pudo generar un código de cría libre para el fundo ' . $fundo . '.');
    }
}
