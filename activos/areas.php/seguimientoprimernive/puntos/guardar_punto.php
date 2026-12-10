<?php
/* ==========================================================
   SIPV — GUARDAR PUNTO DE REUNIÓN (PRIMER NIVEL)
   Ruta: .../seguimientoSotano.php/puntos/guardar_punto.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$DESTINO_OK = 'Puntos.php?msg=agregada';
$FORMULARIO = 'agregar_punto.php';

$ESTADOS = ['Activo', 'Inactivo'];
$SENALIZACIONES = ['Buena', 'Regular', 'Mala'];

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

function regresarConError(string $mensaje): void
{
    global $FORMULARIO;
    $_SESSION['punto_previo'] = $_POST;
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

if (!hash_equals($_SESSION['csrf_puntos'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$area     = (int) ($_POST['id_area'] ?? 0);
$tipo     = trim($_POST['nombre_punto'] ?? '');
$ubic     = trim($_POST['ubicacion'] ?? '');
$capac    = trim($_POST['capacidad_personas'] ?? '');
$estado   = $_POST['estado'] ?? '';
$senal    = $_POST['senalizacion'] ?? '';
$ultima   = trim($_POST['fecha_ultima_revision'] ?? '');
$proxima  = trim($_POST['fecha_proxima_revision'] ?? '');
$observ   = trim($_POST['observaciones'] ?? '');
$cx       = $_POST['coord_x'] ?? '';
$cy       = $_POST['coord_y'] ?? '';

/* ---------- Validaciones ---------- */

if ($area < 1) {
    regresarConError('Selecciona el área.');
}
if ($tipo === '' || mb_strlen($tipo) > 100) {
    regresarConError('Escribe el nombre del punto de reunión (máximo 100 caracteres).');
}
if (!in_array($estado, $ESTADOS, true)) {
    regresarConError('Selecciona el estado.');
}
if (!in_array($senal, $SENALIZACIONES, true)) {
    regresarConError('Selecciona la señalización.');
}
if (mb_strlen($ubic) > 200) {
    regresarConError('La ubicación admite máximo 200 caracteres.');
}
if ($capac !== '' && (!ctype_digit($capac) || (int) $capac < 1 || (int) $capac > 100000)) {
    regresarConError('La capacidad debe ser un número entero mayor que 0.');
}
foreach (['última revisión' => $ultima, 'próxima revisión' => $proxima] as $nom => $f) {
    if ($f !== '' && !fechaValida($f)) {
        regresarConError('La fecha de ' . $nom . ' no es válida.');
    }
}
if ($ultima !== '' && $proxima !== '' && $proxima <= $ultima) {
    regresarConError('La próxima revisión debe ser posterior a la última.');
}

if (!is_numeric($cx) || !is_numeric($cy) || (float) $cx < 0 || (float) $cx > 100 || (float) $cy < 0 || (float) $cy > 100) {
    regresarConError('Marca en el croquis dónde está el punto de reunión.');
}

/* El área debe ser del Primer nivel */
$rv = pg_query_params($conexion, "SELECT COUNT(*) FROM public.tb_areas WHERE id_area = $1 AND nivel = $2", [$area, $NIVEL]);
if (!$rv || (int) pg_fetch_result($rv, 0, 0) !== 1) {
    regresarConError('El área no pertenece a Primer nivel.');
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

    $nombre = 'punto_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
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
    "INSERT INTO public.tb_puntos_reunion
        (id_area, nombre_punto, ubicacion, capacidad_personas, estado, senalizacion, fecha_ultima_revision,
         fecha_proxima_revision, evidencia_foto, observaciones, coord_x, coord_y)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12)",
    [
        $area,
        $tipo,
        $ubic !== '' ? $ubic : null,
        $capac !== '' ? (int) $capac : null,
        $estado,
        $senal,
        $ultima !== '' ? $ultima : null,
        $proxima !== '' ? $proxima : null,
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
    error_log('SIPV puntos: ' . $detalle);
    regresarConError('No se pudo guardar el punto de reunión. ' . $detalle);
}

unset($_SESSION['punto_previo']);
header('Location: ' . $DESTINO_OK);
exit;