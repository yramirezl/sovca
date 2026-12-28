<?php
/* ============================================================
   Registro y reversión de las importaciones de animales.

   Cada confirmación del importador crea un lote en
   `manimales_importacion` y anota en
   `manimales_importacion_detalle` las fichas y los catálogos
   nuevos que creó. Con eso el administrador puede revisar lo
   que quedó cargado y, si hubo fallos, revertir el lote y
   volver a intentar la importación.

   Al revertir se da de baja (status = 0, igual que el
   "Eliminar" del módulo de Animales) cada ficha del lote y su
   relación en `manimalxfundos`. Los catálogos creados solo se
   dan de baja si ya no los usa ningún registro activo.

   Requiere scripts/migracion_importacion_animales_log.sql.
   ============================================================ */

class AnimalesImportacionLog
{
    const TABLAS_PERMITIDAS = array('manimales', 'mrazas', 'mcategorias', 'mlotes');

    /**
     * @return PDO Conexión que usa php-activerecord.
     */
    private static function pdo()
    {
        if (!class_exists('Manimale')) {
            require_once __DIR__ . '/../../models/Manimale.php';
        }
        return Manimale::connection()->connection;
    }

    /**
     * Abre el lote antes de insertar las filas.
     *
     * @return int id del lote
     * @throws RuntimeException si no existe la tabla del registro
     */
    public static function crear($mfundos_id, $usuario_id, $archivo, $total_filas)
    {
        $archivo = mb_substr(trim((string) $archivo), 0, 255);

        try {
            $st = self::pdo()->prepare(
                "INSERT INTO public.manimales_importacion
                    (mfundos_id, musuarios_id, archivo, total_filas, estado)
                 VALUES (?, ?, ?, ?, 'importando')
                 RETURNING id"
            );
            $st->execute(array(
                (int) $mfundos_id,
                (int) $usuario_id,
                $archivo,
                max(0, (int) $total_filas)
            ));
            return (int) $st->fetchColumn();
        } catch (Throwable $e) {
            error_log('[importador animales] no se pudo abrir el lote: ' . $e->getMessage());
            throw new RuntimeException(
                'No se pudo registrar la importación para poder revertirla. '
                . 'Verifique que se aplicó scripts/migracion_importacion_animales_log.sql. '
                . 'Detalle: ' . $e->getMessage()
            );
        }
    }

    /**
     * Anota un registro creado por el lote. Si la inserción del detalle
     * falla se lanza la excepción: el importador deshace la fila para no
     * dejar datos que luego no se puedan revertir.
     */
    public static function registrarDetalle($manimales_importacion_id, $tabla, $registro_id)
    {
        $manimales_importacion_id = (int) $manimales_importacion_id;
        $registro_id = (int) $registro_id;
        $tabla = (string) $tabla;

        if ($manimales_importacion_id <= 0 || $registro_id <= 0
            || !in_array($tabla, self::TABLAS_PERMITIDAS, true)) {
            return;
        }

        $st = self::pdo()->prepare(
            "INSERT INTO public.manimales_importacion_detalle
                (manimales_importacion_id, tabla, registro_id)
             VALUES (?, ?, ?)
             ON CONFLICT DO NOTHING"
        );
        $st->execute(array($manimales_importacion_id, $tabla, $registro_id));
    }

    /**
     * Cierra el lote con los totales reales de la importación.
     */
    public static function cerrar($manimales_importacion_id, $insertados, $fallidas)
    {
        $manimales_importacion_id = (int) $manimales_importacion_id;
        if ($manimales_importacion_id <= 0) {
            return;
        }

        try {
            $st = self::pdo()->prepare(
                "UPDATE public.manimales_importacion
                    SET insertados = ?,
                        fallidas = ?,
                        estado = 'importada'
                  WHERE id = ?"
            );
            $st->execute(array(
                max(0, (int) $insertados),
                max(0, (int) $fallidas),
                $manimales_importacion_id
            ));
        } catch (Throwable $e) {
            // El lote conserva los detalles ya anotados: todavía se podrá revertir.
            error_log('[importador animales] no se pudo cerrar el lote ' . $manimales_importacion_id . ': ' . $e->getMessage());
        }
    }

    /**
     * Últimos lotes del fundo, para el panel de revisión.
     */
    public static function listar($mfundos_id, $limite = 8)
    {
        $limite = max(1, min(50, (int) $limite));

        try {
            $st = self::pdo()->prepare(
                "SELECT i.id, i.musuarios_id, i.archivo, i.total_filas, i.insertados,
                        i.fallidas, i.estado, i.revertida_por, i.revertida_fecha, i.created,
                        u.username AS usuario
                   FROM public.manimales_importacion i
              LEFT JOIN public.musuarios u ON u.id = i.musuarios_id
                  WHERE i.mfundos_id = ?
               ORDER BY i.id DESC
                  LIMIT " . $limite
            );
            $st->execute(array((int) $mfundos_id));
            $filas = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('[importador animales] no se pudo listar los lotes: ' . $e->getMessage());
            return array();
        }

        foreach ($filas as &$f) {
            $f['id'] = (int) $f['id'];
            $f['total_filas'] = (int) $f['total_filas'];
            $f['insertados'] = (int) $f['insertados'];
            $f['fallidas'] = (int) $f['fallidas'];
            $f['created_txt'] = date('d-m-Y H:i', strtotime((string) $f['created']));
            $f['revertida_fecha_txt'] = !empty($f['revertida_fecha'])
                ? date('d-m-Y H:i', strtotime((string) $f['revertida_fecha']))
                : '';
            $f['puede_revertir'] = ((string) $f['estado'] !== 'revertida');
        }
        unset($f);

        return $filas;
    }

