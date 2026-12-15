<?php

/**
 * lib/animal_codigo_helper.php
 *
 * Generación del código del animal (`manimales.codigo_rgb_id_animal`)
 * compartida por la web y la sincronización.
 *
 * PROBLEMA QUE RESUELVE
 *   La web generaba el código con `count(manimalxfundos) + 1`. Ese conteo
 *   ignora los códigos de la PWA offline, no tiene en cuenta animales
 *   dados de baja y puede quedar por detrás del último código real. Si la
 *   PWA ya había reservado ese número, se creaban dos animales con el
 *   mismo código (caso fundo 9, SOVCA-09-074, diciembre 2026). Un código
 *   duplicado rompía `vregservicios` (subconsultas escalares por código)
 *   y dejaba vacío el módulo de Servicios y Gestación.
 *
 * REGLA ÚNICA
 *   - Formato: `SOVCA-0<fundo>-0<número>` (1 → SOVCA-02-01,
 *     100 → SOVCA-02-0100), el mismo de los códigos existentes.
 *   - El número sale del contador por fundo, alineado con el máximo
 *     código real (incluidos animales dados de baja, para no reutilizar
 *     números). La reserva la hace la función SQL
 *     `reservar_rango_animal()` (SELECT ... FOR UPDATE), así que dos
 *     altas simultáneas nunca reciben el mismo número.
 *   - Se comprueba que el código esté libre antes de devolverlo.
 */

if (!function_exists('bovs_codigo_animal_formatear')) {
    /**
     * Arma el código canónico de un animal.
     *
     * @param  int $mfundos_id
     * @param  int $numero
     * @return string
     */
    function bovs_codigo_animal_formatear($mfundos_id, $numero)
    {
        return 'SOVCA-0' . (int) $mfundos_id . '-0' . (int) $numero;
    }
}

if (!function_exists('bovs_codigo_animal_siguiente')) {
    /**
     * Devuelve un código de animal libre para el fundo.
     *
     * @param  int                    $mfundos_id
     * @param  object|null            $conexion   Conexión de php-activerecord.
     * @return string
     *
     * @throws RuntimeException cuando no se puede reservar ningún número.
     */
    function bovs_codigo_animal_siguiente($mfundos_id, $conexion = null)
    {
        $fundo = (int) $mfundos_id;
        if ($fundo <= 0) {
            throw new RuntimeException('Fundo inválido para generar el código del animal.');
        }

        if ($conexion === null) {
            if (!class_exists('Manimale')) {
                require_once __DIR__ . '/../models/Manimale.php';
            }
            $conexion = Manimale::connection();
        }

        /* El máximo se calcula sobre TODOS los animales del fundo, no solo
           los activos: un animal dado de baja conserva su código y no debe
           reutilizarse. Se restringe al formato canónico para no tomar
           números de códigos provisionales. */
        $filaMax = $conexion->query(
            "SELECT COALESCE(MAX((SUBSTRING(codigo_rgb_id_animal FROM '([0-9]+)$'))::int), 0) AS maximo
               FROM public.manimales
              WHERE mfundos_id = ?
                AND codigo_rgb_id_animal ~ '^SOVCA-[0-9]+-[0-9]+$'",
            array($fundo)
        )->fetch();
        $maximo = (int) ($filaMax['maximo'] ?? 0);

        /* El contador por fundo es el mismo que reserva la PWA. Se crea si
           falta y se sube hasta el máximo real, sin bajarlo nunca: así web
           y dispositivos comparten una única secuencia. */
        try {
            $conexion->query(
                "INSERT INTO public.manimalxfundos_contador (mfundos_id, ultimo_numero_asignado)
                 VALUES (?, ?)
                 ON CONFLICT (mfundos_id) DO NOTHING",
                array($fundo, $maximo)
            );
            $conexion->query(
                "UPDATE public.manimalxfundos_contador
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
                    'SELECT * FROM public.reservar_rango_animal(?, 1)',
                    array($fundo)
                )->fetch();
                $numero = (int) ($reserva['desde'] ?? 0);
                if ($numero <= 0) {
                    break;
                }

                $codigo = bovs_codigo_animal_formatear($fundo, $numero);
                $ocupado = $conexion->query(
                    'SELECT 1 FROM public.manimales WHERE codigo_rgb_id_animal = ? LIMIT 1',
                    array($codigo)
                )->fetch();

                if (!$ocupado) {
                    return $codigo;
                }

                error_log('[ANI codigo] ' . $codigo . ' ya existe; se reserva el siguiente.');
            }
        } catch (Throwable $e) {
            /* Instalaciones que todavía no aplicaron la migración de
               contadores: se sigue con el máximo real. */
            error_log('[ANI codigo] contador no disponible: ' . $e->getMessage());
        }

        /* Último recurso (sin contador): primer hueco desde el máximo. */
        for ($numero = $maximo + 1; $numero <= $maximo + 1000; $numero++) {
            $codigo = bovs_codigo_animal_formatear($fundo, $numero);
            $ocupado = $conexion->query(
                'SELECT 1 FROM public.manimales WHERE codigo_rgb_id_animal = ? LIMIT 1',
                array($codigo)
            )->fetch();
            if (!$ocupado) {
                return $codigo;
            }
        }

        throw new RuntimeException('No se pudo generar un código de animal libre para el fundo ' . $fundo . '.');
    }
}
