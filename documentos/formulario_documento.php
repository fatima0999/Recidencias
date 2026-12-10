
<?php
// =====================================================================
// formulario_documento.php
// Formulario compartido para registrar y editar documentos
// =====================================================================

require_once __DIR__ . '/documentos_comun.php';

$doc = $doc ?? [];
$tipos = $tipos ?? [];
$areas = $areas ?? [];
$areasSeleccionadas = $areasSeleccionadas ?? [];

$accionFormulario = $accionFormulario ?? 'guardar_documento.php';
$esEdicion = $esEdicion ?? false;

?>

<form method="POST"
      action="<?= escapar($accionFormulario) ?>"
      enctype="multipart/form-data">

    <?php if ($esEdicion): ?>

        <input type="hidden"
               name="id_documento"
               value="<?= valorCampo($doc, 'id_documento') ?>">

    <?php endif; ?>

    <div class="row">

        <!-- ==========================================
             TIPO DE DOCUMENTO
        ========================================== -->
        <div class="col-md-6 mb-3">

            <label class="form-label">Tipo de documento *</label>

            <select name="id_tipo_documento"
                    class="form-select"
                    required>

                <option value="">Selecciona un tipo...</option>

                <?php foreach ($tipos as $tipo): ?>

                    <option
                        value="<?= escapar($tipo['id_tipo_documento']) ?>"
                        <?= (string)($doc['id_tipo_documento'] ?? '') ===
                            (string)$tipo['id_tipo_documento'] ? 'selected' : '' ?>>

                        <?= escapar($tipo['nombre_tipo']) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <!-- ==========================================
             NOMBRE DEL DOCUMENTO
        ========================================== -->
        <div class="col-md-6 mb-3">

            <label class="form-label">Nombre del documento *</label>

            <input type="text"
                   name="nombre_documento"
                   class="form-control"
                   maxlength="200"
                   required
                   value="<?= valorCampo($doc, 'nombre_documento') ?>"
                   placeholder="Ej. Dictamen eléctrico">

        </div>

        <!-- ==========================================
             AUTORIDAD EMISORA
        ========================================== -->
        <div class="col-md-6 mb-3">

            <label class="form-label">Autoridad emisora</label>

            <input type="text"
                   name="autoridad_emisora"
                   class="form-control"
                   maxlength="150"
                   value="<?= valorCampo($doc, 'autoridad_emisora') ?>"
                   placeholder="Ej. Protección Civil, PROFECO">

        </div>

        <!-- ==========================================
             NÚMERO DE FOLIO
        ========================================== -->
        <div class="col-md-6 mb-3">

            <label class="form-label">Número de folio</label>

            <input type="text"
                   name="numero_folio"
                   class="form-control"
                   maxlength="100"
                   value="<?= valorCampo($doc, 'numero_folio') ?>">

        </div>

        <!-- ==========================================
             FECHA DE EMISIÓN
        ========================================== -->
        <div class="col-md-3 mb-3">

            <label class="form-label">Fecha de emisión</label>

            <input type="date"
                   name="fecha_emision"
                   class="form-control"
                   value="<?= valorFecha($doc, 'fecha_emision') ?>">

        </div>

        <!-- ==========================================
             FECHA DE VENCIMIENTO
        ========================================== -->
        <div class="col-md-3 mb-3">

            <label class="form-label">Fecha de vencimiento</label>

            <input type="date"
                   name="fecha_vencimiento"
                   class="form-control"
                   value="<?= valorFecha($doc, 'fecha_vencimiento') ?>">

            <div class="form-text">
                Déjala vacía si el documento no vence.
            </div>

        </div>

        <!-- ==========================================
             ÁREAS RELACIONADAS
        ========================================== -->
        <div class="col-12 mb-3">

            <label class="form-label">
                Áreas relacionadas
            </label>

            <div class="border rounded p-3">

                <p class="text-muted small">
                    Selecciona una o varias áreas a las que corresponde este documento.
                </p>

                <?php if (empty($areas)): ?>

                    <p class="text-muted mb-0">
                        No hay áreas activas registradas.
                    </p>

                <?php else: ?>

                    <div class="row">

                        <?php foreach ($areas as $area): ?>

                            <div class="col-md-4 col-sm-6 mb-2">

                                <div class="form-check">

                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        name="areas[]"
                                        value="<?= (int)$area['id_area'] ?>"
                                        id="area_<?= (int)$area['id_area'] ?>"
                                        <?= in_array(
                                            (int)$area['id_area'],
                                            $areasSeleccionadas,
                                            true
                                        ) ? 'checked' : '' ?>
                                    >

                                    <label
                                        class="form-check-label"
                                        for="area_<?= (int)$area['id_area'] ?>">

                                        <?= escapar($area['nombre_area']) ?>

                                        <?php if (!empty($area['nivel'])): ?>
                                            <small class="text-muted">
                                                (<?= escapar($area['nivel']) ?>)
                                            </small>
                                        <?php endif; ?>

                                    </label>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>

        </div>

        <!-- ==========================================
             ARCHIVO ADJUNTO
        ========================================== -->
        <div class="col-md-6 mb-3">

            <label class="form-label">
                Archivo (PDF, JPG o PNG, máx. 5 MB)
            </label>

            <input type="file"
                   name="archivo"
                   class="form-control"
                   accept=".pdf,.jpg,.jpeg,.png">

            <?php if ($esEdicion && !empty($doc['ruta_archivo'])): ?>

                <div class="form-text">

                    Archivo actual:

                    <a href="<?= escapar(urlArchivo($doc['ruta_archivo'])) ?>"
                       target="_blank">

                        <?= escapar(basename($doc['ruta_archivo'])) ?>

                    </a>

                    — si no eliges otro, se conserva.

                </div>

                <div class="form-check mt-1">

                    <input
                        class="form-check-input"
                        type="checkbox"
                        name="quitar_archivo"
                        value="1"
                        id="quitar_archivo">

                    <label class="form-check-label"
                           for="quitar_archivo">

                        Quitar el archivo actual

                    </label>

                </div>

            <?php endif; ?>

        </div>

        <!-- ==========================================
             OBSERVACIONES
        ========================================== -->
        <div class="col-12 mb-3">

            <label class="form-label">Observaciones</label>

            <textarea
                name="observaciones"
                class="form-control"
                rows="3"
                placeholder="Notas adicionales (opcional)"><?= valorCampo($doc, 'observaciones') ?></textarea>

        </div>

    </div>

    <!-- ==========================================
         BOTONES
    ========================================== -->
    <div class="d-flex gap-2">

        <button type="submit" class="btn btn-primary">

            <i class="fas fa-save me-1"></i>

            <?= $esEdicion ? 'Actualizar documento' : 'Guardar documento' ?>

        </button>

        <a href="documentos.php" class="btn btn-secondary">
            Cancelar
        </a>

    </div>

</form>
