
<?php
// =====================================================================
// tipos_documentos.php
// Catálogo de tipos de documentos
// =====================================================================

// ---------------------------------------------------------------------
// 1. CONFIGURACIÓN Y CONSTANTES
// ---------------------------------------------------------------------
require_once __DIR__ . '/../clases/conexion.php';

const NOMBRE_SISTEMA = 'SIPV';

const PERIODICIDADES = [
    'Mensual',
    'Trimestral',
    'Semestral',
    'Anual',
    'Bienal',
    'Personalizada',
    'Sin vencimiento',
];

// ---------------------------------------------------------------------
// 2. FUNCIONES AUXILIARES
// ---------------------------------------------------------------------
function escapar($valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

// ---------------------------------------------------------------------
// 3. FUNCIONES DE DATOS
// ---------------------------------------------------------------------
function obtenerTipoPorId($bd, int $id): ?array
{
    $sql = "
        SELECT *
        FROM tb_tipo_documentos
        WHERE id_tipo_documento = $1
    ";

    $resultado = pg_query_params($bd, $sql, [$id]);

    if (!$resultado) {
        throw new Exception(pg_last_error($bd));
    }

    return pg_fetch_assoc($resultado) ?: null;
}

function obtenerTipos($bd): array
{
    $sql = "
        SELECT *
        FROM tb_tipo_documentos
        ORDER BY activo DESC, nombre_tipo ASC
    ";

    $resultado = pg_query($bd, $sql);

    if (!$resultado) {
        throw new Exception(pg_last_error($bd));
    }

    $tipos = [];

    while ($fila = pg_fetch_assoc($resultado)) {
        $tipos[] = $fila;
    }

    return $tipos;
}

// ---------------------------------------------------------------------
// 4. LÓGICA DE LA PÁGINA
// ---------------------------------------------------------------------
$tipoEditar = null;
$tipos = [];
$errorBD = null;

$conexion = new Conexion();
$bd = $conexion->conectar();

try {

    if (isset($_GET['editar']) && ctype_digit($_GET['editar'])) {
        $tipoEditar = obtenerTipoPorId($bd, (int)$_GET['editar']);
    }

    $tipos = obtenerTipos($bd);

} catch (Throwable $e) {

    error_log('tipos_documentos.php: ' . $e->getMessage());

    $errorBD = 'No se pudo cargar la información. Intenta de nuevo más tarde.';
}

// ---------------------------------------------------------------------
// 5. VARIABLES PARA LA VISTA
// ---------------------------------------------------------------------
$esEdicion = $tipoEditar !== null;

$accionFormulario = $esEdicion
    ? 'actualizar_tipo.php'
    : 'guardar_tipo.php';

$periodicidadActual = $tipoEditar['periodicidad_revision'] ?? '';

$mensaje = $_GET['mensaje'] ?? null;
$error = $errorBD ?? ($_GET['error'] ?? null);

?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tipos de documentos - <?= NOMBRE_SISTEMA ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        body {
            background-color: #f4f6f9;
            font-family: Arial, sans-serif;
        }

        .contenedor {
            max-width: 1200px;
            margin: 35px auto;
        }

        .titulo {
            font-weight: 700;
            color: #243447;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,.06);
        }

        .tabla th {
            background-color: #263746;
            color: #fff;
            white-space: nowrap;
        }

        .tabla td {
            vertical-align: middle;
        }

        .form-label {
            font-weight: 600;
        }
    </style>
</head>

<body>

<div class="container contenedor">

    <!-- ===== ENCABEZADO ===== -->
    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h2 class="titulo">
                <i class="fas fa-folder-open me-2"></i>
                Tipos de documentos
            </h2>

            <p class="text-muted mb-0">
                Administración del catálogo de documentos del <?= NOMBRE_SISTEMA ?>
            </p>
        </div>

        <a href="documentos.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-1"></i>
            Regresar
        </a>

    </div>

    <!-- ===== MENSAJES ===== -->
    <?php if ($mensaje): ?>

        <div class="alert alert-success alert-dismissible fade show">
            <?= escapar($mensaje) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert alert-danger alert-dismissible fade show">
            <?= escapar($error) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>

    <?php endif; ?>

    <!-- ===== FORMULARIO ===== -->
    <div class="card mb-4">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">

                <?php if ($esEdicion): ?>

                    <i class="fas fa-edit me-2"></i>
                    Editar tipo de documento

                <?php else: ?>

                    <i class="fas fa-plus-circle me-2"></i>
                    Registrar nuevo tipo de documento

                <?php endif; ?>

            </h5>

        </div>

        <div class="card-body">

            <form method="POST" action="<?= escapar($accionFormulario) ?>">

                <?php if ($esEdicion): ?>

                    <input
                        type="hidden"
                        name="id_tipo_documento"
                        value="<?= escapar($tipoEditar['id_tipo_documento']) ?>"
                    >

                <?php endif; ?>

                <div class="row">

                    <div class="col-md-6 mb-3">

                        <label class="form-label">
                            Nombre del documento *
                        </label>

                        <input
                            type="text"
                            name="nombre_tipo"
                            class="form-control"
                            maxlength="150"
                            value="<?= escapar($tipoEditar['nombre_tipo'] ?? '') ?>"
                            placeholder="Ej. Dictamen de instalación eléctrica"
                            required
                        >

                    </div>

                    <div class="col-md-3 mb-3">

                        <label class="form-label">
                            Periodicidad de revisión
                        </label>

                        <select name="periodicidad_revision" class="form-select">

                            <option value="">Sin especificar</option>

                            <?php foreach (PERIODICIDADES as $p): ?>

                                <option
                                    value="<?= escapar($p) ?>"
                                    <?= $periodicidadActual === $p ? 'selected' : '' ?>
                                >
                                    <?= escapar($p) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3 mb-3">

                        <label class="form-label">
                            Días de alerta previa
                        </label>

                        <input
                            type="number"
                            name="dias_alerta_previa"
                            class="form-control"
                            min="0"
                            max="365"
                            value="<?= escapar($tipoEditar['dias_alerta_previa'] ?? 30) ?>"
                            required
                        >

                    </div>

                    <div class="col-md-6 mb-3">

                        <label class="form-label">
                            Descripción
                        </label>

                        <textarea
                            name="descripcion"
                            class="form-control"
                            rows="3"
                            placeholder="Descripción del tipo de documento"
                        ><?= escapar($tipoEditar['descripcion'] ?? '') ?></textarea>

                    </div>

                    <div class="col-md-6 mb-3">

                        <label class="form-label">
                            Normativa aplicable
                        </label>

                        <textarea
                            name="normativa_aplica"
                            class="form-control"
                            rows="3"
                            placeholder="Normativa relacionada (si aplica)"
                        ><?= escapar($tipoEditar['normativa_aplica'] ?? '') ?></textarea>

                    </div>

                </div>

                <div class="d-flex gap-2">

                    <button type="submit" class="btn btn-primary">

                        <i class="fas fa-save me-1"></i>

                        <?= $esEdicion ? 'Actualizar tipo' : 'Guardar tipo' ?>

                    </button>

                    <?php if ($esEdicion): ?>

                        <a href="tipos_documentos.php" class="btn btn-secondary">
                            Cancelar edición
                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </div>

    </div>

    <!-- ===== TABLA ===== -->
    <div class="card">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">
                <i class="fas fa-list me-2"></i>
                Tipos de documentos registrados
            </h5>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover tabla">

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Periodicidad</th>
                            <th>Días de alerta</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($tipos)): ?>

                        <tr>

                            <td colspan="6" class="text-center text-muted">
                                No hay tipos de documentos registrados.
                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($tipos as $tipo): ?>

                            <tr>

                                <td>
                                    <?= escapar($tipo['id_tipo_documento']) ?>
                                </td>

                                <td>

                                    <strong>
                                        <?= escapar($tipo['nombre_tipo']) ?>
                                    </strong>

                                    <br>

                                    <small class="text-muted">
                                        <?= escapar($tipo['descripcion']) ?>
                                    </small>

                                </td>

                                <td>
                                    <?= escapar($tipo['periodicidad_revision'] ?: 'Sin especificar') ?>
                                </td>

                                <td>
                                    <?= escapar($tipo['dias_alerta_previa'] ?? 0) ?> días
                                </td>

                                <td>

                                    <?php if ($tipo['activo'] === 't' || $tipo['activo'] === true): ?>

                                        <span class="badge bg-success">
                                            Activo
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Inactivo
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="d-flex gap-2">

                                        <a
                                            href="tipos_documentos.php?editar=<?= escapar($tipo['id_tipo_documento']) ?>"
                                            class="btn btn-sm btn-warning"
                                            title="Editar"
                                        >
                                            <i class="fas fa-edit"></i>
                                        </a>

                                        <?php if ($tipo['activo'] === 't' || $tipo['activo'] === true): ?>

                                            <form
                                                method="POST"
                                                action="desactivar_tipo.php"
                                                onsubmit="return confirm('¿Deseas desactivar este tipo de documento?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="id_tipo_documento"
                                                    value="<?= escapar($tipo['id_tipo_documento']) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn btn-sm btn-danger"
                                                    title="Desactivar"
                                                >
                                                    <i class="fas fa-ban"></i>
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
