<?php
/* ==========================================================
   SIPV — DOCUMENTOS DEL PRIMER NIVEL
   Ruta: recidencias/activos/areas.php/seguimientoprimernive/documentos/documentos.php
   Muestra los documentos relacionados con áreas del nivel "Primer nivel".
   Requiere el SQL: sql/documentos_cambios.sql
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$CARPETA_ARCHIVOS_URL = '../../../../archivos/';   // recidencias/archivos/

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

if (empty($_SESSION['csrf_documentos'])) {
    $_SESSION['csrf_documentos'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_documentos'];

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function fecha($f): string
{
    if (empty($f)) {
        return '—';
    }
    $o = DateTime::createFromFormat('Y-m-d', substr((string) $f, 0, 10));
    return $o ? $o->format('d/m/Y') : '—';
}

function volver(string $msg): void
{
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?msg=' . $msg);
    exit;
}

/* ==========================================================
   ELIMINAR (solo quita el documento si pertenece a Primer nivel)
   ========================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int) ($_POST['id_documento'] ?? 0);

    if (
        ($_POST['accion'] ?? '') !== 'eliminar'
        || !hash_equals($csrf, $_POST['csrf'] ?? '')
        || $id < 1
    ) {
        volver('error');
    }

    $ruta = null;

    $r = pg_query_params(
        $conexion,
        "SELECT d.ruta_archivo
         FROM public.tb_documentos d
         WHERE d.id_documento = $1
           AND EXISTS (SELECT 1
                       FROM public.tb_areas_documentos ad
                       JOIN public.tb_areas a ON a.id_area = ad.id_area
                       WHERE ad.id_documento = d.id_documento
                         AND a.nivel = $2)",
        [$id, $NIVEL]
    );

    if (!$r || pg_num_rows($r) === 0) {
        volver('error');
    }

    $ruta = pg_fetch_result($r, 0, 0);

    $del = pg_query_params(
        $conexion,
        "DELETE FROM public.tb_documentos WHERE id_documento = $1",
        [$id]
    );

    if (!$del) {
        volver('error');
    }

    // Borra el archivo del disco si está dentro de la carpeta de archivos
    if ($ruta && strpos($ruta, 'archivos/') === 0) {
        $f = realpath(__DIR__ . '/../../../../' . $ruta);
        $base = realpath(__DIR__ . '/../../../../archivos');
        if ($f && $base && strpos($f, $base) === 0 && is_file($f)) {
            @unlink($f);
        }
    }

    volver('eliminado');
}

/* ==========================================================
   FILTROS
   ========================================================== */

$q         = trim($_GET['q'] ?? '');
$fCategoria = $_GET['categoria'] ?? '';
$fTipo     = ctype_digit((string) ($_GET['tipo'] ?? '')) ? (int) $_GET['tipo'] : 0;
$fEstado   = $_GET['estado'] ?? '';

$categorias = ['Protección Civil', 'Seguridad', 'Mantenimiento', 'Calidad', 'Proveedores', 'Otros'];
$estados    = ['Al corriente', 'Por vencer', 'Vencido', 'Sin vencimiento'];

if (!in_array($fCategoria, $categorias, true)) { $fCategoria = ''; }
if (!in_array($fEstado, $estados, true))       { $fEstado = ''; }

/* ==========================================================
   CONSULTA PRINCIPAL
   ========================================================== */

$sql = "
    SELECT *
    FROM (
        SELECT
            d.id_documento,
            d.nombre_documento,
            d.autoridad_emisora,
            d.numero_folio,
            d.fecha_emision,
            d.fecha_vencimiento,
            t.id_tipo_documento,
            t.nombre_tipo,
            t.categoria,
            (d.fecha_vencimiento - CURRENT_DATE) AS dias,
            CASE
                WHEN d.fecha_vencimiento IS NULL THEN 'Sin vencimiento'
                WHEN d.fecha_vencimiento < CURRENT_DATE THEN 'Vencido'
                WHEN d.fecha_vencimiento <= CURRENT_DATE + COALESCE(t.dias_alerta_previa, 30)
                    THEN 'Por vencer'
                ELSE 'Al corriente'
            END AS estado_calc,
            (SELECT string_agg(a2.nombre_area, ', ' ORDER BY a2.nombre_area)
             FROM public.tb_areas_documentos ad2
             JOIN public.tb_areas a2 ON a2.id_area = ad2.id_area
             WHERE ad2.id_documento = d.id_documento
               AND a2.nivel = $1) AS areas_nivel,
            (SELECT COUNT(*)
             FROM public.tb_areas_documentos ad3
             WHERE ad3.id_documento = d.id_documento) AS total_areas
        FROM public.tb_documentos d
        LEFT JOIN public.tb_tipo_documentos t
               ON t.id_tipo_documento = d.id_tipo_documento
        WHERE EXISTS (SELECT 1
                      FROM public.tb_areas_documentos ad
                      JOIN public.tb_areas a ON a.id_area = ad.id_area
                      WHERE ad.id_documento = d.id_documento
                        AND a.nivel = $1)
    ) x
    WHERE 1 = 1
