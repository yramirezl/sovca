<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$mfundos_id = isset($_SESSION['mfundos_id']) ? (int) $_SESSION['mfundos_id'] : 0;
require_once __DIR__ . '/../lib/analisis_productivo_helper.php';

$desde = isset($_GET['desde']) ? trim((string) $_GET['desde']) : null;
$hasta = isset($_GET['hasta']) ? trim((string) $_GET['hasta']) : null;

header('Content-Type: application/json; charset=utf-8');
echo json_encode(bovs_analizar_productivo($mfundos_id, $desde, $hasta), JSON_UNESCAPED_UNICODE);
