<?php
/* ==========================================================
   SIPV — GUARDAR SENSOR DE HUMO (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/sensores/guardar_sensor.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$ESTADOS = ['Bueno', 'Regular', 'Malo'];
$ID = (int) ($_POST['id_detector'] ?? 0);

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

function regresarConError(string $mensaje): void
{
    global $ID;
    $_SESSION['sensor_previo'] = $_POST;
    header('Location: agregar_sensor.php?' . ($ID ? 'id=' . $ID . '&' : '') . 'err=' . urlencode($mensaje));
    exit;
}

function fechaValida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: sensoreshumo.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_sensores'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();
if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$area    = (int) ($_POST['id_area'] ?? 0);
$tipo    = trim($_POST['tipo_detector'] ?? '');
$estado  = trim($_POST['estado_fisico'] ?? '');
$marca   = trim($_POST['marca'] ?? '');
$modelo  = trim($_POST['modelo'] ?? '');
$serie   = trim($_POST['numero_serie'] ?? '');
$instal  = trim($_POST['fecha_instalacion'] ?? '');
$ultima  = trim($_POST['fecha_ultima_revision'] ?? '');
$proxima = trim($_POST['fecha_proxima_revision'] ?? '');
$observ  = trim($_POST['observaciones'] ?? '');

/* ---------- Validaciones ---------- */

if ($area < 1) {
    regresarConError('Selecciona el área del Primer nivel.');
}
if ($tipo === '' || mb_strlen($tipo) > 50) {
    regresarConError('Escribe el tipo de detector (máximo 50 caracteres).');
}
if (mb_strlen($marca) > 50 || mb_strlen($modelo) > 50 || mb_strlen($serie) > 50) {
    regresarConError('Marca, modelo o número de serie exceden 50 caracteres.');
}
if ($estado !== '' && !in_array($estado, $ESTADOS, true)) {
    regresarConError('Estado físico no válido.');
}
foreach (['instalación' => $instal, 'última revisión' => $ultima, 'próxima revisión' => $proxima] as $nom => $f) {
    if ($f !== '' && !fechaValida($f)) {
        regresarConError('La fecha de ' . $nom . ' no es válida.');
    }
}
if ($ultima !== '' && $proxima !== '' && $proxima <= $ultima) {
    regresarConError('La próxima revisión debe ser posterior a la última.');
}

/* El área debe ser del Primer nivel */
$rv = pg_query_params($conexion, "SELECT COUNT(*) FROM public.tb_areas WHERE id_area = $1 AND nivel = $2", [$area, $NIVEL]);
if (!$rv || (int) pg_fetch_result($rv, 0, 0) !== 1) {
    regresarConError('El área no pertenece a Primer nivel.');
}

$rutaFoto = null;
$archivoGuardado = null;

/* ---------- Foto (opcional) ---------- */

if (isset($_FILES['evidencia_foto']) && $_FILES['evidencia_foto']['error'] !== UPLOAD_ERR_NO_FILE) {

    $a = $_FILES['evidencia_foto'];

    if ($a['error'] !== UPLOAD_ERR_OK) {
        regresarConError('No se pudo subir la foto (error ' . (int) $a['error'] . ').');
    }
    if ($a['size'] > TAMANO_MAXIMO) {
        regresarConError('La foto pesa más de 5 MB.');
    }

    $ext = strtolower(pathinfo($a['name'], PATHINFO_EXTENSION));
    if (!isset(EXTENSIONES[$ext])) {
        regresarConError('Solo se aceptan fotos JPG o PNG.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($a['tmp_name']);
    if (!in_array($mime, EXTENSIONES[$ext], true)) {
        regresarConError('El contenido de la foto no coincide con su extensión.');
    }

    $carpeta = realpath(__DIR__ . '/../../../../') . DIRECTORY_SEPARATOR . 'archivos';
    if (!is_dir($carpeta) && !mkdir($carpeta, 0775, true)) {
        regresarConError('No se pudo crear la carpeta de archivos.');
    }

    $nombre = 'sensor_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($a['tmp_name'], $carpeta . DIRECTORY_SEPARATOR . $nombre)) {
        regresarConError('No se pudo guardar la foto en el servidor.');
    }

    $archivoGuardado = $carpeta . DIRECTORY_SEPARATOR . $nombre;
    $rutaFoto = 'archivos/' . $nombre;
}

/* ---------- Guardar ---------- */

$n = fn($v) => $v !== '' ? $v : null;
$ins = pg_query_params(
    $conexion,
    "INSERT INTO public.tb_detectores_humo
        (id_area, tipo_detector, marca, modelo, numero_serie, estado_fisico, fecha_instalacion,
         fecha_ultima_revision, fecha_proxima_revision, evidencia_foto, observaciones, created_at, updated_at)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, NOW(), NOW())",
    [$area, $tipo, $n($marca), $n($modelo), $n($serie), $n($estado), $n($instal), $n($ultima), $n($proxima), $rutaFoto, $n($observ)]
);

if (!$ins) {
    $detalle = pg_last_error($conexion);
    if ($archivoGuardado && is_file($archivoGuardado)) {
        @unlink($archivoGuardado);
    }
    error_log('SIPV sensores de humo: ' . $detalle);
    regresarConError('No se pudo guardar el sensor de humo. ' . $detalle);
}

unset($_SESSION['sensor_previo']);
header('Location: sensoreshumo.php?msg=agregado');
exit;