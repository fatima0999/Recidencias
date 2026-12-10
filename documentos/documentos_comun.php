<?php
// =====================================================================
// documentos_comun.php
// Funciones y constantes compartidas del módulo de documentos.
// Se incluye con: require_once __DIR__ . '/documentos_comun.php';
// =====================================================================

require_once __DIR__ . '/../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// ---------------------------------------------------------------------
// 1. CONSTANTES
// ---------------------------------------------------------------------
const NOMBRE_SISTEMA   = 'SIREV';
const PAGINA_LISTADO   = 'documentos.php';
const CARPETA_ARCHIVOS = __DIR__ . '/archivos/';   // ruta en disco
const RUTA_ARCHIVOS    = 'archivos/';              // ruta guardada en BD
const TAMANO_MAXIMO    = 5 * 1024 * 1024;          // 5 MB

// extensión => tipos MIME aceptados
const EXTENSIONES_PERMITIDAS = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];


// ---------------------------------------------------------------------
// 2. UTILIDADES GENERALES
// ---------------------------------------------------------------------
function escapar($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatearFecha(?string $fecha): string
{
    if (!$fecha) {
        return '—';
    }
    $f = DateTime::createFromFormat('Y-m-d', substr($fecha, 0, 10));
    return $f ? $f->format('d/m/Y') : '—';
}

function claseEstado(string $estado): string
{
    switch ($estado) {
        case 'Al corriente': return 'bg-success';
        case 'Por vencer':   return 'bg-warning text-dark';
        case 'Vencido':      return 'bg-danger';
        default:             return 'bg-secondary';
    }
}

function fechaValida(string $valor): bool
{
    $f = DateTime::createFromFormat('Y-m-d', $valor);
    return $f && $f->format('Y-m-d') === $valor;
}

function valorCampo(array $doc, string $campo, string $defecto = ''): string
{
    return escapar($doc[$campo] ?? $defecto);
}

function valorFecha(array $doc, string $campo): string
{
    return escapar(substr((string) ($doc[$campo] ?? ''), 0, 10));
}

/** Redirige con ?mensaje=... o ?error=... y termina el script. */
function redirigir(string $tipo, string $texto, string $pagina = PAGINA_LISTADO): void
{
    $separador = strpos($pagina, '?') !== false ? '&' : '?';
    header('Location: ' . $pagina . $separador . $tipo . '=' . urlencode($texto));
    exit;
}

/** Guarda lo que escribió el usuario para no perderlo si hay un error. */
function recordarDatos(array $post): void
{
    $_SESSION['datos_documento'] = $post;
}

function recuperarDatos(): array
{
    $datos = $_SESSION['datos_documento'] ?? [];
    unset($_SESSION['datos_documento']);
    return $datos;
}


// ---------------------------------------------------------------------
// 3. CONSULTAS
// ---------------------------------------------------------------------
function obtenerDocumentoPorId($bd, int $id): ?array
{
    $res = pg_query_params(
        $bd,
        "SELECT d.*,
                t.nombre_tipo,
                (d.fecha_vencimiento - CURRENT_DATE) AS dias_restantes,
                CASE
                    WHEN d.fecha_vencimiento IS NULL THEN 'Sin vencimiento'
                    WHEN d.fecha_vencimiento < CURRENT_DATE THEN 'Vencido'
                    WHEN d.fecha_vencimiento <= CURRENT_DATE + COALESCE(t.dias_alerta_previa, 30)
                         THEN 'Por vencer'
                    ELSE 'Al corriente'
                END AS estado_calculado
         FROM tb_documentos d
         LEFT JOIN tb_tipo_documentos t ON t.id_tipo_documento = d.id_tipo_documento
         WHERE d.id_documento = $1",
        [$id]
    );

    if (!$res) {
        throw new RuntimeException(pg_last_error($bd));
    }

    return pg_fetch_assoc($res) ?: null;
}

/** Tipos activos (más el tipo actual del documento, aunque esté inactivo). */
function obtenerTiposActivos($bd, ?int $incluirId = null): array
{
    $res = pg_query_params(
        $bd,
        "SELECT id_tipo_documento, nombre_tipo
         FROM tb_tipo_documentos
         WHERE activo = TRUE OR id_tipo_documento = $1
         ORDER BY nombre_tipo ASC",
        [$incluirId ?? 0]
    );

    if (!$res) {
        throw new RuntimeException(pg_last_error($bd));
    }

    return pg_fetch_all($res) ?: [];
}

function tipoExiste($bd, int $id): bool
{
    $res = pg_query_params(
        $bd,
        "SELECT 1 FROM tb_tipo_documentos WHERE id_tipo_documento = $1",
        [$id]
    );

    if (!$res) {
        throw new RuntimeException(pg_last_error($bd));
    }

    return pg_num_rows($res) > 0;
}


// ---------------------------------------------------------------------
// 4. VALIDACIÓN DEL FORMULARIO
// ---------------------------------------------------------------------
/**
 * Limpia y valida los datos. Si algo está mal lanza
 * InvalidArgumentException con el mensaje para el usuario.
 */
function leerDatosDocumento(array $post): array
{
    $idTipo    = $post['id_tipo_documento'] ?? '';
    $nombre    = trim($post['nombre_documento'] ?? '');
    $autoridad = trim($post['autoridad_emisora'] ?? '');
    $folio     = trim($post['numero_folio'] ?? '');
    $emision   = trim($post['fecha_emision'] ?? '');
    $venc      = trim($post['fecha_vencimiento'] ?? '');
    $obs       = trim($post['observaciones'] ?? '');

    if (!ctype_digit((string) $idTipo)) {
        throw new InvalidArgumentException('Selecciona un tipo de documento.');
    }
    if ($nombre === '') {
        throw new InvalidArgumentException('El nombre del documento es obligatorio.');
    }
    if (mb_strlen($nombre) > 200) {
        throw new InvalidArgumentException('El nombre no puede pasar de 200 caracteres.');
    }
    if (mb_strlen($autoridad) > 150) {
        throw new InvalidArgumentException('La autoridad emisora no puede pasar de 150 caracteres.');
    }
    if (mb_strlen($folio) > 100) {
        throw new InvalidArgumentException('El folio no puede pasar de 100 caracteres.');
    }
    if ($emision !== '' && !fechaValida($emision)) {
        throw new InvalidArgumentException('La fecha de emisión no es válida.');
    }
    if ($venc !== '' && !fechaValida($venc)) {
        throw new InvalidArgumentException('La fecha de vencimiento no es válida.');
    }
    if ($emision !== '' && $venc !== '' && $venc < $emision) {
        throw new InvalidArgumentException('El vencimiento no puede ser anterior a la emisión.');
    }

    return [
        'id_tipo_documento' => (int) $idTipo,
        'nombre_documento'  => $nombre,
        'autoridad_emisora' => $autoridad !== '' ? $autoridad : null,
        'numero_folio'      => $folio     !== '' ? $folio     : null,
        'fecha_emision'     => $emision   !== '' ? $emision   : null,
        'fecha_vencimiento' => $venc      !== '' ? $venc      : null,
        'observaciones'     => $obs       !== '' ? $obs       : null,
    ];
}


// ---------------------------------------------------------------------
// 5. ARCHIVOS ADJUNTOS
// ---------------------------------------------------------------------
/**
 * Sube el archivo (si se envió uno) y regresa la ruta a guardar en BD.
 * Regresa null si no se seleccionó archivo.
 */
function subirArchivo(?array $archivo): ?string
{
    if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('No se pudo subir el archivo. Intenta de nuevo.');
    }

    if ($archivo['size'] > TAMANO_MAXIMO) {
        throw new InvalidArgumentException('El archivo no debe pasar de 5 MB.');
    }

    $ext = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));

    if (!isset(EXTENSIONES_PERMITIDAS[$ext])) {
        throw new InvalidArgumentException('Solo se permiten archivos PDF, JPG o PNG.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);

    if (!in_array($mime, EXTENSIONES_PERMITIDAS[$ext], true)) {
        throw new InvalidArgumentException('El contenido del archivo no coincide con su extensión.');
    }

    if (!is_dir(CARPETA_ARCHIVOS) && !mkdir(CARPETA_ARCHIVOS, 0755, true)) {
        throw new RuntimeException('No se pudo crear la carpeta de archivos.');
    }

    $nombre = bin2hex(random_bytes(12)) . '.' . $ext;

    if (!move_uploaded_file($archivo['tmp_name'], CARPETA_ARCHIVOS . $nombre)) {
        throw new RuntimeException('No se pudo guardar el archivo en el servidor.');
    }

    return RUTA_ARCHIVOS . $nombre;
}

function borrarArchivo(?string $ruta): void
{
    if (!$ruta) {
        return;
    }

    // basename() evita que borren archivos fuera de la carpeta
    $archivo = CARPETA_ARCHIVOS . basename($ruta);

    if (is_file($archivo)) {
        @unlink($archivo);
    }
}

function urlArchivo(string $ruta): string
{
    return RUTA_ARCHIVOS . rawurlencode(basename($ruta));
}


// ---------------------------------------------------------------------
// 6. PLANTILLA HTML (encabezado y cierre de las páginas)
// ---------------------------------------------------------------------
function iniciarPagina(string $titulo): void
{
    ?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= escapar($titulo) ?> - <?= NOMBRE_SISTEMA ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        body { background-color: #f4f6f9; font-family: Arial, sans-serif; }
        .contenedor { max-width: 1100px; margin: 35px auto; }
        .titulo { font-weight: 700; color: #243447; }
        .card { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.06); }
        .form-label { font-weight: 600; }
        .dato-etiqueta { color: #6c757d; font-size: .85rem; margin-bottom: 2px; }
        .dato-valor { font-weight: 600; margin-bottom: 16px; }
    </style>
</head>

<body>
<div class="container contenedor">
    <?php
}

function cerrarPagina(): void
{
    ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <?php
}

function mostrarAlertas(?string $mensaje, ?string $error): void
{
    if ($mensaje) {
        echo '<div class="alert alert-success alert-dismissible fade show">'
           . escapar($mensaje)
           . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }

    if ($error) {
        echo '<div class="alert alert-danger alert-dismissible fade show">'
           . escapar($error)
           . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}