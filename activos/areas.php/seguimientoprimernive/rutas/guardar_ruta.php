<?php
/* ==========================================================
   SIPV — GUARDAR RUTA DE EVACUACIÓN (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/rutas/guardar_ruta.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$DESTINO_OK = 'RutasEvacuacion.php?msg=agregada';
$FORMULARIO = 'agregar_ruta.php';

$ESTADOS_RUTA   = ['Libre', 'Obstruida', 'En mantenimiento'];
$SENALIZACIONES = ['Completa', 'Parcial', 'Sin señalizar'];

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

function regresarConError(string $mensaje): void
{
    global $FORMULARIO;
    $_SESSION['ruta_previo'] = $_POST;
    header('Location: ' . $FORMULARIO . '?err=' . urlencode($mensaje));
    exit;
}

function fechaValida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $FORMULARIO);
    exit;
}

if (!hash_equals($_SESSION['csrf_rutas'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$origen   = (int) ($_POST['id_area_origen'] ?? 0);
$destino  = (int) ($_POST['id_area_destino'] ?? 0);
$descr    = trim($_POST['descripcion_ruta'] ?? '');
$distRaw  = trim($_POST['distancia_metros'] ?? '');
$estado   = $_POST['estado'] ?? '';
$senal    = $_POST['senalizacion'] ?? '';
$ultima   = trim($_POST['fecha_ultima_revision'] ?? '');
$proxima  = trim($_POST['fecha_proxima_revision'] ?? '');
$observ   = trim($_POST['observaciones'] ?? '');
$cx       = $_POST['coord_x'] ?? '';
$cy       = $_POST['coord_y'] ?? '';

/* ---------- Validaciones ---------- */

if ($origen < 1 || $destino < 1) {
    regresarConError('Selecciona el área de origen y el destino.');
}
if ($origen === $destino) {
    regresarConError('El origen y el destino no pueden ser la misma área.');
}
if ($descr === '') {
    regresarConError('Escribe la descripción del recorrido.');
}
if ($distRaw !== '' && (!ctype_digit($distRaw) || (int) $distRaw > 10000)) {
    regresarConError('La distancia debe ser un número de metros entre 0 y 10000.');
}
if (!in_array($estado, $ESTADOS_RUTA, true)) {
    regresarConError('Selecciona el estado físico.');
}
if (!in_array($senal, $SENALIZACIONES, true)) {
    regresarConError('Selecciona la señalización.');
}
if (!fechaValida($proxima)) {
    regresarConError('La fecha de próxima revisión no es válida.');
}
if ($ultima !== '') {
    if (!fechaValida($ultima)) {
        regresarConError('La fecha de última revisión no es válida.');
    }
    if ($proxima <= $ultima) {
        regresarConError('La próxima revisión debe ser posterior a la última.');
    }
}

if (!is_numeric($cx) || !is_numeric($cy) || (float) $cx < 0 || (float) $cx > 100 || (float) $cy < 0 || (float) $cy > 100) {
    regresarConError('Marca en el croquis dónde está la ruta.');
}

/* El origen y el destino deben ser del Primer nivel */
$rv = pg_query_params(
    $conexion,
    "SELECT
        (SELECT COUNT(*) FROM public.tb_areas WHERE id_area = $1 AND nivel = $3) AS o,
        (SELECT COUNT(*) FROM public.tb_areas WHERE id_area = $2 AND nivel = $3) AS d",
    [$origen, $destino, $NIVEL]
);
if (!$rv || (int) pg_fetch_result($rv, 0, 'o') !== 1) {
    regresarConError('El área de origen no pertenece a Primer nivel.');
}
if ((int) pg_fetch_result($rv, 0, 'd') !== 1) {
    regresarConError('El destino no pertenece a Primer nivel.');
}

/* ---------- Foto (opcional) ---------- */

$rutaFoto = null;
$archivoGuardado = null;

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

    $nombre = 'ruta_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destinoArchivo = $carpeta . DIRECTORY_SEPARATOR . $nombre;

    if (!move_uploaded_file($a['tmp_name'], $destinoArchivo)) {
        regresarConError('No se pudo guardar la foto en el servidor.');
    }

    $archivoGuardado = $destinoArchivo;
    $rutaFoto = 'archivos/' . $nombre;
}

/* ---------- Guardar ---------- */

$ins = pg_query_params(
    $conexion,
    "INSERT INTO public.tb_rutas_evacuacion
        (id_area_origen, id_area_destino, descripcion_ruta, distancia_metros, estado,
         senalizacion, fecha_ultima_revision, fecha_proxima_revision, evidencia_foto, observaciones,
         coord_x, coord_y)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12)",
    [
        $origen,
        $destino,
        $descr,
        $distRaw !== '' ? (int) $distRaw : null,
        $estado,
        $senal,
        $ultima !== '' ? $ultima : null,
        $proxima,
        $rutaFoto,
        $observ !== '' ? $observ : null,
        round((float) $cx, 3),
        round((float) $cy, 3),
    ]
);

if (!$ins) {
    $detalle = pg_last_error($conexion);
    if ($archivoGuardado && is_file($archivoGuardado)) {
        @unlink($archivoGuardado);
    }
    error_log('SIPV rutas: ' . $detalle);
    regresarConError('No se pudo guardar la ruta. ' . $detalle);
}

unset($_SESSION['ruta_previo']);
header('Location: ' . $DESTINO_OK);
exit;