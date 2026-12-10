<?php
/* ==========================================================
   SIPV — REGISTRAR DOCUMENTO (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/documentos/agregar_documento.php
   Se muestra como ventana sobre la lista de documentos.
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

if (empty($_SESSION['csrf_documentos'])) {
    $_SESSION['csrf_documentos'] = bin2hex(random_bytes(16));
}

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Tipos activos (con su categoría) */
$tipos = [];
$rt = pg_query(
    $conexion,
    "SELECT id_tipo_documento, nombre_tipo, categoria
     FROM public.tb_tipo_documentos
     WHERE activo = TRUE
     ORDER BY nombre_tipo"
);
if ($rt) {
    $tipos = pg_fetch_all($rt) ?: [];
}

/* Áreas del Primer nivel */
$areas = [];
$ra = pg_query_params(
    $conexion,
    "SELECT id_area, nombre_area
     FROM public.tb_areas
     WHERE nivel = $1 AND COALESCE(activo, TRUE) = TRUE
     ORDER BY nombre_area",
    [$NIVEL]
);
if ($ra) {
    $areas = pg_fetch_all($ra) ?: [];
}

$error = $_GET['err'] ?? '';
$prev  = $_SESSION['documento_previo'] ?? [];
unset($_SESSION['documento_previo']);

