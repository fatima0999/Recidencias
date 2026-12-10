<?php
/* ==========================================================
   UBICACIÓN: activos/areas.php/seguimientoSotano.php/DectectoresdeHumo.php
   LISTADO DE DETECTORES DE HUMO - SÓTANO
   Mismo diseño que extintores, botiquines y luces (fondo blanco, barra negra, rojo Audi)
   ========================================================== */

require_once __DIR__ . '/../../../clases/conexion.php';

/* IP DE LA COMPUTADORA CON XAMPP (cámbiala aquí si cambia) */
$IP_SERVIDOR = '192.168.1.68';
$URL_FICHA   = "http://{$IP_SERVIDOR}/recidencias/activos/areas.php/seguimientoSotano.php/sencores/ver_detectores.php?id=";

$conexion = (new Conexion())->conectar();

/* ---------- HELPERS ---------- */
function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function fechaCorta($f): string
{
    if (empty($f)) return 'No registrada';
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($f);
    return date('j', $t) . ' ' . $meses[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
}

function folio($id): string
{
    return 'DET-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

/* ==========================================================
   MÉTRICAS
   ========================================================== */

$sqlMetricas = "
    SELECT
        COUNT(*) AS total,
        COUNT(*) FILTER (WHERE d.fecha_proxima_revision > CURRENT_DATE + INTERVAL '30 days') AS al_corriente,
        COUNT(*) FILTER (WHERE d.fecha_proxima_revision >= CURRENT_DATE
                           AND d.fecha_proxima_revision <= CURRENT_DATE + INTERVAL '30 days') AS por_vencer,
        COUNT(*) FILTER (WHERE d.fecha_proxima_revision < CURRENT_DATE) AS vencidos
    FROM tb_detectores_humo d
    INNER JOIN tb_areas a ON a.id_area = d.id_area
    WHERE a.nivel = 'Sótano'
";

$resMetricas = pg_query($conexion, $sqlMetricas);
$metricas    = $resMetricas ? pg_fetch_assoc($resMetricas) : [];

$total        = (int) ($metricas['total'] ?? 0);
$al_corriente = (int) ($metricas['al_corriente'] ?? 0);
$por_vencer   = (int) ($metricas['por_vencer'] ?? 0);
$vencidos     = (int) ($metricas['vencidos'] ?? 0);
$cumplimiento = $total > 0 ? round(($al_corriente / $total) * 100) : 0;

/* ==========================================================
   DETECTORES DEL SÓTANO (los más urgentes primero)
   ========================================================== */

$sqlDetectores = "
    SELECT
        d.id_detector, d.tipo_detector, d.marca, d.modelo, d.numero_serie,
        d.estado_fisico, d.fecha_instalacion, d.fecha_ultima_revision,
        d.fecha_proxima_revision, d.observaciones, a.nombre_area
    FROM tb_detectores_humo d
    INNER JOIN tb_areas a ON a.id_area = d.id_area
    WHERE a.nivel = 'Sótano'
    ORDER BY d.fecha_proxima_revision ASC NULLS LAST, d.id_detector ASC
";

$resDetectores = pg_query($conexion, $sqlDetectores);
$errorBD = $resDetectores ? null : pg_last_error($conexion);

$hoy      = date('Y-m-d');
$en30Dias = date('Y-m-d', strtotime('+30 days'));

$lista   = [];
$datosJS = [];
$areas   = [];

if ($resDetectores) {
    while ($d = pg_fetch_assoc($resDetectores)) {

        $fecha = $d['fecha_proxima_revision'] ?? null;

        if (empty($fecha))           $d['estado_seguimiento'] = 'Sin fecha';
        elseif ($fecha < $hoy)       $d['estado_seguimiento'] = 'Vencido';
        elseif ($fecha <= $en30Dias) $d['estado_seguimiento'] = 'Por vencer';
        else                         $d['estado_seguimiento'] = 'Al corriente';

        $lista[] = $d;
        $areas[$d['nombre_area']] = true;

        $datosJS[$d['id_detector']] = [
            'id'          => $d['id_detector'],
            'folio'       => folio($d['id_detector']),
            'area'        => $d['nombre_area'],
            'tipo'        => $d['tipo_detector'],
            'marca'       => $d['marca'],
            'modelo'      => $d['modelo'],
            'serie'       => $d['numero_serie'],
            'estadoFis'   => $d['estado_fisico'],
            'instalacion' => fechaCorta($d['fecha_instalacion']),
            'ultima'      => fechaCorta($d['fecha_ultima_revision']),
            'proxima'     => fechaCorta($fecha),
            'estado'      => $d['estado_seguimiento'],
            'observ'      => $d['observaciones'],
            'historial'   => [],
        ];
    }
}

ksort($areas);

/* ==========================================================
   HISTORIAL (tb_revisiones)
   ========================================================== */

$sqlHist = "
    SELECT r.id_activo, r.fecha_revision, r.fecha_proxima_revision,
           r.tipo_revision, r.resultado, r.observaciones
    FROM tb_revisiones r
    INNER JOIN tb_detectores_humo d ON d.id_detector = r.id_activo
    INNER JOIN tb_areas a ON a.id_area = d.id_area
    WHERE r.tipo_activo = 'detectores_humo'
      AND a.nivel = 'Sótano'
    ORDER BY r.fecha_revision DESC, r.id_revision DESC
";

$resHist = pg_query($conexion, $sqlHist);

if ($resHist) {
    while ($r = pg_fetch_assoc($resHist)) {
        $id = $r['id_activo'];
        if (isset($datosJS[$id])) {
            $datosJS[$id]['historial'][] = [
                'fecha'       => fechaCorta($r['fecha_revision']),
                'proxima'     => fechaCorta($r['fecha_proxima_revision']),
                'tipo'        => $r['tipo_revision'],
                'resultado'   => $r['resultado'],
                'observ'      => $r['observaciones'],
            ];
        }
    }
}

$ok = $_GET['ok'] ?? '';
$mensajesOk = [
    '1' => 'Detector guardado correctamente.',
    '2' => 'Revisión registrada correctamente.',
    '3' => 'Detector eliminado correctamente.',
];

function claseEstado(string $e): string
{
    return [
        'Al corriente' => 'estado-corriente',
        'Por vencer'   => 'estado-porvencer',
        'Vencido'      => 'estado-vencido',
    ][$e] ?? 'estado-sinfecha';
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detectores de humo - Sótano</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

    <style>
        /* ==========================================================
           FONDO BLANCO · BARRA NEGRA · LETRAS NEGRAS · ROJO AUDI
           (mismo diseño que extintores, botiquines y luces)
           ========================================================== */
        :root {
            --bg: #ffffff;
            --panel: #ffffff;
            --borde: #e3e6ec;
            --texto: #111111;
            --suave: #6c757d;
            --acento: #bb0a21;
            --acento-claro: #d40f28;
            --negro: #111111;
            --rojo: #bb0a21;
            --ambar: #bb0a21;
        }

        body {
            padding-top: 100px;
            background: var(--bg);
            color: var(--texto);
            font-family: "Segoe UI", system-ui, sans-serif;
        }

        a { text-decoration: none; }

        /* ---------- BARRA SUPERIOR ---------- */
        .navbar {
            background: #0b0b0d !important;
            border-bottom: 3px solid var(--acento);
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.25) !important;
            min-height: 76px;
        }
        .navbar .border-start { border-color: rgba(255, 255, 255, 0.3) !important; }
        .navbar .titulo-audi {
            color: #ffffff; font-weight: 800; font-size: 1.2rem;
            letter-spacing: 1.5px; text-transform: uppercase;
        }
        .navbar .subtitulo-audi { color: #d5d7dd; font-size: 0.8rem; }

        .btn-menu {
            width: 48px; height: 48px; border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff; font-size: 1.25rem;
            display: flex; align-items: center; justify-content: center;
            transition: background-color .15s ease, transform .15s ease;
        }
        .btn-menu:hover { background-color: var(--acento); border-color: var(--acento); transform: scale(1.05); }
        .btn-menu:focus { outline: none; box-shadow: 0 0 0 .2rem rgba(187, 10, 33, .4); }

        /* ---------- MENÚ LATERAL ---------- */
        .menu-lateral {
            width: 310px !important; background: #0b0b0d !important; color: #ffffff;
            border-right: 4px solid var(--acento);
        }
        .menu-lateral .offcanvas-header {
            border-bottom: 1px solid rgba(255, 255, 255, .15);
            padding: 22px 20px; align-items: flex-start;
        }
        .menu-lateral .btn-close { filter: invert(1); opacity: .8; }
        .menu-marca { margin: 0; font-size: 2rem; font-weight: 900; letter-spacing: 3px; line-height: 1; color: var(--acento); }
        .menu-submarca { margin: 8px 0 0; font-size: .85rem; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; color: #ffffff; }
        .menu-detalle { font-size: .75rem; color: #b5b8c0; }
        .menu-titulo { margin: 6px 8px 10px; font-size: .72rem; font-weight: 700; letter-spacing: 1.2px; text-transform: uppercase; color: #8d909a; }
        .menu-link {
            display: flex; align-items: center; gap: 14px; padding: 13px 16px; margin-bottom: 6px;
            border-radius: 12px; color: #ffffff; font-weight: 600;
            transition: background-color .15s ease, transform .15s ease;
        }
        .menu-link i { width: 22px; text-align: center; color: var(--acento); }
        .menu-link:hover { background-color: rgba(187, 10, 33, .3); color: #ffffff; transform: translateX(4px); }
        .menu-link.activo { background-color: var(--acento); color: #ffffff; }
        .menu-link.activo i { color: #ffffff; }

        /* ---------- CABECERA Y FILTROS ---------- */
        .contenido { padding: 8px 24px 40px; }

        .titulo-pagina {
            font-size: 1.4rem; font-weight: 800; letter-spacing: 1px; text-transform: uppercase;
            margin: 0; color: var(--negro); border-left: 5px solid var(--acento); padding-left: 14px;
            white-space: nowrap;
        }
        .titulo-pagina i { color: var(--acento); margin-right: 10px; }

        .form-control, .form-select {
            background-color: #ffffff; border: 1px solid #ced4da; color: var(--texto);
            height: 46px; border-radius: 12px; font-size: .95rem;
        }
        .form-control::placeholder { color: #8a8f98; }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff; color: var(--texto); border-color: var(--acento);
            box-shadow: 0 0 0 .2rem rgba(187, 10, 33, .15);
        }
        .form-select option { background: #ffffff; color: var(--texto); }

        .btn-agregar {
            background: var(--acento); color: #fff; font-weight: 700; height: 46px;
            padding: 0 22px; border-radius: 10px; font-size: .95rem;
            display: inline-flex; align-items: center; border: 0;
        }
        .btn-agregar:hover { background: var(--acento-claro); color: #fff; }

        /* ---------- TARJETAS (línea negra gruesa arriba) ---------- */
        .tarjeta-metrica {
            background: #ffffff; border: 1.5px solid var(--negro); border-top: 5px solid var(--negro);
            border-radius: 14px; padding: 10px 18px; height: 100%;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
        }
        .tarjeta-metrica small { color: var(--negro); font-size: .78rem; font-weight: 600; text-transform: uppercase; letter-spacing: .5px; }
        .tarjeta-metrica h3 { font-size: 1.5rem; font-weight: 800; line-height: 1.2; margin: 0; color: var(--negro); }
        .tm-verde, .tm-ambar, .tm-rojo { border-top-color: var(--negro); }
        .tm-verde h3, .tm-verde h3.coloreado, .tm-ambar h3, .tm-rojo h3 { color: var(--negro); }

        /* ---------- LISTA ---------- */
        .panel-lista {
            background: #ffffff; border: 1.5px solid var(--negro); border-radius: 16px;
            padding: 6px 28px; box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
        }
        .fila-activo {
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;
            gap: 12px; padding: 20px 0; border-bottom: 1px solid var(--borde); }
        .fila-activo:last-child { border-bottom: 0; }
        
        .icono-activo {
            width: 50px; height: 50px; border-radius: 12px; background: #f1f3f6;
            display: flex; align-items: center; justify-content: center;
            color: var(--negro); font-size: 1.2rem; flex-shrink: 0;
        }
        .fila-titulo { font-size: 1.15rem; font-weight: 700; color: var(--negro); }
        .fila-sub { color: var(--suave); font-size: .95rem; }
        .fila-derecha { text-align: right; }
        .fila-fecha { color: var(--negro); font-size: .95rem; margin-bottom: 6px; }

        .estado-pill {
            display: inline-block; padding: 6px 14px; border-radius: 10px; font-weight: 700; font-size: .95rem;
        }
        .estado-corriente { background: #dff3e8; color: #0f5132; border: 1px solid #a9dcc0; }
        .estado-porvencer { background: #fff3cd; color: #664d03; border: 1px solid #f1d98a; }
        .estado-vencido   { background: #fbe0e3; color: #8f0719; border: 1px solid #efa8b0; }
        .estado-sinfecha  { background: #e9ecef; color: #343a40; border: 1px solid #ced4da; }

        /* ---------- BOTONES VER / QR / ELIMINAR ---------- */
        .btn-accion {
            display: inline-block; background: #ffffff; color: var(--negro);
            border: 1px solid var(--negro); border-radius: 10px; padding: 5px 14px;
            font-weight: 700; cursor: pointer; line-height: 1.5; font-size: .95rem;
        }
        .btn-accion:hover { background: var(--negro); color: #ffffff; }
        .btn-accion.btn-qr { border-color: #9aa0aa; }
        .btn-accion.btn-qr:hover { background: #9aa0aa; border-color: #9aa0aa; color: #ffffff; }
        .btn-accion.btn-eliminar { color: var(--acento); border-color: var(--acento); }
        .btn-accion.btn-eliminar:hover { background: var(--acento); border-color: var(--acento); color: #ffffff; }
        .btn-accion:focus-visible { outline: 2px solid var(--acento); outline-offset: 2px; }

        .sin-resultados { text-align: center; color: var(--suave); padding: 36px 0; font-size: 1rem; }

        /* ---------- MODALES ---------- */
        .modal-content { background: #ffffff; color: var(--texto); border: none; border-radius: 16px; overflow: hidden; }
        .modal-header { background: #0b0b0d; color: #ffffff; border: 0; border-bottom: 3px solid var(--acento); padding: 18px 24px; }
        .modal-footer { background: #f4f5f7; border: 0; border-top: 1px solid var(--borde); }
        .modal-header .btn-close { filter: invert(1) grayscale(100%) brightness(200%); }

        .nav-tabs { border-bottom: 0; gap: 8px; }
        .nav-tabs .nav-link {
            background: #ffffff; color: var(--texto); border: 1px solid #ced4da;
            border-radius: 10px; padding: 8px 16px; font-weight: 600;
        }
        .nav-tabs .nav-link:hover { border-color: var(--acento); color: var(--texto); }
        .nav-tabs .nav-link.active { color: #ffffff; background: var(--acento); border-color: var(--acento); }

        .dato-etiqueta { color: var(--suave); font-size: .8rem; margin-bottom: 0; }
        .dato-valor { font-weight: 600; margin-bottom: .75rem; color: var(--negro); }

        .caja-qr { background: #fff; display: inline-block; padding: 16px; border-radius: 14px; border: 1px solid var(--borde); }
        #contenedorQR img { max-width: 250px; height: auto; }
        .folio-qr { font-weight: bold; font-size: 18px; margin-bottom: 15px; }

        .item-historial { border-bottom: 1px solid var(--borde); padding: 14px 0; }
        .item-historial:last-child { border-bottom: 0; }

        .btn-actualizar { background: var(--acento); color: #fff; font-weight: 700; border: 0; }
        .btn-actualizar:hover { background: var(--acento-claro); color: #fff; }

        .btn-cerrar-modal {
            background: transparent; border: 1px solid rgba(255, 255, 255, .4); color: #ffffff;
            width: 44px; height: 44px; border-radius: 10px;
        }
        .btn-cerrar-modal:hover { background: var(--acento); border-color: var(--acento); }

        .btn-cancelar {
            background: #ffffff; border: 2px solid var(--negro); color: var(--negro);
            font-weight: 700; padding: 10px 22px; border-radius: 10px;
        }
        .btn-cancelar:hover { background: var(--negro); color: #fff; }

        .btn-confirmar-eliminar {
            background: var(--acento); border: 0; color: #fff; font-weight: 700;
            padding: 10px 24px; border-radius: 10px;
        }
        .btn-confirmar-eliminar:hover { background: var(--acento-claro); color: #fff; }

        .alert-ok { background: #dff3e8; border: 1px solid #a9dcc0; color: #0f5132; border-radius: 12px; font-weight: 600; }

        @media (max-width: 768px) {
            body { padding-top: 92px; }
            .contenido { padding-left: 12px; padding-right: 12px; }
            .panel-lista { padding: 4px 16px; }
            .titulo-pagina { font-size: 1.15rem; white-space: normal; }
            .fila-derecha { text-align: left; width: 100%; }
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->
    <nav class="navbar navbar-dark fixed-top">
        <div class="container-fluid">
            <div class="d-flex align-items-center gap-3">

                <button class="btn-menu" type="button" data-bs-toggle="offcanvas"
                    data-bs-target="#menuLateral" aria-controls="menuLateral" aria-label="Abrir menú">
                    <i class="fas fa-bars"></i>
                </button>

                <div class="border-start ps-3">
                    <h6 class="mb-0 titulo-audi">Sótano</h6>
                    <small class="subtitulo-audi">Detectores de humo</small>
                </div>

            </div>
        </div>
    </nav>

    <!-- MENÚ LATERAL -->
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

            <a href="../../areas.php/sotano.php" class="menu-link">
                <i class="fas fa-arrow-left"></i>
                Volver al Sótano
            </a>

            <a href="#" class="menu-link activo">
                <i class="fas fa-smog"></i>
                Detectores de humo
            </a>

            <div class="menu-titulo mt-4">Módulos</div>

            <a href="../../../alertas/alertas.php" class="menu-link">
                <i class="fas fa-bell"></i>
                Centro de alertas
            </a>

            <a href="../../../calendario/index.html" class="menu-link">
                <i class="fas fa-calendar-alt"></i>
                Calendario
            </a>

            <a href="../../../documentos/documentos.php" class="menu-link">
                <i class="fas fa-file-alt"></i>
                Documentos
            </a>

        </div>
    </div>

    <div class="contenido">

        <!-- TÍTULO + CONTROLES -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-2 mb-4">

            <h1 class="titulo-pagina"><i class="fas fa-smog"></i>Detectores de humo</h1>

            <div class="d-flex flex-wrap gap-3 align-items-center">
                <input type="text" id="buscador" class="form-control" style="width: 280px;"
                    placeholder="Buscar folio, marca, modelo">

                <select id="filtroEstado" class="form-select" style="width: 170px;">
                    <option value="">Estado</option>
                    <option value="Al corriente">Al corriente</option>
                    <option value="Por vencer">Por vencer</option>
                    <option value="Vencido">Vencido</option>
                    <option value="Sin fecha">Sin fecha</option>
                </select>

                <select id="filtroArea" class="form-select" style="width: 270px;">
                    <option value="">Área</option>
                    <?php foreach (array_keys($areas) as $nombreArea): ?>
                        <option value="<?= h($nombreArea) ?>"><?= h($nombreArea) ?></option>
                    <?php endforeach; ?>
                </select>

                <a href="sencores/Sen.humo.php" class="btn-agregar">+ Agregar</a>
            </div>
        </div>
        <!-- AVISOS -->
        <?php if (isset($mensajesOk[$ok])): ?>
            <div class="alert alert-ok alert-dismissible fade show" role="alert">
                <?= h($mensajesOk[$ok]) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>
        <?php endif; ?>

        <?php if (($_GET['err'] ?? '') === '1'): ?>
            <div class="alert alert-danger">No se pudo eliminar el detector (no existe o no pertenece al Sótano).</div>
        <?php endif; ?>

        <?php if ($errorBD): ?>
            <div class="alert alert-danger">Error en la consulta: <?= h($errorBD) ?></div>
        <?php endif; ?>

        <!-- MÉTRICAS -->
        <div class="row g-4 mb-4">
            <div class="col-lg-3 col-md-6">
                <div class="tarjeta-metrica tm-verde">
                    <small>Cumplimiento</small>
                    <h3 class="coloreado"><?= $cumplimiento ?>%</h3>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="tarjeta-metrica tm-verde">
                    <small>Al corriente</small>
                    <h3><?= $al_corriente ?></h3>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="tarjeta-metrica tm-ambar">
                    <small>Por vencer</small>
                    <h3><?= $por_vencer ?></h3>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="tarjeta-metrica tm-rojo">
                    <small>Vencidos</small>
                    <h3><?= $vencidos ?></h3>
                </div>
            </div>
        </div>

        <!-- LISTA -->
        <div class="panel-lista" id="panelLista">

            <?php foreach ($lista as $d): ?>
                <?php
                $id = (int) $d['id_detector'];
                $textoBusqueda = strtolower(
                    folio($id) . ' ' . $id . ' ' . $d['marca'] . ' ' . $d['modelo'] . ' ' .
                    $d['numero_serie'] . ' ' . $d['nombre_area'] . ' ' . $d['tipo_detector']
                );
                ?>
                <div class="fila-activo"
                    data-estado="<?= h($d['estado_seguimiento']) ?>"
                    data-area="<?= h($d['nombre_area']) ?>"
                    data-texto="<?= h($textoBusqueda) ?>">

                    <div class="d-flex align-items-center gap-3">
                        <div class="icono-activo"><i class="fas fa-smog"></i></div>
                        <div>
                            <div class="fila-titulo">Detector de humo <?= h($d['tipo_detector']) ?></div>
                            <div class="fila-sub">
                                <?= h(folio($id)) ?> · <?= h($d['nombre_area']) ?> · <?= h(trim($d['marca'] . ' ' . $d['modelo'])) ?>
                            </div>
                        </div>
                    </div>

                    <div class="fila-derecha">
                        <div class="fila-fecha">Próx. revisión: <?= h(fechaCorta($d['fecha_proxima_revision'])) ?></div>
                        <div class="d-flex flex-wrap gap-2 justify-content-md-end align-items-center">

                            <span class="estado-pill <?= claseEstado($d['estado_seguimiento']) ?>">
                                <?= h($d['estado_seguimiento']) ?>
                            </span>

                            <!-- BOTÓN VER -->
                            <a href="sencores/ver_detectores.php?id=<?= $id ?>"
                                class="btn-accion btn-ver" title="Ver detector">
                                <i class="fas fa-eye me-1"></i> Ver
                            </a>

                            <!-- BOTÓN QR -->
                            <button type="button" class="btn-accion btn-qr" title="Ver código QR"
                                onclick="abrirQR(<?= $id ?>)">
                                <i class="fas fa-qrcode me-1"></i> QR
                            </button>

                            <!-- BOTÓN ELIMINAR -->
                            <button type="button" class="btn-accion btn-eliminar" title="Eliminar detector"
                                onclick="pedirEliminar(<?= $id ?>)">
                                <i class="fas fa-trash me-1"></i> Eliminar
                            </button>

                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="sin-resultados" id="sinResultados" style="<?= empty($lista) ? '' : 'display:none;' ?>">
                <?= empty($lista) ? 'No hay detectores de humo registrados en el Sótano.' : 'No hay detectores que coincidan con la búsqueda.' ?>
            </div>

        </div>
    </div>

    <!-- =====================================================
         MODAL DEL CÓDIGO QR
         ===================================================== -->
    <div class="modal fade" id="modalDetector" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-qrcode me-2"></i>
                        <span id="tituloModal">Detector</span>
                        <span id="badgeModal" class="estado-pill ms-2" style="padding: 4px 12px; font-size: .85rem;"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body text-center">
                    <div id="folioQR" class="folio-qr"></div>
                    <div class="caja-qr"><div id="contenedorQR"></div></div>
                    <p class="mt-3 mb-0" style="color: var(--suave);">
                        Escanea este código para consultar la ficha y el historial del detector.
                    </p>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>

            </div>
        </div>
    </div>

    <!-- =====================================================
         MODAL DE CONFIRMACIÓN PARA ELIMINAR
         ===================================================== -->
    <div class="modal fade" id="modalEliminar" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">

                <form method="POST" action="sencores/eliminar_detector.php">
                    <input type="hidden" name="id_detector" id="idEliminar" value="">

                    <div class="modal-header align-items-center">
                        <h4 class="modal-title d-flex align-items-center gap-3">
                            <i class="fas fa-exclamation-triangle" ></i>
                            Eliminar detector de humo
                        </h4>
                        <button type="button" class="btn-cerrar-modal" data-bs-dismiss="modal" aria-label="Cerrar">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div class="modal-body">
                        <p class="fs-5 mb-2" style="color: var(--negro);">¿Seguro que quieres eliminar <strong id="folioEliminar"></strong>?</p>
                        <p class="mb-0" style="color: var(--suave);">
                            Se eliminará también su historial de revisiones. Esta acción no se puede deshacer.
                        </p>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-cancelar" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn-confirmar-eliminar">
                            <i class="fas fa-trash me-2"></i>Sí, eliminar
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        /* ---------- DATOS DESDE PHP ---------- */
        const DETECTORES = <?= json_encode($datosJS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const URL_FICHA  = <?= json_encode($URL_FICHA) ?>;

        /* ---------- FILTROS ---------- */
        const buscador     = document.getElementById('buscador');
        const filtroEstado = document.getElementById('filtroEstado');
        const filtroArea   = document.getElementById('filtroArea');
        const filas        = document.querySelectorAll('.fila-activo');
        const sinResultados = document.getElementById('sinResultados');
        const hayDatos     = filas.length > 0;

        function filtrar() {
            const texto  = buscador.value.toLowerCase().trim();
            const estado = filtroEstado.value;
            const area   = filtroArea.value;
            let visibles = 0;

            filas.forEach(function (fila) {
                const coincide =
                    (texto === '' || (fila.dataset.texto || '').includes(texto)) &&
                    (estado === '' || fila.dataset.estado === estado) &&
                    (area === '' || fila.dataset.area === area);

                fila.style.display = coincide ? '' : 'none';
                if (coincide) visibles++;
            });

            sinResultados.style.display = (hayDatos && visibles === 0) ? '' : 'none';
            if (hayDatos) sinResultados.textContent = 'No hay detectores que coincidan con la búsqueda.';
        }

        buscador.addEventListener('input', filtrar);
        filtroEstado.addEventListener('change', filtrar);
        filtroArea.addEventListener('change', filtrar);

        /* ---------- HELPERS ---------- */
        function esc(s) {
            const d = document.createElement('div');
            d.textContent = (s === null || s === undefined || s === '') ? '—' : s;
            return d.innerHTML;
        }

        function claseEstado(e) {
            if (e === 'Al corriente') return 'estado-corriente';
            if (e === 'Por vencer')   return 'estado-porvencer';
            if (e === 'Vencido')      return 'estado-vencido';
            return 'estado-sinfecha';
        }

        function claseResultado(r) {
            if (r === 'aprobado')          return 'estado-corriente';
            if (r === 'con_observaciones') return 'estado-porvencer';
            if (r === 'rechazado')         return 'estado-vencido';
            return 'estado-sinfecha';
        }

        function textoResultado(r) {
            return ({ aprobado: 'Aprobado', con_observaciones: 'Con observaciones', rechazado: 'Rechazado' })[r] || r;
        }

        function textoTipo(t) {
            return t ? t.charAt(0).toUpperCase() + t.slice(1) : '—';
        }

        function dato(etiqueta, valor, col) {
            return '<div class="' + (col || 'col-md-6') + '">' +
                   '<p class="dato-etiqueta">' + etiqueta + '</p>' +
                   '<p class="dato-valor">' + esc(valor) + '</p></div>';
        }

        /* ---------- ABRIR MODAL DEL QR ---------- */
        let modalDetector = null;

        function abrirQR(id) {
            const d = DETECTORES[id];
            if (!d) return;

            document.getElementById('tituloModal').textContent = d.folio;

            const badge = document.getElementById('badgeModal');
            badge.className = 'estado-pill ms-2 ' + claseEstado(d.estado);
            badge.textContent = d.estado;

            const contQR = document.getElementById('contenedorQR');
            contQR.innerHTML = '';
            document.getElementById('folioQR').textContent = 'Detector: ' + d.folio;
            new QRCode(contQR, { text: URL_FICHA + d.id, width: 250, height: 250 });

            if (!modalDetector) {
                modalDetector = new bootstrap.Modal(document.getElementById('modalDetector'));
            }
            modalDetector.show();
        }

        /* ---------- CONFIRMAR ELIMINACIÓN ---------- */
        let modalEliminar = null;

        function pedirEliminar(id) {
            const d = DETECTORES[id];
            if (!d) return;

            document.getElementById('idEliminar').value = d.id;
            document.getElementById('folioEliminar').textContent = d.folio;

            if (!modalEliminar) {
                modalEliminar = new bootstrap.Modal(document.getElementById('modalEliminar'));
            }
            modalEliminar.show();
        }

        /* Quita ?ok= de la URL para que el aviso no reaparezca al recargar */
        if (window.history.replaceState && /[?&](ok|err)=/.test(location.search)) {
            window.history.replaceState({}, document.title, location.pathname);
        }
    </script>

</body>

</html>