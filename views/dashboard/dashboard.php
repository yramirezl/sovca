<?php
include("../../lib/validar_session.php");
ValidaSession("../login");
require_once __DIR__ . '/../../lib/especie_helper.php';

$mostrar_resumen_suscripciones = in_array((int) $_SESSION['rolx'], array(1, 4), true);

/* MODO SOPORTE: el administrador conserva su rol (1/4) mientras trabaja
   dentro de un fundo ajeno, pero el tablero debe mostrar SOLO los datos de
   ese fundo. "Vigencias de suscripción" es información GLOBAL del sistema
   (estado de las cuentas de todos los productores) y se estaba filtrando en
   la vista de soporte. Se oculta mientras dure el modo soporte.
   Equivale a lib/multifundo_helper.php → mf_modo_supervisor_activo(). */
if ($mostrar_resumen_suscripciones && !empty($_SESSION['supervisor_mode'])) {
    $mostrar_resumen_suscripciones = false;
}
?>
<?php include("../layouts/constantes.php") ?>
<?php include_once("../layouts/cabecera.php") ?>

<div class="message"></div>

<!-- Encabezado -->
<div class="row" style="margin-bottom: 10px;">
    <div class="col-md-8">
        <h3 style="margin: 5px 0 0 0; font-weight: 600; color: #2C3440;">
            Tablero de Control
            <small style="color: #6B7480; font-weight: 400; font-size: 14px;">— Resumen general del fundo</small>
        </h3>
    </div>
    <div class="col-md-4 text-right">
        <button id="btn_gestor_reportes" type="button" class="btn btn-primary" style="margin-top: 5px;">
            <i class="fa fa-fw fa-file-text-o"></i> Gestor de Reportes
        </button>
    </div>
</div>

<?php if ($mostrar_resumen_suscripciones): ?>
    <style>
        .suscripcion-dashboard {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin: 0 0 16px;
            padding: 12px 16px;
            border: 1px solid #ead8b9;
            border-left: 4px solid #e89b27;
            background: #fffdf8;
        }

        .suscripcion-dashboard-titulo {
            color: #493c25;
            font-size: 13px;
            font-weight: 700;
        }

        .suscripcion-dashboard-metricas {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
        }

        .suscripcion-dashboard-metrica {
            color: #647178;
            font-size: 12px;
        }

        .suscripcion-dashboard-metrica strong {
            color: #263b32;
            font-size: 16px;
            margin-right: 4px;
        }

        @media(max-width:767px) {
            .suscripcion-dashboard {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
    <div class="suscripcion-dashboard" id="suscripcion_dashboard_admin" aria-live="polite">
        <div>
            <div class="suscripcion-dashboard-titulo"><i class="fa fa-clock-o"></i> Vigencias de suscripción</div><small
                id="suscripcion_dashboard_estado" class="text-muted">Consultando cuentas...</small>
        </div>
        <div class="suscripcion-dashboard-metricas">
            <span class="suscripcion-dashboard-metrica"><strong
                    id="suscripcion_dashboard_vencidas">—</strong>vencidas</span>
            <span class="suscripcion-dashboard-metrica"><strong id="suscripcion_dashboard_proximas">—</strong>vencen en 30
                días</span>
            <span class="suscripcion-dashboard-metrica"><strong id="suscripcion_dashboard_sin_vigencia">—</strong>sin
                vigencia</span>
        </div>
        <a href="../usuarios/" class="btn btn-warning btn-sm"><i class="fa fa-users"></i> Revisar usuarios</a>
    </div>
    <script>
        $(function () {
            $.getJSON('../../data_json/data_musuarios').done(function (usuarios) {
                var productores = new Map();
                (usuarios || []).forEach(function (usuario) {
                    if (Number(usuario.rol_id) === 2 && Number(usuario.status) === 1) productores.set(Number(usuario.id), usuario);
                });
                var vencidas = 0;
                var proximas = 0;
                var sinVigencia = 0;
                productores.forEach(function (usuario) {
                    if (!usuario.tiene_suscripcion) sinVigencia++;
                    else if (Number(usuario.dias_restantes_suscripcion) < 0) vencidas++;
                    else if (Number(usuario.dias_restantes_suscripcion) <= 30) proximas++;
                });
                $('#suscripcion_dashboard_vencidas').text(vencidas);
                $('#suscripcion_dashboard_proximas').text(proximas);
                $('#suscripcion_dashboard_sin_vigencia').text(sinVigencia);
                $('#suscripcion_dashboard_estado').text('Productores activos: ' + productores.size);
            }).fail(function () {
                $('#suscripcion_dashboard_estado').text('No se pudieron consultar las vigencias.');
            });
        });
    </script>
<?php endif; ?>

<!-- KPIs -->
<div class="row" id="kpi_row">
    <div class="col-md-1 hidden-sm hidden-xs"></div>
    <div class="col-md-2 col-xs-6">
        <div class="small-box bg-aqua kpi-card" data-target="animales_act" style="cursor: pointer;">
            <div class="inner">
                <h4 style="font-size: 26px; font-weight: 700;" id="animales_activos">—</h4>
                <p style="font-size: 12px;">TOTAL ANIMALES</p>
            </div>
            <div class="icon"><i class="ion-pie-graph"></i></div>
            <a href="#" id="animales_act" class="small-box-footer" style="cursor: pointer;">Ver activos <i
                    class="fa fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-md-2 col-xs-6">
        <div class="small-box bg-fuchsia kpi-card" data-target="animales_gestantes_act" style="cursor: pointer;">
            <div class="inner">
                <h4 style="font-size: 26px; font-weight: 700;" id="total_gestantes">—</h4>
                <p style="font-size: 12px;">GESTANTES</p>
            </div>
            <div class="icon"><i class="ion-pie-graph"></i></div>
            <a href="#" id="animales_gestantes_act" class="small-box-footer" style="cursor: pointer;">Ver activas <i
                    class="fa fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-md-2 col-xs-6">
        <div class="small-box bg-orange kpi-card" data-target="animales_servidas_act" style="cursor: pointer;">
            <div class="inner">
                <h4 style="font-size: 26px; font-weight: 700;" id="total_servidas">—</h4>
                <p style="font-size: 12px;">SERVIDAS</p>
            </div>
            <div class="icon"><i class="ion-pie-graph"></i></div>
            <a href="#" id="animales_servidas_act" class="small-box-footer" style="cursor: pointer;">Ver activas <i
                    class="fa fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-md-2 col-xs-6">
        <div class="small-box bg-purple kpi-card" data-target="animales_prodleche_act" style="cursor: pointer;">
            <div class="inner">
                <h4 style="font-size: 26px; font-weight: 700;" id="prod_leche">—</h4>
                <p style="font-size: 12px;">APTITUD LECHE</p>
            </div>
            <div class="icon"><i class="ion-pie-graph"></i></div>
            <a href="#" id="animales_prodleche_act" class="small-box-footer" style="cursor: pointer;">Ver activas <i
                    class="fa fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-md-2 col-xs-6">
        <div class="small-box bg-green" style="cursor: default;">
            <div class="inner">
                <h4 style="font-size: 26px; font-weight: 700;" id="prod_carne">—</h4>
                <p style="font-size: 12px;">APTITUD CARNE</p>
            </div>
            <div class="icon"><i class="ion-pie-graph"></i></div>
            <a href="#" class="small-box-footer" style="cursor: default;">Registrados <i class="fa fa-check"></i></a>
        </div>
    </div>
    <div class="col-md-1 hidden-sm hidden-xs"></div>
</div>

<!-- BLOQUE 1 — ESTADO ACTUAL -->
<div class="row" id="section_estado_header">
    <div class="col-md-12" style="margin-bottom: 5px;">
        <h4 style="margin: 5px 0 0 0; color: #6B7480; font-weight: 500; font-size: 13px; letter-spacing: 1px;">
            ESTADO ACTUAL DEL HATO
        </h4>
        <hr style="margin: 8px 0 15px 0; border-color: #E3E7ED;">
    </div>
</div>

<div class="row" id="section_estado_body">
    <div class="col-md-6" id="box_lotes">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-map-marker" style="color:#00BCD4;"></i> Distribución por Lote</h3>
                <div class="box-tools pull-right"><button class="btn btn-box-tool" data-widget="collapse"><i
                            class="fa fa-minus"></i></button></div>
            </div>
            <div class="box-body">
                <div style="position:relative;">
                    <div id="chartdivlotes" style="width:100%;height:420px;"></div>
                    <div id="chartdivlotes_msg" class="chart-empty"
                        style="display:none;position:absolute;top:0;left:0;right:0;bottom:0;">Sin datos</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6" id="box_categorias">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-pie-chart" style="color:#00BCD4;"></i> Distribución por Categoría
                </h3>
                <div class="box-tools pull-right"><button class="btn btn-box-tool" data-widget="collapse"><i
                            class="fa fa-minus"></i></button></div>
            </div>
            <div class="box-body">
                <div style="position:relative;">
                    <div id="chartdivcat" style="width:100%;height:520px;"></div>
                    <div id="chartdivcat_msg" class="chart-empty"
                        style="display:none;position:absolute;top:0;left:0;right:0;bottom:0;">Sin datos</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- BLOQUE 2 — EVOLUCIÓN -->
<div class="row" id="section_evolucion_header">
    <div class="col-md-12" style="margin-bottom: 5px; margin-top: 10px;">
        <h4 style="margin: 5px 0 0 0; color: #6B7480; font-weight: 500; font-size: 13px; letter-spacing: 1px;">
            EVOLUCIÓN EN EL TIEMPO
        </h4>
        <hr style="margin: 8px 0 15px 0; border-color: #E3E7ED;">
    </div>
</div>

<div class="row" id="section_evolucion_filtro">
    <div class="col-md-12">
        <div class="box" style="border-top: 3px solid #22B34E; border-radius: 6px;">
            <div class="box-body" style="padding: 14px 18px;">
                <div class="row">
                    <div class="col-md-1 text-center" style="border-right: 1px solid #E3E7ED; padding-top: 6px;">
                        <i class="fa fa-filter" style="font-size: 22px; color: #22B34E;"></i>
                        <div style="font-size: 10px; color: #6B7480; font-weight: 600; margin-top: 4px;">FILTRO</div>
                    </div>
                    <div class="col-md-6" style="padding-left: 18px;">
                        <div id="quick_ranges" role="group">
                            <button type="button" class="btn quick-range" data-range="hoy">Hoy</button>
                            <button type="button" class="btn quick-range" data-range="ayer">Ayer</button>
                            <button type="button" class="btn quick-range" data-range="semana">Esta semana</button>
                            <button type="button" class="btn quick-range" data-range="mes">Este mes</button>
                            <button type="button" class="btn quick-range" data-range="mes_pasado">Mes pasado</button>
                            <button type="button" class="btn quick-range" data-range="anio">Este año</button>
                            <button type="button" class="btn quick-range"
                                data-range="personalizado">Personalizado</button>
                        </div>
                        <div style="font-size: 12px; color: #6B7480; margin-top: 6px; font-style: italic;">
                            Período actual: <strong id="range_label_txt">este mes</strong>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div id="custom_range" style="display:none;">
                            <div class="input-group input-group-sm">
                                <span class="input-group-addon"
                                    style="background:#22B34E;color:#fff;border-color:#1A8C3D;">Desde</span>
                                <input type="text" class="form-control" id="filtro_desde" readonly="true"
                                    placeholder="año-mes-día">
                                <span class="input-group-addon"
                                    style="background:#22B34E;color:#fff;border-color:#1A8C3D;">Hasta</span>
                                <input type="text" class="form-control" id="filtro_hasta" readonly="true"
                                    placeholder="año-mes-día">
                                <span class="input-group-btn">
                                    <button class="btn btn-success btn-sm" id="aplicar_rango" type="button">
                                        <i class="fa fa-search"></i> Aplicar
                                    </button>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-12" id="box_leche">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">Producción de Leche <small class="text-muted" id="lbl_rango_prod"></small>
                    <small class="text-muted" id="lbl_contexto_prod"></small>
                </h3>
                <div class="box-tools pull-right"><button class="btn btn-box-tool" data-widget="collapse"><i
                            class="fa fa-minus"></i></button></div>
            </div>
            <div class="box-body">
                <div style="position:relative;">
                    <div id="chartdivprol" style="width:100%;height:320px;"></div>
                    <div id="chartdivprol_msg" class="chart-empty"
                        style="display:none;position:absolute;top:0;left:0;right:0;bottom:0;">Sin datos para el período
                        seleccionado</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-12" id="box_nacimientos">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">Estado de Nacimientos <small class="text-muted" id="lbl_rango_nac"></small>
                    <small class="text-muted" id="lbl_contexto_nac"></small>
                </h3>
                <div class="box-tools pull-right"><button class="btn btn-box-tool" data-widget="collapse"><i
                            class="fa fa-minus"></i></button></div>
            </div>
            <div class="box-body">
                <div style="position:relative;">
                    <div id="chartdivnac" style="width:100%;height:360px;"></div>
                    <div id="chartdivnac_msg" class="chart-empty"
                        style="display:none;position:absolute;top:0;left:0;right:0;bottom:0;">Sin datos para el período
                        seleccionado</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6" id="box_top_vacas">
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-trophy" style="color:#FFD24A;"></i> Top 10
                    <?php echo bovs_especie_hembra(true, 'title'); ?> Más Productoras <small class="text-muted"
                        id="lbl_rango_top"></small>
                </h3>
                <div class="box-tools pull-right"><button class="btn btn-box-tool" data-widget="collapse"><i
                            class="fa fa-minus"></i></button></div>
            </div>
            <div class="box-body">
                <div style="position:relative;">
                    <div id="chartdivtop" style="width:100%;height:400px;"></div>
                    <div id="chartdivtop_msg" class="chart-empty"
                        style="display:none;position:absolute;top:0;left:0;right:0;bottom:0;">Sin datos para el período
                        seleccionado</div>
                </div>
                <p class="chart-note" id="nota_top_vacas" style="display:none;">
                    <i class="fa fa-info-circle"></i>
                    <strong>Acumulado <span id="nota_top_periodo"></span>:</strong> suma de los litros de la mañana y de
                    la tarde
                    de cada <?php echo bovs_especie_hembra(); ?> (no es un promedio). Pase el cursor sobre una barra
                    para ver los días
                    con ordeño, el promedio diario y el % que representa del hato.
                </p>
            </div>
        </div>
    </div>
    <div class="col-md-6" id="box_peso">
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title">Consecutivo de Peso <span id="titulo_modo_peso" style="font-weight:400;">— Suma
                        diaria del hato</span>
                    <small class="text-muted" id="lbl_contexto_peso"></small>
                </h3>
                <div class="box-tools pull-right"><button class="btn btn-box-tool" data-widget="collapse"><i
                            class="fa fa-minus"></i></button></div>
            </div>
            <div class="box-body">
                <div style="position:relative;">
                    <div id="chartdivpes" style="width:100%;height:400px;"></div>
                    <div id="chartdivpes_msg" class="chart-empty"
                        style="display:none;position:absolute;top:0;left:0;right:0;bottom:0;">Sin datos para el período
                        seleccionado</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-12" id="box_actividad">
        <div class="box box-warning">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-line-chart" style="color:#F39C12;"></i> Actividad del Fundo
                    <small class="text-muted" id="lbl_contexto_act"></small>
                </h3>
                <div class="box-tools pull-right"><button class="btn btn-box-tool" data-widget="collapse"><i
                            class="fa fa-minus"></i></button></div>
            </div>
            <div class="box-body">
                <div id="actividad_totales" style="margin:-4px 0 10px 0;"></div>
                <div style="position:relative;">
                    <div id="chartdivact" style="width:100%;height:380px;"></div>
                    <div id="chartdivact_msg" class="chart-empty"
                        style="display:none;position:absolute;top:0;left:0;right:0;bottom:0;">Sin datos para el período
                        seleccionado</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row" id="section_analisis_productivo">
    <div class="col-md-12">
        <div class="box box-warning">
            <div class="box-header with-border box-header-analisis">
                <h3 class="box-title"><i class="fa fa-exclamation-triangle" style="color:#F39C12;"></i> Señales
                    productivas</h3>
                <div class="box-tools pull-right">
                    <small id="analisis_productivo_periodo" class="text-muted"></small>
                </div>
            </div>
            <div class="box-body" aria-live="polite">
                <p id="analisis_productivo_estado" class="text-muted" style="margin:0 0 10px 0;font-size:12px;">
                    Analizando los registros productivos...</p>
                <div id="analisis_productivo_graficas" class="row"></div>
                <section id="analisis_productivo_detalle"
                    style="display:none;margin-top:16px;border-top:1px solid #E3E7ED;padding-top:12px;">
                    <div class="clearfix">
                        <h4 id="analisis_productivo_detalle_titulo" class="pull-left" style="margin-top:0;"></h4>
                        <button type="button" class="btn btn-default btn-xs pull-right"
                            id="analisis_productivo_detalle_cerrar" title="Cerrar detalle">
                            <i class="fa fa-times"></i>
                        </button>
                    </div>
                    <p id="analisis_productivo_detalle_resumen" class="text-muted"></p>
                    <div id="analisis_productivo_detalle_lista" class="list-group"
                        style="margin-bottom:0;max-height:360px;overflow-y:auto;"></div>
                </section>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: GESTOR DE REPORTES -->
<div class="modal" id="modal3" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">

            <div class="modal-header"
                style="background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 100%); color:#fff; border:none; padding:18px 22px;">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"
                    style="color:#fff; opacity:.9; text-shadow:none;">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title"
                    style="font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:#fff;">
                    <i class="fa fa-file-text-o"></i> Gestor de Reportes Parametrizables
                </h4>
            </div>

            <div class="modal-body" style="padding:22px 24px;">
                <div class="message1"></div>

                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group" style="margin-bottom:14px;">
                            <label for="vista"
                                style="font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:.04em; font-size:.85rem;">
                                Reporte a consultar
                            </label>
                            <select class="form-control" id="vista">
                                <option value="" selected disabled>Seleccione el reporte</option>
                                <option value="rep_prod_leche">Producción de Leche</option>
                                <option value="rep_ser_animal">Servicios del Animal</option>
                                <option value="rep_ctl_animal">Control Sanitario</option>
                                <option value="rep_ctl_lote">Control Sanitario en Lotes</option>
                                <option value="rep_nacimientos">Nacimientos</option>
                                <option value="rep_grupo_etario">Grupos Etarios</option>
                                <option value="rep_cons_peso">Consecutivo de Peso</option>
                            </select>
                        </div>

                        <div id="params_container" style="display:none; margin-top: 8px;">
                            <label style="font-weight:700; color:#334155;">Parámetros:</label><br>
                            <label data-param="sexo_hembra"
                                style="color:fuchsia; display:none; margin-right:12px;"><input type="checkbox"
                                    id="sexo_hembra"> HEMBRA</label>
                            <label data-param="sexo_macho" style="color:blue; display:none; margin-right:12px;"><input
                                    type="checkbox" id="sexo_macho"> MACHO</label>
                            <label data-param="rango_id" style="color:orange; display:none; margin-right:12px;"><input
                                    type="checkbox" id="rango_id"> CÓDIGO SOVCA</label>
                            <label data-param="rango_fecha" style="color:teal; display:none; margin-right:12px;"><input
                                    type="checkbox" id="rango_fecha"> FECHA (rango)</label>
                            <label data-param="rango_lote" style="color:green; display:none; margin-right:12px;"><input
                                    type="checkbox" id="rango_lote"> LOTE</label>
                            <label data-param="cod_bovs" style="color:red; display:none; margin-right:12px;"><input
                                    type="checkbox" id="cod_bovs"> CÓDIGO SOVCA único</label>
                        </div>

                        <!-- Solo en Producción de Leche: código o lote, no ambos -->
                        <div id="hint_exclusivo"
                            style="display:none; margin-top:10px; padding:9px 12px; background:#eff6ff; border:1px solid #bfdbfe; border-left:4px solid #2563eb; border-radius:8px; color:#1e40af; font-size:12.5px; line-height:1.45;">
                            <i class="fa fa-info-circle"></i>
                            Genere el reporte por <strong>un código SOVCA</strong> <em>o</em> por <strong>un
                                lote</strong>,
                            no ambos a la vez. El rango de fechas sí se puede combinar con cualquiera de los dos.
                        </div>

                        <div id="params_empty" style="display:none; color:#6B7480; font-style:italic; margin-top:8px;">
                            Este reporte no requiere parámetros. Presione "Generar" para continuar.
                        </div>

                        <div id="params_prompt" style="color:#6B7480; font-style:italic; margin-top:8px;">
                            Seleccione un reporte para ver los parámetros disponibles.
                        </div>

                        <hr>

                        <div class="row" style="display:none;" id="row_fechas">
                            <div class="col-sm-6">
                                <label>Fecha Inicio</label>
                                <input class="form-control" id="fecha_inicio" type="text" readonly="true"
                                    placeholder="año-mes-día">
                            </div>
                            <div class="col-sm-6">
                                <label>Fecha Final</label>
                                <input class="form-control" id="fecha_final" type="text" readonly="true"
                                    placeholder="año-mes-día">
                            </div>
                        </div>

                        <div class="row" style="display:none;" id="row_cod_rango">
                            <div class="col-sm-8">
                                <label>Código SOVCA del animal</label>
                                <div class="sel-animal" id="sel_rep_cod">
                                    <div class="sel-animal__bar">
                                        <i class="fa fa-search"></i>
                                        <input type="text" class="sel-animal__filtro" data-sel="filtro"
                                            placeholder="Buscar por nombre, código SOVCA o N° de arete…"
                                            autocomplete="off">
                                        <button type="button" class="sel-animal__recargar" data-sel="recargar"
                                            title="Actualizar el listado">
                                            <i class="fa fa-refresh"></i>
                                        </button>
                                    </div>
                                    <div class="sel-animal__lista" data-sel="lista"></div>
                                    <div class="sel-animal__pie">
                                        <span data-sel="contador"></span>
                                        <span data-sel="resumen"></span>
                                    </div>
                                </div>
                                <input type="hidden" id="cod_bovs_unico">
                            </div>
                        </div>

                        <div class="row" style="display:none;" id="row_lotes">
                            <div class="col-sm-6">
                                <label>Lote</label>
                                <select id="lote_unico" class="form-control">
                                    <option value=""></option>
                                </select>
                                <small style="color:#6B7480;">Un solo lote: los rangos «desde/hasta» quedan reservados
                                    para las fechas.</small>
                            </div>
                        </div>

                        <div class="row" style="display:none; margin-top: 10px;" id="row_cod_unico">
                            <div class="col-sm-8">
                                <label>Código SOVCA del animal</label>
                                <div class="sel-animal" id="sel_rep_unico">
                                    <div class="sel-animal__bar">
                                        <i class="fa fa-search"></i>
                                        <input type="text" class="sel-animal__filtro" data-sel="filtro"
                                            placeholder="Buscar por nombre, código SOVCA o N° de arete…"
                                            autocomplete="off">
                                        <button type="button" class="sel-animal__recargar" data-sel="recargar"
                                            title="Actualizar el listado">
                                            <i class="fa fa-refresh"></i>
                                        </button>
                                    </div>
                                    <div class="sel-animal__lista" data-sel="lista"></div>
                                    <div class="sel-animal__pie">
                                        <span data-sel="contador"></span>
                                        <span data-sel="resumen"></span>
                                    </div>
                                </div>
                                <input type="hidden" id="nro_arete">
                                <input type="hidden" id="codigo_bovs">
                                <input type="hidden" id="id_cod_bovs">
                                <div id="ms_id_cod_bovs"
                                    style="background:#F39C12; color:#fff; text-align:center; margin-top:4px; border-radius:4px;">
                                </div>
                                <div id="ms_id_cod_bovs_acep"
                                    style="background:#19ac1b; color:#fff; text-align:center; margin-top:4px; border-radius:4px;">
                                </div>
                            </div>
                        </div>

                        <!-- Animal elegido: se muestra siempre, para que nunca
                             quede la duda de cuál animal se va a reportar -->
                        <div class="rep-animal-sel" id="rep_animal_sel" style="display:none;">
                            <i class="fa fa-check-circle"></i>
                            <span class="rep-animal-sel__lbl">Animal seleccionado:</span>
                            <strong data-sel="codigo"></strong>
                            <span data-sel="nombre"></span>
                            <span data-sel="arete"></span>
                            <span class="rep-animal-sel__tag" data-sel="datos"></span>
                            <button type="button" class="rep-animal-sel__quitar" id="rep_animal_quitar">
                                <i class="fa fa-pencil"></i> Cambiar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer" style="border-top:1px solid #e5e7eb; padding:16px 22px; background:#f8fafc;">
                <button id="cancelar" type="button" class="btn btn-default pull-left" data-dismiss="modal"
                    style="min-width:130px; min-height:44px; border-radius:8px;">
                    <i class="fa fa-fw fa-times"></i> Cancelar
                </button>
                <button id="crear_reporte" type="button" class="btn btn-success" disabled
                    style="min-width:150px; min-height:44px; border-radius:8px; font-weight:700;">
                    <i class="fa fa-fw fa-save"></i> Generar
                </button>
            </div>

        </div>
    </div>
</div>

<!-- Scripts -->
<script type="text/javascript" src="../../plugins/confirma/jquery-confirm.min.js"></script>
<link rel="stylesheet" href="../../plugins/confirma/jquery-confirm.min.css" type="text/css" />
<script type="text/javascript" src="../../plugins/datepicker/bootstrap-datepicker.js"></script>
<script src="../../plugins/datepicker/locales/bootstrap-datepicker.es.js" charset="UTF-8"></script>
<link rel="stylesheet" href="../../plugins/datepicker/datepicker3.css" type="text/css" />
<link rel="stylesheet" href="../../css/servicio-selector.css?v=16" type="text/css" />
<script type="text/javascript" src="../../js/servicio-selector.js?v=17"></script>
<script type="text/javascript" src="../../plugins/amcharts4/core.js"></script>
<script type="text/javascript" src="../../plugins/amcharts4/charts.js"></script>
<script type="text/javascript" src="../../plugins/amcharts4/themes/animated.js"></script>

<style>
    #quick_ranges .quick-range {
        background: #F4F6F8;
        border: 1px solid #D8DEE6;
        color: #2C3440;
        font-weight: 500;
        padding: 6px 14px;
        border-radius: 20px;
        margin-right: 5px;
        margin-bottom: 5px;
        transition: all 0.15s ease;
    }

    #quick_ranges .quick-range:hover {
        background: #E8F5EC;
        border-color: #22B34E;
        color: #146B2E;
        transform: translateY(-1px);
    }

    #quick_ranges .quick-range.active {
        background: linear-gradient(135deg, #22B34E 0%, #1A8C3D 100%);
        color: #FFFFFF;
        border-color: #1A8C3D;
        font-weight: 600;
        box-shadow: 0 2px 6px rgba(34, 179, 78, 0.35);
    }

    .kpi-card:hover {
        transform: translateY(-2px);
        transition: transform 0.15s ease;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .chart-empty {
        display: flex;
        align-items: center;
        justify-content: center;
        color: #6B7480;
        font-style: italic;
        font-size: 14px;
        background: #FAFBFC;
        border: 1px dashed #E3E7ED;
        border-radius: 4px;
    }

    /* Nota de medición bajo las gráficas: explica el criterio y el período */
    .chart-note {
        margin: 6px 0 0 0;
        padding: 8px 10px;
        background: #FAFBFC;
        border-left: 3px solid #D8DEE6;
        border-radius: 4px;
        color: #6B7480;
        font-size: 11.5px;
        line-height: 1.45;
    }

    .chart-note strong {
        color: #4A5563;
        font-weight: 600;
    }

    .chart-note i {
        color: #22B34E;
        margin-right: 4px;
    }

    /* AdminLTE posiciona .box-tools en absoluto: en el teléfono el período
       del análisis caía encima del título y lo tapaba. En pantallas angostas
       el período baja a su propia línea, debajo del título. */
    @media (max-width: 767px) {
        .box-header-analisis > .box-tools {
            position: static;
            float: none !important;
            display: block;
            margin-top: 4px;
            text-align: left;
        }
    }

    .datepicker {
        z-index: 9999 !important;
    }

    .datepicker-dropdown {
        z-index: 9999 !important;
    }

    #crear_reporte:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    #params_container label {
        cursor: pointer;
        margin-right: 8px;
    }

    /* Franja con el animal elegido en el gestor de reportes */
    .rep-animal-sel {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin: 12px 0 2px;
        padding: 10px 14px;
        background: #EAF7EE;
        border: 1px solid #B7E0C4;
        border-radius: 8px;
        color: #146B2E;
        font-size: 13.5px;
    }

    .rep-animal-sel>i {
        font-size: 17px;
    }

    .rep-animal-sel strong {
        font-weight: 700;
        letter-spacing: .02em;
    }

    .rep-animal-sel__lbl {
        color: #2C6B41;
    }

    .rep-animal-sel__tag {
        background: #19ac1b;
        color: #fff;
        border-radius: 12px;
        padding: 2px 10px;
        font-size: 12px;
        font-weight: 600;
    }

    .rep-animal-sel__quitar {
        margin-left: auto;
        background: transparent;
        border: 1px solid #9BCFAC;
        color: #146B2E;
        border-radius: 6px;
        padding: 3px 10px;
        font-size: 12.5px;
        cursor: pointer;
    }

    .rep-animal-sel__quitar:hover {
        background: #D9F0E1;
    }
