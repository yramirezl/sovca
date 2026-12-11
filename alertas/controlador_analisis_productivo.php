<?php

chdir(__DIR__);

require_once __DIR__ . '/../lib/analisis_productivo_helper.php';
require_once __DIR__ . '/enviar_analisis_productivo.php';

date_default_timezone_set('America/Caracas');

/* El correo revisa la producción y el peso con la ventana reciente, pero
   las fallas reproductivas necesitan historial para detectar repeticiones. */
if (!defined('AP_MESES_REPRODUCCION_ALERTAS')) {
    define('AP_MESES_REPRODUCCION_ALERTAS', 12);
}

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden', true, 403);
    echo 'Este proceso se ejecuta por cron (línea de comandos).';
    exit;
}

$opciones = getopt('', array('dry-run', 'html', 'ayuda', 'help'));
$opciones = is_array($opciones) ? $opciones : array();
$dry_run = isset($opciones['dry-run']);
$ver_html = isset($opciones['html']);

if (isset($opciones['ayuda']) || isset($opciones['help'])) {
    echo "Uso: php controlador_analisis_productivo.php [--dry-run] [--html]\n";
    exit(0);
}
if ($ver_html && !$dry_run) {
    fwrite(STDERR, "La opción --html requiere --dry-run; no se envió ningún correo.\n");
    exit(2);
}

function ap_log($mensaje)
{
    echo date('Y-m-d H:i:s') . ' [analisis-productivo] ' . $mensaje . PHP_EOL;
}

function ap_booleano($valor)
{
    return in_array($valor, array(true, 't', 'true', '1', 1), true);
}

$tabla = bovs_ap_consultar(
    "SELECT to_regclass('public.malertas_analisis_productivo_estado') IS NOT NULL AS existe"
);
if (!$tabla || !isset($tabla[0]) || !ap_booleano($tabla[0]->existe)) {
    ap_log('ERROR: falta scripts/migracion_analisis_productivo.sql; se cancela la corrida.');
    exit(1);
}

$fundos = bovs_ap_consultar(
    "SELECT f.id AS mfundos_id,
            BTRIM(f.nombre) AS fundo,
            BTRIM(p.name) AS productor,
            LOWER(BTRIM(p.email)) AS email
       FROM mfundos f
       JOIN musuarios p ON p.id = f.user_propietario
      WHERE f.status = 1
        AND p.mroles_id = 2
        AND p.status = 1
        AND COALESCE(BTRIM(p.email), '') <> ''
      ORDER BY f.id"
);

$correo = new Enviar_Correo_Analisis_Productivo();
$grupos = array();
$errores = 0;
$fundos_revisados = 0;
$alertas_nuevas = 0;
$html_impreso = false;

foreach ((array) $fundos as $fundo) {
    $fundo_id = (int) $fundo->mfundos_id;
    $fundos_revisados++;
    $analisis = bovs_analizar_productivo($fundo_id, null, null, array(
        'reproduccion_meses' => AP_MESES_REPRODUCCION_ALERTAS,
        'solo_alertas' => true,
        'incluir_brechas_leche' => false
    ));
    $alertas_actuales = array();
    foreach ($analisis['alertas'] as $alerta) {
        /* Las brechas de ordeño son una señal de calidad de registro para el
           tablero; por correo llenarían el mensaje con decenas de filas. */
        if ($alerta['tipo'] === 'brecha_leche') {
            continue;
        }
        $alertas_actuales[$alerta['clave']] = $alerta;
    }

    $estado_anterior = bovs_ap_consultar(
        'SELECT clave, huella FROM malertas_analisis_productivo_estado WHERE mfundos_id = ?',
        array($fundo_id)
    );
    $claves_anteriores = array();
    foreach ((array) $estado_anterior as $fila) {
        $claves_anteriores[(string) $fila->clave] = (string) $fila->huella;
    }

    if (!$dry_run) {
        foreach ($claves_anteriores as $clave => $_) {
            if (!isset($alertas_actuales[$clave])) {
                Mprolechera::connection()->query(
                    'DELETE FROM malertas_analisis_productivo_estado WHERE mfundos_id = ? AND clave = ?',
                    array($fundo_id, $clave)
                );
            }
        }
    }

    $nuevas = array();
    foreach ($alertas_actuales as $clave => $alerta) {
        if (!isset($claves_anteriores[$clave]) || $claves_anteriores[$clave] !== $alerta['huella']) {
            $nuevas[] = $alerta;
        }
    }
    if (!$nuevas) {
        continue;
    }

    $email = strtolower(trim((string) $fundo->email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        ap_log('OMITIDO fundo #' . $fundo_id . ': el productor no tiene un correo válido.');
        continue;
    }

    if (!isset($grupos[$email])) {
        $grupos[$email] = array(
            'productor' => trim((string) $fundo->productor),
            'fundos' => array(),
        );
    }
    $grupos[$email]['fundos'][] = array(
        'mfundos_id' => $fundo_id,
        'fundo' => trim((string) $fundo->fundo),
        'alertas' => $nuevas,
    );
    $alertas_nuevas += count($nuevas);
}

ap_log('Fundos revisados: ' . $fundos_revisados . ' | señales nuevas: ' . $alertas_nuevas
    . ' | productores a notificar: ' . count($grupos)
    . ($dry_run ? ' (dry-run: no envía ni registra)' : ''));

foreach ($grupos as $email => $datos) {
    $cantidad = 0;
    foreach ($datos['fundos'] as $fundo) {
        $cantidad += count($fundo['alertas']);
    }

    if ($dry_run) {
        ap_log('CANDIDATO ' . $email . ' (' . $datos['productor'] . '): ' . $cantidad . ' señal(es) en '
            . count($datos['fundos']) . ' fundo(s).');
        if ($ver_html && !$html_impreso) {
            echo $correo->construir_cuerpo($datos)['html'] . PHP_EOL;
            $html_impreso = true;
        }
        continue;
    }

    if (!$correo->enviar($email, $datos)) {
        $errores++;
        ap_log('ERROR al enviar a ' . $email . ': ' . $correo->ultimo_error);
        continue;
    }

    ap_log('ENVIADO a ' . $email . ': ' . $cantidad . ' señal(es) en ' . count($datos['fundos']) . ' fundo(s).');
    foreach ($datos['fundos'] as $fundo) {
        foreach ($fundo['alertas'] as $alerta) {
            try {
                Mprolechera::connection()->query(
                    'INSERT INTO malertas_analisis_productivo_estado (mfundos_id, clave, huella, notificado_en) '
                    . 'VALUES (?, ?, ?, now()) ON CONFLICT (mfundos_id, clave) DO UPDATE '
                    . 'SET huella = EXCLUDED.huella, notificado_en = now()',
                    array($fundo['mfundos_id'], $alerta['clave'], $alerta['huella'])
                );
            } catch (Throwable $e) {
                $errores++;
                ap_log('ERROR al registrar señal del fundo #' . $fundo['mfundos_id'] . ': ' . $e->getMessage());
            }
        }
    }
}

if (!$grupos) {
    ap_log('Sin señales nuevas para enviar.');
}

exit($errores > 0 ? 1 : 0);