$prevAreas = array_map('intval', $prev['areas'] ?? []);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar documento - Primer nivel | SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --negro: #0b0b0d; --rojo: #bb0a21; }

        html, body { height: 100%; margin: 0; }
        body { font-family: "Segoe UI", system-ui, sans-serif; color: #111; overflow: hidden; }

        .fondo-listado {
            position: fixed; inset: 0; width: 100%; height: 100%; border: 0; background: #fff;
            pointer-events: none;
        }
        .overlay { position: fixed; inset: 0; background: rgba(0,0,0,.60); }

        .popup {
            position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);
            width: min(880px, 94vw); max-height: 94vh; display: flex; flex-direction: column;
            background: #fff; border-radius: 10px; overflow: hidden;
            box-shadow: 0 20px 60px rgba(0,0,0,.5);
        }
        .modal-encabezado {
            background: var(--negro); color: #fff; border-bottom: 3px solid var(--rojo);
            padding: 14px 22px; display: flex; align-items: center; justify-content: space-between;
        }
        .modal-encabezado small { display: block; color: #cfd1d6; font-weight: 400; }
        .modal-encabezado a { color: #fff; font-size: 1.8rem; line-height: 1; text-decoration: none; }
        .modal-encabezado a:hover { color: var(--rojo); }

        form { display: flex; flex-direction: column; min-height: 0; }
        .form {
            padding: 18px 24px; overflow-y: auto;
            display: grid; grid-template-columns: 1fr 1fr; gap: 12px 18px;
        }
        .ancho { grid-column: 1 / -1; }
        .form label.t { font-weight: 700; font-size: .85rem; margin-bottom: 3px; display: block; }
        .form .form-control, .form .form-select { border: 1.5px solid #cfd3da; border-radius: 8px; }
        .form .form-control:focus, .form .form-select:focus {
            border-color: var(--rojo); box-shadow: 0 0 0 .2rem rgba(187,10,33,.18);
        }

        .areas {
            border: 1.5px solid #111; border-radius: 8px; padding: 10px 14px;
            max-height: 170px; overflow: auto;
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px 14px; font-size: .9rem;
        }
        .areas label { display: flex; gap: 6px; align-items: flex-start; cursor: pointer; }
        .areas input, .todas input { accent-color: var(--rojo); margin-top: 3px; }
        .todas { margin-top: 6px; font-size: .85rem; }
        .todas a { color: var(--rojo); font-weight: 700; text-decoration: none; cursor: pointer; }
        .todas a:hover { text-decoration: underline; }

        .acciones-form {
            padding: 14px 24px; border-top: 1px solid #ddd; background: #fff;
            display: flex; justify-content: flex-end; gap: 10px;
        }
        .btn-o, .btn-k { border-width: 2px; font-weight: 700; border-radius: 8px; background: #fff; padding: 8px 20px; }
        .btn-o { color: var(--rojo); border-color: var(--rojo); }
        .btn-o:hover { background: var(--rojo); color: #fff; border-color: var(--rojo); }
        .btn-k { color: #111; border-color: #111; }
        .btn-k:hover { background: #111; color: #fff; }

        .error {
            background: #fde4e7; color: #a3081c; border: 1px solid #f1b8bf;
            border-radius: 8px; padding: 10px 14px; font-weight: 600;
        }

        @media (max-width: 700px) {
            .form { grid-template-columns: 1fr; }
            .areas { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>

<iframe class="fondo-listado" src="documentos.php" tabindex="-1" aria-hidden="true"></iframe>
<div class="overlay"></div>

<div class="popup">

    <div class="modal-encabezado">
        <div>
            Registrar documento
            <small>Primer nivel</small>
        </div>
        <a href="documentos.php" title="Cerrar">&times;</a>
    </div>

    <form action="guardar_documento.php" method="post" enctype="multipart/form-data" id="formDoc">

        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf_documentos']) ?>">

        <div class="form">

            <?php if ($error): ?>
                <div class="ancho error"><?= h($error) ?></div>
            <?php endif; ?>

            <div class="ancho">
                <label class="t" for="nombre_documento">Nombre del documento *</label>
                <input class="form-control" id="nombre_documento" name="nombre_documento"
                       maxlength="200" required value="<?= h($prev['nombre_documento'] ?? '') ?>">
            </div>

            <div>
                <label class="t" for="id_tipo_documento">Tipo de documento *</label>
                <select class="form-select" id="id_tipo_documento" name="id_tipo_documento" required>
                    <option value="">Selecciona un tipo</option>
                    <?php foreach ($tipos as $t): ?>
                        <option value="<?= (int) $t['id_tipo_documento'] ?>"
                                data-cat="<?= h($t['categoria']) ?>"
                                <?= (int) ($prev['id_tipo_documento'] ?? 0) === (int) $t['id_tipo_documento'] ? 'selected' : '' ?>>
                            <?= h($t['nombre_tipo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted" id="catTexto">Categoría: se muestra al elegir el tipo</small>
            </div>

            <div>
                <label class="t" for="numero_folio">Número o folio</label>
                <input class="form-control" id="numero_folio" name="numero_folio"
                       maxlength="100" value="<?= h($prev['numero_folio'] ?? '') ?>">
            </div>

            <div>
                <label class="t" for="autoridad_emisora">Autoridad emisora</label>
                <input class="form-control" id="autoridad_emisora" name="autoridad_emisora"
                       maxlength="150" value="<?= h($prev['autoridad_emisora'] ?? '') ?>">
            </div>

            <div></div>

            <div>
                <label class="t" for="fecha_emision">Fecha de emisión *</label>
                <input type="date" class="form-control" id="fecha_emision" name="fecha_emision"
                       required value="<?= h($prev['fecha_emision'] ?? '') ?>">
            </div>

            <div>
                <label class="t" for="fecha_vencimiento">Fecha de vencimiento</label>
                <input type="date" class="form-control" id="fecha_vencimiento" name="fecha_vencimiento"
                       value="<?= h($prev['fecha_vencimiento'] ?? '') ?>">
                <small class="text-muted">Se captura a mano. Vacía = sin vencimiento</small>
            </div>

            <div class="ancho">
                <label class="t" for="descripcion">Descripción</label>
                <input class="form-control" id="descripcion" name="descripcion"
                       maxlength="500" value="<?= h($prev['descripcion'] ?? '') ?>">
            </div>

            <div class="ancho">
                <label class="t">Áreas relacionadas del Primer nivel *</label>

                <?php if (empty($areas)): ?>
                    <div class="error">No hay áreas registradas en Primer nivel.</div>
                <?php else: ?>
                    <div class="areas">
                        <?php foreach ($areas as $a): ?>
                            <label>
                                <input type="checkbox" name="areas[]" value="<?= (int) $a['id_area'] ?>"
                                       <?= in_array((int) $a['id_area'], $prevAreas, true) ? 'checked' : '' ?>>
                                <?= h($a['nombre_area']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="todas">
                        <a id="marcarTodas">Marcar todas</a> ·
                        <a id="quitarTodas">Quitar todas</a> ·
                        <span id="contadorAreas">0 áreas seleccionadas</span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="ancho">
                <label class="t" for="archivo">Archivo (PDF, JPG o PNG, máximo 5 MB)</label>
                <input type="file" class="form-control" id="archivo" name="archivo"
                       accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
            </div>

            <div class="ancho">
                <label class="t" for="observaciones">Observaciones</label>
                <textarea class="form-control" id="observaciones" name="observaciones" rows="2"><?= h($prev['observaciones'] ?? '') ?></textarea>
            </div>

        </div>

        <div class="acciones-form">
            <a class="btn btn-k" href="documentos.php">Cancelar</a>
            <button type="submit" class="btn btn-o">Guardar documento</button>
        </div>

    </form>
</div>

<script>
    (function () {
        var tipo = document.getElementById('id_tipo_documento');
        var cat = document.getElementById('catTexto');

        function pintarCategoria() {
            var op = tipo.options[tipo.selectedIndex];
            cat.textContent = op && op.dataset.cat
                ? 'Categoría: ' + op.dataset.cat
                : 'Categoría: se muestra al elegir el tipo';
        }
        tipo.addEventListener('change', pintarCategoria);
        pintarCategoria();

        var cajas = Array.prototype.slice.call(document.querySelectorAll('input[name="areas[]"]'));
        var contador = document.getElementById('contadorAreas');

        function contar() {
            var n = cajas.filter(function (c) { return c.checked; }).length;
            if (contador) contador.textContent = n + (n === 1 ? ' área seleccionada' : ' áreas seleccionadas');
        }
        cajas.forEach(function (c) { c.addEventListener('change', contar); });

        var m = document.getElementById('marcarTodas');
        var q = document.getElementById('quitarTodas');
        if (m) m.addEventListener('click', function () { cajas.forEach(function (c) { c.checked = true; }); contar(); });
        if (q) q.addEventListener('click', function () { cajas.forEach(function (c) { c.checked = false; }); contar(); });
        contar();

        document.getElementById('formDoc').addEventListener('submit', function (e) {
            if (cajas.length && !cajas.some(function (c) { return c.checked; })) {
                e.preventDefault();
                alert('Selecciona al menos un área.');
            }
        });
    })();
</script>
</body>
</html>