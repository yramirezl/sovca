<?php

require_once __DIR__ . '/class.phpmailer.php';
require_once __DIR__ . '/class.smtp.php';
require_once __DIR__ . '/../lib/mailer_helper.php';

date_default_timezone_set('America/Caracas');

class Enviar_Correo_Analisis_Productivo
{
    public $ultimo_error = '';

    function construir_cuerpo($datos)
    {
        $productor = htmlspecialchars((string) (isset($datos['productor']) ? $datos['productor'] : ''), ENT_QUOTES, 'UTF-8');
        $bloques = '';
        $texto = array();
        $resumen = array('leche' => 0, 'peso' => 0, 'reproduccion' => 0, 'otras' => 0);
        $total_alertas = 0;
        $meses_reproduccion = 0;

        foreach ((array) (isset($datos['fundos']) ? $datos['fundos'] : array()) as $fundo) {
            $nombre_fundo_raw = (string) (isset($fundo['fundo']) ? $fundo['fundo'] : '');
            $nombre_fundo = htmlspecialchars($nombre_fundo_raw, ENT_QUOTES, 'UTF-8');
            $por_seccion = array('leche' => array(), 'peso' => array(), 'reproduccion' => array(), 'otras' => array());

            foreach ((array) (isset($fundo['alertas']) ? $fundo['alertas'] : array()) as $alerta) {
                $tipo = isset($alerta['tipo']) ? (string) $alerta['tipo'] : '';
                $seccion = self::seccion_alerta($tipo);
                $por_seccion[$seccion][] = $alerta;
                $resumen[$seccion] = (isset($resumen[$seccion]) ? $resumen[$seccion] : 0) + 1;
                $total_alertas++;
                if ($seccion === 'reproduccion' && !empty($alerta['meses_reproduccion'])) {
                    $meses_reproduccion = max($meses_reproduccion, (int) $alerta['meses_reproduccion']);
                }
            }

            $total_fundo = 0;
            foreach ($por_seccion as $items_fundo) {
                $total_fundo += count($items_fundo);
            }
            if ($total_fundo > 0) {
                $texto[] = $nombre_fundo_raw . ':';
            }

            $bloques_fundo = '';
            foreach (array('leche', 'peso', 'reproduccion', 'otras') as $seccion) {
                $alertas = $por_seccion[$seccion];
                if (!$alertas) {
                    continue;
                }
                usort($alertas, array('Enviar_Correo_Analisis_Productivo', 'ordenar_alertas'));
                $filas = '';
                $texto[] = self::titulo_seccion($seccion) . ':';

                foreach ($alertas as $alerta) {
                    $titulo_fuente = isset($alerta['titulo']) && $alerta['titulo'] !== ''
                        ? $alerta['titulo']
                        : (isset($alerta['condicion']) ? $alerta['condicion'] : 'Señal productiva');
                    $titulo = htmlspecialchars((string) $titulo_fuente, ENT_QUOTES, 'UTF-8');
                    $mensaje = htmlspecialchars((string) (isset($alerta['mensaje']) ? $alerta['mensaje'] : ''), ENT_QUOTES, 'UTF-8');
                    $recomendacion = htmlspecialchars((string) (isset($alerta['recomendacion']) ? $alerta['recomendacion'] : ''), ENT_QUOTES, 'UTF-8');
                    $codigo = htmlspecialchars((string) (isset($alerta['codigo']) ? $alerta['codigo'] : ''), ENT_QUOTES, 'UTF-8');
                    $animal = htmlspecialchars((string) (isset($alerta['nombre']) ? $alerta['nombre'] : ''), ENT_QUOTES, 'UTF-8');
                    $identidad = $codigo !== '' ? $codigo . ($animal !== '' ? ' · ' . $animal : '') : '';
                    $detalle = htmlspecialchars(self::detalle_alerta($alerta), ENT_QUOTES, 'UTF-8');

                    $filas .= '<tr><td style="padding:10px;border-bottom:1px solid #e5e7eb;">'
                        . '<strong>' . $titulo . '</strong>'
                        . ($identidad !== '' ? '<br>' . $identidad : '')
                        . '<br>' . $mensaje
                        . ($detalle !== '' ? '<br><span style="color:#59636e;">' . $detalle . '</span>' : '')
                        . ($recomendacion !== '' ? '<br><strong>Recomendación:</strong> ' . $recomendacion : '')
                        . '</td></tr>';
                    $texto[] = trim(strip_tags($titulo . ' ' . $identidad . ' ' . $mensaje . ' ' . $detalle . ' ' . $recomendacion));
                }

                $bloques_fundo .= '<h4 style="font-size:14px;margin:14px 0 6px;color:#1f2933;">'
                    . self::titulo_seccion($seccion)
                    . ' <span style="font-weight:400;color:#6b7280;">(' . count($alertas) . ')</span></h4>'
                    . '<table role="presentation" style="border-collapse:collapse;width:100%;font-size:13px;">'
                    . '<tbody>' . $filas . '</tbody></table>';
            }

            if ($bloques_fundo !== '') {
                $bloques .= '<h3 style="font-size:16px;margin:18px 0 8px;">' . $nombre_fundo . '</h3>'
                    . $bloques_fundo;
            }
        }

        $partes = array();
        if ($resumen['leche']) {
            $partes[] = $resumen['leche'] . ' de producción de leche';
        }
        if ($resumen['peso']) {
            $partes[] = $resumen['peso'] . ' de peso y crecimiento';
        }
        if ($resumen['reproduccion']) {
            $partes[] = $resumen['reproduccion'] . ' reproductiva' . ($resumen['reproduccion'] === 1 ? '' : 's');
        }
        if ($resumen['otras']) {
            $partes[] = $resumen['otras'] . ' de registros';
        }
        $resumen_txt = $partes ? ': ' . implode(', ', $partes) : '';

        $total_txt = $total_alertas === 1 ? '1 señal' : $total_alertas . ' señales';
        $introduccion = '<p>Se detectaron <strong>' . $total_txt . '</strong>'
            . $resumen_txt . '.</p>';
        if ($resumen['reproduccion']) {
            $meses_txt = $meses_reproduccion > 0 ? $meses_reproduccion : 12;
            $introduccion .= '<p style="font-size:12px;color:#59636e;">Las señales reproductivas revisan '
                . $meses_txt . ' meses de servicios y palpaciones para detectar repeticiones y abortos.</p>';
        }

        $cuerpo = '<div style="font-family:Arial,sans-serif;color:#1f2933;font-size:14px;line-height:1.5;">'
            . '<p>Hola ' . $productor . ',</p>'
            . $introduccion
            . '<p>El análisis encontró señales que conviene revisar. Son indicadores para orientar una evaluación; '
            . 'no sustituyen el criterio del productor ni del veterinario.</p>'
            . $bloques
            . '<p style="margin-top:20px;">Ruted, Tecnología y Desarrollo Rural.</p></div>';

        array_unshift($texto, strip_tags('Se detectaron ' . $total_txt . $resumen_txt . '.'));
        return array('html' => $cuerpo, 'texto' => implode("\n", $texto));
    }

