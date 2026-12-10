<?php
// =========================================================
// SIPV - API de Rutas de Evacuación (devuelve JSON)
//   GET  ?accion=listar[&nivel=Sótano]  -> rutas con su estado
//   Solo consulta: no permite agregar, modificar ni eliminar.
// =========================================================
session_start();
/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { http_response_code(401); exit; }
*/

// rutas -> TODASLAS AREASACTI -> activos -> recidencias -> clases
require_once __DIR__ . '/../../../clases/conexion.php';
header('Content-Type: application/json; charset=utf-8');

$cn = (new Conexion())->conectar();
$DIAS_POR_VENCER = 30;   // margen de anticipación para "Por vencer"

function responder($datos, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

$accion = $_GET['accion'] ?? 'listar';

// ---------- LISTAR ----------
if ($accion === 'listar') {
    $nivel = $_GET['nivel'] ?? '';
    $sql = "
        SELECT r.id_ruta, r.descripcion_ruta, r.distancia_metros,
               r.estado, r.senalizacion, r.trazo,
               r.fecha_ultima_revision, r.fecha_proxima_revision, r.observaciones,
               ao.nombre_area AS area_origen,
               ad.nombre_area AS area_destino,
               ao.nivel       AS nivel,
               CASE
                   WHEN r.fecha_proxima_revision IS NULL THEN 'Sin fecha'
                   WHEN r.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
                   WHEN r.fecha_proxima_revision <= CURRENT_DATE + $1::int THEN 'Por vencer'
                   ELSE 'Al corriente'
               END AS estado_revision
        FROM tb_rutas_evacuacion r
        LEFT JOIN tb_areas ao ON ao.id_area = r.id_area_origen
        LEFT JOIN tb_areas ad ON ad.id_area = r.id_area_destino
        WHERE ($2 = '' OR ao.nivel = $2)
        ORDER BY ao.nivel, ao.nombre_area, r.id_ruta";
    $res = pg_query_params($cn, $sql, [$DIAS_POR_VENCER, $nivel]);
    if (!$res) responder(['ok' => false, 'error' => pg_last_error($cn)], 500);
    responder(['ok' => true, 'rutas' => pg_fetch_all($res) ?: []]);
}

responder(['ok' => false, 'error' => 'Acción no válida.'], 400);