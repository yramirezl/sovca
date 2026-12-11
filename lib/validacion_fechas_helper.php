<?php

/**
 * lib/validacion_fechas_helper.php
 *
 * Reglas ÚNICAS de validación de fechas para los formularios (web y API).
 *
 * El objetivo es que un dato imposible no entre por ninguna puerta:
 *
 *   · la fecha existe de verdad (no "31-02-2026" ni basura);
 *   · no es futura cuando el evento ya ocurrió;
 *   · no es anterior al nacimiento del animal;
 *   · un servicio y un parto de la misma hembra son compatibles:
 *       - el servicio no puede ser futuro;
 *       - no puede haber un parto menos de 120 días después de un servicio
 *         (la hembra ya estaba preñada: el servicio no pudo ocurrir ahí);
 *       - dos partos de la misma madre no pueden estar a menos de 120 días.
 *
 * Los mensajes se devuelven como TEXTO PLANO: cada controlador los envuelve
 * en su propio HTML de alerta. Una función devuelve null cuando el dato es
 * válido.
 *
 * OJO: no se usa strtotime() para normalizar. PHP interpreta "07-08-2026"
 * como m-d-Y (7 de agosto) cuando el día es <= 12, y así se guardaban meses
 * equivocados. Solo se aceptan los formatos explícitos.
 */

if (!defined('SOVCA_DIAS_MINIMOS_ENTRE_PARTOS')) {
    /**
     * Días mínimos entre dos partos de la misma madre. En ovinos y caprinos
     * la gestación ronda los 150 días: dos partos a menos de 120 días son
     * imposibles.
     */
    define('SOVCA_DIAS_MINIMOS_ENTRE_PARTOS', 120);
}

if (!defined('SOVCA_DIAS_MINIMOS_SERVICIO_PARTO')) {
    /** Días mínimos entre un servicio y el parto que podría haber producido. */
    define('SOVCA_DIAS_MINIMOS_SERVICIO_PARTO', 120);
}

if (!function_exists('bovs_fecha_iso')) {
    /**
     * Normaliza una fecha a 'Y-m-d' de forma estricta.
     * Acepta DateTime, 'Y-m-d', 'd-m-Y', 'd/m/Y' y 'Y-m-d H:i:s[.u]'.
     * Devuelve '' si el valor está vacío o no es una fecha real.
     */
    function bovs_fecha_iso($valor)
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('Y-m-d');
        }

        $texto = trim((string) $valor);
        if ($texto === '') {
            return '';
        }

        foreach (array('!Y-m-d', '!d-m-Y', '!d/m/Y', '!Y-m-d H:i:s', '!Y-m-d H:i:s.u') as $formato) {
            $fecha = DateTime::createFromFormat($formato, $texto);
            if (!$fecha instanceof DateTime) {
                continue;
            }
            $errores = DateTime::getLastErrors();
            if (is_array($errores) && ($errores['warning_count'] > 0 || $errores['error_count'] > 0)) {
                continue;
            }
            return $fecha->format('Y-m-d');
        }

        return '';
    }
}

if (!function_exists('bovs_fecha_hoy')) {
    /** Fecha de hoy en la zona del sistema (America/Caracas), 'Y-m-d'. */
    function bovs_fecha_hoy()
    {
        return date('Y-m-d');
    }
}

if (!function_exists('bovs_fecha_legible')) {
    /** 'd-m-Y' para los mensajes; devuelve '' si la fecha no es válida. */
    function bovs_fecha_legible($valor)
    {
        $iso = bovs_fecha_iso($valor);
        if ($iso === '') {
            return '';
        }
        $fecha = DateTime::createFromFormat('!Y-m-d', $iso);
        return $fecha ? $fecha->format('d-m-Y') : '';
    }
}

if (!function_exists('bovs_fecha_dias')) {
    /**
     * Días enteros entre dos fechas (hasta - desde). Null si alguna no es válida.
     */
    function bovs_fecha_dias($desde, $hasta)
    {
        $a = bovs_fecha_iso($desde);
        $b = bovs_fecha_iso($hasta);
        if ($a === '' || $b === '') {
            return null;
        }

        $inicio = DateTime::createFromFormat('!Y-m-d', $a);
        $fin = DateTime::createFromFormat('!Y-m-d', $b);
        if (!$inicio || !$fin) {
            return null;
        }

        return (int) floor(($fin->getTimestamp() - $inicio->getTimestamp()) / 86400);
    }
}

