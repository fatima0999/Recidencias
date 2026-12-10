<?php
// =========================================================
// SIPV - API de Señalizaciones (devuelve JSON)
//   GET  ?accion=listar[&nivel=Sótano]  -> señalizaciones con su estado
//   Solo consulta: no permite agregar, modificar ni eliminar.
// =========================================================
session_start();
/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { http_response_code(401); exit; }
*/

// senalizaciones -> TODASLAS AREASACTI -> activos -> recidencias -> clases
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
        SELECT s.id_senalizacion, s.tipo_senalizacion, s.descripcion, s.estado,
               s.coord_x, s.coord_y, s.fecha_instalacion,
               s.fecha_ultima_revision, s.fecha_proxima_revision, s.observaciones,
               a.nombre_area, a.nivel,
               CASE
                   WHEN s.fecha_proxima_revision IS NULL THEN 'Sin fecha'
                   WHEN s.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
                   WHEN s.fecha_proxima_revision <= CURRENT_DATE + $1::int THEN 'Por vencer'
                   ELSE 'Al corriente'
               END AS estado_revision
        FROM tb_senalizaciones s
        LEFT JOIN tb_areas a ON a.id_area = s.id_area
        WHERE ($2 = '' OR a.nivel = $2)
        ORDER BY a.nivel, a.nombre_area, s.tipo_senalizacion, s.id_senalizacion";
    $res = pg_query_params($cn, $sql, [$DIAS_POR_VENCER, $nivel]);
    if (!$res) responder(['ok' => false, 'error' => pg_last_error($cn)], 500);
    responder(['ok' => true, 'senales' => pg_fetch_all($res) ?: []]);
}

responder(['ok' => false, 'error' => 'Acción no válida.'], 400);