<?php
/* ==========================================================
   SIPV — ACTUALIZAR ALARMA (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/alarmas/guardar_edicion_alarma.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$ESTADOS = ['Bueno', 'Regular', 'Malo'];
$ID = (int) ($_POST['id_alarma'] ?? 0);

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

function regresarConError(string $mensaje): void
{
    global $ID;
    $_SESSION['alarma_previo_edit'] = $_POST;
    header('Location: editar_alarma.php?' . ($ID ? 'id=' . $ID . '&' : '') . 'err=' . urlencode($mensaje));
    exit;
}

function fechaValida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $ID < 1) {
    header('Location: Alarmas.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_alarmas'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();
if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$area    = (int) ($_POST['id_area'] ?? 0);
$tipo    = trim($_POST['tipo_alarma'] ?? '');
$estado  = trim($_POST['estado_fisico'] ?? '');
$marca   = trim($_POST['marca'] ?? '');
$modelo  = trim($_POST['modelo'] ?? '');
$instal  = trim($_POST['fecha_instalacion'] ?? '');
$ultima  = trim($_POST['fecha_ultima_revision'] ?? '');
$proxima = trim($_POST['fecha_proxima_revision'] ?? '');
$observ  = trim($_POST['observaciones'] ?? '');

/* ---------- Validaciones ---------- */

if ($area < 1) {
    regresarConError('Selecciona el área del Primer nivel.');
}
if ($tipo === '' || mb_strlen($tipo) > 50) {
    regresarConError('Escribe el tipo de alarma (máximo 50 caracteres).');
}
if (mb_strlen($marca) > 50 || mb_strlen($modelo) > 50) {
    regresarConError('Marca o modelo exceden 50 caracteres.');
}

/* Además de la lista, se acepta el estado que ya tenía guardado */
$rAct = pg_query_params($conexion, "SELECT estado_fisico FROM public.tb_alarmas_emergencia WHERE id_alarma = $1", [$ID]);
$estadoActual = $rAct && pg_num_rows($rAct) ? pg_fetch_result($rAct, 0, 0) : null;
if ($estado !== '' && !in_array($estado, $ESTADOS, true) && $estado !== $estadoActual) {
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

/* La alarma debe existir y ser del Primer nivel; se toma su foto actual */
$ro = pg_query_params(
    $conexion,
    "SELECT h.evidencia_foto FROM public.tb_alarmas_emergencia h
     JOIN public.tb_areas a ON a.id_area = h.id_area
     WHERE h.id_alarma = $1 AND a.nivel = $2",
    [$ID, $NIVEL]
);
if (!$ro || pg_num_rows($ro) === 0) {
    header('Location: Alarmas.php?msg=error');
    exit;
}
$fotoActual = pg_fetch_result($ro, 0, 0);
$rutaFoto = $fotoActual;
$fotoNueva = false;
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

    $nombre = 'alarma_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($a['tmp_name'], $carpeta . DIRECTORY_SEPARATOR . $nombre)) {
        regresarConError('No se pudo guardar la foto en el servidor.');
    }

    $archivoGuardado = $carpeta . DIRECTORY_SEPARATOR . $nombre;
    $rutaFoto = 'archivos/' . $nombre;
    $fotoNueva = true;
}

/* ---------- Guardar ---------- */

$n = fn($v) => $v !== '' ? $v : null;
$ins = pg_query_params(
    $conexion,
    "UPDATE public.tb_alarmas_emergencia
     SET id_area = $1, tipo_alarma = $2, marca = $3, modelo = $4, estado_fisico = $5,
         fecha_instalacion = $6, fecha_ultima_revision = $7, fecha_proxima_revision = $8,
         evidencia_foto = $9, observaciones = $10, updated_at = NOW()
     WHERE id_alarma = $11",
    [$area, $tipo, $n($marca), $n($modelo), $n($estado), $n($instal), $n($ultima), $n($proxima), $rutaFoto, $n($observ), $ID]
);

if (!$ins) {
    $detalle = pg_last_error($conexion);
    if ($archivoGuardado && is_file($archivoGuardado)) {
        @unlink($archivoGuardado);
    }
    error_log('SIPV alarmas: ' . $detalle);
    regresarConError('No se pudo guardar la alarma. ' . $detalle);
}

/* Si se reemplazó la foto, se borra la anterior */
if ($fotoNueva && $fotoActual && strpos($fotoActual, 'archivos/') === 0) {
    $f = realpath(__DIR__ . '/../../../../' . $fotoActual);
    $baseArch = realpath(__DIR__ . '/../../../../archivos');
    if ($f && $baseArch && strpos($f, $baseArch) === 0 && is_file($f)) {
        @unlink($f);
    }
}

unset($_SESSION['alarma_previo_edit']);
header('Location: Alarmas.php?msg=editado');
exit;