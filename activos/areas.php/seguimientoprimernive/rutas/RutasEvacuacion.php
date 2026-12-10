<?php
/* ==========================================================
   SIPV — RUTAS DE EVACUACIÓN DEL PRIMER NIVEL (listado)
   Ruta: recidencias/activos/areas.php/seguimientoprimernive/RutasEvacuacion.php
   Una ruta es del Primer nivel cuando su área de origen tiene nivel = 'Primer Nivel'.
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$IMAGEN_CROQUIS = 'primer.png';  // croquis (en esta carpeta). sotano_rutas.png = solo flechas

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

if (empty($_SESSION['csrf_rutas'])) {
    $_SESSION['csrf_rutas'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_rutas'];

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
   ELIMINAR (solo rutas cuyo origen es del Primer nivel)
   ========================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int) ($_POST['id_ruta'] ?? 0);

    if (
        ($_POST['accion'] ?? '') !== 'eliminar'
        || !hash_equals($csrf, $_POST['csrf'] ?? '')
        || $id < 1
    ) {
        volver('error');
    }

    $r = pg_query_params(
        $conexion,
        "SELECT r.evidencia_foto
         FROM public.tb_rutas_evacuacion r
         JOIN public.tb_areas a ON a.id_area = r.id_area_origen
         WHERE r.id_ruta = $1 AND a.nivel = $2",
        [$id, $NIVEL]
    );

    if (!$r || pg_num_rows($r) === 0) {
        volver('error');
    }

    $foto = pg_fetch_result($r, 0, 0);

    pg_query($conexion, 'BEGIN');
    $ok1 = pg_query_params(
        $conexion,
        "DELETE FROM public.tb_revisiones WHERE tipo_activo = 'rutas_evacuacion' AND id_activo = $1",
        [$id]
    );
    $ok2 = pg_query_params($conexion, "DELETE FROM public.tb_rutas_evacuacion WHERE id_ruta = $1", [$id]);

    if (!$ok1 || !$ok2) {
        pg_query($conexion, 'ROLLBACK');
        volver('error');
    }
    pg_query($conexion, 'COMMIT');

    if ($foto && strpos($foto, 'archivos/') === 0) {
        $f = realpath(__DIR__ . '/../../../../' . $foto);
        $base = realpath(__DIR__ . '/../../../../archivos');
        if ($f && $base && strpos($f, $base) === 0 && is_file($f)) {
            @unlink($f);
        }
    }

    volver('eliminada');
}

/* ==========================================================
   FILTROS + CONSULTA
   ========================================================== */

$q       = trim($_GET['q'] ?? '');
$fEstado = $_GET['estado'] ?? '';
$estados = ['Al corriente', 'Por vencer', 'Vencida', 'Sin fecha'];
if (!in_array($fEstado, $estados, true)) {
    $fEstado = '';
}

$base = "
    SELECT
        r.id_ruta, r.descripcion_ruta, r.distancia_metros, r.estado, r.senalizacion,
        r.fecha_proxima_revision, r.coord_x, r.coord_y,
        ao.nombre_area AS origen,
        ad.nombre_area AS destino,
        (r.fecha_proxima_revision - CURRENT_DATE) AS dias,
        CASE
            WHEN r.fecha_proxima_revision IS NULL THEN 'Sin fecha'
            WHEN r.fecha_proxima_revision < CURRENT_DATE THEN 'Vencida'
            WHEN r.fecha_proxima_revision <= CURRENT_DATE + 30 THEN 'Por vencer'
            ELSE 'Al corriente'
        END AS estado_calc
    FROM public.tb_rutas_evacuacion r
    JOIN public.tb_areas ao ON ao.id_area = r.id_area_origen
    LEFT JOIN public.tb_areas ad ON ad.id_area = r.id_area_destino
    WHERE ao.nivel = $1
";

/* Resumen (sin filtros) */
$resumen = ['total' => 0, 'Al corriente' => 0, 'Por vencer' => 0, 'Vencida' => 0];
$rr = pg_query_params($conexion, "SELECT estado_calc, COUNT(*) n FROM ($base) z GROUP BY 1", [$NIVEL]);
if ($rr) {
    while ($f = pg_fetch_assoc($rr)) {
        $resumen['total'] += (int) $f['n'];
        if (isset($resumen[$f['estado_calc']])) {
            $resumen[$f['estado_calc']] = (int) $f['n'];
        }
    }
}

$sql = "SELECT * FROM ($base) x WHERE 1 = 1";
$params = [$NIVEL];

