<?php

/**
 * lib/servicio_ciclo_helper.php
 *
 * Numeración reproductiva de los servicios de una hembra.
 *
 * REGLA
 * -----
 * - `ciclo_reproductivo` cuenta los partos de la hembra: el primer servicio
 *   pertenece al ciclo 1; después de un parto, el siguiente servicio abre el
 *   ciclo 2, y así sucesivamente.
 * - `nro_servicio` es el ordinal del servicio DENTRO de ese ciclo. Un
 *   resultado Vacía o Aborto cierra el intento, pero NO abre un ciclo nuevo:
 *   la hembra vuelve a servicio con el número siguiente del mismo ciclo.
 *
 * Esto es distinto de `estatus_ciclo`/`estado_servicio`, que indican si el
 * servicio está abierto o cerrado. Un ciclo reproductivo puede tener varios
 * servicios cerrados (por ejemplo, tres Vacías) y seguir siendo el ciclo 1.
 *
 * El cálculo se hace siempre desde el historial, no desde el valor guardado,
 * para que los registros viejos que quedaron con `nro_servicio = 1` se
 * muestren y se sigan numerando correctamente.
 */

require_once __DIR__ . '/validacion_fechas_helper.php';

if (!function_exists('bovs_numerar_servicios_historial')) {
    /**
     * Numera una lista de servicios ya ordenada cronológicamente.
     *
     * @param array $filas Filas con id, codigo_rgb_id_animal_hembra, parto y
     *                     nro_servicio. Deben venir ordenadas por hembra,
     *                     f_servicio e id.
     * @return array [codigo_hembra => [id_servicio => ['ciclo_reproductivo'=>int, 'nro_servicio'=>int]]]
     */
    function bovs_numerar_servicios_historial(array $filas)
    {
        $resultado = array();
        $codigoActual = null;
        $partos = 0;
        $numero = 0;

        foreach ($filas as $fila) {
            $codigo = (string) $fila['codigo_rgb_id_animal_hembra'];
            if ($codigoActual === null || $codigo !== $codigoActual) {
                $codigoActual = $codigo;
                $partos = 0;
                $numero = 0;
            }

            $numero++;
            $guardado = isset($fila['nro_servicio']) ? (int) $fila['nro_servicio'] : 0;
            if ($guardado > $numero) {
                /* Los registros viejos pueden venir numerados desde un valor
                   mayor porque su historial anterior no está en la tabla
                   (servicios anulados o migrados). Se conserva esa base para
                   no renumerar hacia atrás. */
                $numero = $guardado;
            }

            $resultado[$codigo][(int) $fila['id']] = array(
                'ciclo_reproductivo' => $partos + 1,
                'nro_servicio' => $numero,
            );

            if ((int) $fila['parto'] === 1) {
                /* El parto cierra el ciclo. El servicio que produjo el parto
                   sigue perteneciendo al ciclo anterior. */
                $partos++;
                $numero = 0;
            }
        }

        return $resultado;
    }
}

if (!function_exists('bovs_servicios_numeracion_hembra')) {
    /**
     * Numeración efectiva de todos los servicios activos de una hembra.
     *
     * @return array [id_servicio => ['ciclo_reproductivo'=>int, 'nro_servicio'=>int]]
     */
    function bovs_servicios_numeracion_hembra($mfundos_id, $codigo_hembra, $conexion = null)
    {
        $codigo_hembra = trim((string) $codigo_hembra);
        if ($codigo_hembra === '') {
            return array();
        }

        $conexion = $conexion ?: bovs_conexion_bd();
        $filas = $conexion->query(
            'select id, codigo_rgb_id_animal_hembra, parto, nro_servicio
               from mregservicios
              where mfundos_id = ? and codigo_rgb_id_animal_hembra = ? and status = 1
              order by f_servicio asc nulls first, id asc',
            array((int) $mfundos_id, $codigo_hembra)
        )->fetchAll(PDO::FETCH_ASSOC);

        $mapa = bovs_numerar_servicios_historial($filas);
        return isset($mapa[$codigo_hembra]) ? $mapa[$codigo_hembra] : array();
    }
}

if (!function_exists('bovs_servicios_numeracion_fundo')) {
    /**
     * Numeración efectiva de todos los servicios activos de un fundo.
     * Se usa en listados y reportes para no hacer una consulta por hembra.
     *
     * @return array [codigo_hembra => [id_servicio => [...]]]
     */
    function bovs_servicios_numeracion_fundo($mfundos_id, $conexion = null)
    {
        $conexion = $conexion ?: bovs_conexion_bd();
        $filas = $conexion->query(
            'select id, codigo_rgb_id_animal_hembra, parto, nro_servicio
               from mregservicios
              where mfundos_id = ? and status = 1
              order by codigo_rgb_id_animal_hembra, f_servicio asc nulls first, id asc',
            array((int) $mfundos_id)
        )->fetchAll(PDO::FETCH_ASSOC);

        return bovs_numerar_servicios_historial($filas);
    }
}

