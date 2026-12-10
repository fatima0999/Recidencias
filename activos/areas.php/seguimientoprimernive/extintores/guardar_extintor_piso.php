<?php
/* ==========================================================
   SIPV — GUARDAR EXTINTOR (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/extintores/guardar_extintor_piso.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$ESTADOS = ['Bueno', 'Regular', 'Malo'];
$ID = (int) ($_POST['id_extintor'] ?? 0);

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

function regresarConError(string $mensaje): void
{
    global $ID;
    $_SESSION['extintor_previo'] = $_POST;
    header('Location: agregar_extintores.php?' . ($ID ? 'id=' . $ID . '&' : '') . 'err=' . urlencode($mensaje));
    exit;
}

function fechaValida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: extintores.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_extintores'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();
if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$folio   = trim($_POST['numero_folio'] ?? '');
$area    = (int) ($_POST['id_area'] ?? 0);
$tipo    = trim($_POST['tipo_agente'] ?? '');
$estado  = trim($_POST['estado_fisico'] ?? '');
$marca   = trim($_POST['marca'] ?? '');
$modelo  = trim($_POST['modelo'] ?? '');
$capac   = trim($_POST['capacidad'] ?? '');
$peso    = trim($_POST['peso_actual'] ?? '');
$umant   = trim($_POST['fecha_ultimo_mantenimiento'] ?? '');
$pmant   = trim($_POST['fecha_proximo_mantenimiento'] ?? '');
$urec    = trim($_POST['fecha_recarga'] ?? '');
$prec    = trim($_POST['fecha_proxima_recarga'] ?? '');
$observ  = trim($_POST['observaciones'] ?? '');

/* ---------- Validaciones ---------- */

if ($folio === '' || mb_strlen($folio) > 30) {
    regresarConError('Escribe el número de folio (máximo 30 caracteres).');
}
if ($area < 1) {
    regresarConError('Selecciona el área del Primer nivel.');
}
if ($tipo === '' || mb_strlen($tipo) > 50) {
    regresarConError('Escribe el tipo de agente (máximo 50 caracteres).');
}
if (mb_strlen($marca) > 50 || mb_strlen($modelo) > 50) {
    regresarConError('Marca o modelo exceden 50 caracteres.');
}
foreach (['capacidad' => $capac, 'peso actual' => $peso] as $nom => $v) {
    if ($v !== '' && (!is_numeric($v) || (float) $v < 0 || (float) $v > 100000)) {
        regresarConError('El campo ' . $nom . ' debe ser un número mayor o igual a 0.');
    }
}
if ($estado !== '' && !in_array($estado, $ESTADOS, true)) {
    regresarConError('Estado físico no válido.');
}
foreach (['último mantenimiento' => $umant, 'próximo mantenimiento' => $pmant, 'última recarga' => $urec, 'próxima recarga' => $prec] as $nom => $f) {
    if ($f !== '' && !fechaValida($f)) {
        regresarConError('La fecha de ' . $nom . ' no es válida.');
    }
}
if ($umant !== '' && $pmant !== '' && $pmant <= $umant) {
    regresarConError('El próximo mantenimiento debe ser posterior al último.');
}
if ($urec !== '' && $prec !== '' && $prec <= $urec) {
    regresarConError('La próxima recarga debe ser posterior a la última.');
}

/* El área debe ser del Primer nivel */
$rv = pg_query_params($conexion, "SELECT COUNT(*) FROM public.tb_areas WHERE id_area = $1 AND nivel = $2", [$area, $NIVEL]);
if (!$rv || (int) pg_fetch_result($rv, 0, 0) !== 1) {
    regresarConError('El área no pertenece a Primer nivel.');
}

/* Folio no repetido */
$rd = pg_query_params(
    $conexion,
    "SELECT COUNT(*) FROM public.tb_extintores WHERE LOWER(numero_folio) = LOWER($1) AND id_extintor <> $2",
    [$folio, $ID]
);
if ($rd && (int) pg_fetch_result($rd, 0, 0) > 0) {
    regresarConError('Ya existe un extintor con el folio ' . $folio . '.');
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

    $nombre = 'extintor_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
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
    "INSERT INTO public.tb_extintores
        (id_area, numero_folio, tipo_agente, capacidad, marca, modelo, estado_fisico, peso_actual,
         fecha_ultimo_mantenimiento, fecha_proximo_mantenimiento, fecha_recarga, fecha_proxima_recarga,
         evidencia_foto, observaciones, created_at, updated_at)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14, NOW(), NOW())",
    [$area, $folio, $tipo, $n($capac), $n($marca), $n($modelo), $n($estado), $n($peso), $n($umant), $n($pmant), $n($urec), $n($prec), $rutaFoto, $n($observ)]
);

if (!$ins) {
    $detalle = pg_last_error($conexion);
    if ($archivoGuardado && is_file($archivoGuardado)) {
        @unlink($archivoGuardado);
    }
    error_log('SIPV extintores: ' . $detalle);
    regresarConError('No se pudo guardar el extintor. ' . $detalle);
}

unset($_SESSION['extintor_previo']);
header('Location: extintores.php?msg=agregado');
exit;