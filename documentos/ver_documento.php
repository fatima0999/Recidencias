<?php
// =====================================================================
// ver_documento.php
// Ficha de detalle de un documento (?id=...)
// =====================================================================
require_once __DIR__ . '/documentos_comun.php';

if (!isset($_GET['id']) || !ctype_digit($_GET['id'])) {
    redirigir('error', 'Documento no válido.');
}

$idDocumento = (int) $_GET['id'];
$doc         = null;

try {
    $bd  = (new Conexion())->conectar();
    $doc = obtenerDocumentoPorId($bd, $idDocumento);

    if (!$doc) {
        redirigir('error', 'El documento no existe.');
    }
} catch (Throwable $e) {
    error_log('ver_documento.php: ' . $e->getMessage());
    redirigir('error', 'No se pudo cargar el documento.');
}

$estado     = $doc['estado_calculado'];
$dias       = $doc['dias_restantes'];
$rutaArchivo = $doc['ruta_archivo'] ?: null;
$extension  = $rutaArchivo ? strtolower(pathinfo($rutaArchivo, PATHINFO_EXTENSION)) : '';
$urlArchivo = $rutaArchivo ? urlArchivo($rutaArchivo) : null;

iniciarPagina('Detalle del documento');
?>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="titulo">
                <i class="fas fa-file-lines me-2"></i><?= escapar($doc['nombre_documento']) ?>
            </h2>
            <p class="text-muted mb-0"><?= escapar($doc['nombre_tipo'] ?? 'Sin tipo') ?></p>
        </div>

        <div class="d-flex gap-2">
            <a href="editar_documento.php?id=<?= $idDocumento ?>" class="btn btn-warning">
                <i class="fas fa-edit me-1"></i>Editar
            </a>
            <a href="documentos.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i>Regresar
            </a>
        </div>
    </div>

    <!-- ===== DATOS ===== -->
    <div class="card mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-circle-info me-2"></i>Información</h5>
            <span class="badge <?= claseEstado($estado) ?> fs-6"><?= escapar($estado) ?></span>
        </div>

        <div class="card-body">
            <div class="row">

                <div class="col-md-4">
                    <div class="dato-etiqueta">Número de folio</div>
                    <div class="dato-valor"><?= escapar($doc['numero_folio'] ?: '—') ?></div>
                </div>

                <div class="col-md-4">
                    <div class="dato-etiqueta">Autoridad emisora</div>
                    <div class="dato-valor"><?= escapar($doc['autoridad_emisora'] ?: '—') ?></div>
                </div>

                <div class="col-md-4">
                    <div class="dato-etiqueta">Tipo de documento</div>
                    <div class="dato-valor"><?= escapar($doc['nombre_tipo'] ?? '—') ?></div>
                </div>

                <div class="col-md-4">
                    <div class="dato-etiqueta">Fecha de emisión</div>
                    <div class="dato-valor"><?= formatearFecha($doc['fecha_emision']) ?></div>
                </div>

                <div class="col-md-4">
                    <div class="dato-etiqueta">Fecha de vencimiento</div>
                    <div class="dato-valor"><?= formatearFecha($doc['fecha_vencimiento']) ?></div>
                </div>

                <div class="col-md-4">
                    <div class="dato-etiqueta">Días para vencer</div>
                    <div class="dato-valor">
                        <?php if ($dias === null): ?>
                            —
                        <?php elseif ((int) $dias < 0): ?>
                            <span class="text-danger"><?= abs((int) $dias) ?> días de atraso</span>
                        <?php else: ?>
                            <?= (int) $dias ?> días
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-12">
                    <div class="dato-etiqueta">Observaciones</div>
                    <div class="dato-valor"><?= nl2br(escapar($doc['observaciones'] ?: '—')) ?></div>
                </div>

            </div>
        </div>
    </div>

    <!-- ===== ARCHIVO ===== -->
    <div class="card">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-paperclip me-2"></i>Archivo adjunto</h5>

            <?php if ($urlArchivo): ?>
                <div class="d-flex gap-2">
                    <a href="<?= escapar($urlArchivo) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-up-right-from-square me-1"></i>Abrir
                    </a>
                    <a href="<?= escapar($urlArchivo) ?>" download class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-download me-1"></i>Descargar
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-body">
            <?php if (!$urlArchivo): ?>
                <p class="text-muted mb-0">Este documento no tiene archivo adjunto.</p>

            <?php elseif ($extension === 'pdf'): ?>
                <iframe src="<?= escapar($urlArchivo) ?>" width="100%" height="600"
                        style="border: 1px solid #dee2e6; border-radius: 8px;"></iframe>

            <?php else: ?>
                <img src="<?= escapar($urlArchivo) ?>" alt="Documento" class="img-fluid rounded border">
            <?php endif; ?>
        </div>
    </div>

<?php cerrarPagina(); ?>