    /**
     * Revierte un lote: da de baja los animales/su relación y los
     * catálogos creados que ya no estén en uso.
     *
     * @return array{ok:bool,msg:string,animales?:int,catalogos?:int}
     */
    public static function revertir($importacion_id, $mfundos_id, $usuario_id)
    {
        $importacion_id = (int) $importacion_id;
        $mfundos_id = (int) $mfundos_id;
        $usuario_id = (int) $usuario_id;

        if ($importacion_id <= 0 || $mfundos_id <= 0 || $usuario_id <= 0) {
            return array('ok' => false, 'msg' => 'Datos incompletos para revertir la importación.');
        }

        if (!class_exists('Manimale')) {
            require_once __DIR__ . '/../../models/Manimale.php';
        }
        $conexion = Manimale::connection();
        $pdo = $conexion->connection;

        try {
            $conexion->transaction();

            $st = $pdo->prepare(
                "SELECT id, estado
                   FROM public.manimales_importacion
                  WHERE id = ? AND mfundos_id = ?
                  FOR UPDATE"
            );
            $st->execute(array($importacion_id, $mfundos_id));
            $lote = $st->fetch(PDO::FETCH_ASSOC);

            if (!$lote) {
                throw new RuntimeException('La importación no existe o no pertenece al fundo activo.');
            }
            if ((string) $lote['estado'] === 'revertida') {
                throw new RuntimeException('Esta importación ya fue revertida.');
            }

            $st = $pdo->prepare(
                "SELECT tabla, registro_id
                   FROM public.manimales_importacion_detalle
                  WHERE manimales_importacion_id = ?
                  ORDER BY id"
            );
            $st->execute(array($importacion_id));

            $idsPorTabla = array('manimales' => array(), 'mrazas' => array(), 'mcategorias' => array(), 'mlotes' => array());
            while ($d = $st->fetch(PDO::FETCH_ASSOC)) {
                $tabla = (string) $d['tabla'];
                $rid = (int) $d['registro_id'];
                if ($rid > 0 && isset($idsPorTabla[$tabla])) {
                    $idsPorTabla[$tabla][$rid] = $rid;
                }
            }
            foreach ($idsPorTabla as $tabla => $lista) {
                $idsPorTabla[$tabla] = array_values($lista);
            }

            /* Animales vivos del lote en este fundo (con bloqueo para que
               nadie los use mientras se revierte). */
            $animales = array();
            if (!empty($idsPorTabla['manimales'])) {
                $ph = implode(',', array_fill(0, count($idsPorTabla['manimales']), '?'));
                $st = $pdo->prepare(
                    "SELECT id, codigo_rgb_id_animal, nombre
                       FROM public.manimales
                      WHERE mfundos_id = ? AND status = 1 AND id IN ($ph)
                      ORDER BY id
                      FOR UPDATE"
                );
                $st->execute(array_merge(array($mfundos_id), $idsPorTabla['manimales']));
                $animales = $st->fetchAll(PDO::FETCH_ASSOC);
            }

            /* Si alguno ya tiene historial no se revierte nada: borrarlo
               dejaría movimientos, servicios o partos huérfanos. */
            require_once __DIR__ . '/../animal_historial_helper.php';
            $conHistorial = array();
            foreach ($animales as $a) {
                $hist = animal_tiene_historial((int) $a['id'], $mfundos_id);
                if (!empty($hist['tiene'])) {
                    $conHistorial[] = (string) $a['codigo_rgb_id_animal'];
                }
            }
            if (!empty($conHistorial)) {
                throw new RuntimeException(
                    'No se revirtió nada: estos animales ya tienen historial registrado: '
                    . implode(', ', $conHistorial) . '.'
                );
            }

            $animalesBaja = 0;
            if (!empty($animales)) {
                $idsAnimales = array_map(function ($a) { return (int) $a['id']; }, $animales);
                $ph = implode(',', array_fill(0, count($idsAnimales), '?'));

                $st = $pdo->prepare(
                    "UPDATE public.manimales
                        SET status = 0, updated = NOW(), user_modify = ?
                      WHERE mfundos_id = ? AND status = 1 AND id IN ($ph)"
                );
                $st->execute(array_merge(array($usuario_id, $mfundos_id), $idsAnimales));
                $animalesBaja = $st->rowCount();

                $st = $pdo->prepare(
                    "UPDATE public.manimalxfundos
                        SET status = 0, updated = NOW(), user_modify = ?
                      WHERE mfundos_id = ? AND status = 1 AND manimales_id IN ($ph)"
                );
                $st->execute(array_merge(array($usuario_id, $mfundos_id), $idsAnimales));
            }

            $catalogosBaja = 0;
            $catalogosConservados = 0;
            foreach (array('mrazas', 'mcategorias', 'mlotes') as $tabla) {
                foreach ($idsPorTabla[$tabla] as $idCatalogo) {
                    $st = $pdo->prepare(
                        "SELECT 1 FROM public.$tabla
                          WHERE id = ? AND mfundos_id = ? AND status = 1"
                    );
                    $st->execute(array($idCatalogo, $mfundos_id));
                    if (!$st->fetchColumn()) {
                        continue;
                    }

                    if (self::catalogoEnUso($pdo, $tabla, $idCatalogo)) {
                        $catalogosConservados++;
                        continue;
                    }

                    $st = $pdo->prepare(
                        "UPDATE public.$tabla
                            SET status = 0, updated = NOW(), user_modify = ?
                          WHERE id = ? AND mfundos_id = ?"
                    );
                    $st->execute(array($usuario_id, $idCatalogo, $mfundos_id));
                    $catalogosBaja++;
                }
            }

            $st = $pdo->prepare(
                "UPDATE public.manimales_importacion
                    SET estado = 'revertida', revertida_por = ?, revertida_fecha = NOW()
                  WHERE id = ?"
            );
            $st->execute(array($usuario_id, $importacion_id));

            $conexion->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                try {
                    $conexion->rollback();
                } catch (Throwable $e2) {
                    // El error original es el que se informa al usuario.
                }
            }
            return array('ok' => false, 'msg' => $e->getMessage());
        }

