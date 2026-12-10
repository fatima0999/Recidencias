<?php
// ==========================================
// MANTENIMIENTOS
// Detectores de humo + Luces de emergencia + Alarmas sísmicas
// De TODAS las áreas
// Archivo: recidencias/mantenimientos/todosactivos.php
// ==========================================
require_once $_SERVER['DOCUMENT_ROOT'] . '/recidencias/clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();

// ------------------------------------------
// CONSULTA: las 3 tablas en una sola lista
// ------------------------------------------
$sql = "
    SELECT x.identificador,
           x.tipo_activo,
           a.nombre_area AS area,
           a.nivel,
           x.fecha_ultima_revision,
           x.fecha_proxima_revision,
           (x.fecha_proxima_revision - CURRENT_DATE) AS dias,
           CASE
               WHEN x.fecha_proxima_revision IS NULL THEN 'Sin fecha'
               WHEN x.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
               WHEN x.fecha_proxima_revision <= CURRENT_DATE + INTERVAL '30 days' THEN 'Por vencer'
               ELSE 'Al corriente'
           END AS estado
    FROM (
        SELECT 'DET-' || d.id_detector AS identificador,
               'Detector de humo' AS tipo_activo,
               d.id_area,
               d.fecha_ultima_revision,
               d.fecha_proxima_revision
        FROM tb_detectores_humo d

        UNION ALL

        SELECT 'LUZ-' || l.id_luz,
               'Luz de emergencia',
               l.id_area,
               l.fecha_ultima_revision,
               l.fecha_proxima_revision
        FROM tb_luces_emergencia l

        UNION ALL

        SELECT 'ALA-' || al.id_alarma,
               'Alarma sísmica',
               al.id_area,
               al.fecha_ultima_revision,
               al.fecha_proxima_revision
        FROM tb_alarmas_emergencia al
    ) AS x
    LEFT JOIN tb_areas a ON x.id_area = a.id_area
    ORDER BY x.fecha_proxima_revision ASC NULLS LAST
";

$resultado = pg_query($conexion, $sql);
$listaActivos = [];

if ($resultado) {
    while ($fila = pg_fetch_assoc($resultado)) {
        $listaActivos[] = $fila;
    }
}

// ------------------------------------------
// TOTALES (se calculan de la misma lista)
// ------------------------------------------
$total        = count($listaActivos);
$al_corriente = 0;
$por_vencer   = 0;
$vencidos     = 0;

foreach ($listaActivos as $f) {
    if ($f['estado'] === 'Al corriente') $al_corriente++;
    elseif ($f['estado'] === 'Por vencer') $por_vencer++;
    elseif ($f['estado'] === 'Vencido') $vencidos++;
}

$clasesEstado = [
    'Vencido'      => 'danger',
    'Por vencer'   => 'warning',
    'Al corriente' => 'success',
    'Sin fecha'    => 'secondary'
];

