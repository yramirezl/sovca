<?php
require_once '../config/conexion.php';
class Vregservicio extends ActiveRecord\Model
{
    /* La vista sí expone `id` (mregservicios.id). Sin declararlo,
       php-activerecord intenta resolver la secuencia de `pk[0]` y emite
       "Undefined array key 0" en cada consulta, lo que puede ensuciar
       las respuestas JSON (DataTables muestra "Ajax error"). */
    static $table_name = 'vregservicios';
    static $primary_key = 'id';
}
?>