    private static function seccion_alerta($tipo)
    {
        if ($tipo === 'peso') {
            return 'peso';
        }
        if (in_array($tipo, array('leche_fundo', 'leche_vaca', 'brecha_leche'), true)) {
            return 'leche';
        }
        if (in_array($tipo, array('reproduccion', 'aborto'), true)) {
            return 'reproduccion';
        }
        return 'otras';
    }

    private static function titulo_seccion($seccion)
    {
        $titulos = array(
            'leche' => 'Producción de leche',
            'peso' => 'Peso y crecimiento',
            'reproduccion' => 'Reproducción',
            'otras' => 'Otras señales'
        );
        return isset($titulos[$seccion]) ? $titulos[$seccion] : 'Señales';
    }

    private static function ordenar_alertas($a, $b)
    {
        $prioridad_a = isset($a['prioridad']) ? (int) $a['prioridad'] : 9;
        $prioridad_b = isset($b['prioridad']) ? (int) $b['prioridad'] : 9;
        if ($prioridad_a !== $prioridad_b) {
            return $prioridad_a <=> $prioridad_b;
        }
        $titulo_a = isset($a['titulo']) ? (string) $a['titulo'] : '';
        $titulo_b = isset($b['titulo']) ? (string) $b['titulo'] : '';
        return strcmp($titulo_a, $titulo_b);
    }