function fmtFecha($f) {
    return $f ? date('d/m/Y', strtotime($f)) : '—';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mantenimientos - SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome 6 (acepta los nombres de íconos de la versión 5) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="/recidencias/style.css">
    <link rel="stylesheet" href="/recidencias/botones.css">

    <style>
        :root {
            --audi-rojo: #BB0A30;
            --audi-grafito: #1f1f23;
            --alto-barra: 78px;
        }

        /* =========================================
           BARRA SUPERIOR SIPV (igual a la del calendario)
        ========================================= */
        #barraSIPV {
            position: fixed; top: 0; left: 0; right: 0;
            height: var(--alto-barra); box-sizing: border-box;
            background: var(--audi-grafito);
            border-bottom: 4px solid var(--audi-rojo);
            box-shadow: 0 .125rem .25rem rgba(0,0,0,.075);
            z-index: 1030;
            display: flex; align-items: center;
            padding: 0 31px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 1rem; line-height: 1.5; color: #fff;
        }
        #barraSIPV .btn-toggler {
            background: transparent; cursor: pointer;
            border: 1px solid rgba(255,255,255,.3); border-radius: .25rem;
            padding: .25rem .75rem; margin-right: 1rem;
            font-size: 1.25rem; line-height: 1;
        }
        #barraSIPV .btn-toggler:focus { outline: none; }
        #barraSIPV .icono-toggler {
            display: inline-block; width: 1.5em; height: 1.5em; vertical-align: middle;
            background: no-repeat center center; background-size: 100% 100%;
            background-image: url("data:image/svg+xml;charset=utf8,%3Csvg viewBox='0 0 30 30' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath stroke='rgba(255,255,255,0.5)' stroke-width='2' stroke-linecap='round' stroke-miterlimit='10' d='M4 7h22M4 15h22M4 23h22'/%3E%3C/svg%3E");
        }
        #barraSIPV .logo-barra {
            display: inline-block; padding: .3125rem 0; margin-right: 1rem;
            font-size: 2rem; font-weight: 800; letter-spacing: 2px; line-height: 1.5;
            color: var(--audi-rojo); text-decoration: none !important; white-space: nowrap;
        }
        #barraSIPV .info-barra {
            border-left: 1px solid rgba(255,255,255,.3); padding-left: 1rem;
        }
        #barraSIPV .titulo-audi {
            margin: 0; font-size: 1.1rem; font-weight: 700; letter-spacing: 1px;
            line-height: 1.2; color: #fff;
        }
        #barraSIPV .subtitulo-audi { font-size: 80%; color: rgba(255,255,255,.6); }
        #barraSIPV .botones-barra { margin-left: auto; display: flex; align-items: center; }
        #barraSIPV .btn-barra {
            display: inline-block; text-align: center; white-space: nowrap; cursor: pointer;
            padding: .25rem .5rem; font-family: inherit; font-size: .875rem; line-height: 1.5;
            color: #fff; background: transparent;
            border: 1px solid rgba(255,255,255,.5); border-radius: .2rem;
            text-decoration: none !important;
            transition: color .15s, background-color .15s, border-color .15s;
        }
        #barraSIPV .btn-barra + .btn-barra { margin-left: .5rem; }
        #barraSIPV .btn-barra i { margin-right: .25rem; }
        #barraSIPV .btn-barra:hover { background: var(--audi-rojo); border-color: var(--audi-rojo); color: #fff; }
        @media (max-width: 767px) {
            #barraSIPV .info-barra { display: none; }
            #barraSIPV { padding: 0 12px; }
        }

        /* =========================================
           MENÚ LATERAL SIPV (igual al del calendario)
        ========================================= */
        #menuSIPV {
            position: fixed;
            top: 0;
            left: -470px;
            width: 450px;
            max-width: 90vw;
            height: 100%;
            background: #fff;
            z-index: 3000;
            transition: left .3s ease;
            box-shadow: 3px 0 15px rgba(0,0,0,.15);
            overflow-y: auto;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        #menuSIPV.abierto { left: 0; }

        .menu-sipv-header {
            background: var(--audi-grafito);
            color: #fff;
            padding: 30px 22px;
            border-bottom: 4px solid var(--audi-rojo);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .menu-sipv-header h5 {
            margin: 0;
            font-size: 1.3rem;
            font-weight: 400;
            letter-spacing: 1px;
        }

        .cerrar-menu-sipv {
            background: transparent;
            border: none;
            color: #fff;
            font-size: 1.4rem;
            cursor: pointer;
        }

        .cerrar-menu-sipv:hover { color: var(--audi-rojo); }

        .menu-sipv-contenido { padding: 18px 22px; }

        .menu-sipv-link {
            display: flex;
            align-items: center;
            padding: 14px 18px;
            margin-bottom: 3px;
            color: #0d6efd;
            text-decoration: none !important;
            font-size: 1.05rem;
            font-weight: 400;
            border-radius: 6px;
            transition: all .2s ease;
        }

        .menu-sipv-link i {
            width: 27px;
            font-size: 1.1rem;
            margin-right: 12px;
            color: #000;
            text-align: center;
        }

        .menu-sipv-link:hover { background: #f1f3f5; color: #0a58ca; }
        .menu-sipv-link:hover i { color: #000; }

        .menu-sipv-link.activo { background: var(--audi-rojo); color: #fff; font-weight: 400; }
        .menu-sipv-link.activo i { color: #fff; }
        .menu-sipv-link.activo:hover { background: var(--audi-rojo); color: #fff; }
        .menu-sipv-link.activo:hover i { color: #fff; }

        .menu-sipv-submenu { display: none; padding-left: 25px; }
        .menu-sipv-submenu.mostrar { display: block; }
        .menu-sipv-submenu .menu-sipv-link { font-size: 1rem; padding: 12px 16px; }

        .flecha-menu {
            margin-left: 8px;
            font-size: .9rem !important;
            width: auto !important;
            margin-right: 0 !important;
            transition: transform .2s ease;
        }
        .flecha-menu.girar { transform: rotate(180deg); }

        #fondoMenuSIPV {
            display: none;
            position: fixed;
            top: 0; right: 0; bottom: 0; left: 0;
            background: rgba(0,0,0,.45);
            z-index: 2900;
        }
        #fondoMenuSIPV.mostrar { display: block; }

        /* =========================================
           TARJETAS (mismos colores que el dashboard)
        ========================================= */
        .card-titulo {
            border: none;
            border-left: 5px solid var(--audi-rojo);
            border-radius: 6px;
        }
        .card-titulo h3 { color: var(--audi-grafito); font-weight: 600; }
        .card-titulo h3 i { color: var(--audi-rojo); }

        .card-metric {
            border: none;
            border-top: 4px solid transparent;
            border-radius: 6px;
            box-shadow: 0 1px 3px rgba(0,0,0,.08);
        }
        .card-metric h4 {
            font-size: 2rem;
            font-weight: 600;
            color: var(--audi-grafito);
        }
        .metric-azul     { border-top-color: #0d6efd; }
        .metric-verde    { border-top-color: #198754; }
        .metric-amarillo { border-top-color: #ffc107; }
        .metric-rojo     { border-top-color: var(--audi-rojo); }

        /* ==========================================================
           ESTILO UNIFICADO SIPV
           Fondo blanco · barra negra · contornos negros · rojo Audi
           (el botón y el menú de hamburguesa se quedan como estaban)
           ========================================================== */
        :root {
            --negro: #111111;
            --acento: #bb0a21;
            --borde: #e3e6ec;
        }

        body {
            background: #ffffff !important;
            color: var(--negro);
            font-family: "Segoe UI", system-ui, Tahoma, Geneva, Verdana, sans-serif;
        }

        /* ----- Barra superior ----- */
        #barraSIPV {
            background: #0b0b0d;
            border-bottom: 3px solid var(--acento);
            box-shadow: 0 3px 12px rgba(0, 0, 0, .25);
        }
        #barraSIPV .logo-barra { font-weight: 900; letter-spacing: 3px; color: var(--acento); }
        #barraSIPV .titulo-audi { font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; }
        #barraSIPV .subtitulo-audi { color: #d5d7dd; }
        #barraSIPV .btn-barra {
            font-weight: 700; padding: 8px 16px; border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, .45);
        }
        #barraSIPV .btn-barra:hover { background: var(--acento); border-color: var(--acento); }

        /* ----- Ancho del contenido ----- */
        body > .container {
            max-width: 1800px;
            width: 100%;
            padding-left: 40px;
            padding-right: 40px;
        }

        /* ----- Título de la página ----- */
        .card-titulo {
            background: #ffffff;
            border: 1.5px solid var(--negro);
            border-left: 8px solid var(--acento);
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08) !important;
        }
        .card-titulo h3 { color: var(--negro); font-weight: 800; font-size: 1.5rem; }
        .card-titulo h3 i { color: var(--acento); }
        .card-titulo .text-muted { color: #6c757d !important; }

        /* ----- Tarjetas de resumen (línea negra gruesa arriba) ----- */
        .card-metric {
            background: #ffffff;
            border: 1.5px solid var(--negro);
            border-top: 5px solid var(--negro);
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
        }
        .metric-azul, .metric-verde, .metric-amarillo, .metric-rojo { border-top-color: var(--negro); }
        .card-metric small {
            color: var(--negro) !important; font-size: .78rem; font-weight: 600;
            text-transform: uppercase; letter-spacing: .5px;
        }
        .card-metric h4 { font-size: 1.7rem; font-weight: 800 !important; line-height: 1.2; color: var(--negro); }
        .card-metric .icon-shape {
            width: 48px; height: 48px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            background: #f1f3f6 !important; color: var(--negro); font-size: 1.2rem;
        }
        .metric-rojo .icon-shape { color: var(--acento); }

        /* ----- Tarjeta de la tabla ----- */
        .container > .card.mb-5 {
            background: #ffffff;
            border: 1.5px solid var(--negro);
            border-top: 5px solid var(--negro);
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08) !important;
        }
        .container > .card.mb-5 > .card-header {
            background: #f1f3f6 !important;
            border-bottom: 1.5px solid var(--negro);
            padding: 16px 20px;
        }
        .card-header h5 {
            font-weight: 800; font-size: 1.05rem; text-transform: uppercase; letter-spacing: .5px;
            color: var(--negro);
        }
        .card-header h5 i { color: var(--acento) !important; }

        /* ----- Buscador y filtros ----- */
        .card-header .form-control,
        .card-header .form-select {
            background-color: #ffffff; color: var(--negro);
            border: 1px solid #ced4da; border-radius: 10px; min-height: 38px;
        }
        .card-header .form-control:focus,
        .card-header .form-select:focus {
            border-color: var(--acento);
            box-shadow: 0 0 0 .2rem rgba(187, 10, 33, .15);
        }

        /* ----- Tabla ----- */
        #tablaMantenimientos thead th {
            background: #ffffff !important;
            color: var(--negro);
            font-size: 15px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .6px;
            padding: 18px 15px;
            border-bottom: 2px solid var(--negro);
            white-space: nowrap;
        }
        #tablaMantenimientos tbody td {
            font-size: 1.05rem; padding: 16px 15px;
            border-color: var(--borde); color: var(--negro);
        }
        #tablaMantenimientos.table-hover > tbody > tr:hover > * { background: #faf1f2; color: var(--negro); }

        /* ----- Estados en colores suaves ----- */
        .badge { padding: 7px 14px; border-radius: 10px; font-size: .85rem; font-weight: 700; }
        .badge.bg-success   { background: #dff3e8 !important; color: #0f5132 !important; border: 1px solid #a9dcc0; }
        .badge.bg-warning   { background: #fff3cd !important; color: #664d03 !important; border: 1px solid #f1d98a; }
        .badge.bg-danger    { background: #fbe0e3 !important; color: #8f0719 !important; border: 1px solid #efa8b0; }
        .badge.bg-secondary { background: #e9ecef !important; color: #343a40 !important; border: 1px solid #ced4da; }

        @media (max-width: 768px) {
            body > .container { padding-left: 12px; padding-right: 12px; }
        }

        /* Al imprimir / guardar como PDF no se muestran barra ni menú */
        @media print {
            #barraSIPV, #menuSIPV, #fondoMenuSIPV { display: none !important; }
            .container.mt-5 { margin-top: 0 !important; padding-top: 0 !important; }
        }
    </style>
</head>

<body>

    <!-- ========== BARRA SUPERIOR SIPV ========== -->
    <nav id="barraSIPV">
        <button type="button" class="btn-toggler" id="btnAbrirMenu" aria-label="Abrir menú" aria-expanded="false">
            <span class="icono-toggler"></span>
        </button>

        <a class="logo-barra" href="/recidencias/pruebafina.php">SIPV</a>

        <div class="info-barra">
            <h6 class="titulo-audi">AUDI CENTER INSURGENTES</h6>
            <small class="subtitulo-audi">Sistema Inteligente de Prevención y Verificación</small>
        </div>

        <div class="botones-barra">
            <button type="button" class="btn-barra" id="btnPdf"><i class="fas fa-file-pdf"></i> PDF</button>
            <a href="/recidencias/pruebafina.php" class="btn-barra"><i class="fas fa-arrow-left"></i> Volver</a>
        </div>
    </nav>

    <!-- ========== FONDO DEL MENÚ ========== -->
    <div id="fondoMenuSIPV"></div>

    <!-- ========== MENÚ LATERAL SIPV ========== -->
    <aside id="menuSIPV" aria-hidden="true">

        <div class="menu-sipv-header">
            <h5>
                <i class="fas fa-shield-halved" style="margin-right:8px;"></i>
                SIPV Menu
            </h5>
            <button type="button" class="cerrar-menu-sipv" id="btnCerrarMenu" aria-label="Cerrar menú">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="menu-sipv-contenido">

            <a href="/recidencias/pruebafina.php" class="menu-sipv-link">
                <i class="fas fa-gauge-high"></i>
                Dashboard
            </a>

            <a href="/recidencias/calendario/index.html" class="menu-sipv-link">
                <i class="fas fa-calendar-days"></i>
                Calendario
            </a>

            <a href="/recidencias/activos/activos.php" class="menu-sipv-link">
                <i class="fas fa-boxes-stacked"></i>
                Activos
            </a>

            <a href="/recidencias/croquisSotano/principios-basicos/01-js-map/index.html" class="menu-sipv-link">
                <i class="fas fa-map"></i>
                Planos
            </a>

            <a href="/recidencias/alertas/alertas.php" class="menu-sipv-link">
                <i class="fas fa-triangle-exclamation"></i>
                Alertas
            </a>

            <a href="/recidencias/mantenimientos/todosactivos.php" class="menu-sipv-link activo">
                <i class="fas fa-screwdriver-wrench"></i>
                Mantenimientos
            </a>

            <a href="/recidencias/reportes/reportes.php" class="menu-sipv-link">
                <i class="fas fa-chart-column"></i>
                Reportes
            </a>

        </div>

    </aside>

    <!-- ========== CONTENIDO ========== -->
    <div class="container mt-5 pt-5">

        <div class="card card-titulo shadow-sm mb-4">
            <div class="card-body">
                <h3 class="m-0"><i class="fas fa-tools me-2"></i>Mantenimientos</h3>
                <p class="text-muted m-0 mt-1">Detectores de humo, luces de emergencia y alarmas sísmicas de todas las áreas.</p>
            </div>
        </div>

        <!-- TARJETAS -->
        <div class="row g-3 mb-4">

            <div class="col-lg-3 col-md-6">
                <div class="card card-metric metric-azul p-3">
                    <div class="d-flex align-items-center">
                        <div class="icon-shape bg-primary me-3"><i class="fas fa-boxes"></i></div>
                        <div>
                            <small class="text-muted">Total</small>
                            <h4 class="font-weight-bold m-0"><?= $total ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-md-6">
                <div class="card card-metric metric-verde p-3">
                    <div class="d-flex align-items-center">
                        <div class="icon-shape bg-success me-3"><i class="fas fa-check-circle"></i></div>
                        <div>
                            <small class="text-muted">Al corriente</small>
                            <h4 class="font-weight-bold m-0"><?= $al_corriente ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-md-6">
                <div class="card card-metric metric-amarillo p-3">
                    <div class="d-flex align-items-center">
                        <div class="icon-shape bg-warning me-3"><i class="fas fa-exclamation-triangle"></i></div>
                        <div>
                            <small class="text-muted">Por vencer (30 días)</small>
                            <h4 class="font-weight-bold m-0"><?= $por_vencer ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-md-6">
                <div class="card card-metric metric-rojo p-3">
                    <div class="d-flex align-items-center">
                        <div class="icon-shape bg-danger me-3"><i class="fas fa-times-circle"></i></div>
                        <div>
                            <small class="text-muted">Vencidos</small>
                            <h4 class="font-weight-bold m-0"><?= $vencidos ?></h4>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- TABLA -->
        <div class="card shadow-sm mb-5">
            <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list me-2 text-primary"></i>Lista de mantenimientos</h5>

                <div class="d-flex flex-wrap gap-2">
                    <input type="text" id="buscador" class="form-control form-control-sm" placeholder="Buscar...">

                    <select id="filtroTipo" class="form-select form-select-sm">
                        <option value="">Todos los tipos</option>
                        <option value="Detector de humo">Detector de humo</option>
                        <option value="Luz de emergencia">Luz de emergencia</option>
                        <option value="Alarma sísmica">Alarma sísmica</option>
                    </select>

                    <select id="filtroEstado" class="form-select form-select-sm">
                        <option value="">Todos los estados</option>
                        <option value="Al corriente">Al corriente</option>
                        <option value="Por vencer">Por vencer</option>
                        <option value="Vencido">Vencido</option>
                        <option value="Sin fecha">Sin fecha</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="tablaMantenimientos">
                    <thead class="table-light">
                        <tr>
                            <th>Identificador</th>
                            <th>Tipo</th>
                            <th>Área</th>
                            <th>Nivel</th>
                            <th>Última revisión</th>
                            <th>Próxima revisión</th>
                            <th>Días</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($listaActivos)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No hay activos registrados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($listaActivos as $f): ?>
                            <?php
                            $dias = $f['dias'];
                            if ($dias === null) {
                                $textoDias = '—';
                            } elseif ((int)$dias < 0) {
                                $textoDias = abs((int)$dias) . ' d de atraso';
                            } else {
                                $textoDias = (int)$dias . ' d';
                            }
                            ?>
                            <tr data-estado="<?= htmlspecialchars($f['estado']) ?>"
                                data-tipo="<?= htmlspecialchars($f['tipo_activo']) ?>">
                                <td><?= htmlspecialchars($f['identificador']) ?></td>
                                <td><?= htmlspecialchars($f['tipo_activo']) ?></td>
                                <td><?= htmlspecialchars($f['area'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($f['nivel'] ?? '—') ?></td>
                                <td><?= fmtFecha($f['fecha_ultima_revision']) ?></td>
                                <td><?= fmtFecha($f['fecha_proxima_revision']) ?></td>
                                <td><?= $textoDias ?></td>
                                <td>
                                    <span class="badge bg-<?= $clasesEstado[$f['estado']] ?? 'secondary' ?>">
                                        <?= htmlspecialchars($f['estado']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- ========== JAVASCRIPT ========== -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const buscador     = document.getElementById('buscador');
        const filtroTipo   = document.getElementById('filtroTipo');
        const filtroEstado = document.getElementById('filtroEstado');
        const filas        = document.querySelectorAll('#tablaMantenimientos tbody tr[data-estado]');

        function filtrar() {
            const texto  = buscador.value.toLowerCase();
            const tipo   = filtroTipo.value;
            const estado = filtroEstado.value;

            filas.forEach(function (fila) {
                const okTexto  = fila.textContent.toLowerCase().includes(texto);
                const okTipo   = tipo === ''   || fila.dataset.tipo === tipo;
                const okEstado = estado === '' || fila.dataset.estado === estado;

                fila.style.display = (okTexto && okTipo && okEstado) ? '' : 'none';
            });
        }

        buscador.addEventListener('input', filtrar);
        filtroTipo.addEventListener('change', filtrar);
        filtroEstado.addEventListener('change', filtrar);
    </script>

    <script>
    /* ========= MENÚ LATERAL SIPV ========= */
    (function () {
        const menu = document.getElementById("menuSIPV");
        const fondo = document.getElementById("fondoMenuSIPV");
        const btnAbrir = document.getElementById("btnAbrirMenu");

        function abrirMenu() {
            menu.classList.add("abierto");
            fondo.classList.add("mostrar");
            menu.setAttribute("aria-hidden", "false");
            btnAbrir.setAttribute("aria-expanded", "true");
            document.body.style.overflow = "hidden";
        }

        function cerrarMenu() {
            menu.classList.remove("abierto");
            fondo.classList.remove("mostrar");
            menu.setAttribute("aria-hidden", "true");
            btnAbrir.setAttribute("aria-expanded", "false");
            document.body.style.overflow = "";
        }

        btnAbrir.addEventListener("click", abrirMenu);
        document.getElementById("btnCerrarMenu").addEventListener("click", cerrarMenu);
        fondo.addEventListener("click", cerrarMenu);
        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") cerrarMenu();
        });

        // PDF: abre la ventana de imprimir (ahí eliges "Guardar como PDF")
        document.getElementById("btnPdf").addEventListener("click", function () {
            window.print();
        });
    })();
    </script>

</body>
</html>