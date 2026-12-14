<?php
require_once '../models/Mraza.php';
require_once '../lib/catalogo_fundo_helper.php';

@session_start();
@$id_sesion = $_SESSION['idsessionx'];
@$mfundos_id = $_SESSION['mfundos_id'];
@$rol = $_SESSION['rolx'];
@$t_ganaderia = $_SESSION['tipo_ganaderia'];


$result = array();

if (!empty($id_sesion)) {
    /* Misma regla que los selectores de catálogo (lib/catalogo_fundo_helper.php):
       con un fundo activo (productor o administrador en modo soporte) se listan
       las razas del fundo + las globales; sin fundo activo, solo las globales.
       PURA = cargada por el administrador (mfundos_id = 0);
       Cruce = propia de un fundo (mfundos_id > 0). */
    $fundo_cat = bovs_catalogo_fundo_id();
    $tipo_cat  = bovs_catalogo_tipo_ganaderia();

    $sql = "select id,nombre,status,mfundos_id from mrazas where status>0";

    if ($tipo_cat > 0) {
        $sql .= " and mtipoganaderias_id = " . $tipo_cat;
    }

    if ($fundo_cat > 0) {
        $sql .= " and (mfundos_id = " . $fundo_cat . " or mfundos_id = 0)";
    } else {
        $sql .= " and mfundos_id = 0";
    }

    $sql .= " order by mfundos_id, nombre desc;";

    $data = Mraza::find_by_sql($sql);

    if (!empty($data)) {
        foreach ($data as $rs) {
            $valor = ((int) $rs->mfundos_id === 0) ? 'PURA' : 'Cruce';
            $result[] = array(
                "id"=>$rs->id,
                "nombre"=>$rs->nombre,
                "condicion"=>$valor
            );
        }
    }
}

echo json_encode($result);
