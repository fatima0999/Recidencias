<?php
/* ==========================================================
   SIPV — ACTUALIZAR HIDRANTE (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/hidratantes/actualizar_hidrante.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$ESTADOS = ['Bueno', 'Regular', 'Malo'];
$ID = (int) ($_POST['id_hidrante'] ?? 0);

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

function regresarConError(string $mensaje): void
{
    global $ID;
    $_SESSION['hidrante_previo_edit'] = $_POST;
    header('Location: editar_hidrante.php?' . ($ID ? 'id=' . $ID . '&' : '') . 'err=' . urlencode($mensaje));
    exit;
}

function fechaValida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $ID < 1) {
    header('Location: hidratantes.php');
    exit;
}

if (!hash_equals($_SESSION['csrf_hidrantes'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();
if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$folio   = trim($_POST['numero_folio'] ?? '');
$area    = (int) ($_POST['id_area'] ?? 0);
$tipo    = trim($_POST['tipo_hidrante'] ?? '');
$estado  = trim($_POST['estado_fisico'] ?? '');
$marca   = trim($_POST['marca'] ?? '');
$modelo  = trim($_POST['modelo'] ?? '');
$instal  = trim($_POST['fecha_instalacion'] ?? '');
$ultima  = trim($_POST['fecha_ultima_revision'] ?? '');
$proxima = trim($_POST['fecha_proxima_revision'] ?? '');
$observ  = trim($_POST['observaciones'] ?? '');

/* ---------- Validaciones ---------- */

if ($folio === '' || mb_strlen($folio) > 30) {
    regresarConError('Escribe el número de folio (máximo 30 caracteres).');
}
if ($area < 1) {
    regresarConError('Selecciona el área del Primer nivel.');
}
if (mb_strlen($tipo) > 50 || mb_strlen($marca) > 100 || mb_strlen($modelo) > 100) {
    regresarConError('Tipo, marca o modelo exceden la longitud permitida.');
}

/* Además de la lista, se acepta el estado que ya tenía guardado */
$rAct = pg_query_params($conexion, "SELECT estado_fisico FROM public.tb_hidrantes WHERE id_hidrante = $1", [$ID]);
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

/* Folio no repetido */
$rd = pg_query_params(
    $conexion,
    "SELECT COUNT(*) FROM public.tb_hidrantes WHERE LOWER(numero_folio) = LOWER($1) AND id_hidrante <> $2",
    [$folio, $ID]
);
if ($rd && (int) pg_fetch_result($rd, 0, 0) > 0) {
    regresarConError('Ya existe un hidrante con el folio ' . $folio . '.');
}

/* El hidrante debe existir y ser del Primer nivel; se toma su foto actual */
$ro = pg_query_params(
    $conexion,
    "SELECT h.evidencia_foto FROM public.tb_hidrantes h
     JOIN public.tb_areas a ON a.id_area = h.id_area
     WHERE h.id_hidrante = $1 AND a.nivel = $2",
    [$ID, $NIVEL]
);
if (!$ro || pg_num_rows($ro) === 0) {
    header('Location: hidratantes.php?msg=error');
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

    $nombre = 'hidrante_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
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
    "UPDATE public.tb_hidrantes
     SET id_area = $1, numero_folio = $2, tipo_hidrante = $3, marca = $4, modelo = $5, estado_fisico = $6,
         fecha_instalacion = $7, fecha_ultima_revision = $8, fecha_proxima_revision = $9,
         evidencia_foto = $10, observaciones = $11, updated_at = NOW()
     WHERE id_hidrante = $12",
    [$area, $folio, $n($tipo), $n($marca), $n($modelo), $n($estado), $n($instal), $n($ultima), $n($proxima), $rutaFoto, $n($observ), $ID]
);

if (!$ins) {
    $detalle = pg_last_error($conexion);
    if ($archivoGuardado && is_file($archivoGuardado)) {
        @unlink($archivoGuardado);
    }
    error_log('SIPV hidrantes: ' . $detalle);
    regresarConError('No se pudo guardar el hidrante. ' . $detalle);
}

/* Si se reemplazó la foto, se borra la anterior */
if ($fotoNueva && $fotoActual && strpos($fotoActual, 'archivos/') === 0) {
    $f = realpath(__DIR__ . '/../../../../' . $fotoActual);
    $baseArch = realpath(__DIR__ . '/../../../../archivos');
    if ($f && $baseArch && strpos($f, $baseArch) === 0 && is_file($f)) {
        @unlink($f);
    }
}

unset($_SESSION['hidrante_previo_edit']);
header('Location: hidratantes.php?msg=editado');
exit;