if ($q !== '') {
    $params[] = '%' . $q . '%';
    $n = count($params);
    $sql .= " AND (x.origen ILIKE \$$n OR COALESCE(x.destino,'') ILIKE \$$n
                   OR COALESCE(x.descripcion_ruta,'') ILIKE \$$n
                   OR ('RUT-' || LPAD(x.id_ruta::text, 3, '0')) ILIKE \$$n)";
}
if ($fEstado !== '') {
    $params[] = $fEstado;
    $sql .= ' AND x.estado_calc = $' . count($params);
}
$sql .= ' ORDER BY x.id_ruta';

$res = pg_query_params($conexion, $sql, $params);
$rutas = $res ? (pg_fetch_all($res) ?: []) : [];
$errorConsulta = $res ? null : pg_last_error($conexion);

/* Todas las rutas del Primer nivel (croquis y selector), sin filtros */
$todas = [];
$rtd = pg_query_params($conexion, "SELECT * FROM ($base) z ORDER BY z.id_ruta", [$NIVEL]);
if ($rtd) {
    $todas = pg_fetch_all($rtd) ?: [];
}
$sinCoordenadas = $rtd === false && stripos(pg_last_error($conexion), 'coord') !== false;
$croquisExiste = is_file(__DIR__ . '/' . $IMAGEN_CROQUIS);

$mensajes = [
    'agregada'  => ['ok',  'Ruta registrada correctamente.'],
    'editada'   => ['ok',  'Ruta actualizada correctamente.'],
    'eliminada' => ['ok',  'Ruta eliminada correctamente.'],
    'error'     => ['bad', 'No se pudo completar la acción.'],
];
$aviso = $mensajes[$_GET['msg'] ?? ''] ?? null;

