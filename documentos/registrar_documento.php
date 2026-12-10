
<?php
// =====================================================================
// registrar_documento.php
// Formulario para registrar un nuevo documento
// =====================================================================

require_once __DIR__ . '/documentos_comun.php';

// ==========================================
// INICIALIZAR VARIABLES
// ==========================================
$doc = [];
$tipos = [];
$areas = [];
$areasSeleccionadas = [];

$esEdicion = false;

$accionFormulario = 'guardar_documento.php';

// ==========================================
// CONSULTAR TIPOS Y ÁREAS
// ==========================================
try {

    $bd = (new Conexion())->conectar();

    // ==========================================
    // CONSULTAR TIPOS DE DOCUMENTOS ACTIVOS
    // ==========================================
    $consultaTipos = pg_query(
        $bd,
        "SELECT id_tipo_documento, nombre_tipo
         FROM tb_tipo_documentos
         WHERE activo = TRUE
         ORDER BY nombre_tipo ASC"
    );

    if (!$consultaTipos) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $tipos = pg_fetch_all($consultaTipos) ?: [];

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

} catch (Throwable $e) {

    error_log('registrar_documento.php: ' . $e->getMessage());

    redirigir(
        'error',
        'No se pudieron cargar los datos del formulario.'
    );
}

// ==========================================
// RECUPERAR DATOS SI HUBO UN ERROR
// ==========================================
$datosRecuperados = recuperarDatos();

if (!empty($datosRecuperados)) {

    $doc = array_merge($doc, $datosRecuperados);

    if (isset($datosRecuperados['areas']) &&
        is_array($datosRecuperados['areas'])) {

        $areasSeleccionadas = array_map(
            'intval',
            $datosRecuperados['areas']
        );
    }
}

// ==========================================
// MENSAJES
// ==========================================
$mensaje = $_GET['mensaje'] ?? null;
$error = $_GET['error'] ?? null;

// ==========================================
// MOSTRAR PÁGINA
// ==========================================
iniciarPagina('Registrar documento');

?>

<div class="d-flex justify-content-between align-items-center mb-4">

    <div>

        <h2 class="titulo">
            <i class="fas fa-file-circle-plus me-2"></i>
            Registrar documento
        </h2>

        <p class="text-muted mb-0">
            Registra un nuevo documento en el sistema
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