";

$params = [$NIVEL];

if ($q !== '') {
    $params[] = '%' . $q . '%';
    $n = count($params);
    $sql .= " AND (x.nombre_documento ILIKE \$$n
                   OR COALESCE(x.numero_folio,'') ILIKE \$$n
                   OR COALESCE(x.autoridad_emisora,'') ILIKE \$$n)";
}
if ($fCategoria !== '') {
    $params[] = $fCategoria;
    $sql .= ' AND x.categoria = $' . count($params);
}
if ($fTipo > 0) {
    $params[] = $fTipo;
    $sql .= ' AND x.id_tipo_documento = $' . count($params);
}
if ($fEstado !== '') {
    $params[] = $fEstado;
    $sql .= ' AND x.estado_calc = $' . count($params);
}

$sql .= ' ORDER BY (x.fecha_vencimiento IS NULL), x.fecha_vencimiento ASC, x.nombre_documento ASC';

$res = pg_query_params($conexion, $sql, $params);
$docs = $res ? pg_fetch_all($res) : [];
$docs = $docs ?: [];
$errorConsulta = $res ? null : pg_last_error($conexion);

/* ==========================================================
   RESUMEN (sin filtros)
   ========================================================== */

$resumen = ['total' => 0, 'Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0];

$rr = pg_query_params(
    $conexion,
    "SELECT
        CASE
            WHEN d.fecha_vencimiento IS NULL THEN 'Sin vencimiento'
            WHEN d.fecha_vencimiento < CURRENT_DATE THEN 'Vencido'
            WHEN d.fecha_vencimiento <= CURRENT_DATE + COALESCE(t.dias_alerta_previa, 30)
                THEN 'Por vencer'
            ELSE 'Al corriente'
        END AS e,
        COUNT(*) AS n
     FROM public.tb_documentos d
     LEFT JOIN public.tb_tipo_documentos t ON t.id_tipo_documento = d.id_tipo_documento
     WHERE EXISTS (SELECT 1
                   FROM public.tb_areas_documentos ad
                   JOIN public.tb_areas a ON a.id_area = ad.id_area
                   WHERE ad.id_documento = d.id_documento
                     AND a.nivel = $1)
     GROUP BY 1",
    [$NIVEL]
);

if ($rr) {
    while ($f = pg_fetch_assoc($rr)) {
        $resumen['total'] += (int) $f['n'];
        if (isset($resumen[$f['e']])) {
            $resumen[$f['e']] = (int) $f['n'];
        }
    }
}

/* Tipos para el filtro */
$tipos = [];
$rt = pg_query($conexion, "SELECT id_tipo_documento, nombre_tipo FROM public.tb_tipo_documentos ORDER BY nombre_tipo");
if ($rt) {
    $tipos = pg_fetch_all($rt) ?: [];
}

/* ==========================================================
   AVISOS
   ========================================================== */

$mensajes = [
    'agregado'  => ['ok',  'Documento registrado correctamente.'],
    'eliminado' => ['ok',  'Documento eliminado correctamente.'],
    'error'     => ['bad', 'No se pudo completar la acción.'],
];
$aviso = $mensajes[$_GET['msg'] ?? ''] ?? null;

$claseEstado = [
    'Al corriente'    => 'e-ok',
    'Por vencer'      => 'e-pv',
    'Vencido'         => 'e-ve',
    'Sin vencimiento' => 'e-sv',
];

$hayFiltros = ($q !== '' || $fCategoria !== '' || $fTipo > 0 || $fEstado !== '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documentos - Primer nivel | SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        :root { --negro: #0b0b0d; --rojo: #bb0a21; }

        body {
            background: #fff;
            color: #111;
            font-family: "Segoe UI", system-ui, sans-serif;
            padding-top: 76px;
        }

        .barra {
            position: fixed; top: 0; left: 0; right: 0; height: 64px; z-index: 50;
            background: var(--negro); border-bottom: 3px solid var(--rojo);
            display: flex; align-items: center; gap: 16px; padding: 0 22px; color: #fff;
        }
        .barra b { color: var(--rojo); letter-spacing: 3px; font-size: 1.4rem; }
        .barra .t { border-left: 1px solid rgba(255,255,255,.3); padding-left: 14px; line-height: 1.15; }
        .barra .t small { display: block; color: #cfd1d6; }
        .barra .volver { margin-left: auto; }

        .btn-o, .btn-k {
            border-width: 2px; font-weight: 700; border-radius: 8px; background: #fff;
        }
        .btn-o { color: var(--rojo); border-color: var(--rojo); }
        .btn-o:hover { background: var(--rojo); border-color: var(--rojo); color: #fff; }
        .btn-k { color: #111; border-color: #111; }
        .btn-k:hover { background: #111; color: #fff; }

        .cont { max-width: none; margin: 0; padding: 18px 40px 40px; }

        .tarjeta { background: #fff; border: 1.5px solid #111; border-top: 5px solid #111; border-radius: 6px; }
        .res .tarjeta { padding: 12px 16px; }
        .res small { color: #555; }
        .res h3 { margin: 0; font-weight: 800; }

        .encabezado {
            background: #f6f6f6; border-bottom: 1.5px solid #111; padding: 12px 18px;
            font-weight: 700; display: flex; align-items: center; gap: 10px;
        }
        .cuerpo { padding: 16px 18px; }

        .f label { font-weight: 700; font-size: .85rem; }

        table th { font-size: .82rem; text-transform: uppercase; letter-spacing: .4px; }

        .b { display: inline-block; padding: 4px 12px; border-radius: 8px; font-weight: 700; font-size: .8rem; }
        .e-ok { background: #e3f6ec; color: #0f6b3a; }
        .e-pv { background: #fff4d6; color: #8a5a00; }
        .e-ve { background: #fde4e7; color: #a3081c; }
        .e-sv { background: #eceef2; color: #4b5563; }
        .cat  { background: #f1f1f4; color: #333; border: 1px solid #d9d9de; font-weight: 600; }

        .aviso { border-radius: 8px; padding: 12px 16px; margin-bottom: 16px; font-weight: 600; }
        .aviso-ok  { background: #e3f6ec; color: #0f6b3a; border: 1px solid #b7e1c8; }
        .aviso-bad { background: #fde4e7; color: #a3081c; border: 1px solid #f1b8bf; }

        .vacio { text-align: center; color: #6b7280; padding: 26px 0; }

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
    <div class="t"><strong>DOCUMENTOS · PRIMER NIVEL</strong><small>Audi Center Insurgentes</small></div>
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
            <a href="../../primerNivel.php" class="menu-link"><i class="bi bi-arrow-left"></i> Volver al Primer nivel</a>
            <a href="documentos.php" class="menu-link activo"><i class="bi bi-file-earmark-text"></i> Documentos del Primer nivel</a>
            <a href="tipos_documentos.php" class="menu-link"><i class="bi bi-tags"></i> Tipos de documentos</a>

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

    <div class="row g-3 res mb-3">
        <div class="col-md-3"><div class="tarjeta"><small>Total de documentos</small><h3><?= $resumen['total'] ?></h3></div></div>
        <div class="col-md-3"><div class="tarjeta"><small>Al corriente</small><h3><?= $resumen['Al corriente'] ?></h3></div></div>
        <div class="col-md-3"><div class="tarjeta"><small>Por vencer</small><h3><?= $resumen['Por vencer'] ?></h3></div></div>
        <div class="col-md-3"><div class="tarjeta"><small>Vencidos</small><h3><?= $resumen['Vencido'] ?></h3></div></div>
    </div>

    <form method="get" class="tarjeta mb-3">
        <div class="cuerpo">
            <div class="row g-2 f">
                <div class="col-md-4">
                    <label for="q">Buscar</label>
                    <input class="form-control" id="q" name="q" value="<?= h($q) ?>" placeholder="Nombre, folio o autoridad">
                </div>
                <div class="col-md-2">
                    <label for="categoria">Categoría</label>
                    <select class="form-select" id="categoria" name="categoria">
                        <option value="">Todas</option>
                        <?php foreach ($categorias as $c): ?>
                            <option value="<?= h($c) ?>" <?= $c === $fCategoria ? 'selected' : '' ?>><?= h($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="tipo">Tipo</label>
                    <select class="form-select" id="tipo" name="tipo">
                        <option value="">Todos</option>
                        <?php foreach ($tipos as $t): ?>
                            <option value="<?= (int) $t['id_tipo_documento'] ?>" <?= (int) $t['id_tipo_documento'] === $fTipo ? 'selected' : '' ?>>
                                <?= h($t['nombre_tipo']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="estado">Estado</label>
                    <select class="form-select" id="estado" name="estado">
                        <option value="">Todos</option>
                        <?php foreach ($estados as $e): ?>
                            <option value="<?= h($e) ?>" <?= $e === $fEstado ? 'selected' : '' ?>><?= h($e) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end gap-2">
                    <button class="btn btn-k flex-fill" type="submit"><i class="bi bi-search"></i> Filtrar</button>
                    <?php if ($hayFiltros): ?>
                        <a class="btn btn-o" href="<?= h(strtok($_SERVER['REQUEST_URI'], '?')) ?>" title="Quitar filtros"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="tarjeta">
        <div class="encabezado">
            Documentos del Primer nivel
            <a class="btn btn-sm btn-k ms-auto" href="tipos_documentos.php">
                <i class="bi bi-tags"></i> Tipos de documentos
            </a>
            <a class="btn btn-sm btn-o" href="agregar_documento.php">
                <i class="bi bi-plus-lg"></i> Registrar documento
            </a>
        </div>

        <div class="cuerpo table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Documento</th>
                        <th>Tipo</th>
                        <th>Áreas del Primer nivel</th>
                        <th>Vencimiento</th>
                        <th>Días</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($docs)): ?>
                    <tr><td colspan="8" class="vacio">
                        <?= $hayFiltros ? 'No hay documentos con esos filtros.' : 'Aún no hay documentos registrados en Primer nivel.' ?>
                    </td></tr>
                <?php endif; ?>

                <?php foreach ($docs as $d): ?>
                    <tr>
                        <td><strong><?= h($d['numero_folio'] ?: '—') ?></strong></td>
                        <td>
                            <?= h($d['nombre_documento']) ?>
                            <?php if (!empty($d['autoridad_emisora'])): ?>
                                <small class="d-block text-muted"><?= h($d['autoridad_emisora']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($d['nombre_tipo'])): ?>
                                <span class="b cat"><?= h($d['categoria'] ?: $d['nombre_tipo']) ?></span>
                                <small class="d-block text-muted"><?= h($d['nombre_tipo']) ?></small>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td>
                            <?= h($d['areas_nivel']) ?>
                            <?php if ((int) $d['total_areas'] > 1 && !empty($d['areas_nivel'])): ?>
                                <small class="d-block text-muted">Relacionado con <?= (int) $d['total_areas'] ?> áreas en total</small>
                            <?php endif; ?>
                        </td>
                        <td><?= fecha($d['fecha_vencimiento']) ?></td>
                        <td><?= $d['dias'] === null ? '—' : (int) $d['dias'] ?></td>
                        <td><span class="b <?= h($claseEstado[$d['estado_calc']] ?? 'e-sv') ?>"><?= h($d['estado_calc']) ?></span></td>
                        <td class="text-nowrap">
                            <a class="btn btn-sm btn-o" href="ver_documento.php?id=<?= (int) $d['id_documento'] ?>">
                                <i class="bi bi-eye"></i> Ver
                            </a>
                            <button type="button" class="btn btn-sm btn-o"
                                    data-id="<?= (int) $d['id_documento'] ?>"
                                    data-nombre="<?= h($d['nombre_documento']) ?>"
                                    onclick="pedirEliminar(this)">
                                <i class="bi bi-trash"></i> Eliminar
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</main>

<!-- MODAL ELIMINAR -->
<div class="modal fade" id="modalEliminar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="id_documento" id="elimId" value="0">

            <div class="modal-header">
                <h5 class="modal-title">Eliminar documento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                ¿Seguro que quieres eliminar <strong id="elimNombre"></strong>?
                Se borra también su archivo y sus relaciones con las áreas. Esta acción no se puede deshacer.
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
    function pedirEliminar(boton) {
        document.getElementById('elimId').value = boton.dataset.id;
        document.getElementById('elimNombre').textContent = boton.dataset.nombre;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEliminar')).show();
    }
</script>
</body>
</html>