$claseEstado = ['Al corriente' => 'e-ok', 'Por vencer' => 'e-pv', 'Vencida' => 'e-ve', 'Sin fecha' => 'e-sv'];
$hayFiltros = ($q !== '' || $fEstado !== '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rutas de evacuación - Primer nivel | SIPV</title>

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

        .btn-o, .btn-k { border-width: 2px; font-weight: 700; border-radius: 8px; background: #fff; }
        .btn-o { color: var(--rojo); border-color: var(--rojo); }
        .btn-o:hover { background: var(--rojo); border-color: var(--rojo); color: #fff; }
        .btn-k { color: #111; border-color: #111; }
        .btn-k:hover { background: #111; color: #fff; }

        .cont { max-width: none; margin: 0; padding: 18px 40px 40px; }

        .tarjeta { background: #fff; border: 1.5px solid #111; border-top: 5px solid #111; border-radius: 6px; }
        .res .tarjeta { padding: 12px 16px; }
        .res small { color: #555; }
        .res h3 { margin: 0; font-weight: 800; }
        .encabezado { background: #f6f6f6; border-bottom: 1.5px solid #111; padding: 12px 18px; font-weight: 700; display: flex; align-items: center; gap: 10px; }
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

        /* CROQUIS */
        .plano { position: relative; width: 100%; margin: 0 auto; line-height: 0; user-select: none; }
        .plano img { width: 100%; height: auto; display: block; border: 1.5px solid #111; border-radius: 6px; }
        .plano.colocando { cursor: crosshair; }
        .plano.colocando img { border-color: var(--rojo); box-shadow: 0 0 0 3px rgba(187,10,33,.25); }
        .pin {
            position: absolute; transform: translate(-50%, -50%); width: 34px; height: 34px; border-radius: 50%;
            color: #fff; font-weight: 800; font-size: .78rem; line-height: 1; display: flex; align-items: center; justify-content: center;
            border: 3px solid #fff; text-decoration: none; cursor: pointer; z-index: 2;
        }
        .pin:hover { color: #fff; transform: translate(-50%, -50%) scale(1.15); }
        .pin.e-ok { background: #0f6b3a; box-shadow: 0 0 0 2px #0f6b3a; }
        .pin.e-pv { background: #8a5a00; box-shadow: 0 0 0 2px #8a5a00; }
        .pin.e-ve { background: #bb0a21; box-shadow: 0 0 0 2px #bb0a21; }
        .pin.e-sv { background: #4b5563; box-shadow: 0 0 0 2px #4b5563; }
        .pin.sel { outline: 3px solid #111; outline-offset: 3px; }
        .leyenda span { display: inline-flex; align-items: center; gap: 6px; margin-right: 14px; font-size: .85rem; }
        .leyenda i { width: 12px; height: 12px; border-radius: 50%; display: inline-block; }

        .barra-mover { display: flex; align-items: center; gap: 12px; background: #fff7f8; border: 1.5px solid var(--rojo);
            border-radius: 8px; padding: 8px 12px; margin-bottom: 12px; font-size: .88rem; }
        .item { border: 1.5px solid #111; border-radius: 8px; padding: 10px 12px; margin-bottom: 10px; }
        .item.sel { border-color: var(--rojo); background: #fff7f8; box-shadow: 0 0 0 2px rgba(187,10,33,.2); }
        .editando .item { cursor: pointer; }
        .lista-rutas { max-height: 560px; overflow-y: auto; padding-right: 2px; }
        .editando .pin { cursor: grab; }

        .modal-header { background: var(--negro); color: #fff; border-bottom: 3px solid var(--rojo); }
        .modal-header .btn-close { filter: invert(1); }
        .qr-container { display: flex; justify-content: center; padding: 14px; background: #fff; }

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
        .menu-link { display: flex; align-items: center; gap: 14px; padding: 13px 16px; margin-bottom: 6px; border-radius: 12px; color: #fff; text-decoration: none; font-weight: 600; transition: background-color .15s ease, transform .15s ease; }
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
    <div class="t"><strong>RUTAS DE EVACUACIÓN · PRIMER NIVEL</strong><small>Audi Center Insurgentes</small></div>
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
        <a href="RutasEvacuacion.php" class="menu-link activo"><i class="bi bi-signpost-split"></i> Rutas de evacuación</a>
        <div class="menu-titulo mt-4">Módulos</div>
        <a href="../../../../alertas/alertas.php" class="menu-link"><i class="bi bi-bell"></i> Centro de alertas</a>
        <a href="../../../../calendario/index.html" class="menu-link"><i class="bi bi-calendar3"></i> Calendario</a>
        <a href="../documentos/documentos.php" class="menu-link"><i class="bi bi-file-earmark-text"></i> Documentos del Primer nivel</a>
    </div>
</div>

<main class="cont">

    <?php if ($aviso): ?>
        <div class="aviso aviso-<?= h($aviso[0]) ?>"><?= h($aviso[1]) ?></div>
    <?php endif; ?>

    <?php if ($errorConsulta): ?>
        <div class="aviso aviso-bad">No se pudo consultar.<br><small><?= h($errorConsulta) ?></small></div>
    <?php endif; ?>

    <div class="row g-3">

        <!-- CROQUIS -->
        <div class="col-lg-8">
            <div class="tarjeta">
                <div class="encabezado">
                    Croquis del Primer nivel · solo rutas de evacuación
                </div>
                <div class="cuerpo">
                <?php if (!$croquisExiste): ?>
                    <div class="aviso aviso-bad mb-0">
                        No se encontró la imagen del croquis. Copia <strong><?= h($IMAGEN_CROQUIS) ?></strong> en la carpeta <strong>rutas/</strong>.
                    </div>
                <?php elseif ($sinCoordenadas): ?>
                    <div class="aviso aviso-bad mb-0">Falta correr <strong>sql/rutas_croquis.sql</strong> para guardar las posiciones.</div>
                <?php else: ?>
                    <div class="plano" id="plano">
                        <img src="<?= h($IMAGEN_CROQUIS) ?>" alt="Croquis del Primer nivel" draggable="false">
                    </div>

                    <div class="leyenda mt-2">
                        <span><i style="background:#0f6b3a"></i>Al corriente</span>
                        <span><i style="background:#8a5a00"></i>Por vencer</span>
                        <span><i style="background:#bb0a21"></i>Vencida</span>
                        <span><i style="background:#4b5563"></i>Sin fecha</span>
                    </div>
                <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- LISTA DE RUTAS -->
        <div class="col-lg-4">
            <div class="tarjeta">
                <div class="encabezado">
                    Rutas
                    <a class="btn btn-sm btn-o ms-auto" href="agregar_ruta.php">
                        <i class="bi bi-plus-lg"></i> Agregar ruta
                    </a>
                </div>
                <div class="cuerpo">
                    <input class="form-control mb-3" id="buscarRuta" placeholder="Buscar folio, origen o destino">

                    <div class="lista-rutas" id="listaRutas">
                    <?php if (empty($todas)): ?>
                        <div class="vacio">Aún no hay rutas de evacuación registradas en Primer nivel.</div>
                    <?php endif; ?>

                    <?php foreach ($todas as $r):
                        $folio = 'RUT-' . str_pad((string) $r['id_ruta'], 3, '0', STR_PAD_LEFT);
                        $trayecto = $r['origen'] . ' → ' . ($r['destino'] ?: 'Sin destino'); ?>
                        <div class="item" data-id="<?= (int) $r['id_ruta'] ?>"
                             data-buscar="<?= h(mb_strtolower($folio . ' ' . $trayecto)) ?>">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <strong><?= (int) $r['id_ruta'] ?> · <?= h($folio) ?></strong>
                                <span class="b <?= h($claseEstado[$r['estado_calc']] ?? 'e-sv') ?>"><?= h($r['estado_calc']) ?></span>
                            </div>
                            <small class="text-muted d-block"><?= h($trayecto) ?></small>
                            <small class="text-muted d-block">
                                <?= $r['distancia_metros'] !== null ? (int) $r['distancia_metros'] . ' m' : 'Sin distancia' ?>
                                · Próx. revisión <?= fecha($r['fecha_proxima_revision']) ?>
                                <?php if ($r['coord_x'] === null && !$sinCoordenadas): ?>
                                    · <span class="text-danger fw-bold sin-colocar">Sin colocar</span>
                                <?php endif; ?>
                            </small>
                            <div class="mt-2 text-nowrap">
                                <a class="btn btn-sm btn-o" href="ver_ruta.php?id=<?= (int) $r['id_ruta'] ?>">
                                    <i class="bi bi-eye"></i> Ver
                                </a>
                                <a class="btn btn-sm btn-o" href="editar_ruta.php?id=<?= (int) $r['id_ruta'] ?>">
                                    <i class="bi bi-pencil"></i> Editar
                                </a>
                                <button type="button" class="btn btn-sm btn-o" title="Eliminar"
                                        data-id="<?= (int) $r['id_ruta'] ?>" data-folio="<?= h($folio) ?>"
                                        onclick="pedirEliminar(this)">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                    <div class="vacio d-none" id="sinResultados">No hay rutas con esa búsqueda.</div>
                </div>
            </div>
        </div>

    </div>

</main>

<!-- MODAL ELIMINAR -->
<div class="modal fade" id="modalEliminar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="id_ruta" id="elimId" value="0">
            <div class="modal-header">
                <h5 class="modal-title">Eliminar ruta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                ¿Seguro que quieres eliminar <strong id="elimNombre"></strong>?
                Se borra también su historial de revisiones y su foto. Esta acción no se puede deshacer.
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
    /* ---------- CROQUIS ---------- */
    const RUTAS = <?= json_encode(array_map(function ($t) {
        return [
            'id' => (int) $t['id_ruta'],
            'folio' => 'RUT-' . str_pad((string) $t['id_ruta'], 3, '0', STR_PAD_LEFT),
            'x' => $t['coord_x'] === null ? null : (float) $t['coord_x'],
            'y' => $t['coord_y'] === null ? null : (float) $t['coord_y'],
            'estado' => $t['estado_calc'],
            'titulo' => $t['origen'] . ' → ' . ($t['destino'] ?: 'Sin destino'),
        ];
    }, $todas), JSON_UNESCAPED_UNICODE) ?>;
    const CLASE = { 'Al corriente': 'e-ok', 'Por vencer': 'e-pv', 'Vencida': 'e-ve', 'Sin fecha': 'e-sv' };

    /* Búsqueda en la lista */
    (function () {
        const caja = document.getElementById('buscarRuta');
        if (!caja) return;
        caja.addEventListener('input', function () {
            const q = caja.value.trim().toLowerCase();
            let n = 0;
            document.querySelectorAll('#listaRutas .item').forEach(function (it) {
                const ok = it.dataset.buscar.indexOf(q) !== -1;
                it.style.display = ok ? '' : 'none';
                if (ok) n++;
            });
            document.getElementById('sinResultados').classList.toggle('d-none', n > 0 || !document.querySelector('#listaRutas .item'));
        });
    })();

    (function () {
        const plano = document.getElementById('plano');
        if (!plano) return;
        RUTAS.forEach(function (r) {
            if (r.x === null) return;
            const pin = document.createElement('a');
            pin.className = 'pin ' + (CLASE[r.estado] || 'e-sv');
            pin.href = 'ver_ruta.php?id=' + r.id;
            pin.title = r.folio + ' · ' + r.titulo;
            pin.textContent = r.id;
            pin.style.left = r.x + '%';
            pin.style.top = r.y + '%';
            plano.appendChild(pin);
        });
    })();

    function pedirEliminar(boton) {
        document.getElementById('elimId').value = boton.dataset.id;
        document.getElementById('elimNombre').textContent = boton.dataset.folio;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEliminar')).show();
    }
</script>
</body>
</html>