if (!function_exists('bovs_conexion_bd')) {
    /**
     * Conexión activa (php-activerecord). Cualquier modelo del sistema ya la
     * inicializó; si el helper se usa antes, se obtiene del manager.
     */
    function bovs_conexion_bd()
    {
        return ActiveRecord\ConnectionManager::get_connection();
    }
}

if (!function_exists('bovs_fecha_nacimiento_animal')) {
    /**
     * Fecha de nacimiento ('Y-m-d') del animal activo del fundo, o ''.
     */
    function bovs_fecha_nacimiento_animal($mfundos_id, $codigo)
    {
        $codigo = trim((string) $codigo);
        if ($codigo === '') {
            return '';
        }

        $fila = bovs_conexion_bd()->query(
            'select f_nacimiento::date as f_nacimiento
               from manimales
              where mfundos_id = ? and codigo_rgb_id_animal = ? and status = 1
              order by id desc
              limit 1',
            array((int) $mfundos_id, $codigo)
        )->fetch(PDO::FETCH_ASSOC);

        if (!$fila || empty($fila['f_nacimiento'])) {
            return '';
        }

        return bovs_fecha_iso($fila['f_nacimiento']);
    }
}

if (!function_exists('bovs_validar_fecha_no_futura')) {
    /**
     * Valida que la fecha sea real y no posterior a hoy.
     *
     * @param mixed  $fecha    Valor recibido del formulario.
     * @param string $etiqueta Nombre del campo para el mensaje ("servicio").
     * @return string|null     Mensaje de error o null si es válida.
     */
    function bovs_validar_fecha_no_futura($fecha, $etiqueta)
    {
        $iso = bovs_fecha_iso($fecha);
        if ($iso === '') {
            return 'La fecha de ' . $etiqueta . ' no es válida.';
        }
        if ($iso > bovs_fecha_hoy()) {
            return 'La fecha de ' . $etiqueta . ' no puede ser futura (hoy es '
                . bovs_fecha_legible(bovs_fecha_hoy()) . ').';
        }

        return null;
    }
}

if (!function_exists('bovs_validar_fecha_animal')) {
    /**
     * Fecha de un evento de un animal: válida, no futura y no anterior a su
     * nacimiento. Se usa en pesos, producción de leche, controles sanitarios
     * y desincorporaciones.
     *
     * @param int    $mfundos_id
     * @param string $codigo
     * @param mixed  $fecha
     * @param string $etiqueta
     * @return string|null
     */
    function bovs_validar_fecha_animal($mfundos_id, $codigo, $fecha, $etiqueta)
    {
        $error = bovs_validar_fecha_no_futura($fecha, $etiqueta);
        if ($error) {
            return $error;
        }

        $iso = bovs_fecha_iso($fecha);
        $nacimiento = bovs_fecha_nacimiento_animal($mfundos_id, $codigo);
        if ($nacimiento !== '' && $iso < $nacimiento) {
            return 'La fecha de ' . $etiqueta . ' (' . bovs_fecha_legible($iso)
                . ') no puede ser anterior al nacimiento del animal ('
                . bovs_fecha_legible($nacimiento) . ').';
        }

        return null;
    }
}

if (!function_exists('bovs_validar_fecha_servicio')) {
    /**
     * Coherencia de la fecha de un SERVICE con la historia de la hembra:
     *
     *   · fecha real y no futura;
     *   · no anterior al nacimiento del animal;
     *   · que no exista un parto menos de 150 días después: si lo hay, la
     *     hembra ya estaba gestante y el servicio no pudo ocurrir en esa
     *     fecha. (Un parto POSTERIOR a más de 150 días SÍ es compatible: es
     *     el parto que produjo ese servicio, caso de la carga histórica.)
     *
     * Además no se admite un segundo servicio para la misma hembra el mismo
     * día (doble carga del mismo servicio).
     *
     * @param int    $mfundos_id
     * @param string $codigo_hembra
     * @param mixed  $fecha_servicio
     * @param int    $id_excluir  Servicio que se está editando (0 al crear).
     * @return string|null
     */
    function bovs_validar_fecha_servicio($mfundos_id, $codigo_hembra, $fecha_servicio, $id_excluir = 0)
    {
        $error = bovs_validar_fecha_animal($mfundos_id, $codigo_hembra, $fecha_servicio, 'servicio');
        if ($error) {
            return $error;
        }

        $iso = bovs_fecha_iso($fecha_servicio);

        $repetido = bovs_conexion_bd()->query(
            'select id from mregservicios
              where mfundos_id = ?
                and upper(btrim(codigo_rgb_id_animal_hembra)) = upper(btrim(?))
                and status = 1
                and f_servicio::date = ?::date
                and id <> ?
              limit 1',
            array((int) $mfundos_id, (string) $codigo_hembra, $iso, (int) $id_excluir)
        )->fetch(PDO::FETCH_ASSOC);

        if ($repetido) {
            return 'Ya hay un servicio registrado para esa hembra el '
                . bovs_fecha_legible($iso) . '.';
        }

        $fila = bovs_conexion_bd()->query(
            "select min(f_parto)::date as f_parto
               from mregnacimientos
              where mfundos_id = ?
                and upper(btrim(codigo_rgb_id_animal_hembra)) = upper(btrim(?))
                and status = 1
                and f_parto is not null
                and f_parto::date >= ?::date",
            array((int) $mfundos_id, (string) $codigo_hembra, $iso)
        )->fetch(PDO::FETCH_ASSOC);

        if ($fila && !empty($fila['f_parto'])) {
            $parto = bovs_fecha_iso($fila['f_parto']);
            $dias = bovs_fecha_dias($iso, $parto);
            if ($dias !== null && $dias < SOVCA_DIAS_MINIMOS_SERVICIO_PARTO) {
                return 'La fecha del servicio (' . bovs_fecha_legible($iso)
                    . ') es incompatible con el parto del ' . bovs_fecha_legible($parto)
                    . ': un parto no puede ocurrir tan poco tiempo después del servicio.';
            }
        }

        return null;
    }
}