        $msg = 'Importación revertida: se dieron de baja ' . $animalesBaja . ' animal(es).';
        if ($catalogosBaja > 0) {
            $msg .= ' También se dieron de baja ' . $catalogosBaja . ' catálogo(s) creado(s) por la importación.';
        }
        if ($catalogosConservados > 0) {
            $msg .= ' ' . $catalogosConservados . ' catálogo(s) se mantuvieron porque están en uso.';
        }

        return array(
            'ok' => true,
            'msg' => $msg,
            'animales' => $animalesBaja,
            'catalogos' => $catalogosBaja
        );
    }

    /**
     * Animales activos del fundo, con el mismo criterio del plan.
     */
    public static function animalesActivos($mfundos_id)
    {
        try {
            $st = self::pdo()->prepare(
                "SELECT COUNT(*) AS c
                   FROM public.manimales
                  WHERE status = 1 AND mfundos_id = ?"
            );
            $st->execute(array((int) $mfundos_id));
            return (int) $st->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Indica si un catálogo sigue referenciado por algún registro vivo.
     */
    private static function catalogoEnUso(PDO $pdo, $tabla, $idCatalogo)
    {
        $comprobar = array(
            'mrazas' => array(
                "SELECT 1 FROM public.manimales WHERE mrazas_id = ? AND status = 1 LIMIT 1",
                "SELECT 1 FROM public.mregservicios WHERE mrazas_id = ? AND status = 1 LIMIT 1"
            ),
            'mlotes' => array(
                "SELECT 1 FROM public.manimales WHERE mlotes_id = ? AND status = 1 LIMIT 1",
                "SELECT 1 FROM public.mcontrolsanitarioxlotes WHERE mlotes_id = ? AND status = 1 LIMIT 1",
                "SELECT 1 FROM public.mmovimientos_rebano_detalle d
                   JOIN public.mmovimientos_rebano m ON m.id = d.mmovimientos_rebano_id
                  WHERE m.status = 1 AND (d.lote_anterior_id = ? OR d.lote_nuevo_id = ?) LIMIT 1"
            ),
            'mcategorias' => array(
                "SELECT 1 FROM public.manimales
                  WHERE (categoria_ingreso_id = ? OR categoria_futura_id = ?) AND status = 1 LIMIT 1",
                "SELECT 1 FROM public.mcategorias
                  WHERE id_padre = ? AND status = 1 LIMIT 1",
                "SELECT 1 FROM public.mmovimientos_rebano_detalle d
                   JOIN public.mmovimientos_rebano m ON m.id = d.mmovimientos_rebano_id
                  WHERE m.status = 1 AND (d.categoria_anterior_id = ? OR d.categoria_nueva_id = ?) LIMIT 1"
            )
        );

        if (!isset($comprobar[$tabla])) {
            return true;
        }

        foreach ($comprobar[$tabla] as $sql) {
            $marcas = substr_count($sql, '?');
            $st = $pdo->prepare($sql);
            $st->execute(array_fill(0, $marcas, (int) $idCatalogo));
            if ($st->fetchColumn()) {
                return true;
            }
        }

        return false;
    }
}
