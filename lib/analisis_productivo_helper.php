<?php

require_once __DIR__ . '/../models/Mprolechera.php';

if (!function_exists('bovs_ap_consultar')) {
    function bovs_ap_consultar($sql, $parametros = array())
    {
        return Mprolechera::find_by_sql($sql, $parametros);
    }
}

if (!function_exists('bovs_ap_fecha')) {
    function bovs_ap_fecha($valor)
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('Y-m-d');
        }

        return substr(trim((string) $valor), 0, 10);
    }
}

if (!function_exists('bovs_ap_banda_caida')) {
    function bovs_ap_banda_caida($porcentaje)
    {
        if ($porcentaje >= 50) {
            return '50+';
        }
        return ($porcentaje >= 30) ? '30-49' : '20-29';
    }
}

if (!function_exists('bovs_ap_aptitud_label')) {
    function bovs_ap_aptitud_label($aptitud)
    {
        switch ((int) $aptitud) {
            case 1:
                return 'Carne';
            case 2:
                return 'Leche';
            case 3:
                return 'Doble propósito';
            case 4:
                return 'Lana';
            default:
                return 'Sin aptitud';
        }
    }
}

if (!function_exists('bovs_ap_edad_meses')) {
    function bovs_ap_edad_meses($fecha_nacimiento, $fecha_referencia)
    {
        $nacimiento = bovs_ap_fecha($fecha_nacimiento);
        $referencia = bovs_ap_fecha($fecha_referencia);
        if ($nacimiento === '' || $referencia === '' || $nacimiento > $referencia) {
            return null;
        }
        $nac = date_create($nacimiento);
        $ref = date_create($referencia);
        if (!$nac || !$ref) {
            return null;
        }
        $diferencia = $nac->diff($ref);
        return ($diferencia->y * 12) + $diferencia->m;
    }
}

if (!function_exists('bovs_ap_banda_perdida')) {
    function bovs_ap_banda_perdida($porcentaje)
    {
        if ($porcentaje >= 10) {
            return 'perdida_grave';
        }
        if ($porcentaje >= 5) {
            return 'perdida_moderada';
        }
        return 'perdida_leve';
    }
}