if (!function_exists('bovs_recalcular_numeracion_hembra')) {
    /**
     * Corrige en la base el ciclo y el número de servicio de una hembra.
     *
     * Se llama después de crear o editar un servicio. Así el valor guardado
     * queda igual al que muestran el listado, los reportes y la app offline,
     * incluso para los registros viejos que quedaron numerados desde 1.
     *
     * @return int Cantidad de filas corregidas.
     */
    function bovs_recalcular_numeracion_hembra($mfundos_id, $codigo_hembra, $conexion = null)
    {
        $codigo_hembra = trim((string) $codigo_hembra);
        if ($codigo_hembra === '') {
            return 0;
        }

        $conexion = $conexion ?: bovs_conexion_bd();
        $filas = $conexion->query(
            'select id, codigo_rgb_id_animal_hembra, parto, nro_servicio, ciclo_reproductivo
               from mregservicios
              where mfundos_id = ? and codigo_rgb_id_animal_hembra = ? and status = 1
              order by f_servicio asc nulls first, id asc',
            array((int) $mfundos_id, $codigo_hembra)
        )->fetchAll(PDO::FETCH_ASSOC);

        $mapa = bovs_numerar_servicios_historial($filas);
        if (empty($mapa[$codigo_hembra])) {
            return 0;
        }

        $corregidas = 0;
        foreach ($filas as $fila) {
            $id = (int) $fila['id'];
            if (!isset($mapa[$codigo_hembra][$id])) {
                continue;
            }
            $nuevo = $mapa[$codigo_hembra][$id];
            if (
                (int) $fila['ciclo_reproductivo'] === (int) $nuevo['ciclo_reproductivo']
                && (int) $fila['nro_servicio'] === (int) $nuevo['nro_servicio']
            ) {
                continue;
            }

            $conexion->query(
                'update mregservicios
                    set ciclo_reproductivo = ?, nro_servicio = ?
                  where id = ? and mfundos_id = ?',
                array(
                    (int) $nuevo['ciclo_reproductivo'],
                    (int) $nuevo['nro_servicio'],
                    $id,
                    (int) $mfundos_id,
                )
            );
            $corregidas++;
        }

        return $corregidas;
    }
}

if (!function_exists('bovs_servicio_siguiente_numeracion')) {
    /**
     * Ciclo y número que corresponden al PRÓXIMO servicio de la hembra.
     *
     * @param int    $mfundos_id
     * @param string $codigo_hembra
     * @param mixed  $fecha_servicio Fecha elegida (d-m-Y o Y-m-d). Vacía =
     *                               continuar después de todo el historial.
     * @param int    $id_excluir     Servicio que se está editando (0 al crear).
     * @return array ['ciclo_reproductivo'=>int, 'nro_servicio'=>int]
     */
    function bovs_servicio_siguiente_numeracion($mfundos_id, $codigo_hembra, $fecha_servicio = '', $id_excluir = 0, $conexion = null)
    {
        $codigo_hembra = trim((string) $codigo_hembra);
        if ($codigo_hembra === '') {
            return array('ciclo_reproductivo' => 1, 'nro_servicio' => 1);
        }

        $conexion = $conexion ?: bovs_conexion_bd();
        $fecha_iso = bovs_fecha_iso($fecha_servicio);
        $sql = 'select id, codigo_rgb_id_animal_hembra, parto, nro_servicio
                  from mregservicios
                 where mfundos_id = ? and codigo_rgb_id_animal_hembra = ? and status = 1';
        $parametros = array((int) $mfundos_id, $codigo_hembra);

        if ($fecha_iso !== '') {
            /* Solo cuenta lo anterior a la fecha elegida: permite cargar un
               servicio histórico sin que los servicios posteriores alteren
               su número. El mismo día está bloqueado por la validación de
               fechas (no se admiten dos servicios el mismo día). */
            $sql .= ' and f_servicio::date < ?::date';
            $parametros[] = $fecha_iso;
        }
        if ((int) $id_excluir > 0) {
            $sql .= ' and id <> ?';
            $parametros[] = (int) $id_excluir;
        }
        $sql .= ' order by f_servicio asc nulls first, id asc';

        $filas = $conexion->query($sql, $parametros)->fetchAll(PDO::FETCH_ASSOC);
        $partos = 0;
        $numero = 0;

        foreach ($filas as $fila) {
            $numero++;
            $guardado = isset($fila['nro_servicio']) ? (int) $fila['nro_servicio'] : 0;
            if ($guardado > $numero) {
                $numero = $guardado;
            }
            if ((int) $fila['parto'] === 1) {
                $partos++;
                $numero = 0;
            }
        }

        return array(
            'ciclo_reproductivo' => $partos + 1,
            'nro_servicio' => $numero + 1,
        );
    }
}