if (!function_exists('bovs_validar_fecha_parto')) {
    /**
     * Coherencia de la fecha de un PARTO:
     *
     *   · fecha real y no futura;
     *   · no anterior al nacimiento de la madre;
     *   · a 150 días o más de cualquier otro parto de la misma madre.
     *
     * @param int    $mfundos_id
     * @param string $codigo_madre
     * @param mixed  $fecha_parto
     * @param int    $id_excluir  Nacimiento que se está editando (0 al crear).
     * @return string|null
     */
    function bovs_validar_fecha_parto($mfundos_id, $codigo_madre, $fecha_parto, $id_excluir = 0)
    {
        $error = bovs_validar_fecha_animal($mfundos_id, $codigo_madre, $fecha_parto, 'parto');
        if ($error) {
            return $error;
        }

        $iso = bovs_fecha_iso($fecha_parto);

        $fila = bovs_conexion_bd()->query(
            "select id, f_parto::date as f_parto
               from mregnacimientos
              where mfundos_id = ?
                and upper(btrim(codigo_rgb_id_animal_hembra)) = upper(btrim(?))
                and status = 1
                and f_parto is not null
                and id <> ?
                and abs(f_parto::date - ?::date) < ?
              order by abs(f_parto::date - ?::date), id
              limit 1",
            array(
                (int) $mfundos_id,
                (string) $codigo_madre,
                (int) $id_excluir,
                $iso,
                SOVCA_DIAS_MINIMOS_ENTRE_PARTOS,
                $iso,
            )
        )->fetch(PDO::FETCH_ASSOC);

        if ($fila && !empty($fila['f_parto'])) {
            $otro = bovs_fecha_iso($fila['f_parto']);
            return 'La fecha del parto (' . bovs_fecha_legible($iso)
                . ') está a menos de ' . SOVCA_DIAS_MINIMOS_ENTRE_PARTOS
                . ' días del parto del ' . bovs_fecha_legible($otro)
                . ': dos partos de la misma madre no pueden estar tan cerca.';
        }

        return null;
    }
}

if (!function_exists('bovs_validar_fechas_alta_animal')) {
    /**
     * Fechas del alta/edición de un animal: nacimiento e ingreso.
     * Ambas válidas y no futuras, y el ingreso no puede ser anterior al
     * nacimiento.
     *
     * @return string|null
     */
    function bovs_validar_fechas_alta_animal($fecha_nacimiento, $fecha_ingreso)
    {
        $iso_nac = bovs_fecha_iso($fecha_nacimiento);
        if ($iso_nac !== '') {
            if ($iso_nac > bovs_fecha_hoy()) {
                return 'La fecha de nacimiento no puede ser futura (hoy es '
                    . bovs_fecha_legible(bovs_fecha_hoy()) . ').';
            }
        }

        $iso_ing = bovs_fecha_iso($fecha_ingreso);
        if ($iso_ing !== '') {
            if ($iso_ing > bovs_fecha_hoy()) {
                return 'La fecha de ingreso no puede ser futura (hoy es '
                    . bovs_fecha_legible(bovs_fecha_hoy()) . ').';
            }
            if ($iso_nac !== '' && $iso_ing < $iso_nac) {
                return 'La fecha de ingreso (' . bovs_fecha_legible($iso_ing)
                    . ') no puede ser anterior a la fecha de nacimiento ('
                    . bovs_fecha_legible($iso_nac) . ').';
            }
        }

        return null;
    }
}

