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
 *   - La secuencia del fundo es DENSA: se asigna el menor número libre
 *     entre las fichas ACTIVAS (status = 1). Los números de fichas
 *     eliminadas, revertidas o dadas de baja se reutilizan, evitando
 *     saltos como SOVCA-09-01 → SOVCA-09-0293.
 *   - Un bloqueo consultivo por fundo (pg_advisory_lock) serializa las
 *     altas mientras la ficha se guarda; quien llama libera el bloqueo
 *     con bovs_codigo_animal_liberar(). Si no se libera, se suelta al
 *     cerrarse la conexión (fin de la petición), así la siguiente alta
 *     ya ve el animal guardado.
 *   - Si el número lo ocupaba una ficha inactiva, se le cambia el código
 *     a `BAJA-<id>` (no canónico) para no dejar dos filas con el mismo
 *     código: las vistas (vregservicios) buscan por código con
 *     subconsultas escalares sin filtrar status.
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

        $patron = '^SOVCA-0' . $fundo . '-[0-9]+$';

        /* Bloqueo consultivo por fundo: serializa las altas hasta que quien
           llama guarda la ficha y llama a bovs_codigo_animal_liberar(). Si no
           lo libera, se suelta al cerrarse la conexión (fin de la petición). */
        $pdo = (is_object($conexion) && isset($conexion->connection) && is_object($conexion->connection))
            ? $conexion->connection
            : $conexion;
        $claveBloqueo = spl_object_id($pdo) . ':' . $fundo;

        $conexion->query(
            'SELECT pg_advisory_lock(hashtext(?), ?)',
            array('sovca_correlativo_animal', $fundo)
        );

        if (!isset($GLOBALS['bovs_codigo_animal_bloqueos']) || !is_array($GLOBALS['bovs_codigo_animal_bloqueos'])) {
            $GLOBALS['bovs_codigo_animal_bloqueos'] = array();
        }
        $GLOBALS['bovs_codigo_animal_bloqueos'][$claveBloqueo] =
            (isset($GLOBALS['bovs_codigo_animal_bloqueos'][$claveBloqueo])
                ? (int) $GLOBALS['bovs_codigo_animal_bloqueos'][$claveBloqueo]
                : 0) + 1;

        /* Números ocupados por fichas ACTIVAS del fundo (comparación
           numérica: tolera códigos viejos con otro relleno de ceros). */
        $consulta = $conexion->query(
            "SELECT (SUBSTRING(upper(btrim(codigo_rgb_id_animal::text)) FROM '([0-9]+)$'))::int AS numero
               FROM public.manimales
              WHERE mfundos_id = ?
                AND status = 1
                AND upper(btrim(codigo_rgb_id_animal::text)) ~ ?",
            array($fundo, $patron)
        );

        $ocupados = array();
        while ($fila = $consulta->fetch()) {
            $numeroOcupado = (int) ($fila['numero'] ?? 0);
            if ($numeroOcupado > 0) {
                $ocupados[$numeroOcupado] = true;
            }
        }

        $numero = 1;
        while (isset($ocupados[$numero])) {
            $numero++;
        }

        $codigo = bovs_codigo_animal_formatear($fundo, $numero);

        /* Si el número estaba en una ficha inactiva, se le quita el código
           canónico para que no queden dos filas con el mismo código. */
        $conexion->query(
            "UPDATE public.manimales
                SET codigo_rgb_id_animal = 'BAJA-' || id,
                    updated = NOW()
              WHERE mfundos_id = ?
                AND status = 0
                AND upper(btrim(codigo_rgb_id_animal::text)) ~ ?
                AND (SUBSTRING(upper(btrim(codigo_rgb_id_animal::text)) FROM '([0-9]+)$'))::int = ?",
            array($fundo, $patron, $numero)
        );

        return $codigo;
    }
}

if (!function_exists('bovs_codigo_animal_liberar')) {
    /**
     * Suelta el bloqueo del correlativo de animal tomado por
     * bovs_codigo_animal_siguiente(). Se llama cuando la ficha ya se guardó
     * (o falló el guardado), para que otra alta del mismo fundo continúe.
     * Si la misma conexión tomó el bloqueo varias veces (varias altas en una
     * misma transacción), se suelta todo lo que retenía para el fundo.
     *
     * @param  int         $mfundos_id
     * @param  string|null $codigo      Informativo (el número asignado).
     * @param  object|null $conexion
     * @return void
     */
    function bovs_codigo_animal_liberar($mfundos_id, $codigo = null, $conexion = null)
    {
        $fundo = (int) $mfundos_id;
        if ($fundo <= 0) {
            return;
        }

        if ($conexion === null) {
            if (!class_exists('Manimale')) {
                require_once __DIR__ . '/../models/Manimale.php';
            }
            $conexion = Manimale::connection();
        }

        try {
            $pdo = (is_object($conexion) && isset($conexion->connection) && is_object($conexion->connection))
                ? $conexion->connection
                : $conexion;
            $claveBloqueo = spl_object_id($pdo) . ':' . $fundo;
            $veces = isset($GLOBALS['bovs_codigo_animal_bloqueos'][$claveBloqueo])
                ? (int) $GLOBALS['bovs_codigo_animal_bloqueos'][$claveBloqueo]
                : 0;
            if ($veces <= 0) {
                return;
            }

            for ($i = 0; $i < $veces; $i++) {
                $conexion->query(
                    'SELECT pg_advisory_unlock(hashtext(?), ?)',
                    array('sovca_correlativo_animal', $fundo)
                );
            }
            $GLOBALS['bovs_codigo_animal_bloqueos'][$claveBloqueo] = 0;
        } catch (Throwable $e) {
            error_log('[ANI codigo] no se pudo liberar el bloqueo del correlativo: ' . $e->getMessage());
        }
    }
}
