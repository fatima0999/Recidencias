<?php
/* ==========================================================
   SIPV — GUARDAR DOCUMENTO (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/documentos/guardar_documento.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$DESTINO_OK = 'documentos.php?msg=agregado';
$FORMULARIO = 'agregar_documento.php';

const TAMANO_MAXIMO = 5 * 1024 * 1024;
const EXTENSIONES = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];

function regresarConError(string $mensaje): void
{
    global $FORMULARIO;
    $_SESSION['documento_previo'] = $_POST;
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

if (!hash_equals($_SESSION['csrf_documentos'] ?? '', $_POST['csrf'] ?? '')) {
    regresarConError('La sesión expiró. Intenta de nuevo.');
}

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    regresarConError('No se pudo conectar con la base de datos.');
}

/* ---------- Datos ---------- */

$nombre      = trim($_POST['nombre_documento'] ?? '');
$idTipo      = (int) ($_POST['id_tipo_documento'] ?? 0);
$folio       = trim($_POST['numero_folio'] ?? '');
$autoridad   = trim($_POST['autoridad_emisora'] ?? '');
$emision     = trim($_POST['fecha_emision'] ?? '');
$vencimiento = trim($_POST['fecha_vencimiento'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');
$observ      = trim($_POST['observaciones'] ?? '');
$areasPost   = array_values(array_unique(array_map('intval', (array) ($_POST['areas'] ?? []))));

/* ---------- Validaciones ---------- */

if ($nombre === '') {
    regresarConError('Escribe el nombre del documento.');
}

if ($idTipo < 1) {
    regresarConError('Selecciona el tipo de documento.');
}

if (!fechaValida($emision)) {
    regresarConError('La fecha de emisión no es válida.');
}

if ($vencimiento !== '') {
    if (!fechaValida($vencimiento)) {
        regresarConError('La fecha de vencimiento no es válida.');
    }
    if ($vencimiento < $emision) {
        regresarConError('El vencimiento no puede ser anterior a la emisión.');
    }
}

if (empty($areasPost)) {
    regresarConError('Selecciona al menos un área.');
}

/* El tipo debe existir y estar activo */
$rt = pg_query_params(
    $conexion,
    "SELECT 1 FROM public.tb_tipo_documentos WHERE id_tipo_documento = $1 AND activo = TRUE",
    [$idTipo]
);
if (!$rt || pg_num_rows($rt) === 0) {
    regresarConError('El tipo de documento no es válido.');
}

/* Las áreas deben ser del Primer nivel */
$ids = implode(',', $areasPost);
$ra = pg_query_params(
    $conexion,
    "SELECT id_area FROM public.tb_areas WHERE nivel = $1 AND id_area IN ($ids)",
    [$NIVEL]
);
$areasValidas = $ra ? array_map('intval', array_column(pg_fetch_all($ra) ?: [], 'id_area')) : [];

if (count($areasValidas) !== count($areasPost)) {
    regresarConError('Alguna de las áreas no pertenece a Primer nivel.');
}

/* ---------- Archivo (opcional) ---------- */

$rutaArchivo = null;
$archivoGuardado = null;

if (isset($_FILES['archivo']) && $_FILES['archivo']['error'] !== UPLOAD_ERR_NO_FILE) {

    $a = $_FILES['archivo'];

    if ($a['error'] !== UPLOAD_ERR_OK) {
        regresarConError('No se pudo subir el archivo (error ' . (int) $a['error'] . ').');
    }

    if ($a['size'] > TAMANO_MAXIMO) {
        regresarConError('El archivo pesa más de 5 MB.');
    }

    $ext = strtolower(pathinfo($a['name'], PATHINFO_EXTENSION));

    if (!isset(EXTENSIONES[$ext])) {
        regresarConError('Solo se aceptan archivos PDF, JPG o PNG.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($a['tmp_name']);

    if (!in_array($mime, EXTENSIONES[$ext], true)) {
        regresarConError('El contenido del archivo no coincide con su extensión.');
    }

    $carpeta = realpath(__DIR__ . '/../../../../') . DIRECTORY_SEPARATOR . 'archivos';

    if (!is_dir($carpeta) && !mkdir($carpeta, 0775, true)) {
        regresarConError('No se pudo crear la carpeta de archivos.');
    }

    $nombreArchivo = 'doc_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destino = $carpeta . DIRECTORY_SEPARATOR . $nombreArchivo;

    if (!move_uploaded_file($a['tmp_name'], $destino)) {
        regresarConError('No se pudo guardar el archivo en el servidor.');
    }

    $archivoGuardado = $destino;
    $rutaArchivo = 'archivos/' . $nombreArchivo;
}

/* ---------- Guardar (documento + áreas juntos) ---------- */

pg_query($conexion, 'BEGIN');

$ins = pg_query_params(
    $conexion,
    "INSERT INTO public.tb_documentos
        (id_tipo_documento, nombre_documento, autoridad_emisora, numero_folio,
         fecha_emision, fecha_vencimiento, ruta_archivo, descripcion, observaciones)
     VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9)
     RETURNING id_documento",
    [
        $idTipo,
        $nombre,
        $autoridad !== '' ? $autoridad : null,
        $folio !== '' ? $folio : null,
        $emision,
        $vencimiento !== '' ? $vencimiento : null,
        $rutaArchivo,
        $descripcion !== '' ? $descripcion : null,
        $observ !== '' ? $observ : null,
    ]
);

$ok = (bool) $ins;
$idDoc = $ok ? (int) pg_fetch_result($ins, 0, 0) : 0;

if ($ok) {
    foreach ($areasValidas as $idArea) {
        $r = pg_query_params(
            $conexion,
            "INSERT INTO public.tb_areas_documentos (id_documento, id_area) VALUES ($1, $2)",
            [$idDoc, $idArea]
        );
        if (!$r) {
            $ok = false;
            break;
        }
    }
}

if (!$ok) {
    $detalle = pg_last_error($conexion);
    pg_query($conexion, 'ROLLBACK');

    if ($archivoGuardado && is_file($archivoGuardado)) {
        @unlink($archivoGuardado);
    }

    error_log('SIPV documentos: ' . $detalle);
    regresarConError('No se pudo guardar el documento. ' . $detalle);
}

pg_query($conexion, 'COMMIT');

unset($_SESSION['documento_previo']);
header('Location: ' . $DESTINO_OK);
exit;