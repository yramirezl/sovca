<?php

/**
 * scripts/corregir_numeracion_servicios.php
 *
 * Corrige el ciclo reproductivo y el número de servicio de los registros
 * históricos.
 *
 * PROBLEMA QUE CORRIGE
 * --------------------
 * Al registrar un servicio, el sistema reiniciaba `nro_servicio` en 1 si la
 * hembra venía de una Vacía (o de un Aborto), y además abría un
 * `ciclo_reproductivo` nuevo. El resultado es una hembra con tres servicios
 * (los tres Vacía) que figura como "Servicio Nro 1" en todos, cuando en
 * realidad son los intentos 1, 2 y 3 del ciclo 1.
 *
 * REGLA
 * -----
 * - El ciclo cuenta PARTOS: el primer servicio es ciclo 1; después de un
 *   parto, el siguiente servicio abre el ciclo 2.
 * - `nro_servicio` es el ordinal dentro del ciclo. Vacía y Aborto cierran el
 *   intento, pero no el ciclo.
 * - Si un registro ya tenía un número mayor porque su historial anterior no
 *   está en la tabla (servicios anulados/migrados), se conserva como base para
 *   no renumerar hacia atrás.
 *
 * USO (siempre primero en simulación)
 * -----------------------------------
 *   cd /var/www/html/sovca
 *   php scripts/corregir_numeracion_servicios.php
 *   php scripts/corregir_numeracion_servicios.php --fundo=2
 *   php scripts/corregir_numeracion_servicios.php --aplicar
 *
 * OPCIONES
 *   --fundo=ID   Limita la corrección a un fundo.
 *   --limite=N   Procesa como máximo N registros.
 *   --lote=N     Filas por transacción (por defecto 500).
 *   --aplicar    Ejecuta los cambios. Sin esta opción es simulación.
 *   --ayuda      Muestra esta ayuda.
 *
 * AUDITORÍA / REVERSIÓN
 *   En modo --aplicar guarda el estado anterior en
 *   correccion_numeracion_servicios_log, agrupado por un código de lote que
 *   permite revertir con scripts/corregir_numeracion_servicios_revertir.sql.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script solo se puede ejecutar por consola (CLI).\n");
}

chdir(__DIR__ . '/../controllers');
require_once '../config/conexion.php';

$opciones = getopt('', array('fundo:', 'limite:', 'lote:', 'aplicar', 'ayuda'));

if (isset($opciones['ayuda'])) {
    echo ayuda_numeracion();
    exit(0);
}

$fundo = isset($opciones['fundo']) ? max(0, (int) $opciones['fundo']) : 0;
$limite = isset($opciones['limite']) ? max(0, (int) $opciones['limite']) : 0;
$tam = isset($opciones['lote']) ? max(1, (int) $opciones['lote']) : 500;
$aplicar = isset($opciones['aplicar']);
$lote_id = date('Ymd_His');

try {
    $conexion = ActiveRecord\ConnectionManager::get_connection();
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: no se pudo conectar a la base de datos: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "\n";
echo "==============================================================\n";
echo " CORRECCIÓN DE NUMERACIÓN DE SERVICIOS\n";
echo "==============================================================\n";
echo ' Modo   : ' . ($aplicar ? 'APLICAR (escribe en la base)' : 'SIMULACIÓN (no escribe nada)') . "\n";
echo ' Fundo  : ' . ($fundo > 0 ? $fundo : 'todos') . "\n";
echo ' Límite : ' . ($limite > 0 ? $limite . ' registros' : 'sin límite') . "\n";
echo ' Lote   : ' . $tam . " filas por transacción\n";
if ($aplicar) {
    echo " Código : $lote_id\n";
}
echo "==============================================================\n\n";

if ($aplicar) {
    crear_tabla_log_numeracion($conexion);
}

try {
    $candidatos = buscar_candidatos_numeracion($conexion, $fundo, $limite);

    if (!$candidatos) {
        echo "No hay servicios que corregir: la numeración ya está bien.\n\n";
        exit(0);
    }

    $animales = array();
    $fundos = array();
    foreach ($candidatos as $fila) {
        $animales[$fila['mfundos_id'] . '|' . $fila['codigo_rgb_id_animal_hembra']] = true;
        $fundos[$fila['mfundos_id']] = true;
    }

    echo 'Registros a corregir : ' . count($candidatos) . "\n";
    echo 'Animales afectados   : ' . count($animales) . "\n";
    echo 'Fundos afectados     : ' . count($fundos) . "\n\n";

    echo "Primeros registros (máximo 20):\n";
    echo '  ' . str_pad('id', 8) . str_pad('fundo', 7) . str_pad('hembra', 18)
        . str_pad('servicio', 12) . str_pad('antes', 14) . "después\n";
    echo '  ' . str_repeat('-', 70) . "\n";
    foreach (array_slice($candidatos, 0, 20) as $fila) {
        echo '  ' . str_pad($fila['id'], 8)
            . str_pad($fila['mfundos_id'], 7)
            . str_pad($fila['codigo_rgb_id_animal_hembra'], 18)
            . str_pad(formatear_fecha_numeracion($fila['f_servicio']), 12)
            . str_pad($fila['ciclo_anterior'] . ' / ' . $fila['nro_anterior'], 14)
            . $fila['ciclo_nuevo'] . ' / ' . $fila['nro_nuevo'] . "\n";
    }
    if (count($candidatos) > 20) {
        echo '  … y ' . (count($candidatos) - 20) . " más\n";
    }
    echo "\n";

    if (!$aplicar) {
        echo "SIMULACIÓN: no se modificó ningún registro.\n";
        echo "Para aplicar los cambios ejecute el mismo comando con --aplicar.\n\n";
        exit(0);
    }

    $corregidos = aplicar_numeracion($conexion, $candidatos, $tam, $lote_id);

    echo "Registros corregidos : $corregidos\n\n";
    echo "Lote aplicado: $lote_id\n";
    echo "Revertir con:\n";
    echo "  psql -h HOST -U USUARIO -d BASE -v lote=\"$lote_id\" -f scripts/corregir_numeracion_servicios_revertir.sql\n\n";
} catch (Throwable $e) {
    fwrite(STDERR, "\nERROR durante la corrección: " . $e->getMessage() . "\n");
    exit(1);
}

/* ====================================================================== */