</style>

<script type="text/javascript">     /* ============================================================    VARIABLES GLOBALES    ============================================================ */
    var num_animales_activos = 0;
    var num_gestantes_activas = 0;
    var num_servidas_activas = 0;
    var num_productoras_leche_activas = 0;
    var buscar_cod = 0;
    var tipo_rep = "";
    var codigo_validado = false;
    var verificando_reporte = false;
    /* Prefijo SOVCA del fundo activo (usado para filtrar por código SOVCA).
       Formato real del hato: SOVCA-0{fundo}- → SOVCA-02-, SOVCA-05-. */
    var SOVCA_PREFIJO = (function () {
        var f = <?php echo (int) $_SESSION['mfundos_id']; ?>;
        return 'SOVCA-0' + f + '-';
    })();

    var rango_actual = (function () {
        var hoy = new Date();
        var primero = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
        return {
            desde: isoDate(primero),
            hasta: isoDate(hoy),
            etiqueta: 'este mes'
        };
    })();

    var chartLeche, chartPeso, chartNac, chartTop, chartLotes, chartCat, chartAct;

    var REPORTE_CONFIG = {
        'rep_prod_leche': ['rango_fecha', 'rango_id', 'rango_lote'],
        'rep_ser_animal': ['sexo_hembra', 'sexo_macho', 'cod_bovs'],
        'rep_ctl_animal': ['rango_fecha', 'rango_lote', 'cod_bovs'],
        'rep_ctl_lote': ['rango_fecha', 'rango_lote'],
        'rep_nacimientos': ['rango_fecha', 'cod_bovs'],
        'rep_grupo_etario': [],
        'rep_cons_peso': ['rango_fecha', 'rango_lote', 'cod_bovs']
    };

    var PARAM_A_FILA = {
        'rango_fecha': 'row_fechas',
        'rango_id': 'row_cod_rango',
        'rango_lote': 'row_lotes',
        'cod_bovs': 'row_cod_unico'
    };
    /* ============================================================        HELPERS        ============================================================ */
    function isoDate(d) {
        var dd = ('0' + d.getDate()).slice(-2);
        var mm = ('0' + (d.getMonth() + 1)).slice(-2);
        return d.getFullYear() + '-' + mm + '-' + dd;
    }

    function parseFechaAISO(valor) {
        if (!valor) return '';
        valor = valor.trim();
        if (/^\d{4}-\d{2}-\d{2}$/.test(valor)) return valor;
        var m1 = valor.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/);
        if (m1) return m1[3] + '-' + ('0' + m1[2]).slice(-2) + '-' + ('0' + m1[1]).slice(-2);
        var m2 = valor.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (m2) return m2[3] + '-' + ('0' + m2[1]).slice(-2) + '-' + ('0' + m2[2]).slice(-2);
        return valor;
    }

    /* Fecha ISO (aaaa-mm-dd) → dd-mm-yyyy para mostrarla al productor */
    function fechaCorta(iso) {
        if (!iso) return '';
        var p = String(iso).split('-');
        if (p.length !== 3) return iso;
        return p[2] + '-' + p[1] + '-' + p[0];
    }

    /* Días del período, contando el día inicial y el final */
    function diasEntreISO(desde, hasta) {
        if (!desde || !hasta) return 0;
        var a = Date.parse(desde + 'T00:00:00');
        var b = Date.parse(hasta + 'T00:00:00');
        if (isNaN(a) || isNaN(b) || b < a) return 0;
        return Math.round((b - a) / 86400000) + 1;
    }

    /* Número con separadores locales, sin depender del helper local de amC       harts */
    function numeroLocal(valor, decimales) {
        var n = Number(valor);
        if (!isFinite(n)) n = 0;
        var dec = (decimales === undefined) ? 0 : decimales;
        try {
            return n.toLocaleString('es-VE', {
                minimumFractionDigits: dec,
                maximumFractionDigits: dec
            });
        } catch (e) {
            return n.toFixed(dec);
        }
    }
    /* Texto del período medido: "del 01-10-2026 al 24-10-2026 (24 días)".        Acepta los metadatos que devuelve el bundle (fuente fiable). */
    function textoPeriodo(meta) {
        var desde = (meta && meta.desde) ? meta.desde : rango_actual.desde;
        var hasta = (meta && meta.hasta) ? meta.hasta : rango_actual.hasta;
        var dTxt = (meta && meta.desde_txt) ? meta.desde_txt : fechaCorta(desde);
        var hTxt = (meta && meta.hasta_txt) ? meta.hasta_txt : fechaCorta(hasta);
        var dias = (meta && meta.dias) ? parseInt(meta.dias, 10) : diasEntreISO(desde, hasta);
        var txt = 'del ' + dTxt + ' al ' + hTxt;
        if (dias > 0) txt += ' (' + dias + ' día' + (dias === 1 ? '' : 's') + ')';
        return txt;
    }

    /* Período que corresponde a los datos ya pintados (lo fija el bundle) */
    var _periodoAplicado = null;

    /* Versión corta para el encabezado de la tarjeta: "01-09-2026 a 24-10-2026" */
    function textoRangoCorto(meta) {
        var desde = (meta && meta.desde) ? meta.desde : rango_actual.desde;
        var hasta = (meta && meta.hasta) ? meta.hasta : rango_actual.hasta;
        var dTxt = (meta && meta.desde_txt) ? meta.desde_txt : fechaCorta(desde);
        var hTxt = (meta && meta.hasta_txt) ? meta.hasta_txt : fechaCorta(hasta);
        return dTxt + ' a ' + hTxt;
    }

    /* ============================================================
       CONTEXTO TEMPORAL DE LAS GRAFICAS
       En pantallas pequeñas no caben fechas completas en cada barra.
       Con rangos de hasta 45 días se usan días y el mes/año va en el
       título; con rangos mayores se agrupa por mes y el año va en el
       título. Así el eje solo muestra "19" o "Nov", no "19-11-2026".
       ============================================================ */
    var _MESES_CORTOS = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    var _MESES_LARGOS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    var _contextoTemporal = {
        granularidad: 'dia',
        contexto: '',
        multiAnio: false,
        mismoMes: true
    };

    function crearContextoTemporal(meta) {
        var desde = (meta && meta.desde) ? String(meta.desde) : rango_actual.desde;
        var hasta = (meta && meta.hasta) ? String(meta.hasta) : rango_actual.hasta;
        var dias = (meta && meta.dias) ? parseInt(meta.dias, 10) : diasEntreISO(desde, hasta);
        var anioD = desde.substring(0, 4);
        var anioH = hasta.substring(0, 4);
        var mesD = parseInt(desde.substring(5, 7), 10);
        var mesH = parseInt(hasta.substring(5, 7), 10);
        var multiAnio = anioD !== anioH;
        var mismoMes = !multiAnio && mesD === mesH;
        var granularidad = dias <= 45 ? 'dia' : 'mes';
        var contexto;

        if (granularidad === 'dia') {
            if (mismoMes) {
                contexto = (_MESES_LARGOS[mesD - 1] || desde.substring(5, 7)) + ' ' + anioD;
            } else if (!multiAnio) {
                contexto = (_MESES_CORTOS[mesD - 1] || mesD) + '–' + (_MESES_CORTOS[mesH - 1] || mesH) + ' ' + anioD;
            } else {
                contexto = (_MESES_CORTOS[mesD - 1] || mesD) + ' ' + anioD + '–'
                    + (_MESES_CORTOS[mesH - 1] || mesH) + ' ' + anioH;
            }
        } else {
            contexto = multiAnio ? (anioD + '–' + anioH) : ('Año ' + anioD);
        }

        return {
            granularidad: granularidad,
            contexto: contexto,
            multiAnio: multiAnio,
            mismoMes: mismoMes,
            desde: desde,
            hasta: hasta,
            dias: dias
        };
    }

    function aplicarContextoTemporal(meta) {
        _contextoTemporal = crearContextoTemporal(meta);
        var txt = _contextoTemporal.contexto ? '· ' + _contextoTemporal.contexto : '';
        $('#lbl_contexto_prod, #lbl_contexto_nac, #lbl_contexto_peso, #lbl_contexto_act').text(txt);
        $('#titulo_modo_peso').text(_contextoTemporal.granularidad === 'mes'
            ? '— Promedio diario mensual'
            : '— Suma diaria del hato');

        if (typeof chartLeche !== 'undefined' && chartLeche && chartLeche.yAxes.length) {
            chartLeche.yAxes.getIndex(0).title.text = _contextoTemporal.granularidad === 'mes'
                ? 'Litros / día promedio'
                : 'Litros / día';
        }
        if (typeof chartPeso !== 'undefined' && chartPeso && chartPeso.yAxes.length) {
            chartPeso.yAxes.getIndex(0).title.text = _contextoTemporal.granularidad === 'mes'
                ? 'Kg (promedio diario del mes)'
                : 'Kg (suma diaria)';
        }
    }

    function etiquetaMesClave(clave, multiAnio) {
        var partes = String(clave).split('-');
        var mes = parseInt(partes[1], 10);
        var etiqueta = _MESES_CORTOS[mes - 1] || partes[1] || clave;
        if (multiAnio && partes[0]) {
            etiqueta += ' ' + String(partes[0]).slice(-2);
        }
        return etiqueta;
    }

    function periodoMesClave(clave) {
        var partes = String(clave).split('-');
        var mes = parseInt(partes[1], 10);
        return (_MESES_LARGOS[mes - 1] || partes[1] || '') + ' ' + (partes[0] || '');
    }

    function claveMesDesdeTexto(texto) {
        var iso = parseFechaAISO(texto);
        return /^\d{4}-\d{2}/.test(iso) ? iso.substring(0, 7) : '';
    }

    function etiquetaDiaEje(texto) {
        var iso = parseFechaAISO(texto);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return texto;
        if (_contextoTemporal.mismoMes) return iso.substring(8, 10);
        return iso.substring(8, 10) + '/' + iso.substring(5, 7);
    }

    function etiquetaMesEje(texto) {
        var clave = String(texto);
        if (/^\d{2}-\d{4}$/.test(clave)) {
            clave = clave.substring(3) + '-' + clave.substring(0, 2);
        }
        return /^\d{4}-\d{2}/.test(clave)
            ? etiquetaMesClave(clave.substring(0, 7), _contextoTemporal.multiAnio)
            : texto;
    }

    function agruparPromedioMensual(datos, campoFecha, campoValor) {
        var grupos = {};
        (datos || []).forEach(function (d) {
            var clave = claveMesDesdeTexto(d[campoFecha]);
            if (!clave) return;
            if (!grupos[clave]) grupos[clave] = { suma: 0, dias: 0 };
            grupos[clave].suma += Number(d[campoValor]) || 0;
            grupos[clave].dias++;
        });

        return Object.keys(grupos).sort().map(function (clave) {
            var grupo = grupos[clave];
            var fila = {};
            fila[campoFecha] = clave;
            fila[campoValor] = grupo.dias
                ? Math.round((grupo.suma / grupo.dias) * 100) / 100
                : 0;
            fila.dias = grupo.dias;
            fila.periodo_txt = periodoMesClave(clave);
            fila.es_promedio_mensual = true;
            return fila;
        });
    }

    function prepararDatosLeche(datos) {
        if (!datos || !datos.length) return datos;
        if (datos.length === 1 && datos[0].fecha_produccion === 'Sin datos') return datos;
        if (_contextoTemporal.granularidad === 'mes') {
            return agruparPromedioMensual(datos, 'fecha_produccion', 'total_leche');
        }
        return datos.map(function (d) {
            var copia = Object.assign({}, d);
            copia.periodo_txt = d.fecha_produccion;
            return copia;
        });
    }

    function prepararDatosPeso(datos) {
        if (!datos || !datos.length) return datos;
        if (datos.length === 1 && datos[0].fecha_pesaje === 'Sin datos') return datos;
        if (_contextoTemporal.granularidad === 'mes') {
            return agruparPromedioMensual(datos, 'fecha_pesaje', 'total_peso');
        }
        return datos.map(function (d) {
            var copia = Object.assign({}, d);
            copia.periodo_txt = d.fecha_pesaje;
            return copia;
        });
    }

    function prepararDatosMensuales(datos) {
        return (datos || []).map(function (d) {
            var copia = Object.assign({}, d);
            copia.periodo_txt = (d.mes && d.mes !== 'Sin datos' && /^\d{4}-\d{2}/.test(d.mes))
                ? periodoMesClave(d.mes.substring(0, 7))
                : d.mes;
            return copia;
        });
    }

    function prepararSerieLecheAnalisis(datos) {
        if (!datos || !datos.length) return datos;

        if (_contextoTemporal.granularidad === 'mes') {
            var grupos = {};
            var sumaTotal = 0;
            var diasTotal = 0;
            datos.forEach(function (d) {
                var clave = String(d.fecha || '').substring(0, 7);
                if (!clave) return;
                if (!grupos[clave]) grupos[clave] = { litros: 0, hembras: 0, dias: 0 };
                grupos[clave].litros += Number(d.litros) || 0;
                grupos[clave].hembras += Number(d.hembras) || 0;
                grupos[clave].dias++;
                sumaTotal += Number(d.litros) || 0;
                diasTotal++;
            });
            var promedioPeriodo = diasTotal
                ? Math.round((sumaTotal / diasTotal) * 100) / 100
                : 0;

            return Object.keys(grupos).sort().map(function (clave) {
                var g = grupos[clave];
                return {
                    fecha: clave + '-01',
                    fecha_txt: etiquetaMesClave(clave, _contextoTemporal.multiAnio),
                    etiqueta_x: etiquetaMesClave(clave, _contextoTemporal.multiAnio),
                    periodo_txt: periodoMesClave(clave),
                    litros: g.dias ? Math.round((g.litros / g.dias) * 100) / 100 : 0,
                    hembras: g.dias ? Math.round((g.hembras / g.dias) * 10) / 10 : 0,
                    promedio_diario: promedioPeriodo,
                    dias: g.dias,
                    es_promedio_mensual: true
                };
            });
        }

        return datos.map(function (d) {
            var copia = Object.assign({}, d);
            copia.etiqueta_x = etiquetaDiaEje(d.fecha || d.fecha_txt || '');
            copia.periodo_txt = fechaCorta(d.fecha) || d.fecha_txt;
            return copia;
        });
    }

    function prepararSerieReproduccionAnalisis(datos) {
        return (datos || []).map(function (d) {
            var copia = Object.assign({}, d);
            var clave = String(d.mes || '');
            if (/^\d{4}-\d{2}/.test(clave)) {
                copia.etiqueta_x = etiquetaMesClave(clave.substring(0, 7), _contextoTemporal.multiAnio);
                copia.periodo_txt = periodoMesClave(clave.substring(0, 7));
            } else {
                copia.etiqueta_x = d.mes_txt || clave;
                copia.periodo_txt = d.mes_txt || clave;
            }
            return copia;
        });
    }

    function actualizarSubtitulosRango(meta) {
        $("#lbl_rango_top").text('- ' + textoRangoCorto(meta));
        $("#nota_top_periodo").text(textoPeriodo(meta));
    }

    var _analisisProductivoActual = null;
    var _analisisProductivoRequest = 0;
    var _graficasAnalisisProductivo = {};
    var _claseGraficaAnalisis = 'col-md-4 col-sm-6';

    function grupoAnalisis(alerta) {
        if (alerta.tipo === 'peso') {
            return 'peso|' + (alerta.condicion || 'Sin aumento');
        }
        return alerta.tipo;
    }

    function tituloGrupoAnalisis(clave) {
        var titulos = {
            'leche_fundo': 'Baja de leche en el fundo',
            'leche_vaca': 'Hembras con baja de leche',
            'brecha_leche': 'Saltos en registros de ordeño',
            'peso|Pérdida de peso': 'Animales con pérdida de peso',
            'peso|Sin aumento': 'Animales sin aumento de peso',
            'reproduccion': 'Repetición de resultados Vacía',
            'aborto': 'Abortos para revisar'
        };
        return titulos[clave] || clave;
    }

    function recomendacionGrupoAnalisis(clave) {
        var recomendaciones = {
            'leche_fundo': 'Confirmar los dos ordeños diarios y comparar cuántas hembras se registraron antes de atribuir la baja a producción.',
            'leche_vaca': 'Revisar los animales señalados y contrastar producción, salud y etapa de lactancia.',
            'brecha_leche': 'Completar o confirmar los registros faltantes antes de interpretar la tendencia de leche.',
            'peso|Pérdida de peso': 'Priorizar estos animales para revisar condición corporal, salud y alimentación.',
            'peso|Sin aumento': 'Revisar estos animales y programar un nuevo pesaje para confirmar la tendencia.',
            'reproduccion': 'Revisar el historial de servicios y resultados con el responsable reproductivo o veterinario.',
            'aborto': 'Confirmar el registro y consultar al veterinario; los datos del sistema no identifican la causa.'
        };
        return recomendaciones[clave] || '';
    }

    function mostrarDetalleAnalisis(titulo, resumen, registros) {
        var $seccion = $('#analisis_productivo_detalle');
        var $lista = $('#analisis_productivo_detalle_lista').empty();
        $('#analisis_productivo_detalle_titulo').text(titulo);
        $('#analisis_productivo_detalle_resumen').text(resumen || '');

        (registros || []).forEach(function (registro) {
            var identificador = registro.codigo ? ' · ' + registro.codigo : '';
            var descripcion = registro.mensaje || '';
            var medicion = '';
            if (registro.peso_actual !== undefined) {
                medicion = registro.peso_anterior + ' kg (' + fechaCorta(registro.fecha_anterior) + ') → '
                    + registro.peso_actual + ' kg (' + fechaCorta(registro.fecha_actual) + ')'
                    + ' · variación ' + registro.variacion + ' kg';
                if (registro.pct_variacion !== undefined) medicion += ' (' + registro.pct_variacion + '%)';
                if (registro.edad_meses !== undefined && registro.edad_meses !== null) {
                    medicion += ' · ' + registro.edad_meses + ' meses';
                }
                if (registro.aptitud_label) medicion += ' · ' + registro.aptitud_label;
            } else if (registro.actual !== undefined) {
                medicion = registro.anterior + ' → ' + registro.actual + ' L/día'
                    + ' · caída ' + registro.caida_pct + '%';
                if (registro.hembras_actuales !== undefined) {
                    medicion += ' · hembras/día ' + registro.hembras_anteriores + ' → ' + registro.hembras_actuales;
                }
                if (registro.promedio_por_hembra_actual !== undefined) {
                    medicion += ' · promedio/hembra ' + registro.promedio_por_hembra_anterior
                        + ' → ' + registro.promedio_por_hembra_actual + ' L/día';
                }
            } else if (registro.servicios_vacia !== undefined) {
                medicion = registro.servicios_vacia + ' resultados Vacía en el período'
                    + (registro.ultima_vacia ? ' · último: ' + fechaCorta(registro.ultima_vacia) : '');
            } else if (registro.dias_sin_registro !== undefined) {
                medicion = registro.dias_sin_registro + ' día(s) sin registro entre '
                    + fechaCorta(registro.fecha_anterior) + ' y ' + fechaCorta(registro.fecha_siguiente);
            } else if (registro.abortos !== undefined) {
                medicion = registro.abortos + ' aborto(s) registrado(s) en el período'
                    + (registro.ultimo_aborto ? ' · último: ' + fechaCorta(registro.ultimo_aborto) : '');
            } else if (registro.medicion_txt) {
                medicion = registro.medicion_txt;
            } else if (registro.estado && registro.fecha_txt) {
                medicion = registro.estado + ' · ' + registro.fecha_txt
                    + (registro.nro_servicio ? ' · servicio N.° ' + registro.nro_servicio : '')
                    + (registro.nro_parto ? ' · parto N.° ' + registro.nro_parto : '');
            }

            var nombre = registro.nombre ? ' · ' + registro.nombre : '';
            var $item = $('<div>').addClass('list-group-item');
            $('<strong>').text((registro.titulo || registro.condicion || registro.estado || 'Registro') + identificador + nombre).appendTo($item);
            if (descripcion) $('<div>').text(descripcion).appendTo($item);
            if (medicion) $('<small>').addClass('text-muted').text(medicion).appendTo($item);
            $lista.append($item);
        });

        if (!registros || !registros.length) {
            $('<div>').addClass('list-group-item text-muted')
                .text('No hay animales asociados a esta selección.')
                .appendTo($lista);
        }
        $seccion.show();
        /* Si el detalle quedó fuera de la pantalla, acercarlo sin mover la            página cuando ya está visible. */
        var detalle = $seccion.get(0);
        if (detalle && detalle.getBoundingClientRect().top > window.innerHeight - 40) {
            detalle.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function mostrarGrupoAnalisis(clave) {
        var analisis = _analisisProductivoActual;
        if (!analisis) return;

        var registros;
        if (clave.indexOf('peso|') === 0) {
            var condicion = clave.substring(5);
            registros = (analisis.series.peso || []).filter(function (fila) {
                return fila.condicion === condicion;
            });
        } else {
            registros = analisis.alertas.filter(function (alerta) {
                return grupoAnalisis(alerta) === clave;
            });
        }
        mostrarDetalleAnalisis(tituloGrupoAnalisis(clave), recomendacionGrupoAnalisis(clave), registros);
    }

    function crearGraficaAnalisis(id, titulo, interpretacion, altura) {
        var $columna = $('<div>').addClass(_claseGraficaAnalisis);
        $('<h4>').text(titulo).appendTo($columna);
        $('<p>').addClass('text-muted').text(interpretacion).appendTo($columna);
        $('<div>').attr('id', id).css({ width: '100%', height: (altura || 250) + 'px' }).appendTo($columna);
        $('<div>').attr('id', id + '_leyenda').css({ display: 'flex', flexWrap: 'wrap', gap: '6px', marginTop: '6px' }).appendTo($columna);
        $('#analisis_productivo_graficas').append($columna);
        return am4core.create(id, am4charts.XYChart);
    }

    function renderizarLeyendaAnalisis(id, entradas, alSeleccionar) {
        var $leyenda = $('#' + id + '_leyenda').empty();
        entradas.forEach(function (entrada) {
            var $boton = $('<button>').attr({
                type: 'button',
                title: 'Ver animales: ' + entrada.nombre,
                'aria-label': 'Ver animales de ' + entrada.nombre
            }).addClass('btn btn-default btn-xs');
            $('<span>').css({
                display: 'inline-block',
                width: '10px',
                height: '10px',
                marginRight: '6px',
                backgroundColor: entrada.color,
                verticalAlign: 'middle'
            }).appendTo($boton);
            $boton.append(document.createTextNode(entrada.nombre));
            $boton.on('click', function () { alSeleccionar(entrada.clave); });
            $leyenda.append($boton);
        });
    }

    function abrirDetalleBajasLeche(contexto) {
        var alertas = _analisisProductivoActual.alertas.filter(function (alerta) {
            return ['leche_fundo', 'leche_vaca', 'brecha_leche'].indexOf(alerta.tipo) !== -1;
        });
        var resumen = contexto || (alertas.length
            ? alertas.length + ' hembra(s) con caída de al menos 20% en la comparación de dos períodos de 7 días.'
            : 'No hay bajas individuales detectadas en el período.');
        var tipos = {};
        alertas.forEach(function (alerta) { tipos[alerta.tipo] = true; });
        var claveRecomendacion = tipos.brecha_leche ? 'brecha_leche' : (tipos.leche_vaca ? 'leche_vaca' : 'leche_fundo');
        var recomendacion = recomendacionGrupoAnalisis(claveRecomendacion);
        if (recomendacion) resumen += ' ' + recomendacion;
        mostrarDetalleAnalisis('Producción de leche', resumen, alertas);
    }

    function abrirDetallePuntoLeche(dia) {
        var periodo = dia.periodo_txt || dia.fecha_txt;
        var contexto;
        if (dia.es_promedio_mensual) {
            contexto = periodo + ': ' + dia.litros + ' L/día promedio en ' + dia.dias
                + ' días con ordeño (' + dia.hembras + ' hembras/día).';
        } else {
            contexto = periodo + ': ' + dia.litros + ' L registrados en ' + dia.hembras + ' hembras.';
        }
        abrirDetalleBajasLeche(
            contexto + ' La lista muestra las bajas individuales detectadas en el período comparado.'
        );
    }

    function dibujarGraficaLeche(datos, concluyente) {
        if (!datos || !datos.length) return;
        datos = prepararSerieLecheAnalisis(datos);
        var contexto = _contextoTemporal.contexto ? ' · ' + _contextoTemporal.contexto : '';
        var interpretacion = _contextoTemporal.granularidad === 'mes'
            ? 'Promedio diario de leche por mes en el período seleccionado.'
            : 'Litros diarios del fundo en el período seleccionado.';
        if (concluyente === false) {
            interpretacion += ' La comparación requiere al menos 5 días con registros en cada período de 7 días.';
        }
        var chart = crearGraficaAnalisis('ap_chart_leche', 'Producción de leche' + contexto, interpretacion);
        chart.data = datos;
        var ejeFecha = chart.xAxes.push(new am4charts.CategoryAxis());
        ejeFecha.dataFields.category = 'etiqueta_x';
        ejeFecha.renderer.minGridDistance = 26;
        ejeFecha.renderer.labels.template.fontSize = 9;
        var ejeLitros = chart.yAxes.push(new am4charts.ValueAxis());
        ejeLitros.title.text = _contextoTemporal.granularidad === 'mes'
            ? 'Litros / día promedio'
            : 'Litros / día';
        ejeLitros.min = 0;

        var serie = chart.series.push(new am4charts.LineSeries());
        serie.name = 'Producción del fundo';
        serie.dataFields.valueY = 'litros';
        serie.dataFields.categoryX = 'etiqueta_x';
        serie.stroke = am4core.color('#168A57');
        serie.strokeWidth = 3;
        serie.adapter.add('tooltipText', function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            var periodo = d.periodo_txt || d.fecha_txt;
            if (d.es_promedio_mensual) {
                return periodo + ': ' + d.litros + ' L/día promedio (' + d.dias + ' días) · '
                    + d.hembras + ' hembras/día';
            }
            return periodo + ': ' + d.litros + ' L · ' + d.hembras + ' hembras';
        });
        var bullet = serie.bullets.push(new am4charts.CircleBullet());
        bullet.circle.radius = 5;
        bullet.circle.fill = am4core.color('#168A57');
        bullet.events.on('hit', function (evento) {
            var dia = evento.target.dataItem && evento.target.dataItem.dataContext;
            if (dia) abrirDetallePuntoLeche(dia);
        });
        var seriePromedio = chart.series.push(new am4charts.LineSeries());
        seriePromedio.name = 'Promedio diario del período';
        seriePromedio.dataFields.valueY = 'promedio_diario';
        seriePromedio.dataFields.categoryX = 'etiqueta_x';
        seriePromedio.stroke = am4core.color('#34495E');
        seriePromedio.strokeWidth = 2;
        seriePromedio.strokeDasharray = '5,3';
        seriePromedio.tooltipText = 'Promedio diario del período: {promedio_diario} L';
        renderizarLeyendaAnalisis('ap_chart_leche', [
            {
                clave: 'leche',
                nombre: _contextoTemporal.granularidad === 'mes' ? 'Promedio diario mensual' : 'Producción diaria del fundo',
                color: '#168A57'
            },
            { clave: 'promedio', nombre: 'Promedio diario del período', color: '#34495E' }
        ], function () {
            abrirDetalleBajasLeche();
        });
        chart.cursor = new am4charts.XYCursor();
        aplicarDesplazador(chart, serie, datos.length);
        _graficasAnalisisProductivo.leche = chart;
    }

    function dibujarGraficaPeso(datos, desactualizados) {
        if (!datos || !datos.length) return;
        var grupos = {};
        datos.forEach(function (fila) {
            grupos[fila.condicion] = (grupos[fila.condicion] || 0) + 1;
        });
        var filas = Object.keys(grupos).map(function (condicion) {
            return { condicion: condicion, animales: grupos[condicion] };
        });
        var interpretacion = 'Animales con dos pesajes separados por al menos 30 días; el último debe estar dentro de los últimos 90 días. '
            + 'Las alertas priorizan el crecimiento de animales Carne y Doble propósito.';
        if (desactualizados > 0) {
            interpretacion += ' ' + desactualizados + ' animal(es) sin pesaje en los últimos 90 días no se incluyen.';
        }
        var chart = crearGraficaAnalisis('ap_chart_peso', 'Evolución del peso', interpretacion);
        chart.data = filas;

        var ejeCondicion = chart.yAxes.push(new am4charts.CategoryAxis());
        ejeCondicion.dataFields.category = 'condicion';
        ejeCondicion.renderer.inversed = true;
        ejeCondicion.renderer.labels.template.fontSize = 10;
        var ejeAnimales = chart.xAxes.push(new am4charts.ValueAxis());
        ejeAnimales.title.text = 'Animales';
        ejeAnimales.min = 0;
        ejeAnimales.renderer.minGridDistance = 25;

        var serie = chart.series.push(new am4charts.ColumnSeries());
        serie.dataFields.valueX = 'animales';
        serie.dataFields.categoryY = 'condicion';
        serie.name = 'Animales por condición';
        serie.columns.template.tooltipText = '{categoryY}: {valueX} animales';
        serie.columns.template.strokeOpacity = 0;
        serie.columns.template.adapter.add('fill', function (fill, target) {
            var condicion = target.dataItem && target.dataItem.categoryY;
            if (condicion === 'Pérdida de peso') return am4core.color('#C94545');
            if (condicion === 'Sin aumento') return am4core.color('#D48A18');
            return am4core.color('#168A57');
        });
        serie.columns.template.events.on('hit', function (evento) {
            var fila = evento.target.dataItem && evento.target.dataItem.dataContext;
            if (fila) mostrarGrupoAnalisis('peso|' + fila.condicion);
        });
        chart.cursor = new am4charts.XYCursor();
        chart.cursor.behavior = 'none';
        _graficasAnalisisProductivo.peso = chart;
    }

    function dibujarGraficaReproduccion(datos) {
        if (!datos || !datos.length) return;
        /* Con uno o dos meses, columnas agrupadas comparan mejor cada
           resultado. Con más meses, líneas muestran la evolución sin que
           cinco columnas por mes se vuelvan ilegibles. */
        datos = prepararSerieReproduccionAnalisis(datos);
        var usarColumnas = datos.length <= 2;
        var contexto = _contextoTemporal.contexto ? ' · ' + _contextoTemporal.contexto : '';
        var subtitulo = usarColumnas
            ? 'Resultados de servicios y partos del período seleccionado.'
            : 'Evolución mensual de resultados de servicios y partos en el período seleccionado.';
        var chart = crearGraficaAnalisis(
            'ap_chart_reproduccion', 'Servicios reproductivos y partos' + contexto,
            subtitulo,
            300
        );
        chart.data = datos;

        var ejeMes = chart.xAxes.push(new am4charts.CategoryAxis());
        ejeMes.dataFields.category = 'etiqueta_x';
        ejeMes.renderer.minGridDistance = 26;
        ejeMes.renderer.labels.template.fontSize = 9;

        var ejeResultados = chart.yAxes.push(new am4charts.ValueAxis());
        ejeResultados.title.text = usarColumnas ? 'Registros' : 'Resultados';
        ejeResultados.min = 0;

        /* En la vista de líneas, los partos usan un eje propio para que su
           volumen no aplaste las líneas de palpación. En columnas agrupadas
           conviene una sola escala para comparar las alturas directamente. */
        var ejePartos = null;
        if (!usarColumnas) {
            ejePartos = chart.yAxes.push(new am4charts.ValueAxis());
            ejePartos.title.text = 'Partos';
            ejePartos.renderer.opposite = true;
            ejePartos.min = 0;
        }

        [
            { campo: 'gestaciones', nombre: 'Gestaciones', color: '#168A57' },
            { campo: 'vacias', nombre: 'Vacía', color: '#C94545' },
            { campo: 'abortos', nombre: 'Abortos', color: '#D48A18' },
            { campo: 'en_seguimiento', nombre: 'En seguimiento', color: '#2786A6' },
            { campo: 'partos', nombre: 'Partos', color: '#8E44AD', grosor: 3 }
        ].forEach(function (config) {
            var serie;
            if (usarColumnas) {
                serie = chart.series.push(new am4charts.ColumnSeries());
                serie.columns.template.fill = am4core.color(config.color);
                serie.columns.template.strokeOpacity = 0;
                serie.columns.template.tooltipText = '{periodo_txt} · ' + config.nombre + ': {' + config.campo + '}';
                serie.columns.template.events.on('hit', function (evento) {
                    var mes = evento.target.dataItem && evento.target.dataItem.dataContext;
                    if (mes) abrirDetalleReproduccion(config.campo, mes.mes);
                });
            } else {
                serie = chart.series.push(new am4charts.LineSeries());
                serie.stroke = am4core.color(config.color);
                serie.strokeWidth = config.grosor || 2;
                serie.tooltipText = '{periodo_txt} · ' + config.nombre + ': {' + config.campo + '}';

                var bullet = serie.bullets.push(new am4charts.CircleBullet());
                bullet.circle.radius = config.campo === 'partos' ? 5 : 4;
                bullet.circle.fill = am4core.color(config.color);
                bullet.circle.stroke = am4core.color('#FFFFFF');
                bullet.circle.strokeWidth = 1.5;
                bullet.events.on('hit', function (evento) {
                    var mes = evento.target.dataItem && evento.target.dataItem.dataContext;
                    if (mes) abrirDetalleReproduccion(config.campo, mes.mes);
                });
            }

            serie.dataFields.valueY = config.campo;
            serie.dataFields.categoryX = 'etiqueta_x';
            serie.name = config.nombre;
            serie.yAxis = (ejePartos && config.campo === 'partos') ? ejePartos : ejeResultados;
        });

        renderizarLeyendaAnalisis('ap_chart_reproduccion', [
            { clave: 'gestaciones', nombre: 'Gestaciones', color: '#168A57' },
            { clave: 'vacias', nombre: 'Vacía', color: '#C94545' },
            { clave: 'abortos', nombre: 'Abortos', color: '#D48A18' },
            { clave: 'en_seguimiento', nombre: 'En seguimiento', color: '#2786A6' },
            { clave: 'partos', nombre: 'Partos', color: '#8E44AD' }
        ], function (tipo) {
            abrirDetalleReproduccion(tipo, null);
        });
        chart.cursor = new am4charts.XYCursor();
        aplicarDesplazador(chart, chart.series.getIndex(0), datos.length);
        _graficasAnalisisProductivo.reproduccion = chart;
    }

    function abrirDetalleReproduccion(tipo, mes) {
        var etiquetas = {
            gestaciones: 'Gestaciones',
            vacias: 'Vacía',
            abortos: 'Abortos',
            en_seguimiento: 'En seguimiento',
            partos: 'Partos'
        };
        var esParto = tipo === 'partos';
        var eventos = (_analisisProductivoActual.eventos_reproductivos || []).filter(function (evento) {
            return evento.tipo === tipo && (!mes || evento.mes === mes);
        }).map(function (evento) {
            return {
                codigo: evento.codigo,
                nombre: evento.nombre || evento.arete,
                estado: evento.estado,
                fecha_txt: evento.fecha_txt,
                nro_servicio: evento.nro_servicio,
                nro_parto: evento.nro_parto,
                medicion_txt: esParto
                    ? evento.fecha_txt + (evento.nro_parto ? ' · parto N.° ' + evento.nro_parto : '')
                    : '',
                mensaje: esParto ? '' : 'Resultado del servicio registrado.'
            };
        });
        var mesTxt = mes ? fechaCorta(mes + '-01').substring(3) : '';
        var resumen = esParto
            ? eventos.length + ' parto(s) registrado(s)'
            : eventos.length + ' animal(es) con este resultado';
        resumen += mes ? ' en el mes seleccionado.' : ' en el período seleccionado.';
        var recomendacion = '';
        if (tipo === 'abortos') recomendacion = recomendacionGrupoAnalisis('aborto');
        else if (!esParto) recomendacion = recomendacionGrupoAnalisis('reproduccion');
        if (recomendacion) resumen += ' ' + recomendacion;
        mostrarDetalleAnalisis(
            etiquetas[tipo] + (mes ? ' · ' + mesTxt : ''),
            resumen,
            eventos
        );
    }

    function renderizarAnalisisProductivo(analisis) {
        var $estado = $('#analisis_productivo_estado');
        var $graficas = $('#analisis_productivo_graficas').empty();
        var $periodo = $('#analisis_productivo_periodo').text('');
        $('#analisis_productivo_detalle').hide();
        Object.keys(_graficasAnalisisProductivo).forEach(function (clave) {
            _graficasAnalisisProductivo[clave].dispose();
        });
        _graficasAnalisisProductivo = {};

        if (!analisis || !Array.isArray(analisis.alertas) || !analisis.series) {
            $estado.text('No se pudo consultar el análisis productivo.');
            return;
        }
        _analisisProductivoActual = analisis;
        if (analisis.meta) {
            aplicarContextoTemporal(analisis.meta);
            $periodo.text('Período: ' + textoRangoCorto(analisis.meta)
                + (_contextoTemporal.contexto ? ' · ' + _contextoTemporal.contexto : ''));
        }

        var totalGraficas = 0;
        if (analisis.series.leche.length) totalGraficas++;
        if (analisis.series.peso.length) totalGraficas++;
        if (analisis.series.reproduccion.length) totalGraficas++;
        _claseGraficaAnalisis = totalGraficas <= 1
            ? 'col-md-12 col-sm-12'
            : (totalGraficas === 2 ? 'col-md-6 col-sm-12' : 'col-md-4 col-sm-6');

        dibujarGraficaLeche(analisis.series.leche, analisis.leche_concluyente);
        dibujarGraficaPeso(analisis.series.peso, analisis.animales_pesaje_desactualizado);
        dibujarGraficaReproduccion(analisis.series.reproduccion);

        var total = analisis.alertas.length;
        if (total) {
            $estado.text(total + ' hallazgo(s) en el período. Selecciona una barra o un punto de las gráficas para ver el detalle.');
        } else {
            $estado.text('Sin hallazgos en el período. Selecciona una barra o un punto para explorar los datos.');
        }

        if (!analisis.series.leche.length && !analisis.series.peso.length && !analisis.series.reproduccion.length) {
            $('<p>').addClass('col-xs-12 text-muted').text('No hay movimientos productivos suficientes para mostrar gráficas.').appendTo($graficas);
        }
    }

    $(document).on('click', '#analisis_productivo_detalle_cerrar', function () {
        $('#analisis_productivo_detalle').hide();
    });

    function cargarAnalisisProductivo(desde, hasta) {
        desde = desde || rango_actual.desde;
        hasta = hasta || rango_actual.hasta;
        var solicitud = ++_analisisProductivoRequest;

        $('#analisis_productivo_estado').text('Analizando los registros productivos del período...');

        $.ajax({
            url: '../../data_json/data_dashboard_analisis_productivo.php',
            type: 'GET',
            dataType: 'json',
            cache: false,
            data: { desde: desde, hasta: hasta }
        })
            .done(function (analisis) {
                /* Si el usuario cambió el rango mientras esta consulta viajaba,
                   no pisar la información más reciente. */
                if (solicitud !== _analisisProductivoRequest) return;
                renderizarAnalisisProductivo(analisis);
            })
            .fail(function (x, estado) {
                if (estado === 'abort') return;
                if (solicitud !== _analisisProductivoRequest) return;
                _analisisProductivoActual = null;
                Object.keys(_graficasAnalisisProductivo).forEach(function (clave) {
                    _graficasAnalisisProductivo[clave].dispose();
                });
                _graficasAnalisisProductivo = {};
                $('#analisis_productivo_graficas').empty();
                $('#analisis_productivo_detalle').hide();
                $('#analisis_productivo_estado').text('No se pudo consultar el análisis productivo.');
            });
    }

    function estaVacio(datos) {
        if (!datos || datos.length === 0) return true;
        if (datos.length === 1) {
            var d = datos[0];
            if (d.nombre === 'Sin datos' && (d.total === 0 || d.total === '0')) return true;
            if (d.sexo === 'Sin datos') return true;
            if (d.fecha_produccion === 'Sin datos') return true;
            if (d.fecha_pesaje === 'Sin datos') return true;
            if (d.mes === 'Sin datos') return true;
        }
        return false;
    }

    /* Notas de medición que solo tienen sentido si la gráfica tiene datos */
    var _NOTAS_MEDICION = {
        'chartdivtop': 'nota_top_vacas'
    };

    function _notaMedicion(chartId) {
        var id = _NOTAS_MEDICION[chartId];
        return id ? document.getElementById(id) : null;
    }

    function mostrarVacio(chartId, mensaje) {
        var el = document.getElementById(chartId);
        var msg = document.getElementById(chartId + '_msg');
        if (el) el.style.display = 'none';
        if (msg) { msg.textContent = mensaje; msg.style.display = 'flex'; }
        var nota = _notaMedicion(chartId);
        if (nota) nota.style.display = 'none';
    }

    function ocultarVacio(chartId) {
        var el = document.getElementById(chartId);
        var msg = document.getElementById(chartId + '_msg');
        if (el) el.style.display = '';
        if (msg) msg.style.display = 'none';
        var nota = _notaMedicion(chartId);
        if (nota) nota.style.display = '';
    }

    function debounce(fn, wait) {
        var t;
        return function () {
            var ctx = this, args = arguments;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(ctx, args); }, wait);
        };
    }

    function calcularRango(tipo) {
        var hoy = new Date(), desde, hasta;
        switch (tipo) {
            case 'hoy':
                desde = hasta = isoDate(hoy); break;
            case 'ayer':
                var a = new Date(hoy); a.setDate(a.getDate() - 1);
                desde = hasta = isoDate(a); break;
            case 'semana':
                var lunes = new Date(hoy), dia = hoy.getDay();
                lunes.setDate(hoy.getDate() - (dia === 0 ? 6 : dia - 1));
                desde = isoDate(lunes); hasta = isoDate(hoy); break;
            case 'mes':
                desde = isoDate(new Date(hoy.getFullYear(), hoy.getMonth(), 1));
                hasta = isoDate(hoy); break;
            case 'mes_pasado':
                desde = isoDate(new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1));
                hasta = isoDate(new Date(hoy.getFullYear(), hoy.getMonth(), 0)); break;
            case 'anio':
                desde = isoDate(new Date(hoy.getFullYear(), 0, 1));
                hasta = isoDate(hoy); break;
            default:
                desde = hasta = isoDate(hoy);
        }
        return { desde: desde, hasta: hasta };
    }

    /* ============================================================
       MOTOR DE CARGA DE GRÁFICAS
       Bundle + Cache + Abort + dataType JSON
       ============================================================ */
    var _graficasCache = {};   // { url: datos } para estáticas
    var _graficasPendientes = {};   // { chartId: jqXHR }
    var _graficasListas = {};   // { chartId: true }
    var _charts = {};   // { chartId: chart }
    var _bundleXHR = null; // XHR activo del bundle
    var _seriesDesplazador = {}; // { chartId: serie } para el desplazador horizontal

    /* Con muchas categorías (días o meses) las etiquetas y las barras no
       caben en un teléfono. En esas gráficas se muestra una ventana de
       categorías y un desplazador horizontal de amCharts. */
    var _UMBRAL_DESPLAZADOR = 8;
    var _desplazadorTimers = {};

    function aplicarDesplazador(chart, series, cantidad) {
        if (!chart) return;
        cantidad = Number(cantidad || 0);
        var eje = chart.xAxes && chart.xAxes.getIndex(0);

        if (cantidad <= _UMBRAL_DESPLAZADOR) {
            if (chart.scrollbarX) {
                try { chart.scrollbarX.hide(); } catch (e) { }
            }
            /* chart.zoomOut() no existe en esta versión y chart.zoomToIndexes()
               depende de chart.dataItems, que queda vacío en un XYChart. El
               rango real vive en el eje de categorías. */
            programarZoom(chart, function () {
                try {
                    if (eje && eje.zoom) eje.zoom({ start: 0, end: 1 });
                } catch (e) { }
            });
            return;
        }

        if (!chart.scrollbarX) {
            var barra = new am4charts.XYChartScrollbar();
            var seriesLista = Array.isArray(series) ? series : [series];
            seriesLista.forEach(function (serie) {
                if (serie) barra.series.push(serie);
            });
            barra.height = 28;
            barra.marginTop = 8;
            /* En el teléfono los tiradores circulares ocupan demasiado y
               parecen botones; basta con arrastrar la ventana seleccionada. */
            try {
                barra.hideGrips = true;
                barra.background.fill = am4core.color("#E8F5E9");
                barra.background.fillOpacity = 1;
                barra.thumb.background.fill = am4core.color("#22B34E");
                barra.thumb.background.fillOpacity = 0.25;
            } catch (e) { }
            chart.scrollbarX = barra;
        } else {
            chart.scrollbarX.show();
        }

        /* Deja visible la parte más reciente. El resto se recorre con el
           desplazador (arrastrando la ventana seleccionada). */
        var visibles = Math.min(cantidad, (window.innerWidth && window.innerWidth < 600) ? 6 : 9);
        var desde = Math.max(0, cantidad - visibles);

        /* Al cambiar chart.data los dataItems del eje se regeneran en el
           siguiente ciclo de validación. Si se hace zoom antes de que el eje
           tenga su rango inicial, la gráfica queda en blanco; por eso se
           difiere hasta que amCharts terminó de validar. */
        programarZoom(chart, function () {
            try {
                /* En este bundle zoomToIndexes divide por dataItems.length y
                   usa el índice final como borde derecho; se pasa cantidad
                   (no cantidad - 1) para que la última categoría se vea
                   completa. */
                eje.zoomToIndexes(desde, cantidad);
            } catch (e) { }
            /* La miniatura ya muestra la forma de la serie; sus etiquetas
               duplican las del eje principal y en el teléfono se enciman.
               Se ocultan visualmente, no con disabled, para no borrar los
               nombres accesibles del control. */
            try {
                chart.scrollbarX.scrollbarChart.xAxes.getIndex(0)
                    .renderer.labels.template.fillOpacity = 0;
            } catch (e) { }
            /* Ocultar esas etiquetas obliga a la miniatura a revalidarse y
               puede devolver el eje al rango completo; se reaplica el zoom
               cuando termina esa validación. */
            setTimeout(function () {
                if (!chart.scrollbarX || chart.scrollbarX.visible === false) return;
                try { eje.zoomToIndexes(desde, cantidad); } catch (e) { }
            }, 120);
        });
    }

    function programarZoom(chart, fn) {
        var id = chart && chart.div && chart.div.id ? chart.div.id : 'chart';
        var intentos = 0;
        if (_desplazadorTimers[id]) clearTimeout(_desplazadorTimers[id]);

        function intentar() {
            var eje = chart.xAxes && chart.xAxes.getIndex(0);
            /* Hasta que el eje no tenga categorías y un rango inicial,
               zoomToIndexes puede dejar la gráfica vacía. */
            if ((!eje || !eje.dataItems.length || eje.start === null) && intentos < 10) {
                intentos++;
                _desplazadorTimers[id] = setTimeout(intentar, 100);
                return;
            }
            delete _desplazadorTimers[id];
            fn();
        }

        _desplazadorTimers[id] = setTimeout(intentar, 120);
    }

    var _ENDPOINTS_ESTATICAS = {
        'chartdivlotes': '../../data_json/data_dashboard_lotes.php',
        'chartdivcat': '../../data_json/data_dashboard_categorias.php'
    };

    var _URL_BUNDLE = '../../data_json/data_dashboard_bundle.php';

    function registrarChart(chartId, chart) {
        _charts[chartId] = chart;
    }

    function _aplicarDatos(chartId, datos) {
        var chart = _charts[chartId];
        if (!chart) return;
        var serieDesplazador = _seriesDesplazador[chartId];
        if (estaVacio(datos)) {
            if (serieDesplazador) aplicarDesplazador(chart, serieDesplazador, 0);
            mostrarVacio(chartId, 'Sin datos para el periodo seleccionado');
            return;
        }
        ocultarVacio(chartId);
        chart.data = [];
        if (typeof chart.invalidateData === 'function') chart.invalidateData();
        chart.data = datos;
        if (serieDesplazador) aplicarDesplazador(chart, serieDesplazador, datos.length);
    }

    function _ejecutarCargaEstatica(chartId, url) {
        if (_graficasCache[url]) {
            _aplicarDatos(chartId, _graficasCache[url]);
            _graficasListas[chartId] = true;
            return;
        }

        if (_graficasPendientes[chartId]) {
            try { _graficasPendientes[chartId].abort(); } catch (e) { }
        }

        var xhr = $.ajax({
            url: url,
            type: 'GET',
            dataType: 'json',
            cache: true
        })
            .done(function (datos) {
                delete _graficasPendientes[chartId];
                _graficasCache[url] = datos;
                _aplicarDatos(chartId, datos);
                _graficasListas[chartId] = true;
            })
            .fail(function (x, status) {
                delete _graficasPendientes[chartId];
                if (status === 'abort') return;
                mostrarVacio(chartId, 'Error al cargar (' + x.status + ')');
            });

        _graficasPendientes[chartId] = xhr;
    }

    function _cargarEstatica(chartId) {
        var url = _ENDPOINTS_ESTATICAS[chartId];
        if (!url) return;
        if (_graficasListas[chartId]) return;

        // Si el módulo padre está oculto, no pedir
        var boxPadre = $('#' + chartId).closest('[id^="box_"]');
        if (boxPadre.length && boxPadre.is(':hidden')) return;

        _ejecutarCargaEstatica(chartId, url);
    }

    function renderizarActividadTotales(totales) {
        var $contenedor = $('#actividad_totales').empty();
        if (!totales) return;

        var tarjetas = [
            { etiqueta: 'Partos', valor: totales.partos, color: '#8E44AD', icono: 'fa-heartbeat', sufijo: '' },
            { etiqueta: 'Litros producidos', valor: totales.litros, color: '#1F4E79', icono: 'fa-tint', sufijo: ' L' },
            { etiqueta: 'Nacimientos', valor: totales.nacimientos, color: '#22B34E', icono: 'fa-child', sufijo: '' },
            { etiqueta: 'Servicios', valor: totales.servicios, color: '#2196F3', icono: 'fa-refresh', sufijo: '' },
            { etiqueta: 'Controles sanitarios', valor: totales.controles, color: '#F39C12', icono: 'fa-medkit', sufijo: '' }
        ];
        var hayDatos = tarjetas.some(function (t) { return Number(t.valor) > 0; });
        if (!hayDatos) return;

        $contenedor.css({ display: 'flex', flexWrap: 'wrap', gap: '8px' });
        tarjetas.forEach(function (t) {
            var $tarjeta = $('<div>').css({
                flex: '1 1 140px',
                minWidth: '130px',
                borderLeft: '3px solid ' + t.color,
                background: '#FAFBFC',
                borderRadius: '4px',
                padding: '6px 10px'
            }).appendTo($contenedor);
            $('<div>').addClass('text-muted').css({
                fontSize: '10px',
                textTransform: 'uppercase',
                letterSpacing: '.4px'
            }).text(t.etiqueta).appendTo($tarjeta);
            $('<div>').css({
                fontSize: '18px',
                fontWeight: '600',
                color: t.color,
                lineHeight: '1.2'
            }).text(numeroLocal(t.valor, 0) + t.sufijo).appendTo($tarjeta);
        });
    }

    function _aplicarBundle(bundle) {
        if (bundle && bundle.meta && bundle.meta.desde && bundle.meta.hasta) {
            _periodoAplicado = bundle.meta;
            actualizarSubtitulosRango(bundle.meta);
            aplicarContextoTemporal(bundle.meta);
        }
        var mapa = {
            'chartdivprol': 'prod_leche',
            'chartdivnac': 'nacimientos',
            'chartdivtop': 'top_vacas',
            'chartdivpes': 'peso',
            'chartdivact': 'actividad'
        };
        Object.keys(mapa).forEach(function (chartId) {
            var key = mapa[chartId];
            var boxPadre = $('#' + chartId).closest('[id^="box_"]');
            if (boxPadre.length && boxPadre.is(':hidden')) return;
            if (bundle && bundle[key]) {
                var datos = bundle[key];
                if (chartId === 'chartdivprol') {
                    datos = prepararDatosLeche(datos);
                } else if (chartId === 'chartdivpes') {
                    datos = prepararDatosPeso(datos);
                } else if (chartId === 'chartdivnac' || chartId === 'chartdivact') {
                    datos = prepararDatosMensuales(datos);
                }
                _aplicarDatos(chartId, datos);
                _graficasListas[chartId] = true;
                if (chartId === 'chartdivact') {
                    if (estaVacio(bundle[key])) {
                        $('#actividad_totales').empty();
                    } else {
                        renderizarActividadTotales(bundle.actividad_totales);
                    }
                }
            }
        });
    }

    function _cargarBundle(desde, hasta) {
        var url = _URL_BUNDLE + '?desde=' + encodeURIComponent(desde) + '&hasta=' + encodeURIComponent(hasta);

        // Cache hit
        if (_graficasCache[url]) {
            _aplicarBundle(_graficasCache[url]);
            return;
        }

        // Abortar bundle anterior si sigue en vuelo
        if (_bundleXHR) { try { _bundleXHR.abort(); } catch (e) { } }

        _bundleXHR = $.ajax({
            url: url,
            type: 'GET',
            dataType: 'json',
            cache: true
        })
            .done(function (bundle) {
                _bundleXHR = null;
                _graficasCache[url] = bundle;
                _aplicarBundle(bundle);
            })
            .fail(function (x, status) {
                _bundleXHR = null;
                if (status === 'abort') return;
                console.error('[Bundle] Error HTTP ' + x.status);
                $('#analisis_productivo_estado').text('No se pudo consultar el análisis productivo.');
                ['chartdivprol', 'chartdivnac', 'chartdivtop', 'chartdivpes', 'chartdivact'].forEach(function (id) {
                    mostrarVacio(id, 'Error al cargar (' + x.status + ')');
                });
            });
    }

    function invalidarCacheConRango() {
        // Solo borrar las entradas del bundle; las estáticas no dependen del rango
        Object.keys(_graficasCache).forEach(function (k) {
            if (k.indexOf(_URL_BUNDLE) === 0) delete _graficasCache[k];
        });
        ['chartdivprol', 'chartdivnac', 'chartdivtop', 'chartdivpes', 'chartdivact'].forEach(function (id) {
            delete _graficasListas[id];
        });
    }

    function recargarGraficas() {
        // 1. Estáticas (solo la primera vez cada una)
        _cargarEstatica('chartdivlotes');
        _cargarEstatica('chartdivcat');

        // 2. Bundle con rango (1 solo request)
        _cargarBundle(rango_actual.desde, rango_actual.hasta);

        // 3. Señales productivas con el mismo rango
        cargarAnalisisProductivo(rango_actual.desde, rango_actual.hasta);
    }

    /* ============================================================
       CONFIGURACION DEL MODAL DE REPORTES
       ============================================================ */
    function aplicarConfiguracionReporte(tipo) {
        var activos = REPORTE_CONFIG[tipo] || [];
        var todos = ['sexo_hembra', 'sexo_macho', 'rango_id', 'rango_fecha', 'rango_lote', 'cod_bovs'];

        /* En Producción de Leche el código y el lote son excluyentes */
        $('#rango_id, #rango_lote').prop('disabled', false);
        if (tipo === 'rep_prod_leche') $('#hint_exclusivo').show();
        else $('#hint_exclusivo').hide();

        if (!tipo) {
            $('#params_container').hide();
            $('#params_empty').hide();
            $('#params_prompt').show();
            Object.values(PARAM_A_FILA).forEach(function (rowId) { $('#' + rowId).hide(); });
            return;
        }

        $('#params_prompt').hide();

        if (activos.length === 0) {
            $('#params_container').hide();
            $('#params_empty').show();
            Object.values(PARAM_A_FILA).forEach(function (rowId) { $('#' + rowId).hide(); });
            return;
        }

        $('#params_container').show();
        $('#params_empty').hide();

        todos.forEach(function (id) {
            var $lbl = $('label[data-param="' + id + '"]');
            if (activos.indexOf(id) !== -1) $lbl.show();
            else { $lbl.hide(); $('#' + id).prop('checked', false).val(0); }
        });

        Object.values(PARAM_A_FILA).forEach(function (rowId) { $('#' + rowId).hide(); });
    }

    /* ------------------------------------------------------------
       EXCLUSIVIDAD CÓDIGO / LOTE (solo Producción de Leche)
       El reporte se genera por UN código SOVCA o por UN lote:
       al marcar uno se desmarca e inhabilita el otro. Al desmarcarlo
       se vuelven a habilitar ambos.
       ------------------------------------------------------------ */
    function excluirCodigoLote(activo) {
        if (tipo_rep !== 'rep_prod_leche') return;

        if (activo === 'codigo') {
            $('#rango_lote').prop('checked', false).prop('disabled', true);
            $('#row_lotes').hide();
            $('#lote_unico').val('');
        } else if (activo === 'lote') {
            $('#rango_id').prop('checked', false).prop('disabled', true);
            $('#row_cod_rango').hide();
            $('#cod_bovs_unico').val('');
            ocultarAnimalSeleccionado();
        } else {
            $('#rango_id, #rango_lote').prop('disabled', false);
        }
    }

    function cargarLotes(tipo) {
        var action = '';
        if (tipo === 'rep_prod_leche') action = 'get_lote_prod_leche';
        else if (tipo === 'rep_cons_peso') action = 'get_lote_consecutivo_peso';
        else if (tipo === 'rep_ctl_animal' || tipo === 'rep_ctl_lote') action = 'get_lote_control_sanitario';
        else {
            $("#lote_unico").html('<option value=""></option>');
            return;
        }

        $.post("../../controllers/mlotes_controller", { action: action })
            .done(function (data) {
                $("#lote_unico").html(data);
            });
    }

    function validarBotonGenerar() {
        var puede = false;
        if (verificando_reporte) { $("#crear_reporte").prop('disabled', true); return; }
        if (!tipo_rep) { $("#crear_reporte").prop('disabled', true); return; }

        var tiene_fecha_completa = $("#rango_fecha").prop('checked') && $("#fecha_inicio").val() !== '' && $("#fecha_final").val() !== '';
        /* El código y el lote son valores ÚNICOS: no se comparan rangos */
        var tiene_rango_cod_completo = $("#rango_id").prop('checked') && $.trim($("#cod_bovs_unico").val()) !== '';
        var tiene_rango_lote_completo = $("#rango_lote").prop('checked') && $("#lote_unico").val() !== '';
        var tiene_sexo = $("#sexo_hembra").prop('checked') || $("#sexo_macho").prop('checked');
        var tiene_codigo_validado = $("#cod_bovs").prop('checked') && codigo_validado === true && $("#id_cod_bovs").val() !== '';

        switch (tipo_rep) {
            case 'rep_grupo_etario': puede = true; break;
            case 'rep_ctl_animal': puede = tiene_fecha_completa || tiene_rango_lote_completo || tiene_codigo_validado; break;
            case 'rep_ctl_lote': puede = tiene_fecha_completa || tiene_rango_lote_completo; break;
            case 'rep_nacimientos': puede = tiene_fecha_completa || tiene_codigo_validado; break;
            case 'rep_ser_animal': puede = tiene_sexo || tiene_codigo_validado; break;
            case 'rep_prod_leche': puede = tiene_fecha_completa || tiene_rango_cod_completo || tiene_rango_lote_completo; break;
            case 'rep_cons_peso': puede = tiene_fecha_completa || tiene_rango_lote_completo || tiene_codigo_validado; break;
            default: puede = false;
        }
        $("#crear_reporte").prop('disabled', !puede);
    }

    function resetGestorReportes() {
        $('#vista').val('').trigger('change');
        $("#rango_fecha, #rango_id, #rango_lote, #cod_bovs, #sexo_hembra, #sexo_macho, #nro_arete, #codigo_bovs")
            .prop('checked', false).val(0);
        $("#fecha_inicio, #fecha_final, #cod_bovs_unico, #id_cod_bovs").val('');
        $("#lote_unico").html('<option value=""></option>').val('');
        $("#ms_id_cod_bovs").text('').hide();
        $("#ms_id_cod_bovs_acep").text('').hide();
        tipo_rep = '';
        buscar_cod = 0;
        codigo_validado = false;
        $('#params_container').hide();
        $('#params_empty').hide();
        $('#params_prompt').show();
        Object.values(PARAM_A_FILA).forEach(function (rowId) { $('#' + rowId).hide(); });
        $("#crear_reporte").prop('disabled', true);
        vaciarSelectoresReporte();
    }

    /* ============================================================
       SELECTOR INTERACTIVO DE ANIMALES PARA LOS REPORTES
       Reutiliza js/servicio-selector.js (el mismo listado filtrable de
       Servicios, Pesaje, Control Sanitario…). El filtrado es LOCAL sobre
       el listado del fundo: se busca por nombre, código SOVCA o N° de arete.
       ============================================================ */
    var SELECTOR_REPORTE_CONFIG = {
        url: '../../controllers/manimales_controller',
        accion: 'listar_animales_reporte',
        rol: 'reporte',
        maxInicial: 100,
        maxFiltrado: 100,
        textoVacio: 'No hay animales registrados en este fundo.',
        textoResumen: function (ok) {
            return ok + (tipo_rep ? ' con datos' : ' animales');
        },
        /* El backend devuelve únicamente los animales con datos para el
           reporte elegido (y, si hay rango de fechas, dentro de ese rango). */
        params: function () {
            var con_fechas = $('#rango_fecha').prop('checked');
            return {
                reporte: tipo_rep || '',
                fecha_inicio: con_fechas ? parseFechaAISO($('#fecha_inicio').val()) : '',
                fecha_final: con_fechas ? parseFechaAISO($('#fecha_final').val()) : ''
            };
        }
    };

    function iniciarSelectorReporte(id, alElegir) {
        var $sel = $('#' + id);
        if ($sel.length === 0 || typeof $sel.bovsSelectorAnimal !== 'function') return;
        $sel.bovsSelectorAnimal($.extend({}, SELECTOR_REPORTE_CONFIG, { onElegir: alElegir }));
    }

    function vaciarSelectoresReporte() {
        $.each(['sel_rep_cod', 'sel_rep_unico'], function (i, id) {
            var $sel = $('#' + id);
            if ($sel.length && typeof $sel.bovsSelectorAnimal === 'function') {
                $sel.bovsSelectorAnimal('vaciar');
            }
        });
        ocultarAnimalSeleccionado();
    }

    /* Texto del estado vacío según el reporte (explica por qué no hay nada). */
    function textosSelectorReporte() {
        var mapa = {
            'rep_prod_leche': 'Ningún animal tiene producción de leche registrada',
            'rep_cons_peso': 'Ningún animal tiene pesajes registrados',
            'rep_ctl_animal': 'Ningún animal tiene controles sanitarios registrados',
            'rep_nacimientos': 'Ninguna hembra tiene partos registrados',
            'rep_ser_animal': 'Ningún animal tiene servicios registrados'
        };
        var txt = mapa[tipo_rep] || 'No hay animales registrados en este fundo';

        if ($('#rango_fecha').prop('checked')) {
            txt += ' para el rango de fechas indicado';
        }

        return txt + '.';
    }

    /* Vuelve a pedir el listado con el reporte y el rango de fechas vigentes.
       La selección se limpia: si cambian las condiciones, el animal anterior
       podría dejar de cumplirlas. */
    function recargarSelectorReporte() {
        var id = (tipo_rep === 'rep_prod_leche') ? 'sel_rep_cod' : 'sel_rep_unico';
        var $sel = $('#' + id);

        if (!$sel.length || typeof $sel.bovsSelectorAnimal !== 'function') {
            return;
        }

        /* Sin reporte elegido no hay requisitos que aplicar: solo se limpia */
        if (!tipo_rep) {
            $sel.bovsSelectorAnimal('vaciar');
            ocultarAnimalSeleccionado();
            return;
        }

        var inst = $sel.data('bovsSelectorAnimal');
        if (inst && inst.cfg) {
            inst.cfg.textoVacio = textosSelectorReporte();
        }

        $sel.bovsSelectorAnimal('vaciar');
        $sel.bovsSelectorAnimal('recargar');

        $("#cod_bovs_unico, #id_cod_bovs").val('');
        $("#codigo_bovs").prop('checked', false);
        codigo_validado = false;
        ocultarAnimalSeleccionado();
        validarBotonGenerar();
    }

    /* Franja visible con el animal elegido */
    function mostrarAnimalSeleccionado(fila) {
        if (!fila) {
            ocultarAnimalSeleccionado();
            return;
        }

        var $box = $('#rep_animal_sel');

        $box.find('[data-sel="codigo"]').text(fila.codigo || '');
        $box.find('[data-sel="nombre"]').text(fila.nombre ? '· ' + fila.nombre : '');
        $box.find('[data-sel="arete"]').text(fila.nro_arete ? '· Arete ' + fila.nro_arete : '');
        $box.find('[data-sel="datos"]').text(fila.etiqueta || '');
        $box.show();
    }

    function ocultarAnimalSeleccionado() {
        $('#rep_animal_sel').hide();
        $('#rep_animal_sel [data-sel]').text('');
    }

    /* ============================================================
       INIT
       ============================================================ */
    $(document).ready(function () {

        /* Reporte por UN código SOVCA (Producción de Leche) */
        iniciarSelectorReporte('sel_rep_cod', function (fila) {
            $("#cod_bovs_unico").val(fila.codigo).trigger('input');
            $('#sel_rep_cod [data-sel="resumen"]').text('Seleccionado: ' + fila.codigo);
            mostrarAnimalSeleccionado(fila);
            validarBotonGenerar();
        });

        /* Reporte por código/Nro de arete (Servicios, Control Sanitario,
           Nacimientos): el código viene del listado del fundo, así que ya
           está verificado y se habilita Generar sin el paso manual. */
        iniciarSelectorReporte('sel_rep_unico', function (fila) {
            $("#nro_arete").prop('checked', false);
            $("#codigo_bovs").prop('checked', true);
            buscar_cod = 1;
            $("#id_cod_bovs").val(fila.codigo).trigger('input');
            codigo_validado = true;
            $("#ms_id_cod_bovs").text('').hide();
            $("#ms_id_cod_bovs_acep").text('Animal seleccionado').show();
            setTimeout(function () { $("#ms_id_cod_bovs_acep").text('').hide(); }, 2500);
            $('#sel_rep_unico [data-sel="resumen"]').text('Seleccionado: ' + fila.codigo);
            mostrarAnimalSeleccionado(fila);
            validarBotonGenerar();
        });
        $.post("../../controllers/mreportes_controller", { action: "search_datos_animales" })
            .done(function (data) {
                var p = $.parseJSON(data);
                num_animales_activos = parseInt(p.total_animales) || 0;
                num_gestantes_activas = parseInt(p.nro_gestantes) || 0;
                num_servidas_activas = parseInt(p.nro_servidas) || 0;
                num_productoras_leche_activas = parseInt(p.nro_prodleche) || 0;
                $("#animales_activos").text(num_animales_activos);
                $("#total_gestantes").text(num_gestantes_activas);
                $("#total_servidas").text(num_servidas_activas);
                $("#prod_leche").text(num_productoras_leche_activas);
                $("#prod_carne").text(parseInt(p.nro_reg_prodcarne) || 0);
            }, "json");

        $.get("../../data_json/data_dashboard_modulos.php", function (data) {
            var m;
            try { m = JSON.parse(data); } catch (e) { m = {}; }
            aplicarVisibilidadModulos(m);
        }).fail(function () {
            console.warn('No se pudo cargar data_dashboard_modulos.php');
        });

        resetGestorReportes();
    });

    function aplicarVisibilidadModulos(m) {
        if (!m.lotes) $('#box_lotes').hide();
        if (!m.categorias) $('#box_categorias').hide();
        if (!m.lotes && !m.categorias) {
            $('#section_estado_header').hide();
            $('#section_estado_body').hide();
        }
        if (!m.leche) {
            $('#box_leche').hide();
            $('#box_top_vacas').hide();
        }
        if (!m.peso) $('#box_peso').hide();
        if (!m.nacimientos) $('#box_nacimientos').hide();
        /* Actividad también muestra litros y partos: no ocultarla si el fundo
           solo tiene leche o nacimientos habilitados. */
        if (!m.servicios && !m.nacimientos && !m.controles && !m.leche) $('#box_actividad').hide();

        if (!m.leche && !m.peso && !m.nacimientos && !m.servicios && !m.controles) {
            $('#section_evolucion_header').hide();
            $('#section_evolucion_filtro').hide();
        }
    }

    /* ============================================================
       FILTRO DE GRAFICAS
       ============================================================ */
    var _recargarGraficasDebounced = debounce(recargarGraficas, 350);

    $(document).on('click', '.quick-range', function () {
        var tipo = $(this).data('range');
        if (tipo === 'personalizado') {
            $("#custom_range").show();
            $("#quick_ranges .quick-range").removeClass('active');
            $(this).addClass('active');
            return;
        }
        $("#custom_range").hide();
        $("#quick_ranges .quick-range").removeClass('active');
        $(this).addClass('active');
        aplicarRango(tipo);
    });

    function aplicarRango(tipo) {
        var r = calcularRango(tipo);
        rango_actual.desde = r.desde;
        rango_actual.hasta = r.hasta;
        var etiquetas = {
            'hoy': 'hoy', 'ayer': 'ayer', 'semana': 'esta semana',
            'mes': 'este mes', 'mes_pasado': 'mes pasado', 'anio': 'este año'
        };
        rango_actual.etiqueta = etiquetas[tipo] || (r.desde + ' a ' + r.hasta);
        _periodoAplicado = null;
        $("#range_label_txt").text(rango_actual.etiqueta);
        $("#lbl_rango_prod").text('- ' + rango_actual.etiqueta + ' · ' + textoRangoCorto());
        $("#lbl_rango_nac").text('- ' + rango_actual.etiqueta + ' · ' + textoRangoCorto());
        actualizarSubtitulosRango();
        invalidarCacheConRango();
        _recargarGraficasDebounced();
    }

    $('#filtro_desde, #filtro_hasta').datepicker({
        format: 'yyyy-mm-dd',
        endDate: '+0d',
        todayHighlight: true,
        autoclose: true,
        language: 'es',
        container: 'body'
    });

    $("#aplicar_rango").click(function () {
        var d = parseFechaAISO($("#filtro_desde").val());
        var h = parseFechaAISO($("#filtro_hasta").val());
        if (!d || !h) {
            $.alert({
                title: 'Debe completar ambas fechas',
                confirmButton: 'OK',
                confirmButtonClass: 'btn-warning'
            });
            return;
        }
        rango_actual.desde = d;
        rango_actual.hasta = h;
        rango_actual.etiqueta = d + ' a ' + h;
        _periodoAplicado = null;
        $("#range_label_txt").text(rango_actual.etiqueta);
        $("#lbl_rango_prod").text('- ' + rango_actual.etiqueta + ' · ' + textoRangoCorto());
        $("#lbl_rango_nac").text('- ' + rango_actual.etiqueta + ' · ' + textoRangoCorto());
        actualizarSubtitulosRango();
        invalidarCacheConRango();
        _recargarGraficasDebounced();
    });

    /* ============================================================
       INICIALIZACION DE GRAFICAS
       ============================================================ */
    am4core.ready(function () {
        am4core.useTheme(am4themes_animated);

        /* ---- LECHE ---- */
        chartLeche = am4core.create("chartdivprol", am4charts.XYChart);
        var catL = chartLeche.xAxes.push(new am4charts.CategoryAxis());
        catL.dataFields.category = "fecha_produccion";
        catL.renderer.minGridDistance = 26;
        catL.renderer.labels.template.fontSize = 10;
        catL.renderer.labels.template.adapter.add("textOutput", function (text) {
            return _contextoTemporal.granularidad === 'mes' ? etiquetaMesEje(text) : etiquetaDiaEje(text);
        });

        var valL = chartLeche.yAxes.push(new am4charts.ValueAxis());
        valL.title.text = "Litros / dia";

        var serL = chartLeche.series.push(new am4charts.LineSeries());
        serL.dataFields.valueY = "total_leche";
        serL.dataFields.categoryX = "fecha_produccion";
        serL.strokeWidth = 2;
        serL.stroke = am4core.color("#22B34E");
        serL.fill = am4core.color("#22B34E");
        serL.fillOpacity = 0.15;
        serL.adapter.add("tooltipText", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            var periodo = d.periodo_txt || d.fecha_produccion;
            if (d.es_promedio_mensual) {
                return periodo + ': ' + d.total_leche + ' L/día promedio (' + d.dias + ' días)';
            }
            return periodo + ': ' + d.total_leche + ' L';
        });
        var bL = serL.bullets.push(new am4charts.CircleBullet());
        bL.circle.radius = 3;
        bL.circle.fill = am4core.color("#22B34E");
        chartLeche.cursor = new am4charts.XYCursor();
        _seriesDesplazador['chartdivprol'] = serL;

        /* ---- ESTADO DE NACIMIENTOS ---- */
        chartNac = am4core.create("chartdivnac", am4charts.XYChart);
        chartNac.legend = new am4charts.Legend();
        chartNac.legend.position = "bottom";
        chartNac.legend.labels.template.fontSize = 11;

        var catNac = chartNac.xAxes.push(new am4charts.CategoryAxis());
        catNac.dataFields.category = "mes";
        catNac.renderer.minGridDistance = 26;
        catNac.renderer.labels.template.fontSize = 10;
        catNac.renderer.labels.template.adapter.add("textOutput", function (text) {
            return etiquetaMesEje(text);
        });

        var valNac = chartNac.yAxes.push(new am4charts.ValueAxis());
        valNac.title.text = "Nacimientos";
        valNac.stacked = true;
        valNac.renderer.minGridDistance = 20;

        var serFichados = chartNac.series.push(new am4charts.ColumnSeries());
        serFichados.dataFields.valueY = "fichados";
        serFichados.dataFields.categoryX = "mes";
        serFichados.name = "Fichados";
        serFichados.stacked = true;
        serFichados.columns.template.fill = am4core.color("#22B34E");
        serFichados.columns.template.stroke = am4core.color("#1A8C3D");
        serFichados.columns.template.strokeWidth = 1;
        serFichados.adapter.add("tooltipText", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            return (d.periodo_txt || d.mes) + ' — Fichados: ' + d.fichados;
        });

        var serSinFichar = chartNac.series.push(new am4charts.ColumnSeries());
        serSinFichar.dataFields.valueY = "sin_fichar";
        serSinFichar.dataFields.categoryX = "mes";
        serSinFichar.name = "Sin fichar";
        serSinFichar.stacked = true;
        serSinFichar.columns.template.fill = am4core.color("#F39C12");
        serSinFichar.columns.template.stroke = am4core.color("#C87F0A");
        serSinFichar.columns.template.strokeWidth = 1;
        serSinFichar.adapter.add("tooltipText", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            return (d.periodo_txt || d.mes) + ' — Sin fichar: ' + d.sin_fichar;
        });

        var serDesinc = chartNac.series.push(new am4charts.ColumnSeries());
        serDesinc.dataFields.valueY = "desincorporados";
        serDesinc.dataFields.categoryX = "mes";
        serDesinc.name = "Desincorporados";
        serDesinc.stacked = true;
        serDesinc.columns.template.fill = am4core.color("#E91E63");
        serDesinc.columns.template.stroke = am4core.color("#AD1457");
        serDesinc.columns.template.strokeWidth = 1;
        serDesinc.adapter.add("tooltipText", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            return (d.periodo_txt || d.mes) + ' — Desincorporados: ' + d.desincorporados;
        });

        chartNac.cursor = new am4charts.XYCursor();
        _seriesDesplazador['chartdivnac'] = serFichados;

        /* ---- TOP VACAS ---- */
        chartTop = am4core.create("chartdivtop", am4charts.XYChart);
        chartTop.padding(0, 0, 0, 0);
        chartTop.tooltip.paddingTop = 8;
        chartTop.tooltip.paddingBottom = 8;
        chartTop.tooltip.paddingLeft = 12;
        chartTop.tooltip.paddingRight = 12;

        var catT = chartTop.yAxes.push(new am4charts.CategoryAxis());
        catT.dataFields.category = "nombre";
        catT.renderer.inversed = true;
        catT.renderer.labels.template.fontSize = 10;
        catT.renderer.grid.template.location = 0;
        catT.renderer.labels.template.truncate = true;
        catT.renderer.labels.template.maxWidth = 120;
        catT.renderer.labels.template.wrap = false;

        var valT = chartTop.xAxes.push(new am4charts.ValueAxis());
        valT.title.text = "Litros acumulados (L)";
        valT.title.fontSize = 11;
        valT.renderer.labels.template.fontSize = 10;
        valT.numberFormatter.numberFormat = "#,###.##";

        var serT = chartTop.series.push(new am4charts.ColumnSeries());
        serT.dataFields.valueX = "total";
        serT.dataFields.categoryY = "nombre";
        serT.tooltipText = "";
        serT.columns.template.fill = am4core.color("#FFD24A");
        serT.columns.template.stroke = am4core.color("#F39C12");
        serT.columns.template.strokeWidth = 1;

        /* Tooltip con la MEDICIÓN completa: qué se suma, sobre qué fechas y
           cuántos días/ordeños hay detrás de cada barra.
           ⚠️ Se usa tooltipHTML: tooltipText ESCAPA el HTML (se verían las
           etiquetas) y además interpreta [texto] como negrita. */
        serT.columns.template.adapter.add("tooltipHTML", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            var nombre = (d.nombre && d.nombre !== '') ? d.nombre : 'Sin nombre';

            function esc(v) {
                return String(v === undefined || v === null ? '' : v)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            }

            function num(v, dec) {
                var n = (v === undefined || v === null || v === '') ? 0 : Number(v);
                if (isNaN(n)) n = 0;
                try {
                    return n.toLocaleString('es-VE', {
                        minimumFractionDigits: (dec === undefined ? 2 : dec),
                        maximumFractionDigits: (dec === undefined ? 2 : dec)
                    });
                } catch (e) { return n.toFixed(dec === undefined ? 2 : dec); }
            }

            var lineas = [];
            lineas.push('<b>' + esc(nombre) + '</b>');

            var ident = [];
            if (d.codigo) ident.push(esc(d.codigo));
            if (d.arete) ident.push('Arete ' + esc(d.arete));
            if (ident.length) {
                lineas.push('<span style="color:#8B97A5">' + ident.join(' · ') + '</span>');
            }

            lineas.push('<span style="color:#1A8C3D"><b>Acumulado: ' + num(d.total) + ' L</b></span>');

            if (d.dias) {
                lineas.push('Promedio: ' + num(d.promedio) + ' L/día · ' + d.dias +
                    (parseInt(d.dias, 10) === 1 ? ' día' : ' días'));
            }
            if (d.porcentaje) {
                lineas.push(num(d.porcentaje, 1) + ' % del total del fundo');
            }

            lineas.push('<span style="color:#8B97A5">Período: ' +
                esc(textoRangoCorto(_periodoAplicado)) + '</span>');

            return lineas.join('<br>');
        });

        /* ---- PESO ---- */
        chartPeso = am4core.create("chartdivpes", am4charts.XYChart);
        var catP = chartPeso.xAxes.push(new am4charts.CategoryAxis());
        catP.dataFields.category = "fecha_pesaje";
        catP.renderer.minGridDistance = 26;
        catP.renderer.labels.template.fontSize = 10;
        catP.renderer.labels.template.adapter.add("textOutput", function (text) {
            return _contextoTemporal.granularidad === 'mes' ? etiquetaMesEje(text) : etiquetaDiaEje(text);
        });

        var valP = chartPeso.yAxes.push(new am4charts.ValueAxis());
        valP.title.text = "Kg (suma diaria)";

        var serP = chartPeso.series.push(new am4charts.ColumnSeries());
        serP.dataFields.valueY = "total_peso";
        serP.dataFields.categoryX = "fecha_pesaje";
        serP.columns.template.fill = am4core.color("#4A7C59");
        serP.columns.template.stroke = am4core.color("#22B34E");
        serP.adapter.add("tooltipText", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            var periodo = d.periodo_txt || d.fecha_pesaje;
            if (d.es_promedio_mensual) {
                return periodo + ': ' + d.total_peso + ' Kg/día promedio (' + d.dias + ' días)';
            }
            return periodo + ': ' + d.total_peso + ' Kg';
        });
        chartPeso.cursor = new am4charts.XYCursor();
        _seriesDesplazador['chartdivpes'] = serP;

        /* ---- ACTIVIDAD ---- */
        chartAct = am4core.create("chartdivact", am4charts.XYChart);
        var catA = chartAct.xAxes.push(new am4charts.CategoryAxis());
        catA.dataFields.category = "mes";
        catA.renderer.minGridDistance = 26;
        catA.renderer.labels.template.fontSize = 10;
        catA.renderer.labels.template.adapter.add("textOutput", function (text) {
            return etiquetaMesEje(text);
        });

        var valA = chartAct.yAxes.push(new am4charts.ValueAxis());
        valA.title.text = "Cantidad";

        /* Eje derecho para los litros: son una magnitud distinta a los conteos
           y compartir escala aplastaría las columnas de eventos. */
        var valLitros = chartAct.yAxes.push(new am4charts.ValueAxis());
        valLitros.title.text = "Litros";
        valLitros.renderer.opposite = true;
        valLitros.min = 0;

        var sPartos = chartAct.series.push(new am4charts.ColumnSeries());
        sPartos.dataFields.valueY = "partos";
        sPartos.dataFields.categoryX = "mes";
        sPartos.name = "Partos";
        sPartos.columns.template.fill = am4core.color("#8E44AD");
        sPartos.columns.template.tooltipText = "{periodo_txt} · Partos: {partos}";

        var sServ = chartAct.series.push(new am4charts.ColumnSeries());
        sServ.dataFields.valueY = "servicios";
        sServ.dataFields.categoryX = "mes";
        sServ.name = "Servicios";
        sServ.columns.template.fill = am4core.color("#2196F3");
        sServ.columns.template.tooltipText = "{periodo_txt} · Servicios: {servicios}";
        _seriesDesplazador['chartdivact'] = sServ;

        var sNac = chartAct.series.push(new am4charts.ColumnSeries());
        sNac.dataFields.valueY = "nacimientos";
        sNac.dataFields.categoryX = "mes";
        sNac.name = "Nacimientos";
        sNac.columns.template.fill = am4core.color("#22B34E");
        sNac.columns.template.tooltipText = "{periodo_txt} · Nacimientos: {nacimientos}";

        var sCtl = chartAct.series.push(new am4charts.ColumnSeries());
        sCtl.dataFields.valueY = "controles";
        sCtl.dataFields.categoryX = "mes";
        sCtl.name = "Controles sanitarios";
        sCtl.columns.template.fill = am4core.color("#F39C12");
        sCtl.columns.template.tooltipText = "{periodo_txt} · Controles: {controles}";

        var sLitros = chartAct.series.push(new am4charts.LineSeries());
        sLitros.dataFields.valueY = "litros";
        sLitros.dataFields.categoryX = "mes";
        sLitros.name = "Litros producidos";
        sLitros.yAxis = valLitros;
        sLitros.stroke = am4core.color("#1F4E79");
        sLitros.strokeWidth = 2.5;
        sLitros.tooltipText = "{periodo_txt} · Litros: {litros}";
        var bulletLitros = sLitros.bullets.push(new am4charts.CircleBullet());
        bulletLitros.circle.radius = 3;
        bulletLitros.circle.fill = am4core.color("#1F4E79");
        bulletLitros.circle.stroke = am4core.color("#FFFFFF");
        bulletLitros.circle.strokeWidth = 1.5;

        chartAct.legend = new am4charts.Legend();
        chartAct.legend.position = "bottom";
        chartAct.legend.labels.template.fontSize = 9;
        chartAct.legend.valueLabels.template.disabled = true;
        chartAct.cursor = new am4charts.XYCursor();

        /* ---- LOTES ---- */
        chartLotes = am4core.create("chartdivlotes", am4charts.XYChart);
        var catLo = chartLotes.xAxes.push(new am4charts.CategoryAxis());
        catLo.dataFields.category = "nombre";
        catLo.renderer.labels.template.fontSize = 10;
        catLo.renderer.labels.template.rotation = 270;
        catLo.renderer.labels.template.horizontalCenter = "right";
        catLo.renderer.labels.template.verticalCenter = "middle";
        catLo.renderer.minGridDistance = 20;

        var valLo = chartLotes.yAxes.push(new am4charts.ValueAxis());
        valLo.title.text = "Animales";

        var serLo = chartLotes.series.push(new am4charts.ColumnSeries());
        serLo.dataFields.valueY = "total";
        serLo.dataFields.categoryX = "nombre";
        serLo.columns.template.fill = am4core.color("#22B34E");
        serLo.columns.template.stroke = am4core.color("#1A8C3D");
        serLo.adapter.add("tooltipText", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            return d.nombre + ': ' + d.total + ' animales';
        });
        chartLotes.cursor = new am4charts.XYCursor();

        /* ---- CATEGORIAS ---- */
        chartCat = am4core.create("chartdivcat", am4charts.PieChart);
        chartCat.innerRadius = am4core.percent(45);

        var pieC = chartCat.series.push(new am4charts.PieSeries());
        pieC.dataFields.value = "total";
        pieC.dataFields.category = "nombre";
        pieC.labels.template.disabled = true;
        pieC.ticks.template.disabled = true;
        pieC.adapter.add("tooltipText", function (text, target) {
            if (!target.dataItem || !target.dataItem.dataContext) return text;
            var d = target.dataItem.dataContext;
            return d.nombre + ': ' + d.total + ' animales';
        });
        pieC.colors.list = [
            am4core.color("#22B34E"), am4core.color("#4A7C59"), am4core.color("#FFD24A"),
            am4core.color("#F39C12"), am4core.color("#E91E63"), am4core.color("#9C27B0"),
            am4core.color("#2196F3"), am4core.color("#00BCD4"), am4core.color("#8BC34A"),
            am4core.color("#795548"), am4core.color("#607D8B"), am4core.color("#CDDC39")
        ];

        chartCat.legend = new am4charts.Legend();
        chartCat.legend.position = "bottom";
        chartCat.legend.labels.template.fontSize = 10;
        chartCat.legend.valueLabels.template.fontSize = 10;
        chartCat.legend.itemContainers.template.paddingTop = 2;
        chartCat.legend.itemContainers.template.paddingBottom = 2;
        chartCat.legend.itemContainers.template.maxWidth = 180;
        chartCat.legend.contentAlign = "center";

        /* ── Registro central para el motor de carga ── */
        registrarChart('chartdivlotes', chartLotes);
        registrarChart('chartdivcat', chartCat);
        registrarChart('chartdivprol', chartLeche);
        registrarChart('chartdivnac', chartNac);
        registrarChart('chartdivtop', chartTop);
        registrarChart('chartdivpes', chartPeso);
        registrarChart('chartdivact', chartAct);

        actualizarSubtitulosRango();
        recargarGraficas();
    });

    /* ============================================================
       KPIs → REPORTES RAPIDOS
       ============================================================ */
    $(document).on('click', '.kpi-card', function (e) {
        if ($(e.target).is('a')) return;
        var target = $(this).data('target');
        if (target) $("#" + target).trigger('click');
    });

    function abrirReporte(titulo, url, cantidad) {
        if (cantidad < 1) {
            $.alert({
                title: 'Sin datos disponibles',
                content: 'No existen registros para generar este reporte.',
                confirmButton: 'Entendido',
                confirmButtonClass: 'btn-success',
                closeIcon: true,
                icon: 'fa fa-info-circle',
                type: 'blue'
            });
            return;
        }
        $.confirm({
            title: 'Generar ' + titulo + '?',
            content: false,
            confirmButton: 'Si',
            cancelButton: 'No',
            confirmButtonClass: 'btn-success',
            cancelButtonClass: 'btn-default',
            confirm: function () {
                window.open(url, '',
                    "titlebars=0, toolbar=0,scrollbars=0,location=0,statusbar=0,menubar=0,resizable=0,width=450,height=550,top=150,left=500");
            }
        });
    }

    $("#animales_act").click(function (e) {
        e.preventDefault(); e.stopPropagation();
        abrirReporte('Reporte de Animales Activos', "../../Reportes/reportes/bovs/rla.php?", num_animales_activos);
    });
    $("#animales_gestantes_act").click(function (e) {
        e.preventDefault(); e.stopPropagation();
        abrirReporte('Reporte de Hembras Gestantes', "../../Reportes/reportes/bovs/rlga.php?", num_gestantes_activas);
    });
    $("#animales_servidas_act").click(function (e) {
        e.preventDefault(); e.stopPropagation();
        abrirReporte('Reporte de Hembras Servidas', "../../Reportes/reportes/bovs/rlsa.php?", num_servidas_activas);
    });
    $("#animales_prodleche_act").click(function (e) {
        e.preventDefault(); e.stopPropagation();
        abrirReporte('Reporte de Productoras de Leche', "../../Reportes/reportes/bovs/rlpa.php?", num_productoras_leche_activas);
    });

    /* ============================================================
       MODAL DE REPORTES
       ============================================================ */
    $("#btn_gestor_reportes").click(function () {
        resetGestorReportes();
        $('#modal3').appendTo('body');
        $('#modal3').modal({ backdrop: true, keyboard: true, show: true });
    });

    $("#cancelar").click(function () {
        resetGestorReportes();
        $('#modal3').modal('hide');
    });

    $("#vista").change(function () {
        tipo_rep = $("#vista").val();
        codigo_validado = false;

        $("#rango_fecha, #rango_id, #rango_lote, #cod_bovs, #sexo_hembra, #sexo_macho, #nro_arete, #codigo_bovs")
            .prop('checked', false).val(0);
        $("#fecha_inicio, #fecha_final, #cod_bovs_unico, #id_cod_bovs").val('');
        $("#lote_unico").val('');
        $("#ms_id_cod_bovs").text('').hide();
        $("#ms_id_cod_bovs_acep").text('').hide();

        vaciarSelectoresReporte();
        aplicarConfiguracionReporte(tipo_rep);
        cargarLotes(tipo_rep);
        recargarSelectorReporte();
        validarBotonGenerar();
    });

    /* Cambiar el animal elegido sin cerrar el gestor */
    $("#rep_animal_quitar").click(function () {
        $("#cod_bovs_unico, #id_cod_bovs").val('');
        $("#codigo_bovs").prop('checked', false);
        codigo_validado = false;
        buscar_cod = 0;
        vaciarSelectoresReporte();

        var $foco = (tipo_rep === 'rep_prod_leche')
            ? $('#sel_rep_cod .sel-animal__filtro')
            : $('#sel_rep_unico .sel-animal__filtro');

        setTimeout(function () { $foco.focus(); }, 50);
        validarBotonGenerar();
    });

    $("#rango_fecha").click(function () {
        if ($(this).prop('checked')) $('#row_fechas').show();
        else { $('#row_fechas').hide(); $("#fecha_inicio, #fecha_final").val(''); }

        /* El catálogo solo ofrece animales con datos en el rango indicado */
        recargarSelectorReporte();
        validarBotonGenerar();
    });

    $("#rango_id").click(function () {
        if ($(this).prop('checked')) {
            /* Producción de Leche: un código O un lote */
            excluirCodigoLote('codigo');

            $('#row_cod_rango').show();
            setTimeout(function () { $('#sel_rep_cod .sel-animal__filtro').focus(); }, 50);
        } else {
            excluirCodigoLote('');
            $('#row_cod_rango').hide();
            $("#cod_bovs_unico").val('');
            vaciarSelectoresReporte();
        }
        validarBotonGenerar();
    });

    $("#rango_lote").click(function () {
        if ($(this).prop('checked')) {
            excluirCodigoLote('lote');
            $('#row_lotes').show();
        } else {
            excluirCodigoLote('');
            $('#row_lotes').hide();
            $("#lote_unico").val('');
        }
        validarBotonGenerar();
    });

    $("#cod_bovs").click(function () {
        if ($(this).prop('checked')) {
            $('#row_cod_unico').show();
            setTimeout(function () { $('#sel_rep_unico .sel-animal__filtro').focus(); }, 50);
        } else {
            $('#row_cod_unico').hide();
            $("#id_cod_bovs").val('').trigger('input');
            codigo_validado = false;
            $("#nro_arete, #codigo_bovs").prop('checked', false);
            buscar_cod = 0;
            vaciarSelectoresReporte();
        }
        validarBotonGenerar();
    });

    $("#nro_arete").click(function () {
        if ($(this).prop('checked')) {
            $("#codigo_bovs").prop('checked', false);
            buscar_cod = 2;
            $("#id_cod_bovs").val('').trigger('input');
            $("#id_cod_bovs").attr('placeholder', 'Nro Arete');
        } else {
            buscar_cod = 0;
            codigo_validado = false;
            $("#id_cod_bovs").val('').trigger('input');
        }
        validarBotonGenerar();
    });

    $("#codigo_bovs").click(function () {
        if ($(this).prop('checked')) {
            $("#nro_arete").prop('checked', false);
            buscar_cod = 1;
            $("#id_cod_bovs").val(SOVCA_PREFIJO).trigger('input');
            $("#id_cod_bovs").attr('placeholder', 'Código SOVCA');
            setTimeout(function () {
                var $inp = $("#id_cod_bovs");
                $inp.focus();
                if ($inp[0] && $inp[0].setSelectionRange) {
                    var len = $inp.val().length;
                    $inp[0].setSelectionRange(len, len);
                }
            }, 50);
        } else {
            buscar_cod = 0;
            codigo_validado = false;
            $("#id_cod_bovs").val('').trigger('input');
        }
        validarBotonGenerar();
    });

    $("#sexo_hembra").click(function () {
        if ($(this).prop('checked')) $("#sexo_macho").prop('checked', false);
        validarBotonGenerar();
    });
    $("#sexo_macho").click(function () {
        if ($(this).prop('checked')) $("#sexo_hembra").prop('checked', false);
        validarBotonGenerar();
    });

    $("#cod_bovs_unico").on('input', validarBotonGenerar);
    $("#lote_unico").on('change', validarBotonGenerar);

    $("#id_cod_bovs").on('input', function () {
        codigo_validado = false;
        validarBotonGenerar();
    });

    $('#fecha_inicio, #fecha_final').datepicker({
        format: 'yyyy-mm-dd',
        endDate: '+0d',
        todayHighlight: true,
        autoclose: true,
        language: 'es',
        container: 'body'
    }).on('changeDate', function () {
        recargarSelectorReporte();
        validarBotonGenerar();
    });

    $("#crear_reporte").click(function () {
        if (verificando_reporte) return;

        var parametros = "";
        var fecha_inicio = parseFechaAISO($("#fecha_inicio").val()),
            fecha_final = parseFechaAISO($("#fecha_final").val());
        var cod_bovs_unico = $.trim($("#cod_bovs_unico").val());
        var lote_unico = $("#lote_unico").val();
        var codigo_bovs = $("#id_cod_bovs").val();
        var tipo = 0, genera = false, mensaje = 0;

        switch (tipo_rep) {
            case 'rep_prod_leche':
                if ($("#rango_fecha").prop('checked')) {
                    if (fecha_inicio && fecha_final) {
                        parametros += (parametros ? '&' : '') + 'fecha_inicio=' + fecha_inicio + '&fecha_final=' + fecha_final;
                        genera = true; tipo = 1;
                    } else mensaje = 1;
                }
                /* Código ÚNICO: se envía el mismo valor en los dos extremos
                   para que el reporte filtre exactamente ese animal. */
                if ($("#rango_id").prop('checked')) {
                    if (cod_bovs_unico) {
                        parametros += (parametros ? '&' : '') + 'cod_bovs_inicio=' + encodeURIComponent(cod_bovs_unico) + '&cod_bovs_final=' + encodeURIComponent(cod_bovs_unico);
                        genera = true; tipo = 1;
                    } else mensaje = 2;
                }
                if ($("#rango_lote").prop('checked')) {
                    if (lote_unico) {
                        parametros += (parametros ? '&' : '') + 'lote_inicio=' + lote_unico + '&lote_final=' + lote_unico;
                        genera = true; tipo = 1;
                    } else mensaje = 3;
                }
                break;
            case 'rep_ser_animal':
                if ($("#sexo_hembra").prop('checked')) {
                    parametros += (parametros ? '&' : '') + 'filtrarXsexo=1';
                    genera = true; tipo = 2;
                } else if ($("#sexo_macho").prop('checked')) {
                    parametros += (parametros ? '&' : '') + 'filtrarXsexo=2';
                    genera = true; tipo = 2;
                }
                if (buscar_cod > 0 && codigo_bovs && codigo_validado) {
                    parametros += (parametros ? '&' : '') + 'cod_bovs=' + codigo_bovs + '&codigo_erete=' + buscar_cod;
                    genera = true; tipo = 2;
                }
                if (!genera) mensaje = 4;
                break;
            case 'rep_ctl_animal':
                if ($("#rango_fecha").prop('checked') && fecha_inicio && fecha_final) {
                    parametros += (parametros ? '&' : '') + 'fecha_inicio=' + fecha_inicio + '&fecha_final=' + fecha_final;
                    genera = true; tipo = 3;
                }
                if ($("#rango_lote").prop('checked') && lote_unico) {
                    parametros += (parametros ? '&' : '') + 'lote_inicio=' + lote_unico + '&lote_final=' + lote_unico;
                    genera = true; tipo = 3;
                }
                if (buscar_cod > 0 && codigo_bovs && codigo_validado) {
                    parametros += (parametros ? '&' : '') + 'cod_bovs=' + codigo_bovs + '&codigo_erete=' + buscar_cod;
                    genera = true; tipo = 3;
                }
                if (!genera) mensaje = 1;
                break;
            case 'rep_ctl_lote':
                if ($("#rango_fecha").prop('checked') && fecha_inicio && fecha_final) {
                    parametros += (parametros ? '&' : '') + 'fecha_inicio=' + fecha_inicio + '&fecha_final=' + fecha_final;
                    genera = true; tipo = 3;
                }
                if ($("#rango_lote").prop('checked') && lote_unico) {
                    parametros += (parametros ? '&' : '') + 'lote_inicio=' + lote_unico + '&lote_final=' + lote_unico;
                    genera = true; tipo = 3;
                }
                parametros += (parametros ? '&' : '') + 'modo=lote';
                if (!genera) mensaje = 1;
                break;
            case 'rep_nacimientos':
                if ($("#rango_fecha").prop('checked') && fecha_inicio && fecha_final) {
                    parametros += (parametros ? '&' : '') + 'fecha_inicio=' + fecha_inicio + '&fecha_final=' + fecha_final;
                    genera = true; tipo = 6;
                }
                if (buscar_cod > 0 && codigo_bovs && codigo_validado) {
                    parametros += (parametros ? '&' : '') + 'cod_bovs=' + codigo_bovs + '&codigo_erete=' + buscar_cod;
                    genera = true; tipo = 6;
                }
                if (!genera) mensaje = 1;
                break;
            case 'rep_grupo_etario':
                genera = true; tipo = 4; break;
            case 'rep_cons_peso':
                if ($("#rango_fecha").prop('checked')) {
                    if (fecha_inicio && fecha_final) {
                        parametros += (parametros ? '&' : '') + 'fecha_inicio=' + fecha_inicio + '&fecha_final=' + fecha_final;
                        genera = true; tipo = 5;
                    } else mensaje = 1;
                }
                if ($("#rango_lote").prop('checked')) {
                    if (lote_unico) {
                        parametros += (parametros ? '&' : '') + 'lote_inicio=' + lote_unico + '&lote_final=' + lote_unico;
                        genera = true; tipo = 5;
                    } else mensaje = 3;
                }
                /* Un solo animal: el reporte acepta codigo_bovs/cod_bovs */
                if (buscar_cod > 0 && codigo_bovs && codigo_validado) {
                    parametros += (parametros ? '&' : '') + 'cod_bovs=' + codigo_bovs + '&codigo_erete=' + buscar_cod;
                    genera = true; tipo = 5;
                }
                break;
            default: mensaje = 40;
        }

        if (mensaje > 0) {
            var msg = {
                1: 'Debe seleccionar todos los parametros',
                2: 'Debe indicar el código SOVCA del animal',
                3: 'Debe seleccionar el lote',
                4: 'Debe seleccionar sexo o codigo',
                40: 'Debe seleccionar al menos un filtro'
            };
            $.alert({
                title: 'Parametros incompletos',
                content: msg[mensaje] || 'Verifique',
                confirmButton: 'Entendido',
                confirmButtonClass: 'btn-warning',
                closeIcon: true,
                icon: 'fa fa-exclamation-triangle',
                type: 'orange'
            });
            return;
        }
        if (!genera) return;

        var parametros_2 = parametros ? window.btoa(parametros) : "";
        var urls = {
            1: "../../Reportes/reportes/bovs/rpl.php?%$%=" + parametros_2,
            2: "../../Reportes/reportes/bovs/rsa.php?%$%=" + parametros_2,
            3: "../../Reportes/reportes/bovs/rca.php?%$%=" + parametros_2,
            4: "../../Reportes/reportes/bovs/rge.php?",
            5: "../../Reportes/reportes/bovs/rcp.php?%$%=" + parametros_2,
            6: "../../Reportes/reportes/bovs/rna.php?%$%=" + parametros_2
        };
        var codigos_reporte = { 1: 'rpl', 2: 'rsa', 3: 'rca', 4: 'rge', 5: 'rcp', 6: 'rna' };
        var reporte_codigo = codigos_reporte[tipo] || '';
        var $btn_generar = $("#crear_reporte");
        var texto_btn = $btn_generar.html();

        /*
         * Verificación previa: si los filtros no arrojan registros, se avisa
         * en el propio gestor de reportes y NO se abre una ventana vacía.
         */
        verificando_reporte = true;
        $btn_generar.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Verificando...');

        $.ajax({
            url: '../../Reportes/reportes/bovs/reporte_check.php',
            type: 'GET',
            dataType: 'json',
            cache: false,
            data: {
                rep: reporte_codigo,
                '%$%': parametros_2
            }
        })
            .done(function (resp) {
                verificando_reporte = false;
                $btn_generar.prop('disabled', false).html(texto_btn);

                if (!resp || resp.ok !== true) {
                    $.alert({
                        title: 'No se pudo verificar',
                        content: 'No fue posible comprobar si el reporte tiene datos. Intente nuevamente.',
                        confirmButton: 'Entendido',
                        confirmButtonClass: 'btn-warning',
                        closeIcon: true,
                        icon: 'fa fa-exclamation-triangle',
                        type: 'orange'
                    });
                    return;
                }

                if (parseInt(resp.total, 10) <= 0) {
                    $.alert({
                        title: 'Sin datos para mostrar',
                        content: 'No existen registros para los filtros seleccionados. Ajuste los filtros e intente nuevamente.',
                        confirmButton: 'Entendido',
                        confirmButtonClass: 'btn-warning',
                        closeIcon: true,
                        icon: 'fa fa-info-circle',
                        type: 'orange'
                    });
                    return;
                }

                window.open(urls[tipo], '', "titlebars=0, toolbar=0,scrollbars=0,location=0,statusbar=0,menubar=0,resizable=0,width=450,height=550,top=150,left=500");
                resetGestorReportes();
                $("#modal3").modal('hide');
            })
            .fail(function () {
                verificando_reporte = false;
                $btn_generar.prop('disabled', false).html(texto_btn);
                $.alert({
                    title: 'No se pudo verificar',
                    content: 'No fue posible comprobar si el reporte tiene datos. Intente nuevamente.',
                    confirmButton: 'Entendido',
                    confirmButtonClass: 'btn-warning',
                    closeIcon: true,
                    icon: 'fa fa-exclamation-triangle',
                    type: 'orange'
                });
            });
    });

    $("#valida_cod").click(function () {
        var valor = $("#id_cod_bovs").val();
        if (!valor) {
            $("#ms_id_cod_bovs").text('Campo vacio').show();
            setTimeout(function () { $("#ms_id_cod_bovs").text('').hide(); }, 2500);
            codigo_validado = false;
            validarBotonGenerar();
            return;
        }
        var url = "";
        if (tipo_rep === 'rep_ctl_animal') url = "../../controllers/mcontrolsanitario_controller";
        else if (tipo_rep === 'rep_ser_animal') url = "../../controllers/mservicios_controller";
        else if (tipo_rep === 'rep_prod_leche') url = "../../controllers/mprodleche_controller";
        else if (tipo_rep === 'rep_cons_peso') url = "../../controllers/mconsecutivopeso_controller";
        else if (tipo_rep === 'rep_nacimientos') url = "../../controllers/mnacimientos_controller";
        else return;

        var accion_validacion = 'search_crl_animal';

        if (tipo_rep === 'rep_nacimientos') {
            accion_validacion = 'search_rep_nacimientos_madre';
        } else if (tipo_rep === 'rep_ser_animal') {
            /* Este controlador no tiene search_crl_animal: usa la búsqueda de
               animales con servicios registrados (misma regla que su reporte). */
            accion_validacion = 'search_reg_animal_servicio_h';
        } else if (tipo_rep === 'rep_cons_peso') {
            /* Tampoco tiene search_crl_animal: busca en los pesajes registrados. */
            accion_validacion = 'search_rep_consc_peso';
        }

        $.post(url, {
            action: accion_validacion,
            rgb_animal: valor,
            buscar_cod: buscar_cod
        })
            .done(function (data) {
                var p = $.parseJSON(data);
                if (p.cod_animal != 0) {
                    $("#ms_id_cod_bovs_acep").text('Registro encontrado').show();
                    setTimeout(function () { $("#ms_id_cod_bovs_acep").text('').hide(); }, 2500);
                    codigo_validado = true;
                } else {
                    $("#ms_id_cod_bovs").text('Registro no encontrado').show();
                    setTimeout(function () { $("#ms_id_cod_bovs").text('').hide(); }, 2500);
                    codigo_validado = false;
                }
                validarBotonGenerar();
            }).fail(function () {
                $("#ms_id_cod_bovs").text('Error al validar').show();
                codigo_validado = false;
                validarBotonGenerar();
            });
    });
</script>

<?php include_once("../layouts/pie.php") ?>