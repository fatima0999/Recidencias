
<?php
// =====================================================================
// editar_documento.php
// Formulario para editar un documento existente (?id=...)
// =====================================================================

require_once __DIR__ . '/documentos_comun.php';

// ==========================================
// VALIDAR IDENTIFICADOR
// ==========================================
if (
    !isset($_GET['id']) ||
    !ctype_digit((string)$_GET['id']) ||
    (int)$_GET['id'] <= 0
) {
    redirigir('error', 'Documento no válido.');
}

$idDocumento = (int) $_GET['id'];

$doc = null;
$tipos = [];
$areas = [];
$areasSeleccionadas = [];

// ==========================================
// CONSULTAR DOCUMENTO Y ÁREAS
// ==========================================
try {

    $bd = (new Conexion())->conectar();

    // Consultar documento
    $doc = obtenerDocumentoPorId($bd, $idDocumento);

    if (!$doc) {
        redirigir('error', 'El documento no existe.');
    }

    // Consultar tipos de documentos
    $tipos = obtenerTiposActivos(
        $bd,
        (int) $doc['id_tipo_documento']
    );

    // ==========================================
    // CONSULTAR ÁREAS ACTIVAS
    // ==========================================
    $consultaAreas = pg_query(
        $bd,
        "SELECT id_area, nombre_area, nivel
         FROM tb_areas
         WHERE activo = TRUE
         ORDER BY nivel ASC, nombre_area ASC"
    );

    if (!$consultaAreas) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $areas = pg_fetch_all($consultaAreas) ?: [];

    // ==========================================
    // CONSULTAR ÁREAS ASOCIADAS AL DOCUMENTO
    // ==========================================
    $consultaSeleccionadas = pg_query_params(
        $bd,
        "SELECT id_area
         FROM tb_areas_documentos
         WHERE id_documento = $1",
        [$idDocumento]
    );

    if (!$consultaSeleccionadas) {
        throw new RuntimeException(pg_last_error($bd));
    }

    while ($fila = pg_fetch_assoc($consultaSeleccionadas)) {
        $areasSeleccionadas[] = (int) $fila['id_area'];
    }

} catch (Throwable $e) {

    error_log('editar_documento.php: ' . $e->getMessage());

    redirigir('error', 'No se pudo cargar el documento.');
}

// ==========================================
// RECUPERAR DATOS DEL FORMULARIO
// ==========================================
$datosRecuperados = recuperarDatos();

if (!empty($datosRecuperados)) {

    $doc = array_merge($doc, $datosRecuperados);

    if (isset($datosRecuperados['areas'])) {
        $areasSeleccionadas = array_map(
            'intval',
            $datosRecuperados['areas']
        );
    }
}

$esEdicion = true;

$accionFormulario = 'actualizar_documento.php';

$mensaje = $_GET['mensaje'] ?? null;
$error = $_GET['error'] ?? null;

// ==========================================
// MOSTRAR PÁGINA
// ==========================================
iniciarPagina('Editar documento');

?>

<div class="d-flex justify-content-between align-items-center mb-4">

    <div>

        <h2 class="titulo">
            <i class="fas fa-file-pen me-2"></i>
            Editar documento
        </h2>

        <p class="text-muted mb-0">
            Modifica los datos del documento
        </p>

    </div>

    <a href="documentos.php" class="btn btn-secondary">

        <i class="fas fa-arrow-left me-1"></i>
        Regresar

    </a>

</div>

<?php mostrarAlertas($mensaje, $error); ?>

<div class="card">

    <div class="card-body">

        <?php require __DIR__ . '/formulario_documento.php'; ?>

    </div>

</div>

<?php cerrarPagina(); ?>