if (!function_exists('bovs_analizar_productivo')) {
    function bovs_analizar_productivo($mfundos_id, $desde = null, $hasta = null, $opciones = array())
    {
        $mfundos_id = (int) $mfundos_id;
        $hoy = date('Y-m-d');
        $hasta = bovs_ap_fecha($hasta);
        $desde = bovs_ap_fecha($desde);
        $hasta_valida = preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) && strtotime($hasta) !== false;
        $desde_valida = preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) && strtotime($desde) !== false;
        if (!$hasta_valida || $hasta > $hoy) {
            $hasta = $hoy;
        }
        if (!$desde_valida || $desde > $hasta) {
            $desde = date('Y-m-d', strtotime($hasta . ' -29 days'));
        }
        $dias_periodo = (int) floor((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
        $hasta_anterior = date('Y-m-d', strtotime($desde . ' -1 day'));
        $desde_anterior = date('Y-m-d', strtotime($hasta_anterior . ' -' . ($dias_periodo - 1) . ' days'));

        $opciones = is_array($opciones) ? $opciones : array();
        $solo_alertas = !empty($opciones['solo_alertas']);
        $incluir_brechas_leche = !isset($opciones['incluir_brechas_leche'])
            || (bool) $opciones['incluir_brechas_leche'];
        $reproduccion_meses = isset($opciones['reproduccion_meses'])
            ? max(1, (int) $opciones['reproduccion_meses'])
            : 0;
        $desde_alertas_reproduccion = $desde;
        $texto_ventana_reproduccion = 'en el período seleccionado';
        if ($reproduccion_meses > 0) {
            $dias_reproduccion = (int) round($reproduccion_meses * 30.44);
            $desde_alertas_reproduccion = date(
                'Y-m-d',
                strtotime($hasta . ' -' . $dias_reproduccion . ' days +1 day')
            );
            $texto_ventana_reproduccion = 'en los últimos ' . $reproduccion_meses . ' meses';
        }

        $resultado = array(
            'meta' => array(
                'desde' => $desde,
                'hasta' => $hasta,
                'desde_txt' => date('d-m-Y', strtotime($desde)),
                'hasta_txt' => date('d-m-Y', strtotime($hasta)),
                'dias' => $dias_periodo,
            ),
            'configuracion' => array(
                'ventana_dias' => 7,
                'caida_leche_pct' => 20,
                'min_dias_con_datos' => 5,
                'separacion_pesajes_dias' => 30,
                'vigencia_pesajes_dias' => 90,
                'ventana_brechas_leche_dias' => 30,
                'servicios_vacia' => 3,
                'reproduccion_meses' => 12,
                'reproduccion_meses_alertas' => $reproduccion_meses,
                'ventana_reproduccion_desde' => $desde_alertas_reproduccion,
                'solo_alertas' => $solo_alertas,
                'incluir_brechas_leche' => $incluir_brechas_leche,
                'crecimiento_carne_meses' => 30,
                'crecimiento_doble_proposito_meses' => 24,
                'crecimiento_lana_meses' => 24,
                'perdida_adulto_pct' => 5,
                'perdida_adulto_kg' => 10,
                'tolerancia_peso_pct' => 1,
                'tolerancia_peso_min_kg' => 1,
                'tolerancia_peso_max_kg' => 3,
            ),
            'leche_concluyente' => false,
            'series' => array(
                'leche' => array(),
                'peso' => array(),
                'reproduccion' => array(),
            ),
            'eventos_reproductivos' => array(),
            'animales_pesaje_desactualizado' => 0,
            'alertas' => array(),
        );

        if ($mfundos_id <= 0) {
            return $resultado;
        }

        $dias_leche = bovs_ap_consultar(
            "SELECT fecha_produccion::date AS fecha,
                    SUM(COALESCE(cantidad_leche_m, 0) + COALESCE(cantidad_leche_t, 0)) AS litros,
                    COUNT(DISTINCT codigo_rgb_id_animal_hembra) AS hembras
               FROM mprolecheras
              WHERE mfundos_id = ?
                AND status = 1
                AND fecha_produccion::date BETWEEN ? AND ?
              GROUP BY fecha_produccion::date
              ORDER BY fecha_produccion::date",
            array($mfundos_id, $desde_anterior, $hasta)
        );

        $por_dia_leche = array();
        foreach ((array) $dias_leche as $dia) {
            $fecha_dia = bovs_ap_fecha($dia->fecha);
            $por_dia_leche[$fecha_dia] = array(
                'fecha' => $fecha_dia,
                'litros' => (float) $dia->litros,
                'hembras' => (int) $dia->hembras,
            );
        }

        $dias_actuales_leche = array();
        $dias_anteriores_leche = array();
        foreach ($por_dia_leche as $fecha_dia => $fila) {
            if ($fecha_dia >= $desde && $fecha_dia <= $hasta) {
                $dias_actuales_leche[] = $fila;
            } elseif ($fecha_dia >= $desde_anterior && $fecha_dia <= $hasta_anterior) {
                $dias_anteriores_leche[] = $fila;
            }
        }

        $min_dias = (int) $resultado['configuracion']['min_dias_con_datos'];
        $dias_actuales = count($dias_actuales_leche);
        $dias_anteriores = count($dias_anteriores_leche);
        $promedio_actual = $dias_actuales > 0
            ? array_sum(array_column($dias_actuales_leche, 'litros')) / $dias_actuales : 0;
        $promedio_anterior = $dias_anteriores > 0
            ? array_sum(array_column($dias_anteriores_leche, 'litros')) / $dias_anteriores : 0;
        $hembras_actuales = $dias_actuales > 0
            ? array_sum(array_column($dias_actuales_leche, 'hembras')) / $dias_actuales : 0;
        $hembras_anteriores = $dias_anteriores > 0
            ? array_sum(array_column($dias_anteriores_leche, 'hembras')) / $dias_anteriores : 0;
        $resultado['leche_concluyente'] = $dias_periodo >= 7
            && $dias_actuales >= min($min_dias, $dias_periodo)
            && $dias_anteriores >= $min_dias;

        if ($resultado['leche_concluyente'] && $promedio_anterior > 0) {
            $caida = (($promedio_anterior - $promedio_actual) / $promedio_anterior) * 100;
            if ($caida >= $resultado['configuracion']['caida_leche_pct']) {
                $resultado['alertas'][] = array(
                    'clave' => 'leche_fundo',
                    'tipo' => 'leche_fundo',
                    'huella' => bovs_ap_banda_caida($caida),
                    'titulo' => 'Baja de producción de leche en el fundo',
                    'mensaje' => 'La producción diaria promedio bajó ' . round($caida, 1) . '% frente al período anterior equivalente.',
                    'actual' => round($promedio_actual, 2),
                    'anterior' => round($promedio_anterior, 2),
                    'hembras_actuales' => round($hembras_actuales, 1),
                    'hembras_anteriores' => round($hembras_anteriores, 1),
                    'promedio_por_hembra_actual' => $hembras_actuales > 0 ? round($promedio_actual / $hembras_actuales, 2) : 0,
                    'promedio_por_hembra_anterior' => $hembras_anteriores > 0 ? round($promedio_anterior / $hembras_anteriores, 2) : 0,
                    'recomendacion' => 'Verificar que estén registrados los ordeños de mañana y tarde y comparar cuántas hembras se ordeñaron antes de atribuir la baja a producción individual.',
                    'caida_pct' => round($caida, 1),
                    'prioridad' => $caida >= 50 ? 1 : ($caida >= 30 ? 2 : 3),
                    'dias_actuales' => $dias_actuales,
                    'dias_anteriores' => $dias_anteriores,
                );
            }
        }

        foreach ($dias_actuales_leche as $fila) {
            $resultado['series']['leche'][] = array(
                'fecha' => $fila['fecha'],
                'fecha_txt' => date('d-m', strtotime($fila['fecha'])),
                'litros' => round($fila['litros'], 2),
                'hembras' => (int) $fila['hembras'],
            );
        }
        if ($resultado['series']['leche']) {
            $suma_litros = array_sum(array_column($resultado['series']['leche'], 'litros'));
            $promedio_litros = round($suma_litros / count($resultado['series']['leche']), 2);
            foreach ($resultado['series']['leche'] as &$dia) {
                $dia['promedio_diario'] = $promedio_litros;
            }
            unset($dia);
            $resultado['promedio_diario_leche'] = $promedio_litros;
            $resultado['total_leche'] = round($suma_litros, 2);
        }

        $produccion_animales = bovs_ap_consultar(
            "WITH por_animal_dia AS (
                 SELECT codigo_rgb_id_animal_hembra AS codigo,
                        fecha_produccion::date AS dia,
                        SUM(COALESCE(cantidad_leche_m, 0) + COALESCE(cantidad_leche_t, 0)) AS litros
                   FROM mprolecheras
                  WHERE mfundos_id = ?
                    AND status = 1
                    AND fecha_produccion::date BETWEEN ? AND ?
                  GROUP BY codigo_rgb_id_animal_hembra, fecha_produccion::date
             ), periodos AS (
                 SELECT codigo,
                        COUNT(*) FILTER (WHERE dia BETWEEN ? AND ?) AS dias_actuales,
                        COUNT(*) FILTER (WHERE dia BETWEEN ? AND ?) AS dias_anteriores,
                        AVG(litros) FILTER (WHERE dia BETWEEN ? AND ?) AS promedio_actual,
                        AVG(litros) FILTER (WHERE dia BETWEEN ? AND ?) AS promedio_anterior
                   FROM por_animal_dia
                  /* Más de 200 L en un día para una sola hembra es un registro
                     atípico; si se cuela, distorsiona el promedio y la alerta. */
                  WHERE litros <= 200
                  GROUP BY codigo
             )
             SELECT p.codigo,
                    COALESCE(NULLIF(BTRIM(a.nombre), ''), '') AS nombre,
                    COALESCE(NULLIF(BTRIM(a.nro_arete), ''), '') AS arete,
                    COALESCE(a.aptitud, 0) AS aptitud,
                    p.dias_actuales,
                    p.dias_anteriores,
                    p.promedio_actual,
                    p.promedio_anterior
               FROM periodos p
               JOIN manimales a
                 ON a.codigo_rgb_id_animal = p.codigo
                AND a.mfundos_id = ?
                AND a.status = 1
                AND a.mestatus_id = 1
              WHERE p.dias_actuales >= ?
                AND p.dias_anteriores >= ?
                AND p.promedio_anterior > 0
                AND p.promedio_actual <= p.promedio_anterior * 0.8
                /* Las aptitudes Carne y Lana no deberían generar alertas de
                   leche; se conserva la aptitud 0 (sin dato) para no perder
                   hembras reales. */
                AND COALESCE(a.aptitud, 0) NOT IN (1, 4)
              ORDER BY (p.promedio_anterior - p.promedio_actual) / p.promedio_anterior DESC,
                       p.codigo",
            array(
                $mfundos_id,
                $desde_anterior,
                $hasta,
                $desde,
                $hasta,
                $desde_anterior,
                $hasta_anterior,
                $desde,
                $hasta,
                $desde_anterior,
                $hasta_anterior,
                $mfundos_id,
                $min_dias,
                $min_dias
            )
        );

        foreach ((array) $produccion_animales as $animal) {
            $promedio_actual = (float) $animal->promedio_actual;
            $promedio_anterior = (float) $animal->promedio_anterior;
            $caida = (($promedio_anterior - $promedio_actual) / $promedio_anterior) * 100;
            $nombre = trim((string) $animal->nombre);
            $aptitud = (int) $animal->aptitud;
            $aptitud_label = bovs_ap_aptitud_label($aptitud);
            $resultado['alertas'][] = array(
                'clave' => 'leche_vaca:' . trim((string) $animal->codigo),
                'tipo' => 'leche_vaca',
                'huella' => bovs_ap_banda_caida($caida),
                'titulo' => 'Baja de producción individual',
                'mensaje' => 'La producción diaria promedio bajó ' . round($caida, 1)
                    . '% frente al período anterior equivalente (aptitud: ' . $aptitud_label . ').',
                'recomendacion' => 'Confirmar que los ordeños estén completos; revisar el historial del animal y su etapa de lactancia antes de atribuir una causa.',
                'codigo' => trim((string) $animal->codigo),
                'nombre' => $nombre !== '' ? $nombre : trim((string) $animal->arete),
                'arete' => trim((string) $animal->arete),
                'aptitud' => $aptitud,
                'aptitud_label' => $aptitud_label,
                'actual' => round($promedio_actual, 2),
                'anterior' => round($promedio_anterior, 2),
                'caida_pct' => round($caida, 1),
                'prioridad' => $caida >= 50 ? 1 : ($caida >= 30 ? 2 : 3),
                'dias_actuales' => (int) $animal->dias_actuales,
                'dias_anteriores' => (int) $animal->dias_anteriores,
            );
        }

        /* Los saltos de ordeño se muestran en el tablero; el correo los omite
           para no llenar el mensaje con decenas de filas. */
        if ($incluir_brechas_leche) {
            $brechas_leche = bovs_ap_consultar(
                "WITH por_animal_dia AS (
                                 SELECT codigo_rgb_id_animal_hembra AS codigo,
                                                fecha_produccion::date AS dia
                                     FROM mprolecheras
                                    WHERE mfundos_id = ?
                                        AND status = 1
                                        AND fecha_produccion::date BETWEEN ? AND ?
                                    GROUP BY codigo_rgb_id_animal_hembra, fecha_produccion::date
                         ), con_anterior AS (
                                 SELECT codigo,
                                                dia,
                                                LAG(dia) OVER (PARTITION BY codigo ORDER BY dia) AS dia_anterior
                                     FROM por_animal_dia
                         ), brechas AS (
                                 SELECT codigo,
                                                dia_anterior,
                                                dia,
                                                (dia - dia_anterior - 1) AS dias_sin_registro
                                     FROM con_anterior
                                    WHERE dia_anterior IS NOT NULL
                                        AND dia - dia_anterior > 1
                         ), resumen AS (
                                 SELECT codigo,
                                                COUNT(*) AS saltos_registro,
                                                SUM(dias_sin_registro) AS dias_sin_registro,
                                                MAX(dias_sin_registro) AS mayor_salto
                                     FROM brechas
                                    GROUP BY codigo
                         ), ultimo AS (
                                 SELECT DISTINCT ON (codigo)
                                                codigo,
                                                dia_anterior,
                                                dia
                                     FROM brechas
                                    ORDER BY codigo, dia DESC
                         )
                         SELECT r.codigo,
                                        COALESCE(NULLIF(BTRIM(a.nombre), ''), '') AS nombre,
                                        COALESCE(NULLIF(BTRIM(a.nro_arete), ''), '') AS arete,
                                        r.saltos_registro,
                                        r.dias_sin_registro,
                                        r.mayor_salto,
                                        u.dia_anterior,
                                        u.dia
                             FROM resumen r
                             JOIN ultimo u ON u.codigo = r.codigo
                             JOIN manimales a
                                 ON a.codigo_rgb_id_animal = r.codigo
                                AND a.mfundos_id = ?
                                AND a.status = 1
                                AND a.mestatus_id = 1
                            ORDER BY r.mayor_salto DESC, r.dias_sin_registro DESC, r.codigo",
                array($mfundos_id, $desde, $hasta, $mfundos_id)
            );
            foreach ((array) $brechas_leche as $brecha) {
                $codigo = trim((string) $brecha->codigo);
                $nombre = trim((string) $brecha->nombre);
                $fecha_anterior = bovs_ap_fecha($brecha->dia_anterior);
                $fecha_siguiente = bovs_ap_fecha($brecha->dia);
                $dias_sin_registro = (int) $brecha->dias_sin_registro;
                $saltos_registro = (int) $brecha->saltos_registro;
                $mayor_salto = (int) $brecha->mayor_salto;
                $resultado['alertas'][] = array(
                    'clave' => 'brecha_leche:' . $codigo,
                    'tipo' => 'brecha_leche',
                    'huella' => $saltos_registro . ':' . $dias_sin_registro . ':' . $mayor_salto,
                    'titulo' => 'Días sin registro de ordeño',
                    'mensaje' => 'Se detectaron ' . $saltos_registro . ' salto(s) de registro en el período seleccionado, con ' . $dias_sin_registro . ' día(s) sin datos en total. El mayor salto fue de ' . $mayor_salto . ' día(s); el más reciente ocurrió entre el ' . date('d-m-Y', strtotime($fecha_anterior)) . ' y el ' . date('d-m-Y', strtotime($fecha_siguiente)) . '. Esto no confirma que se haya dejado de ordeñar.',
                    'recomendacion' => 'Completar o confirmar los registros de ordeño antes de interpretar la tendencia de producción.',
                    'codigo' => $codigo,
                    'nombre' => $nombre !== '' ? $nombre : trim((string) $brecha->arete),
                    'arete' => trim((string) $brecha->arete),
                    'fecha_anterior' => $fecha_anterior,
                    'fecha_siguiente' => $fecha_siguiente,
                    'dias_sin_registro' => $dias_sin_registro,
                    'saltos_registro' => $saltos_registro,
                    'mayor_salto' => $mayor_salto,
                    'prioridad' => 3,
                );
            }
        }

        $fecha_vigencia_pesajes = date('Y-m-d', strtotime($hasta . ' -' . (int) $resultado['configuracion']['vigencia_pesajes_dias'] . ' days'));
        if (!$solo_alertas) {
            $pesajes_desactualizados = bovs_ap_consultar(
                "WITH ultimo AS (
                                 SELECT DISTINCT ON (p.codigo_rgb_id_animal)
                                                p.codigo_rgb_id_animal AS codigo,
                                                p.fecha_pesaje::date AS fecha_actual
                                     FROM mconsecutivopesos p
                                    WHERE p.mfundos_id = ?
                                        AND p.status = 1
                                        AND p.fecha_pesaje::date <= ?
                                    ORDER BY p.codigo_rgb_id_animal, p.fecha_pesaje DESC, p.id DESC
                         )
                         SELECT COUNT(*) AS cantidad
                             FROM manimales a
                             LEFT JOIN ultimo u
                                 ON u.codigo = a.codigo_rgb_id_animal
                            WHERE a.mfundos_id = ?
                                AND a.status = 1
                                AND a.mestatus_id = 1
                                AND (u.fecha_actual IS NULL OR u.fecha_actual < ?)",
                array($mfundos_id, $hasta, $mfundos_id, $fecha_vigencia_pesajes)
            );
            if (is_array($pesajes_desactualizados) && isset($pesajes_desactualizados[0])) {
                $resultado['animales_pesaje_desactualizado'] = (int) $pesajes_desactualizados[0]->cantidad;
            }
        }

        $pesos = bovs_ap_consultar(
            "WITH ultimo AS (
                 SELECT DISTINCT ON (p.codigo_rgb_id_animal)
                        p.codigo_rgb_id_animal AS codigo,
                        p.fecha_pesaje::date AS fecha_actual,
                        p.peso AS peso_actual
                   FROM mconsecutivopesos p
                  WHERE p.mfundos_id = ?
                    AND p.status = 1
                    AND p.fecha_pesaje::date <= ?
                  ORDER BY p.codigo_rgb_id_animal, p.fecha_pesaje DESC, p.id DESC
             )
             SELECT u.codigo,
                    COALESCE(NULLIF(BTRIM(a.nombre), ''), '') AS nombre,
                    COALESCE(NULLIF(BTRIM(a.nro_arete), ''), '') AS arete,
                    COALESCE(a.aptitud, 0) AS aptitud,
                    a.f_nacimiento::date AS fecha_nacimiento,
                    COALESCE(NULLIF(BTRIM(c.nombre), ''), '') AS categoria,
                    anterior.fecha_anterior,
                    anterior.peso_anterior,
                    u.fecha_actual,
                    u.peso_actual
               FROM ultimo u
               JOIN manimales a
                 ON a.codigo_rgb_id_animal = u.codigo
                AND a.mfundos_id = ?
                AND a.status = 1
                AND a.mestatus_id = 1
               LEFT JOIN mcategorias c
                 ON c.id = COALESCE(NULLIF(a.categoria_futura_id, 0), a.categoria_ingreso_id)
               JOIN LATERAL (
                    SELECT p.fecha_pesaje::date AS fecha_anterior,
                           p.peso AS peso_anterior
                      FROM mconsecutivopesos p
                     WHERE p.mfundos_id = ?
                       AND p.codigo_rgb_id_animal = u.codigo
                       AND p.status = 1
                       AND p.fecha_pesaje::date <= u.fecha_actual - 30
                     ORDER BY p.fecha_pesaje DESC, p.id DESC
                     LIMIT 1
               ) anterior ON TRUE
              WHERE u.fecha_actual >= ?
              ORDER BY u.fecha_actual DESC, u.codigo",
            array($mfundos_id, $hasta, $mfundos_id, $mfundos_id, $fecha_vigencia_pesajes)
        );

        foreach ((array) $pesos as $animal) {
            $peso_anterior = (float) $animal->peso_anterior;
            $peso_actual = (float) $animal->peso_actual;
            $diferencia = $peso_actual - $peso_anterior;
            $fecha_actual = bovs_ap_fecha($animal->fecha_actual);
            $fecha_anterior = bovs_ap_fecha($animal->fecha_anterior);
            $dias = max(1, (int) round((strtotime($fecha_actual) - strtotime($fecha_anterior)) / 86400));
            $aptitud = (int) $animal->aptitud;
            $aptitud_label = bovs_ap_aptitud_label($aptitud);
            $edad_meses = bovs_ap_edad_meses($animal->fecha_nacimiento, $fecha_actual);
            $limite_crecimiento = 0;
            if ($aptitud === 1) {
                $limite_crecimiento = (int) $resultado['configuracion']['crecimiento_carne_meses'];
            } elseif ($aptitud === 3) {
                $limite_crecimiento = (int) $resultado['configuracion']['crecimiento_doble_proposito_meses'];
            } elseif ($aptitud === 4) {
                $limite_crecimiento = (int) $resultado['configuracion']['crecimiento_lana_meses'];
            }
            $en_crecimiento = $limite_crecimiento > 0
                && $edad_meses !== null
                && $edad_meses <= $limite_crecimiento;
            $pct_variacion = $peso_anterior > 0 ? ($diferencia * 100 / $peso_anterior) : 0;
            $pct_perdida = $diferencia < 0 ? abs($pct_variacion) : 0;
            $ganancia_dia = round($diferencia / $dias, 3);
            $condicion = $diferencia < 0 ? 'Pérdida de peso' : ($diferencia > 0 ? 'Con aumento' : 'Sin aumento');
            /* Una variación de 1-3 kg puede ser ruido de báscula. En animales
               en crecimiento, dentro de esa tolerancia se informa estancamiento,
               no una pérdida que el dato no permite sostener. */
            $tolerancia_peso = max(
                (float) $resultado['configuracion']['tolerancia_peso_min_kg'],
                min(
                    (float) $resultado['configuracion']['tolerancia_peso_max_kg'],
                    $peso_anterior * ((float) $resultado['configuracion']['tolerancia_peso_pct'] / 100)
                )
            );
            $perdida_crecimiento = $diferencia < -$tolerancia_peso;

            $detalle_peso = array(
                'codigo' => trim((string) $animal->codigo),
                'nombre' => trim((string) $animal->nombre) !== '' ? trim((string) $animal->nombre) : trim((string) $animal->arete),
                'arete' => trim((string) $animal->arete),
                'condicion' => $condicion,
                'aptitud' => $aptitud,
                'aptitud_label' => $aptitud_label,
                'edad_meses' => $edad_meses,
                'categoria' => trim((string) $animal->categoria),
                'en_crecimiento' => $en_crecimiento,
                'peso_actual' => round($peso_actual, 2),
                'peso_anterior' => round($peso_anterior, 2),
                'variacion' => round($diferencia, 2),
                'pct_variacion' => round($pct_variacion, 2),
                'dias' => $dias,
                'ganancia_dia' => $ganancia_dia,
                'fecha_actual' => $fecha_actual,
                'fecha_anterior' => $fecha_anterior,
            );
            $resultado['series']['peso'][] = $detalle_peso;

            /* En animales de carne o doble propósito en edad de crecimiento,
               cualquier pérdida o estancamiento es una señal. En el resto,
               solo se alerta una pérdida significativa para no confundir el
               mantenimiento normal de una hembra adulta con un problema. */
            $perdida_significativa = $diferencia < 0 && (
                $pct_perdida >= (float) $resultado['configuracion']['perdida_adulto_pct']
                || abs($diferencia) >= (float) $resultado['configuracion']['perdida_adulto_kg']
            );
            $alerta_crecimiento = $en_crecimiento && $diferencia <= $tolerancia_peso;
            if (!$alerta_crecimiento && !$perdida_significativa) {
                continue;
            }

            if ($en_crecimiento) {
                $mensaje_peso = $perdida_crecimiento
                    ? 'El peso bajó ' . abs(round($diferencia, 2)) . ' kg ('
                    . round($pct_perdida, 1) . '%) respecto al pesaje anterior.'
                    : 'No se registró un aumento significativo de peso entre ambos pesajes.';
                $recomendacion = 'Revisar alimentación, sanidad y carga parasitaria; confirmar el pesaje y el plan de crecimiento con el responsable del hato.';
                $titulo = $perdida_crecimiento
                    ? 'Pérdida de peso en animal en crecimiento'
                    : 'Sin aumento en animal en crecimiento';
            } else {
                $mensaje_peso = 'El peso bajó ' . abs(round($diferencia, 2))
                    . ' kg (' . round($pct_perdida, 1) . '%) respecto al pesaje anterior.';
                $recomendacion = 'Verificar fecha y báscula; revisar condición corporal, salud y alimentación antes de atribuir la pérdida a manejo.';
                $titulo = 'Pérdida de peso significativa';
            }

            $condicion_alerta = ($perdida_crecimiento || $perdida_significativa)
                ? 'Pérdida de peso'
                : 'Sin aumento';
            $resultado['alertas'][] = array(
                'clave' => 'peso:' . trim((string) $animal->codigo),
                'tipo' => 'peso',
                'huella' => ($perdida_crecimiento || $perdida_significativa)
                    ? bovs_ap_banda_perdida($pct_perdida)
                    : 'sin_aumento',
                'condicion' => $condicion_alerta,
                'titulo' => $titulo,
                'mensaje' => $mensaje_peso,
                'recomendacion' => $recomendacion,
                'codigo' => trim((string) $animal->codigo),
                'nombre' => trim((string) $animal->nombre) !== '' ? trim((string) $animal->nombre) : trim((string) $animal->arete),
                'arete' => trim((string) $animal->arete),
                'aptitud' => $aptitud,
                'aptitud_label' => $aptitud_label,
                'edad_meses' => $edad_meses,
                'categoria' => trim((string) $animal->categoria),
                'en_crecimiento' => $en_crecimiento,
                'peso_actual' => round($peso_actual, 2),
                'peso_anterior' => round($peso_anterior, 2),
                'variacion' => round($diferencia, 2),
                'pct_variacion' => round($pct_variacion, 2),
                'dias' => $dias,
                'ganancia_dia' => $ganancia_dia,
                'fecha_actual' => $fecha_actual,
                'fecha_anterior' => $fecha_anterior,
                'prioridad' => (($perdida_crecimiento || $perdida_significativa) && $pct_perdida >= 10) ? 1 : 2,
            );
        }

        /* Las series y eventos solo alimentan el tablero; el correo no los usa. */
        if (!$solo_alertas) {
            $tendencia_reproduccion = bovs_ap_consultar(
                "SELECT date_trunc('month', COALESCE(f_palpacion, f_servicio))::date AS mes,
                    COUNT(*) FILTER (WHERE medofisiologicos_id = 1) AS gestaciones,
                                        COUNT(*) FILTER (WHERE medofisiologicos_id = 5) AS vacias,
                                        COUNT(*) FILTER (WHERE medofisiologicos_id = 4) AS abortos,
                                        COUNT(*) FILTER (WHERE COALESCE(medofisiologicos_id, 0) NOT IN (1, 4, 5)) AS en_seguimiento
               FROM mregservicios
              WHERE mfundos_id = ?
                AND status = 1
                AND COALESCE(f_palpacion, f_servicio)::date BETWEEN ? AND ?
              GROUP BY date_trunc('month', COALESCE(f_palpacion, f_servicio))::date
              ORDER BY mes",
                array($mfundos_id, $desde, $hasta)
            );
            $serie_reproduccion = array();
            foreach ((array) $tendencia_reproduccion as $mes) {
                $fecha_mes = bovs_ap_fecha($mes->mes);
                $clave_mes = date('Y-m', strtotime($fecha_mes));
                $serie_reproduccion[$clave_mes] = array(
                    'mes' => $clave_mes,
                    'mes_txt' => date('m-Y', strtotime($fecha_mes)),
                    'gestaciones' => (int) $mes->gestaciones,
                    'vacias' => (int) $mes->vacias,
                    'abortos' => (int) $mes->abortos,
                    'en_seguimiento' => (int) $mes->en_seguimiento,
                    'partos' => 0,
                );
            }

            /* Los partos no salen de mregservicios: se cuentan por madre y fecha
               para que los mellizos no inflen el total. Se agregan a la misma
               serie mensual para que la gráfica reproductiva los compare en el
               mismo eje temporal que los servicios. */
            $partos_reproduccion = bovs_ap_consultar(
                "SELECT to_char(f_parto, 'YYYY-MM') AS mes,
                    COUNT(DISTINCT (codigo_rgb_id_animal_hembra, f_parto::date)) AS partos
               FROM mregnacimientos
              WHERE mfundos_id = ?
                AND status = 1
                AND f_parto::date BETWEEN ? AND ?
              GROUP BY to_char(f_parto, 'YYYY-MM')
              ORDER BY mes",
                array($mfundos_id, $desde, $hasta)
            );
            foreach ((array) $partos_reproduccion as $mes_partos) {
                $clave_mes = trim((string) $mes_partos->mes);
                if (!isset($serie_reproduccion[$clave_mes])) {
                    $serie_reproduccion[$clave_mes] = array(
                        'mes' => $clave_mes,
                        'mes_txt' => date('m-Y', strtotime($clave_mes . '-01')),
                        'gestaciones' => 0,
                        'vacias' => 0,
                        'abortos' => 0,
                        'en_seguimiento' => 0,
                        'partos' => 0,
                    );
                }
                $serie_reproduccion[$clave_mes]['partos'] = (int) $mes_partos->partos;
            }

            ksort($serie_reproduccion);
            $resultado['series']['reproduccion'] = array_values($serie_reproduccion);

            $eventos_reproductivos = bovs_ap_consultar(
                "SELECT COALESCE(s.f_palpacion, s.f_servicio)::date AS fecha,
                    s.codigo_rgb_id_animal_hembra AS codigo,
                    COALESCE(NULLIF(BTRIM(a.nombre), ''), '') AS nombre,
                    COALESCE(NULLIF(BTRIM(a.nro_arete), ''), '') AS arete,
                    COALESCE(s.nro_servicio, 0) AS nro_servicio,
                    COALESCE(s.medofisiologicos_id, 0) AS estado_id,
                    CASE s.medofisiologicos_id
                        WHEN 1 THEN 'Gestación'
                        WHEN 4 THEN 'Aborto'
                        WHEN 5 THEN 'Vacía'
                        ELSE 'En seguimiento'
                    END AS estado
               FROM mregservicios s
               LEFT JOIN manimales a
                 ON a.mfundos_id = s.mfundos_id
                AND a.codigo_rgb_id_animal = s.codigo_rgb_id_animal_hembra
              WHERE s.mfundos_id = ?
                AND s.status = 1
                AND COALESCE(s.f_palpacion, s.f_servicio)::date BETWEEN ? AND ?
              ORDER BY COALESCE(s.f_palpacion, s.f_servicio) DESC, s.nro_servicio DESC, s.id DESC",
                array($mfundos_id, $desde, $hasta)
            );
            foreach ((array) $eventos_reproductivos as $evento) {
                $fecha = bovs_ap_fecha($evento->fecha);
                $resultado['eventos_reproductivos'][] = array(
                    'mes' => date('Y-m', strtotime($fecha)),
                    'fecha' => $fecha,
                    'fecha_txt' => date('d-m-Y', strtotime($fecha)),
                    'codigo' => trim((string) $evento->codigo),
                    'nombre' => trim((string) $evento->nombre),
                    'arete' => trim((string) $evento->arete),
                    'nro_servicio' => (int) $evento->nro_servicio,
                    'estado_id' => (int) $evento->estado_id,
                    'estado' => (string) $evento->estado,
                    'tipo' => ((int) $evento->estado_id === 1) ? 'gestaciones'
                        : (((int) $evento->estado_id === 4) ? 'abortos'
                            : (((int) $evento->estado_id === 5) ? 'vacias' : 'en_seguimiento')),
                );
            }

            /* Un evento por madre y fecha de parto, para el detalle de la línea
               de partos. Los mellizos comparten fecha y no se duplican. */
            $partos_eventos = bovs_ap_consultar(
                "SELECT DISTINCT ON (r.codigo_rgb_id_animal_hembra, r.f_parto::date)
                    r.f_parto::date AS fecha,
                    r.codigo_rgb_id_animal_hembra AS codigo,
                    COALESCE(NULLIF(BTRIM(a.nombre), ''), '') AS nombre,
                    COALESCE(NULLIF(BTRIM(a.nro_arete), ''), '') AS arete,
                    COALESCE(r.nro_parto, 0) AS nro_parto
               FROM mregnacimientos r
               LEFT JOIN manimales a
                 ON a.mfundos_id = r.mfundos_id
                AND a.codigo_rgb_id_animal = r.codigo_rgb_id_animal_hembra
              WHERE r.mfundos_id = ?
                AND r.status = 1
                AND r.f_parto::date BETWEEN ? AND ?
              ORDER BY r.codigo_rgb_id_animal_hembra, r.f_parto::date DESC, r.nro_parto DESC",
                array($mfundos_id, $desde, $hasta)
            );
            foreach ((array) $partos_eventos as $parto) {
                $fecha = bovs_ap_fecha($parto->fecha);
                $resultado['eventos_reproductivos'][] = array(
                    'mes' => date('Y-m', strtotime($fecha)),
                    'fecha' => $fecha,
                    'fecha_txt' => date('d-m-Y', strtotime($fecha)),
                    'codigo' => trim((string) $parto->codigo),
                    'nombre' => trim((string) $parto->nombre),
                    'arete' => trim((string) $parto->arete),
                    'nro_servicio' => 0,
                    'nro_parto' => (int) $parto->nro_parto,
                    'estado_id' => 0,
                    'estado' => 'Parto',
                    'tipo' => 'partos',
                );
            }
        }

        $min_vacias = (int) $resultado['configuracion']['servicios_vacia'];
        $reproduccion = bovs_ap_consultar(
            "SELECT a.codigo_rgb_id_animal AS codigo,
                    COALESCE(NULLIF(BTRIM(a.nombre), ''), '') AS nombre,
                    COALESCE(NULLIF(BTRIM(a.nro_arete), ''), '') AS arete,
                    COALESCE(a.aptitud, 0) AS aptitud,
                    COUNT(*) FILTER (
                        WHERE s.medofisiologicos_id = 5
                          AND COALESCE(s.f_palpacion, s.f_servicio)::date BETWEEN ? AND ?
                    ) AS servicios_vacia,
                      MAX(COALESCE(s.f_palpacion, s.f_servicio)::date) FILTER (WHERE s.medofisiologicos_id = 5) AS ultima_vacia,
                      MAX(COALESCE(s.f_palpacion, s.f_servicio)::date) FILTER (WHERE s.medofisiologicos_id = 1) AS ultima_gestacion
               FROM manimales a
               JOIN mregservicios s
                 ON s.codigo_rgb_id_animal_hembra = a.codigo_rgb_id_animal
                AND s.mfundos_id = a.mfundos_id
                AND s.status = 1
              WHERE a.mfundos_id = ?
                AND a.status = 1
                AND a.mestatus_id = 1
                AND a.sexo = 1
                AND s.f_servicio IS NOT NULL
                AND COALESCE(s.f_palpacion, s.f_servicio)::date BETWEEN ? AND ?
              GROUP BY a.codigo_rgb_id_animal, a.nombre, a.nro_arete, a.aptitud
             HAVING COUNT(*) FILTER (WHERE s.medofisiologicos_id = 5) >= ?
                AND COALESCE(MAX(COALESCE(s.f_palpacion, s.f_servicio)::date) FILTER (WHERE s.medofisiologicos_id = 1), DATE '0001-01-01')
                    <= MAX(COALESCE(s.f_palpacion, s.f_servicio)::date) FILTER (WHERE s.medofisiologicos_id = 5)
              ORDER BY servicios_vacia DESC, a.codigo_rgb_id_animal",
            array($desde_alertas_reproduccion, $hasta, $mfundos_id, $desde_alertas_reproduccion, $hasta, $min_vacias)
        );

        foreach ((array) $reproduccion as $animal) {
            $aptitud = (int) $animal->aptitud;
            $aptitud_label = bovs_ap_aptitud_label($aptitud);
            $ultima_vacia = bovs_ap_fecha($animal->ultima_vacia);
            $resultado['alertas'][] = array(
                'clave' => 'reproduccion:' . trim((string) $animal->codigo),
                'tipo' => 'reproduccion',
                'huella' => (int) $animal->servicios_vacia . ':' . $ultima_vacia,
                'titulo' => 'Fallas reproductivas repetidas (Vacía)',
                'mensaje' => 'Registra ' . (int) $animal->servicios_vacia . ' resultados Vacía '
                    . $texto_ventana_reproduccion . ' y no hay una gestación posterior registrada. Revisar el caso con el veterinario.',
                'recomendacion' => 'Revisar el historial cronológico de servicios y palpaciones con el responsable reproductivo o veterinario antes de decidir un nuevo servicio.',
                'codigo' => trim((string) $animal->codigo),
                'nombre' => trim((string) $animal->nombre) !== '' ? trim((string) $animal->nombre) : trim((string) $animal->arete),
                'arete' => trim((string) $animal->arete),
                'aptitud' => $aptitud,
                'aptitud_label' => $aptitud_label,
                'servicios_vacia' => (int) $animal->servicios_vacia,
                'ultima_vacia' => $ultima_vacia,
                'meses_reproduccion' => $reproduccion_meses > 0 ? $reproduccion_meses : null,
                'ventana_reproduccion' => $texto_ventana_reproduccion,
                'prioridad' => 1,
            );
        }

        $abortos = bovs_ap_consultar(
            "SELECT a.codigo_rgb_id_animal AS codigo,
                    COALESCE(NULLIF(BTRIM(a.nombre), ''), '') AS nombre,
                    COALESCE(NULLIF(BTRIM(a.nro_arete), ''), '') AS arete,
                    COALESCE(a.aptitud, 0) AS aptitud,
                    COUNT(*) AS total_abortos,
                    MAX(COALESCE(s.f_palpacion, s.f_servicio)::date) AS ultimo_aborto
               FROM manimales a
               JOIN mregservicios s
                 ON s.codigo_rgb_id_animal_hembra = a.codigo_rgb_id_animal
                AND s.mfundos_id = a.mfundos_id
                AND s.status = 1
                AND s.medofisiologicos_id = 4
              WHERE a.mfundos_id = ?
                AND a.status = 1
                AND a.mestatus_id = 1
                AND a.sexo = 1
                AND COALESCE(s.f_palpacion, s.f_servicio)::date BETWEEN ? AND ?
              GROUP BY a.codigo_rgb_id_animal, a.nombre, a.nro_arete, a.aptitud
              ORDER BY total_abortos DESC, ultimo_aborto DESC",
            array($mfundos_id, $desde_alertas_reproduccion, $hasta)
        );
        foreach ((array) $abortos as $animal) {
            $total_abortos = (int) $animal->total_abortos;
            $aptitud = (int) $animal->aptitud;
            $aptitud_label = bovs_ap_aptitud_label($aptitud);
            $ultimo_aborto = bovs_ap_fecha($animal->ultimo_aborto);
            $resultado['alertas'][] = array(
                'clave' => 'aborto:' . trim((string) $animal->codigo),
                'tipo' => 'aborto',
                'huella' => $total_abortos . ':' . $ultimo_aborto,
                'titulo' => $total_abortos > 1 ? 'Abortos repetidos registrados' : 'Aborto registrado',
                'mensaje' => $total_abortos > 1
                    ? 'Hay ' . $total_abortos . ' abortos registrados ' . $texto_ventana_reproduccion . ' (aptitud: ' . $aptitud_label . '). Revisar el historial con el veterinario antes de decidir un nuevo servicio.'
                    : 'Hay 1 aborto registrado ' . $texto_ventana_reproduccion . ' (aptitud: ' . $aptitud_label . '). Verificar que el evento y la fecha estén registrados correctamente; consultar al veterinario antes de decidir el próximo servicio.',
                'recomendacion' => $total_abortos > 1
                    ? 'Priorizar la revisión veterinaria del animal y de las fechas/resultados del ciclo; el registro por sí solo no identifica la causa.'
                    : 'Confirmar el registro y revisar el caso con el veterinario; no inferir una causa solo a partir del servicio.',
                'codigo' => trim((string) $animal->codigo),
                'nombre' => trim((string) $animal->nombre) !== '' ? trim((string) $animal->nombre) : trim((string) $animal->arete),
                'arete' => trim((string) $animal->arete),
                'aptitud' => $aptitud,
                'aptitud_label' => $aptitud_label,
                'abortos' => $total_abortos,
                'ultimo_aborto' => $ultimo_aborto,
                'meses_reproduccion' => $reproduccion_meses > 0 ? $reproduccion_meses : null,
                'ventana_reproduccion' => $texto_ventana_reproduccion,
                'prioridad' => $total_abortos > 1 ? 1 : 2,
            );
        }

        return $resultado;
    }
}