function ayuda_numeracion()
{
    return <<<TXT
corregir_numeracion_servicios.php — corrige ciclo y número de servicio

  php scripts/corregir_numeracion_servicios.php                 (simulación)
  php scripts/corregir_numeracion_servicios.php --fundo=2       (un fundo)
  php scripts/corregir_numeracion_servicios.php --limite=100
  php scripts/corregir_numeracion_servicios.php --aplicar      (escribe)

Regla: el ciclo se abre después de cada parto y nro_servicio cuenta los
intentos dentro del ciclo. Vacía y Aborto NO abren un ciclo nuevo.
TXT;
}

function buscar_candidatos_numeracion($conexion, $fundo, $limite)
{
    $sql = 'select mfundos_id, codigo_rgb_id_animal_hembra, id, f_servicio,
                   parto, nro_servicio, ciclo_reproductivo
              from mregservicios
             where status = 1';
    $parametros = array();
    if ($fundo > 0) {
        $sql .= ' and mfundos_id = ?';
        $parametros[] = (int) $fundo;
    }
    $sql .= ' order by mfundos_id, codigo_rgb_id_animal_hembra, f_servicio asc nulls first, id asc';

    $filas = $conexion->query($sql, $parametros)->fetchAll(PDO::FETCH_ASSOC);
    $candidatos = array();
    $claveAnterior = null;
    $partos = 0;
    $numero = 0;

    foreach ($filas as $fila) {
        $clave = $fila['mfundos_id'] . '|' . $fila['codigo_rgb_id_animal_hembra'];
        if ($claveAnterior === null || $clave !== $claveAnterior) {
            $claveAnterior = $clave;
            $partos = 0;
            $numero = 0;
        }

        $numero++;
        $guardado = (int) $fila['nro_servicio'];
        if ($guardado > $numero) {
            $numero = $guardado;
        }
        $ciclo = $partos + 1;

        if ((int) $fila['ciclo_reproductivo'] !== $ciclo || $guardado !== $numero) {
            $fila['ciclo_anterior'] = (int) $fila['ciclo_reproductivo'];
            $fila['nro_anterior'] = $guardado;
            $fila['ciclo_nuevo'] = $ciclo;
            $fila['nro_nuevo'] = $numero;
            $candidatos[] = $fila;
            if ($limite > 0 && count($candidatos) >= $limite) {
                break;
            }
        }

        if ((int) $fila['parto'] === 1) {
            $partos++;
            $numero = 0;
        }
    }

    return $candidatos;
}

function aplicar_numeracion($conexion, $candidatos, $tam, $lote_id)
{
    $corregidos = 0;
    foreach (array_chunk($candidatos, $tam) as $bloque) {
        $conexion->transaction();
        try {
            foreach ($bloque as $fila) {
                $conexion->query(
                    'insert into correccion_numeracion_servicios_log
                        (lote, mregservicios_id, mfundos_id, codigo_hembra,
                         ciclo_anterior, nro_anterior, ciclo_nuevo, nro_nuevo)
                     values (?, ?, ?, ?, ?, ?, ?, ?)',
                    array(
                        $lote_id,
                        (int) $fila['id'],
                        (int) $fila['mfundos_id'],
                        $fila['codigo_rgb_id_animal_hembra'],
                        (int) $fila['ciclo_anterior'],
                        (int) $fila['nro_anterior'],
                        (int) $fila['ciclo_nuevo'],
                        (int) $fila['nro_nuevo'],
                    )
                );
                $conexion->query(
                    'update mregservicios
                        set ciclo_reproductivo = ?, nro_servicio = ?
                      where id = ? and mfundos_id = ?',
                    array(
                        (int) $fila['ciclo_nuevo'],
                        (int) $fila['nro_nuevo'],
                        (int) $fila['id'],
                        (int) $fila['mfundos_id'],
                    )
                );
                $corregidos++;
            }
            $conexion->commit();
        } catch (Throwable $e) {
            $conexion->rollback();
            throw $e;
        }
    }

    return $corregidos;
}

function crear_tabla_log_numeracion($conexion)
{
    $conexion->query(
        'create table if not exists correccion_numeracion_servicios_log (
            id bigserial primary key,
            lote varchar(32) not null,
            mregservicios_id integer not null,
            mfundos_id integer,
            codigo_hembra varchar(20),
            ciclo_anterior integer,
            nro_anterior smallint,
            ciclo_nuevo integer,
            nro_nuevo smallint,
            created timestamp without time zone not null default now()
        )'
    );
    $conexion->query(
        'create index if not exists correccion_numeracion_servicios_log_lote_idx
            on correccion_numeracion_servicios_log (lote, mregservicios_id)'
    );
}

function formatear_fecha_numeracion($valor)
{
    if ($valor instanceof DateTimeInterface) {
        return $valor->format('d-m-Y');
    }
    $texto = trim((string) $valor);
    if ($texto === '') {
        return '';
    }
    $fecha = DateTime::createFromFormat('Y-m-d H:i:s', $texto);
    if (!$fecha) {
        $fecha = DateTime::createFromFormat('Y-m-d', substr($texto, 0, 10));
    }
    return $fecha ? $fecha->format('d-m-Y') : $texto;
}
