<?php
/* ==========================================================
   SIPV — ACTUALIZAR SEÑALIZACIÓN (PLANTA BAJA)
   Ruta: .../seguimientoplantabaja/senalizaciones/actualizar_senalizacion.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Planta Baja';
$DESTINO_OK = 'Senalizaciones.php?msg=editada';
$FORMULARIO = 'editar_senalizacion.php';
$idSenal = (int) ($_POST['id_senalizacion'] ?? 0);

$ESTADOS = ['Bueno', 'Regular', 'Malo'];

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

function regresarConError(string $mensaje): void
{
    global $FORMULARIO;
    global $idSenal;
    $_SESSION['senal_previo_edit'] = $_POST;
    header('Location: ' . $FORMULARIO . '?id=' . $idSenal . '&err=' . urlencode($mensaje));
    exit;
}

function fechaValida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $idSenal < 1) {
    header('Location: Senalizaciones.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_senal'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$area     = (int) ($_POST['id_area'] ?? 0);
$tipo     = trim($_POST['tipo_senalizacion'] ?? '');
$descr    = trim($_POST['descripcion'] ?? '');
$estado   = $_POST['estado'] ?? '';
$instal   = trim($_POST['fecha_instalacion'] ?? '');
$ultima   = trim($_POST['fecha_ultima_revision'] ?? '');
$proxima  = trim($_POST['fecha_proxima_revision'] ?? '');
$observ   = trim($_POST['observaciones'] ?? '');
$cx       = $_POST['coord_x'] ?? '';
$cy       = $_POST['coord_y'] ?? '';

/* ---------- Validaciones ---------- */

if ($area < 1) {
    regresarConError('Selecciona el área.');
}
if ($tipo === '' || mb_strlen($tipo) > 60) {
    regresarConError('Escribe el tipo de señalización (máximo 60 caracteres).');
}
/* Además de la lista, se acepta el valor que ya tenía guardado */
$rAct = pg_query_params($conexion, "SELECT estado FROM public.tb_senalizaciones WHERE id_senalizacion = $1", [$idSenal]);
$estadoActual = $rAct && pg_num_rows($rAct) ? pg_fetch_result($rAct, 0, 0) : null;
if (!in_array($estado, $ESTADOS, true) && $estado !== $estadoActual) {
    regresarConError('Selecciona el estado.');
}
foreach (['instalación' => $instal, 'última revisión' => $ultima, 'próxima revisión' => $proxima] as $nom => $f) {
    if ($f !== '' && !fechaValida($f)) {
        regresarConError('La fecha de ' . $nom . ' no es válida.');
    }
}
if ($ultima !== '' && $proxima !== '' && $proxima <= $ultima) {
    regresarConError('La próxima revisión debe ser posterior a la última.');
}

if (!is_numeric($cx) || !is_numeric($cy) || (float) $cx < 0 || (float) $cx > 100 || (float) $cy < 0 || (float) $cy > 100) {
    regresarConError('Marca en el croquis dónde está la señalización.');
}

/* El área debe ser de Planta baja */
$rv = pg_query_params($conexion, "SELECT COUNT(*) FROM public.tb_areas WHERE id_area = $1 AND nivel = $2", [$area, $NIVEL]);
if (!$rv || (int) pg_fetch_result($rv, 0, 0) !== 1) {
    regresarConError('El área no pertenece a Planta baja.');
}

/* ---------- Foto (opcional) ---------- */

/* La señalización debe existir y ser de Planta baja; se toma su foto actual */
$ro = pg_query_params(
    $conexion,
    "SELECT r.evidencia_foto FROM public.tb_senalizaciones r
     JOIN public.tb_areas a ON a.id_area = r.id_area
     WHERE r.id_senalizacion = $1 AND a.nivel = $2",
    [$idSenal, $NIVEL]
);
if (!$ro || pg_num_rows($ro) === 0) {
    header('Location: Senalizaciones.php?msg=error');
    exit;
}
$fotoActual = pg_fetch_result($ro, 0, 0);

$rutaFoto = $fotoActual;      // si no suben otra, se conserva
$fotoNueva = false;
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

    $nombre = 'senal_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destinoArchivo = $carpeta . DIRECTORY_SEPARATOR . $nombre;

    if (!move_uploaded_file($a['tmp_name'], $destinoArchivo)) {
        regresarConError('No se pudo guardar la foto en el servidor.');
    }

    $archivoGuardado = $destinoArchivo;
    $rutaFoto = 'archivos/' . $nombre;
    $fotoNueva = true;
}

/* ---------- Guardar cambios ---------- */

$ins = pg_query_params(
    $conexion,
    "UPDATE public.tb_senalizaciones
     SET id_area = $1, tipo_senalizacion = $2, descripcion = $3, estado = $4, fecha_instalacion = $5,
         fecha_ultima_revision = $6, fecha_proxima_revision = $7, evidencia_foto = $8, observaciones = $9,
         coord_x = $10, coord_y = $11, updated_at = NOW()
     WHERE id_senalizacion = $12",
    [
        $area,
        $tipo,
        $descr !== '' ? $descr : null,
        $estado,
        $instal !== '' ? $instal : null,
        $ultima !== '' ? $ultima : null,
        $proxima !== '' ? $proxima : null,
        $rutaFoto,
        $observ !== '' ? $observ : null,
        round((float) $cx, 3),
        round((float) $cy, 3),
        $idSenal,
    ]
);

if (!$ins) {
    $detalle = pg_last_error($conexion);
    if ($archivoGuardado && is_file($archivoGuardado)) {
        @unlink($archivoGuardado);
    }
    error_log('SIPV senalizaciones: ' . $detalle);
    regresarConError('No se pudo guardar la señalización. ' . $detalle);
}

/* Si se reemplazó la foto, se borra la anterior */
if ($fotoNueva && $fotoActual && strpos($fotoActual, 'archivos/') === 0) {
    $f = realpath(__DIR__ . '/../../../../' . $fotoActual);
    $baseArch = realpath(__DIR__ . '/../../../../archivos');
    if ($f && $baseArch && strpos($f, $baseArch) === 0 && is_file($f)) {
        @unlink($f);
    }
}

unset($_SESSION['senal_previo_edit']);
header('Location: ' . $DESTINO_OK);
exit;