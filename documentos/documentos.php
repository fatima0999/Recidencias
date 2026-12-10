
<?php
// =====================================================================
// documentos.php
// Listado general de documentos del SIPV
// =====================================================================

require_once __DIR__ . '/documentos_comun.php';

// ==========================================
// CONEXIÓN
// ==========================================
try {
    $bd = (new Conexion())->conectar();

    // ==========================================
    // CONSULTAR DOCUMENTOS
    // ==========================================
    $sql = "
        SELECT
            d.id_documento,
            d.nombre_documento,
            d.numero_folio,
            d.fecha_emision,
            d.fecha_vencimiento,
            d.estado,
            t.nombre_tipo,
            CASE
                WHEN d.fecha_vencimiento IS NULL THEN 'Sin vencimiento'
                WHEN d.fecha_vencimiento < CURRENT_DATE THEN 'Vencido'
                WHEN d.fecha_vencimiento <= CURRENT_DATE
                     + COALESCE(t.dias_alerta_previa, 30)
                    THEN 'Por vencer'
                ELSE 'Al corriente'
            END AS estado_calculado
        FROM tb_documentos d
        LEFT JOIN tb_tipo_documentos t
            ON t.id_tipo_documento = d.id_tipo_documento
        ORDER BY d.fecha_vencimiento ASC NULLS LAST,
                 d.nombre_documento ASC
    ";

    $resultado = pg_query($bd, $sql);

    if (!$resultado) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $documentos = pg_fetch_all($resultado) ?: [];

} catch (Throwable $e) {
    error_log('documentos.php: ' . $e->getMessage());
    $documentos = [];
    $errorConsulta = 'No se pudieron cargar los documentos.';
}

// ==========================================
// MENSAJES
// ==========================================
$mensaje = $_GET['mensaje'] ?? null;
$error = $_GET['error'] ?? ($errorConsulta ?? null);

// ==========================================
// MOSTRAR PÁGINA
// ==========================================
iniciarPagina('Documentos');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">

    <div>
        <h2 class="titulo">
            <i class="fas fa-file-contract me-2"></i>
            Documentos
        </h2>

        <p class="text-muted mb-0">
            Administración y seguimiento de documentos
        </p>
    </div>

    <a href="registrar_documento.php" class="btn btn-primary">
        <i class="fas fa-plus me-1"></i>
        Registrar documento
    </a>

</div>

<?php mostrarAlertas($mensaje, $error); ?>

<!-- ==========================================
     RESUMEN
========================================== -->
<div class="row g-3 mb-4">

    <?php
    $total = count($documentos);
    $alCorriente = 0;
    $porVencer = 0;
    $vencidos = 0;
    $sinVencimiento = 0;

    foreach ($documentos as $documento) {
        switch ($documento['estado_calculado']) {
            case 'Al corriente':
                $alCorriente++;
                break;

            case 'Por vencer':
                $porVencer++;
                break;

            case 'Vencido':
                $vencidos++;
                break;

            case 'Sin vencimiento':
                $sinVencimiento++;
                break;
        }
    }
    ?>

    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1">Total de documentos</p>
                <h3 class="mb-0"><?= $total ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1">Al corriente</p>
                <h3 class="text-success mb-0"><?= $alCorriente ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1">Por vencer</p>
                <h3 class="text-warning mb-0"><?= $porVencer ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1">Vencidos</p>
                <h3 class="text-danger mb-0"><?= $vencidos ?></h3>
            </div>
        </div>
    </div>

</div>

<!-- ==========================================
     TABLA DE DOCUMENTOS
========================================== -->
<div class="card">

    <div class="card-header bg-white py-3">

        <div class="row g-2">

            <div class="col-md-8">
                <input
                    type="text"
                    id="buscarDocumento"
                    class="form-control"
                    placeholder="Buscar por nombre, tipo o folio..."
                >
            </div>

            <div class="col-md-4">
                <select id="filtroEstado" class="form-select">
                    <option value="">Todos los estados</option>
                    <option value="Al corriente">Al corriente</option>
                    <option value="Por vencer">Por vencer</option>
                    <option value="Vencido">Vencido</option>
                    <option value="Sin vencimiento">Sin vencimiento</option>
                </select>
            </div>

        </div>

    </div>

    <div class="card-body">

        <div class="table-responsive">

            <table class="table table-hover align-middle" id="tablaDocumentos">

                <thead class="table-light">
                    <tr>
                        <th>Documento</th>
                        <th>Tipo</th>
                        <th>Folio</th>
                        <th>Emisión</th>
                        <th>Vencimiento</th>
                        <th>Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($documentos)): ?>

                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                No hay documentos registrados.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($documentos as $documento): ?>

                            <tr
                                data-estado="<?= escapar($documento['estado_calculado']) ?>"
                            >

                                <td>
                                    <strong>
                                        <?= escapar($documento['nombre_documento']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= escapar($documento['nombre_tipo'] ?? 'Sin tipo') ?>
                                </td>

                                <td>
                                    <?= escapar($documento['numero_folio'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= formatearFecha($documento['fecha_emision']) ?>
                                </td>

                                <td>
                                    <?= formatearFecha($documento['fecha_vencimiento']) ?>
                                </td>

                                <td>
                                    <span class="badge <?= claseEstado($documento['estado_calculado']) ?>">
                                        <?= escapar($documento['estado_calculado']) ?>
                                    </span>
                                </td>

                                <td class="text-center">

                                    <div class="d-flex justify-content-center gap-1">

                                        <a
                                            href="ver_documento.php?id=<?= (int)$documento['id_documento'] ?>"
                                            class="btn btn-sm btn-info text-white"
                                            title="Ver documento"
                                        >
                                            <i class="fas fa-eye"></i>
                                        </a>

                                        <a
                                            href="editar_documento.php?id=<?= (int)$documento['id_documento'] ?>"
                                            class="btn btn-sm btn-warning"
                                            title="Editar documento"
                                        >
                                            <i class="fas fa-edit"></i>
                                        </a>

                                        <form
                                            action="eliminar_documento.php"
                                            method="POST"
                                            onsubmit="return confirm('¿Estás seguro de eliminar este documento?');"
                                        >
                                            <input
                                                type="hidden"
                                                name="id_documento"
                                                value="<?= (int)$documento['id_documento'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-sm btn-danger"
                                                title="Eliminar documento"
                                            >
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>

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

<!-- ==========================================
     BUSCADOR Y FILTRO
========================================== -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    const buscar = document.getElementById('buscarDocumento');
    const filtro = document.getElementById('filtroEstado');
    const filas = document.querySelectorAll('#tablaDocumentos tbody tr');

    function filtrarDocumentos() {

        const texto = buscar.value.toLowerCase().trim();
        const estado = filtro.value;

        filas.forEach(function (fila) {

            const contenido = fila.textContent.toLowerCase();
            const estadoFila = fila.dataset.estado || '';

            const coincideTexto = contenido.includes(texto);
            const coincideEstado = estado === '' || estadoFila === estado;

            fila.style.display =
                coincideTexto && coincideEstado ? '' : 'none';

        });

    }

    buscar.addEventListener('input', filtrarDocumentos);
    filtro.addEventListener('change', filtrarDocumentos);

});
</script>

<?php cerrarPagina(); ?>
