<?php
/* ==========================================================
   SIPV — GUARDAR POSICIÓN DE UNA RUTA EN EL CROQUIS (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/rutas/guardar_posicion.php
   Recibe por POST: csrf, id_ruta, x, y (0 a 100). Sin x/y = quitar del croquis.
   Responde JSON.
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

function responder(bool $ok, string $msg = '', array $extra = []): void
{
    echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], $extra));
    exit;
}

$NIVEL = 'Primer Nivel';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Método no permitido.');
}

if (!hash_equals($_SESSION['csrf_rutas'] ?? '', $_POST['csrf'] ?? '')) {
    responder(false, 'La sesión expiró. Recarga la página.');
}

$id = (int) ($_POST['id_ruta'] ?? 0);
if ($id < 1) {
    responder(false, 'Ruta no válida.');
}

$quitar = !isset($_POST['x']) || $_POST['x'] === '';
$x = $y = null;

if (!$quitar) {
    if (!is_numeric($_POST['x'] ?? null) || !is_numeric($_POST['y'] ?? null)) {
        responder(false, 'Posición no válida.');
    }
    $x = round((float) $_POST['x'], 3);
    $y = round((float) $_POST['y'], 3);
    if ($x < 0 || $x > 100 || $y < 0 || $y > 100) {
        responder(false, 'La posición queda fuera del croquis.');
    }
}

$conexion = (new Conexion())->conectar();
if (!$conexion) {
    responder(false, 'No se pudo conectar con la base de datos.');
}

$ok = pg_query_params(
    $conexion,
    "UPDATE public.tb_rutas_evacuacion r
     SET coord_x = $2, coord_y = $3, updated_at = NOW()
     FROM public.tb_areas a
     WHERE r.id_ruta = $1 AND a.id_area = r.id_area_origen AND a.nivel = $4",
    [$id, $x, $y, $NIVEL]
);

if (!$ok) {
    error_log('SIPV rutas posicion: ' . pg_last_error($conexion));
    responder(false, 'No se pudo guardar. ¿Ya corriste sql/rutas_croquis.sql?');
}

if (pg_affected_rows($ok) !== 1) {
    responder(false, 'La ruta no existe o no es del Primer nivel.');
}

responder(true, $quitar ? 'Ruta quitada del croquis.' : 'Posición guardada.', ['x' => $x, 'y' => $y]);