    private static function detalle_alerta($alerta)
    {
        $tipo = isset($alerta['tipo']) ? $alerta['tipo'] : '';
        if ($tipo === 'leche_fundo' || $tipo === 'leche_vaca') {
            $detalle = 'Promedio diario actual: ' . $alerta['actual'] . ' L/día; período anterior: ' . $alerta['anterior'] . ' L/día.';
            if (isset($alerta['hembras_actuales'], $alerta['hembras_anteriores'])) {
                $detalle .= ' Hembras con registro por día: ' . $alerta['hembras_anteriores'] . ' → ' . $alerta['hembras_actuales'] . '.';
            }
            if (isset($alerta['promedio_por_hembra_actual'], $alerta['promedio_por_hembra_anterior'])) {
                $detalle .= ' Promedio por hembra: ' . $alerta['promedio_por_hembra_anterior'] . ' → ' . $alerta['promedio_por_hembra_actual'] . ' L/día.';
            }
            return $detalle;
        }
        if ($tipo === 'brecha_leche') {
            return (int) $alerta['dias_sin_registro'] . ' día(s) sin registro entre '
                . $alerta['fecha_anterior'] . ' y ' . $alerta['fecha_siguiente'] . '.';
        }
        if ($tipo === 'peso') {
            $detalle = $alerta['peso_anterior'] . ' kg (' . $alerta['fecha_anterior'] . ') → '
                . $alerta['peso_actual'] . ' kg (' . $alerta['fecha_actual'] . ').';
            if (isset($alerta['variacion'])) {
                $detalle .= ' Variación: ' . $alerta['variacion'] . ' kg';
                if (isset($alerta['pct_variacion'])) {
                    $detalle .= ' (' . $alerta['pct_variacion'] . '%)';
                }
                if (isset($alerta['dias'])) {
                    $detalle .= ' en ' . (int) $alerta['dias'] . ' días';
                }
                if (isset($alerta['ganancia_dia'])) {
                    $ganancia = (float) $alerta['ganancia_dia'];
                    $detalle .= ' · ' . ($ganancia >= 0 ? '+' : '') . $ganancia . ' kg/día';
                }
                $detalle .= '.';
            }
            if (isset($alerta['edad_meses']) && $alerta['edad_meses'] !== null) {
                $detalle .= ' Edad: ' . (int) $alerta['edad_meses'] . ' meses.';
            }
            if (!empty($alerta['aptitud_label'])) {
                $detalle .= ' Aptitud: ' . $alerta['aptitud_label'] . '.';
            }
            if (!empty($alerta['categoria'])) {
                $detalle .= ' Categoría: ' . $alerta['categoria'] . '.';
            }
            return $detalle;
        }
        if ($tipo === 'reproduccion') {
            return !empty($alerta['ultima_vacia'])
                ? 'Última Vacía: ' . $alerta['ultima_vacia'] . '.'
                : '';
        }
        if ($tipo === 'aborto') {
            return !empty($alerta['ultimo_aborto'])
                ? 'Último aborto: ' . $alerta['ultimo_aborto'] . '.'
                : '';
        }

        return '';
    }

    function enviar($correo, $datos)
    {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $this->ultimo_error = 'Correo del productor inválido.';
            return false;
        }

        $cuerpo = $this->construir_cuerpo($datos);
        $cantidad = 0;
        foreach ((array) (isset($datos['fundos']) ? $datos['fundos'] : array()) as $fundo) {
            $cantidad += count((array) (isset($fundo['alertas']) ? $fundo['alertas'] : array()));
        }

        $mail = new PHPMailer();
        bovs_mail_configurar_phpmailer($mail);
        $mail->CharSet = 'UTF-8';
        if (function_exists('bovs_mail_cabeceras')) {
            bovs_mail_cabeceras($mail, 'notificacion');
        }
        $mail->Subject = 'SOVCA: alertas de producción y reproducción (' . $cantidad . ')';
        $mail->AltBody = $cuerpo['texto'];
        $mail->MsgHTML($cuerpo['html']);
        $mail->AddAddress($correo);

        $enviado = $mail->Send();
        $this->ultimo_error = $enviado ? '' : (string) $mail->ErrorInfo;
        $mail->ClearAddresses();
        $mail->ClearAttachments();

        return $enviado;
    }
}
