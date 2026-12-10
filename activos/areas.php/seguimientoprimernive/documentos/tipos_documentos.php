<?php
/* ==========================================================
   SIPV — TIPOS DE DOCUMENTOS (catálogo)
   Ruta: recidencias/activos/areas.php/seguimientoprimernive/documentos/tipos_documentos.php
   Agregar, editar, activar/desactivar y eliminar tipos.
   Requiere el SQL: sql/documentos_cambios.sql
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

if (empty($_SESSION['csrf_tipos_doc'])) {
    $_SESSION['csrf_tipos_doc'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_tipos_doc'];

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function volver(string $msg): void
{
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?msg=' . $msg);
    exit;
}

$categorias    = ['Protección Civil', 'Seguridad', 'Mantenimiento', 'Calidad', 'Proveedores', 'Otros'];
$periodicidades = ['Anual', 'Semestral', 'Trimestral', 'Mensual', 'Bienal', 'Única vez', 'Sin periodicidad'];

/* ==========================================================
   ACCIONES (POST)
   ========================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        volver('error');
    }

    $accion = $_POST['accion'] ?? '';
    $id     = (int) ($_POST['id_tipo_documento'] ?? 0);

    /* ---------- Agregar / Editar ---------- */
    if ($accion === 'guardar') {

        $nombre      = trim($_POST['nombre_tipo'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $categoria   = $_POST['categoria'] ?? '';
        $periodo     = trim($_POST['periodicidad_revision'] ?? '');
        $normativa   = trim($_POST['normativa_aplica'] ?? '');
        $dias        = $_POST['dias_alerta_previa'] ?? '';
        $activo      = isset($_POST['activo']) ? 'true' : 'false';

        if (
            $nombre === '' || mb_strlen($nombre) > 150
            || !in_array($categoria, $categorias, true)
            || mb_strlen($periodo) > 50
            || mb_strlen($normativa) > 255
            || !ctype_digit((string) $dias) || (int) $dias > 365
        ) {
            volver('invalido');
        }

        $periodo   = $periodo === '' ? null : $periodo;
        $normativa = $normativa === '' ? null : $normativa;
        $descripcion = $descripcion === '' ? null : $descripcion;

        // Nombre repetido
        $dup = pg_query_params(
            $conexion,
            "SELECT 1 FROM public.tb_tipo_documentos
             WHERE LOWER(nombre_tipo) = LOWER($1) AND id_tipo_documento <> $2",
            [$nombre, $id]
        );
        if ($dup && pg_num_rows($dup) > 0) {
            volver('repetido');
        }

        if ($id > 0) {
            $ok = pg_query_params(
                $conexion,
                "UPDATE public.tb_tipo_documentos
                 SET nombre_tipo = $1, descripcion = $2, categoria = $3,
                     periodicidad_revision = $4, normativa_aplica = $5,
                     dias_alerta_previa = $6, activo = $7
                 WHERE id_tipo_documento = $8",
                [$nombre, $descripcion, $categoria, $periodo, $normativa, (int) $dias, $activo, $id]
            );
            volver($ok ? 'editado' : 'error');
        }

        $ok = pg_query_params(
            $conexion,
            "INSERT INTO public.tb_tipo_documentos
                (nombre_tipo, descripcion, categoria, periodicidad_revision,
                 normativa_aplica, dias_alerta_previa, activo)
             VALUES ($1, $2, $3, $4, $5, $6, $7)",
            [$nombre, $descripcion, $categoria, $periodo, $normativa, (int) $dias, $activo]
        );
        volver($ok ? 'agregado' : 'error');
    }

    /* ---------- Activar / Desactivar ---------- */
    if ($accion === 'alternar' && $id > 0) {
        $ok = pg_query_params(
            $conexion,
            "UPDATE public.tb_tipo_documentos SET activo = NOT activo WHERE id_tipo_documento = $1",
            [$id]
        );
        volver($ok ? 'estado' : 'error');
    }

    /* ---------- Eliminar (solo si ningún documento lo usa) ---------- */
    if ($accion === 'eliminar' && $id > 0) {
        $uso = pg_query_params(
            $conexion,
            "SELECT COUNT(*) FROM public.tb_documentos WHERE id_tipo_documento = $1",
            [$id]
        );
        if (!$uso || (int) pg_fetch_result($uso, 0, 0) > 0) {
            volver('en_uso');
        }
        $ok = pg_query_params(
            $conexion,
            "DELETE FROM public.tb_tipo_documentos WHERE id_tipo_documento = $1",
            [$id]
        );
        volver($ok ? 'eliminado' : 'error');
    }

    volver('error');
}

/* ==========================================================
   LISTADO
   ========================================================== */

$fCategoria = $_GET['categoria'] ?? '';
if (!in_array($fCategoria, $categorias, true)) {
    $fCategoria = '';
}

$sql = "SELECT t.*,
               (SELECT COUNT(*) FROM public.tb_documentos d
                WHERE d.id_tipo_documento = t.id_tipo_documento) AS en_uso
        FROM public.tb_tipo_documentos t
        WHERE 1 = 1";
$params = [];
if ($fCategoria !== '') {
    $params[] = $fCategoria;
    $sql .= ' AND t.categoria = $1';
}
$sql .= ' ORDER BY t.activo DESC, t.categoria, t.nombre_tipo';

$res = pg_query_params($conexion, $sql, $params);
$tipos = $res ? (pg_fetch_all($res) ?: []) : [];
$errorConsulta = $res ? null : pg_last_error($conexion);

$mensajes = [
    'agregado'  => ['ok',  'Tipo de documento agregado.'],
    'editado'   => ['ok',  'Tipo de documento actualizado.'],
    'estado'    => ['ok',  'Se cambió el estado del tipo.'],
    'eliminado' => ['ok',  'Tipo de documento eliminado.'],
    'en_uso'    => ['bad', 'No se puede eliminar: ya hay documentos de este tipo. Mejor desactívalo.'],
    'repetido'  => ['bad', 'Ya existe un tipo con ese nombre.'],
    'invalido'  => ['bad', 'Revisa los datos: nombre, categoría y días de alerta (0 a 365) son obligatorios.'],
    'error'     => ['bad', 'No se pudo completar la acción.'],
];
$aviso = $mensajes[$_GET['msg'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tipos de documentos | SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        :root { --negro: #0b0b0d; --rojo: #bb0a21; }

        body { background: #fff; color: #111; font-family: "Segoe UI", system-ui, sans-serif; padding-top: 76px; }

        .barra {
            position: fixed; top: 0; left: 0; right: 0; height: 64px; z-index: 50;
            background: var(--negro); border-bottom: 3px solid var(--rojo);
            display: flex; align-items: center; gap: 16px; padding: 0 22px; color: #fff;
        }
        .barra b { color: var(--rojo); letter-spacing: 3px; font-size: 1.4rem; }
        .barra .t { border-left: 1px solid rgba(255,255,255,.3); padding-left: 14px; line-height: 1.15; }
        .barra .t small { display: block; color: #cfd1d6; }
        .barra .volver { margin-left: auto; }

        .btn-o, .btn-k { border-width: 2px; font-weight: 700; border-radius: 8px; background: #fff; }
        .btn-o { color: var(--rojo); border-color: var(--rojo); }
        .btn-o:hover { background: var(--rojo); border-color: var(--rojo); color: #fff; }
        .btn-k { color: #111; border-color: #111; }
        .btn-k:hover { background: #111; color: #fff; }

        .cont { max-width: none; margin: 0; padding: 18px 40px 40px; }

        .tarjeta { background: #fff; border: 1.5px solid #111; border-top: 5px solid #111; border-radius: 6px; }
        .encabezado {
            background: #f6f6f6; border-bottom: 1.5px solid #111; padding: 12px 18px;
            font-weight: 700; display: flex; align-items: center; gap: 10px;
        }
        .cuerpo { padding: 16px 18px; }
        .f label, .modal label { font-weight: 700; font-size: .85rem; }
        table th { font-size: .82rem; text-transform: uppercase; letter-spacing: .4px; }

        .b { display: inline-block; padding: 4px 12px; border-radius: 8px; font-weight: 700; font-size: .8rem; }
        .e-ok { background: #e3f6ec; color: #0f6b3a; }
        .e-sv { background: #eceef2; color: #4b5563; }
        .cat  { background: #f1f1f4; color: #333; border: 1px solid #d9d9de; font-weight: 600; }

        .aviso { border-radius: 8px; padding: 12px 16px; margin-bottom: 16px; font-weight: 600; }
        .aviso-ok  { background: #e3f6ec; color: #0f6b3a; border: 1px solid #b7e1c8; }
        .aviso-bad { background: #fde4e7; color: #a3081c; border: 1px solid #f1b8bf; }
        .vacio { text-align: center; color: #6b7280; padding: 26px 0; }
        tr.inactivo td { color: #8a8d94; }

        .modal-header { background: var(--negro); color: #fff; border-bottom: 3px solid var(--rojo); }
        .modal-header .btn-close { filter: invert(1); }

        /* BOTÓN HAMBURGUESA + MENÚ LATERAL */
        .btn-menu {
            width: 44px; height: 44px; border-radius: 10px;
            border: 1px solid rgba(255,255,255,.3); background: rgba(255,255,255,.08);
            color: #fff; font-size: 1.5rem; display: flex; align-items: center; justify-content: center;
            transition: background-color .15s ease, transform .15s ease;
        }
        .btn-menu:hover { background: var(--rojo); border-color: var(--rojo); transform: scale(1.05); }
        .btn-menu:focus { outline: none; box-shadow: 0 0 0 .2rem rgba(187,10,33,.4); }

        .menu-lateral { width: 310px !important; background: #0b0b0d !important; color: #fff; border-right: 4px solid var(--rojo); }
        .menu-lateral .offcanvas-header { border-bottom: 1px solid rgba(255,255,255,.15); padding: 22px 20px; align-items: flex-start; }
        .menu-lateral .btn-close { filter: invert(1); opacity: .8; }
        .menu-marca { margin: 0; font-size: 2rem; font-weight: 900; letter-spacing: 3px; line-height: 1; color: var(--rojo); }
        .menu-submarca { margin: 8px 0 0; font-size: .85rem; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; color: #fff; }
        .menu-detalle { font-size: .75rem; color: #b5b8c0; }
        .menu-titulo { margin: 6px 8px 10px; font-size: .72rem; font-weight: 700; letter-spacing: 1.2px; text-transform: uppercase; color: #8d909a; }
        .menu-link {
            display: flex; align-items: center; gap: 14px; padding: 13px 16px; margin-bottom: 6px;
            border-radius: 12px; color: #fff; text-decoration: none; font-weight: 600;
            transition: background-color .15s ease, transform .15s ease;
        }
        .menu-link i { width: 22px; text-align: center; color: var(--rojo); }
        .menu-link:hover { background: rgba(187,10,33,.3); color: #fff; transform: translateX(4px); }
        .menu-link.activo { background: var(--rojo); color: #fff; }
        .menu-link.activo i { color: #fff; }
    </style>
</head>
<body>

<header class="barra">
    <button class="btn-menu" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral"
            aria-controls="menuLateral" aria-label="Abrir menú"><i class="bi bi-list"></i></button>
    <b>SIPV</b>
    <div class="t"><strong>TIPOS DE DOCUMENTOS</strong><small>Audi Center Insurgentes</small></div>
</header>

<!-- MENÚ LATERAL (BOTÓN HAMBURGUESA) -->
<div class="offcanvas offcanvas-start menu-lateral" tabindex="-1" id="menuLateral" aria-labelledby="menuLateralTitulo">
    <div class="offcanvas-header">
        <div>
            <h5 class="menu-marca" id="menuLateralTitulo">SIPV</h5>
            <p class="menu-submarca">Audi Center Insurgentes</p>
            <span class="menu-detalle">Sistema Inteligente de Prevención y Verificación</span>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body">
        <div class="menu-titulo">Navegación</div>
            <a href="../../../areas.php/primerNivel.php" class="menu-link"><i class="bi bi-arrow-left"></i> Volver al Primer nivel</a>
            <a href="documentos.php" class="menu-link"><i class="bi bi-file-earmark-text"></i> Documentos del Primer nivel</a>
            <a href="tipos_documentos.php" class="menu-link activo"><i class="bi bi-tags"></i> Tipos de documentos</a>

        <div class="menu-titulo mt-4">Módulos</div>
            <a href="../../../../alertas/alertas.php" class="menu-link"><i class="bi bi-bell"></i> Centro de alertas</a>
            <a href="../../../../calendario/index.html" class="menu-link"><i class="bi bi-calendar3"></i> Calendario</a>
    </div>
</div>


<main class="cont">

    <?php if ($aviso): ?>
        <div class="aviso aviso-<?= h($aviso[0]) ?>"><?= h($aviso[1]) ?></div>
    <?php endif; ?>

    <?php if ($errorConsulta): ?>
        <div class="aviso aviso-bad">
            No se pudo consultar. ¿Ya corriste <strong>sql/documentos_cambios.sql</strong>?<br>
            <small><?= h($errorConsulta) ?></small>
        </div>
    <?php endif; ?>

    <form method="get" class="tarjeta mb-3">
        <div class="cuerpo">
            <div class="row g-2 f">
                <div class="col-md-4">
                    <label for="categoria">Categoría</label>
                    <select class="form-select" id="categoria" name="categoria">
                        <option value="">Todas</option>
                        <?php foreach ($categorias as $c): ?>
                            <option value="<?= h($c) ?>" <?= $c === $fCategoria ? 'selected' : '' ?>><?= h($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end gap-2">
                    <button class="btn btn-k flex-fill" type="submit"><i class="bi bi-search"></i> Filtrar</button>
                    <?php if ($fCategoria !== ''): ?>
                        <a class="btn btn-o" href="tipos_documentos.php" title="Quitar filtro"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="tarjeta">
        <div class="encabezado">
            Catálogo de tipos
            <button type="button" class="btn btn-sm btn-o ms-auto" onclick="abrirForm(null)">
                <i class="bi bi-plus-lg"></i> Agregar tipo
            </button>
        </div>

        <div class="cuerpo table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Categoría</th>
                        <th>Periodicidad</th>
                        <th>Normativa</th>
                        <th>Alerta (días)</th>
                        <th>Docs</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($tipos)): ?>
                    <tr><td colspan="8" class="vacio">No hay tipos registrados.</td></tr>
                <?php endif; ?>

                <?php foreach ($tipos as $t):
                    $activo = ($t['activo'] === 't' || $t['activo'] === true); ?>
                    <tr class="<?= $activo ? '' : 'inactivo' ?>">
                        <td>
                            <strong><?= h($t['nombre_tipo']) ?></strong>
                            <?php if (!empty($t['descripcion'])): ?>
                                <small class="d-block text-muted"><?= h($t['descripcion']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><span class="b cat"><?= h($t['categoria']) ?></span></td>
                        <td><?= h($t['periodicidad_revision'] ?: '—') ?></td>
                        <td><?= h($t['normativa_aplica'] ?: '—') ?></td>
                        <td><?= (int) $t['dias_alerta_previa'] ?></td>
                        <td><?= (int) $t['en_uso'] ?></td>
                        <td><span class="b <?= $activo ? 'e-ok' : 'e-sv' ?>"><?= $activo ? 'Activo' : 'Inactivo' ?></span></td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-sm btn-o"
                                    data-t='<?= h(json_encode([
                                        'id'  => (int) $t['id_tipo_documento'],
                                        'n'   => $t['nombre_tipo'],
                                        'd'   => $t['descripcion'],
                                        'c'   => $t['categoria'],
                                        'p'   => $t['periodicidad_revision'],
                                        'nor' => $t['normativa_aplica'],
                                        'dias'=> (int) $t['dias_alerta_previa'],
                                        'a'   => $activo,
                                    ], JSON_UNESCAPED_UNICODE)) ?>'
                                    onclick="abrirForm(JSON.parse(this.dataset.t))">
                                <i class="bi bi-pencil"></i> Editar
                            </button>

                            <form method="post" class="d-inline">
                                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                                <input type="hidden" name="accion" value="alternar">
                                <input type="hidden" name="id_tipo_documento" value="<?= (int) $t['id_tipo_documento'] ?>">
                                <button class="btn btn-sm btn-k" type="submit">
                                    <?= $activo ? 'Desactivar' : 'Activar' ?>
                                </button>
                            </form>

                            <?php if ((int) $t['en_uso'] === 0): ?>
                                <button type="button" class="btn btn-sm btn-o"
                                        data-id="<?= (int) $t['id_tipo_documento'] ?>"
                                        data-nombre="<?= h($t['nombre_tipo']) ?>"
                                        onclick="pedirEliminar(this)">
                                    <i class="bi bi-trash"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <p class="text-muted small mt-3 mb-0">
        Un tipo inactivo no aparece al registrar documentos nuevos, pero los documentos que ya lo usan se conservan.
        Solo se puede eliminar un tipo que ningún documento esté usando.
    </p>
</main>

<!-- MODAL AGREGAR / EDITAR -->
<div class="modal fade" id="modalForm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="post" class="modal-content">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id_tipo_documento" id="fId" value="0">

            <div class="modal-header">
                <h5 class="modal-title" id="fTitulo">Agregar tipo de documento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label for="fNombre">Nombre del tipo *</label>
                        <input class="form-control" id="fNombre" name="nombre_tipo" maxlength="150" required>
                    </div>
                    <div class="col-md-4">
                        <label for="fCategoria">Categoría *</label>
                        <select class="form-select" id="fCategoria" name="categoria" required>
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= h($c) ?>"><?= h($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="fDesc">Descripción</label>
                        <input class="form-control" id="fDesc" name="descripcion">
                    </div>
                    <div class="col-md-4">
                        <label for="fPeriodo">Periodicidad de revisión</label>
                        <input class="form-control" id="fPeriodo" name="periodicidad_revision" maxlength="50" list="listaPeriodos">
                        <datalist id="listaPeriodos">
                            <?php foreach ($periodicidades as $p): ?>
                                <option value="<?= h($p) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="col-md-5">
                        <label for="fNormativa">Normativa aplicable</label>
                        <input class="form-control" id="fNormativa" name="normativa_aplica" maxlength="255">
                    </div>
                    <div class="col-md-3">
                        <label for="fDias">Días de alerta *</label>
                        <input class="form-control" type="number" id="fDias" name="dias_alerta_previa" min="0" max="365" value="30" required>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="fActivo" name="activo" checked>
                            <label class="form-check-label" for="fActivo">Activo (aparece al registrar documentos)</label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-k" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-o">Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL ELIMINAR -->
<div class="modal fade" id="modalEliminar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="id_tipo_documento" id="elimId" value="0">
            <div class="modal-header">
                <h5 class="modal-title">Eliminar tipo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                ¿Seguro que quieres eliminar <strong id="elimNombre"></strong>? Esta acción no se puede deshacer.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-k" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-o">Eliminar</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function abrirForm(t) {
        document.getElementById('fTitulo').textContent = t ? 'Editar tipo de documento' : 'Agregar tipo de documento';
        document.getElementById('fId').value        = t ? t.id : 0;
        document.getElementById('fNombre').value    = t ? t.n : '';
        document.getElementById('fDesc').value      = t && t.d ? t.d : '';
        document.getElementById('fCategoria').value = t ? t.c : 'Otros';
        document.getElementById('fPeriodo').value   = t && t.p ? t.p : '';
        document.getElementById('fNormativa').value = t && t.nor ? t.nor : '';
        document.getElementById('fDias').value      = t ? t.dias : 30;
        document.getElementById('fActivo').checked  = t ? t.a : true;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalForm')).show();
    }

    function pedirEliminar(boton) {
        document.getElementById('elimId').value = boton.dataset.id;
        document.getElementById('elimNombre').textContent = boton.dataset.nombre;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEliminar')).show();
    }
</script>
</body>
</html>