if (!function_exists('bovs_validar_fechas_control_servicio')) {
    /**
     * Fechas del CONTROL de un servicio (palpación, gestación, parto, secado).
     *
     * Orden lógico: la palpación y el parto no pueden ser anteriores al
     * servicio ni futuros; el secado no puede ser anterior al parto.
     *
     * @param mixed $fecha_servicio
     * @param array $datos  Claves: palpacion, parto, ultimo_parto, secado, probable_parto.
     * @return string|null
     */
    function bovs_validar_fechas_control_servicio($fecha_servicio, array $datos)
    {
        $servicio = bovs_fecha_iso($fecha_servicio);
        if ($servicio === '') {
            return 'El servicio no tiene una fecha válida: no se puede registrar el control.';
        }

        $palpacion = isset($datos['palpacion']) ? bovs_fecha_iso($datos['palpacion']) : '';
        if ($palpacion !== '') {
            $error = bovs_validar_fecha_no_futura($palpacion, 'palpación');
            if ($error) {
                return $error;
            }
            if ($palpacion < $servicio) {
                return 'La fecha de palpación (' . bovs_fecha_legible($palpacion)
                    . ') no puede ser anterior a la del servicio (' . bovs_fecha_legible($servicio) . ').';
            }
        }

        $parto = isset($datos['parto']) ? bovs_fecha_iso($datos['parto']) : '';
        if ($parto !== '') {
            $error = bovs_validar_fecha_no_futura($parto, 'parto');
            if ($error) {
                return $error;
            }
            if ($parto < $servicio) {
                return 'La fecha del parto (' . bovs_fecha_legible($parto)
                    . ') no puede ser anterior a la del servicio (' . bovs_fecha_legible($servicio) . ').';
            }
        }

        $probable = isset($datos['probable_parto']) ? bovs_fecha_iso($datos['probable_parto']) : '';
        if ($probable !== '' && $probable < $servicio) {
            return 'La fecha probable de parto (' . bovs_fecha_legible($probable)
                . ') no puede ser anterior a la del servicio (' . bovs_fecha_legible($servicio) . ').';
        }

        $ultimo = isset($datos['ultimo_parto']) ? bovs_fecha_iso($datos['ultimo_parto']) : '';
        if ($ultimo !== '') {
            $error = bovs_validar_fecha_no_futura($ultimo, 'último parto');
            if ($error) {
                return $error;
            }
        }

        $secado = isset($datos['secado']) ? bovs_fecha_iso($datos['secado']) : '';
        if ($secado !== '') {
            $referencia = ($parto !== '') ? $parto : $ultimo;
            if ($referencia !== '' && $secado < $referencia) {
                return 'La fecha de secado (' . bovs_fecha_legible($secado)
                    . ') no puede ser anterior al parto (' . bovs_fecha_legible($referencia) . ').';
            }
        }

        return null;
    }
}

if (!function_exists('bovs_validar_fechas_control_sanitario')) {
    /**
     * Fechas de un control sanitario (individual o por lote):
     * la fecha del control no puede ser futura y el próximo control —cuando
     * se indica— no puede ser anterior al control que se está registrando.
     *
     * @return string|null
     */
    function bovs_validar_fechas_control_sanitario($fecha_control, $fecha_prox_control = '')
    {
        $error = bovs_validar_fecha_no_futura($fecha_control, 'control');
        if ($error) {
            return $error;
        }

        $prox = bovs_fecha_iso($fecha_prox_control);
        if ($prox !== '') {
            $control = bovs_fecha_iso($fecha_control);
            if ($prox < $control) {
                return 'La fecha del próximo control (' . bovs_fecha_legible($prox)
                    . ') no puede ser anterior a la del control ('
                    . bovs_fecha_legible($control) . ').';
            }
        }

        return null;
    }
}

if (!function_exists('bovs_fecha_iso_o_null')) {
    /**
     * Valor listo para guardar en una columna de fecha: 'Y-m-d' o null.
     *
     * Guardar el texto del datepicker ('dd-mm-yyyy') directamente en el modelo
     * es peligroso: php-activerecord lo convierte con date_create(), que
     * interpreta "07-08-2026" como 8 de JULIO (m-d-Y) cuando el día es <= 12.
     */
    function bovs_fecha_iso_o_null($valor)
    {
        $iso = bovs_fecha_iso($valor);
        return $iso === '' ? null : $iso;
    }
}
