<?php
require_once '../config/conexion.php';
class Vcontrolservicio extends ActiveRecord\Model
{
    /* La vista expone `id` (mregservicios.id). Declararlo evita el
       warning de php-activerecord al resolver la secuencia de pk[0]. */
    static $table_name = 'vcontrolservicios';
    static $primary_key = 'id';
}
?>