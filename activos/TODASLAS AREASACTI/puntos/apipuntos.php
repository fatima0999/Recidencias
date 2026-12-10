<?php
// =========================================================
// SIPV - API de Puntos de Reunión (devuelve JSON)
//   GET  ?accion=listar[&nivel=Sótano]  -> puntos con su estado
//   Solo consulta: no permite agregar, modificar ni eliminar.
// =========================================================
session_start();
// Si tu login usa otra variable de sesión, cámbiala aquí:
// if (!isset($_SESSION['id_usuario'])) { http_response_code(401); exit; }

require_once __DIR__ . '/../../../clases/conexion.php';   // AJUSTA la ruta a tu conexion.php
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
        SELECT p.id_punto, p.nombre_punto, p.ubicacion, p.capacidad_personas,
               p.estado, p.senalizacion, p.nivel, p.pos_x, p.pos_y,
               p.fecha_ultima_revision, p.fecha_proxima_revision, p.observaciones,
               CASE
                   WHEN p.fecha_proxima_revision IS NULL THEN 'Sin fecha'
                   WHEN p.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
                   WHEN p.fecha_proxima_revision <= CURRENT_DATE + $1::int THEN 'Por vencer'
                   ELSE 'Al corriente'
               END AS estado_revision,
               COALESCE(string_agg(a.nombre_area, ', ' ORDER BY a.nombre_area), '') AS areas,
               COALESCE(string_agg(a.id_area::text, ',' ORDER BY a.nombre_area), '') AS ids_areas
        FROM tb_puntos_reunion p
        LEFT JOIN tb_areas_puntos_reunion ap ON ap.id_punto = p.id_punto
        LEFT JOIN tb_areas a ON a.id_area = ap.id_area
        WHERE ($2 = '' OR p.nivel = $2)
        GROUP BY p.id_punto
        ORDER BY p.nivel, p.nombre_punto";
    $res = pg_query_params($cn, $sql, [$DIAS_POR_VENCER, $nivel]);
    if (!$res) responder(['ok' => false, 'error' => pg_last_error($cn)], 500);
    responder(['ok' => true, 'puntos' => pg_fetch_all($res) ?: []]);
}

responder(['ok' => false, 'error' => 'Acción no válida.'], 400);