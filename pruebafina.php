<?php
session_start();

// Si no ha iniciado sesión, regresa al login
/* TEMPORAL: revisión de sesión desactivada
if (empty($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}
*/
$rolUsuario = $_SESSION['rol'] ?? 'usuario';

// ==========================================
// USUARIO (el que inició sesión)
// ==========================================
$usuario = $_SESSION['nombre'] ?? 'Usuario';

// ==========================================
// CONEXIÓN
// ==========================================
require_once 'clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();

// ==========================================
// DASHBOARD - TOTALES DE ACTIVOS (EXTINTORES + BOTIQUINES)
// ==========================================

// --- EXTINTORES ---
$sql = "SELECT COUNT(*) AS total FROM tb_extintores";
$total_extintores = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_extintores
        WHERE LEAST(fecha_proximo_mantenimiento, fecha_proxima_recarga) > CURRENT_DATE + INTERVAL '30 days'";
$corriente_extintores = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_extintores
        WHERE LEAST(fecha_proximo_mantenimiento, fecha_proxima_recarga) BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL '30 days'";
$por_vencer_extintores = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_extintores
        WHERE LEAST(fecha_proximo_mantenimiento, fecha_proxima_recarga) < CURRENT_DATE";
$vencidos_extintores = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

// --- BOTIQUINES ---
$sql = "SELECT COUNT(*) AS total FROM tb_botiquines";
$total_botiquines = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_botiquines
        WHERE fecha_proxima_revision > CURRENT_DATE + INTERVAL '30 days'";
$corriente_botiquines = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_botiquines
        WHERE fecha_proxima_revision BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL '30 days'";
$por_vencer_botiquines = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_botiquines
        WHERE fecha_proxima_revision < CURRENT_DATE";
$vencidos_botiquines = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

// --- TOTALES COMBINADOS (los que usan las tarjetas y la gráfica) ---
$total_activos = $total_extintores + $total_botiquines;
$al_corriente  = $corriente_extintores + $corriente_botiquines;
$por_vencer    = $por_vencer_extintores + $por_vencer_botiquines;
$vencidos      = $vencidos_extintores + $vencidos_botiquines;

// ==========================================
// DASHBOARD - ACTIVOS POR TIPO (INVENTARIO)
// ==========================================
$sql = "SELECT COUNT(*) AS total FROM tb_detectores_humo";
$total_detectores = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_alarmas_emergencia";
$total_alarmas = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_luces_emergencia";
$total_luces = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_rutas_evacuacion";
$total_rutas = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_puntos_reunion";
$total_puntos = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

$sql = "SELECT COUNT(*) AS total FROM tb_salidas_emergencia";
$total_salidas = pg_fetch_result(pg_query($conexion, $sql), 0, 'total');

// ==========================================
// DASHBOARD - TABLA DE TODOS LOS ACTIVOS
// ==========================================
$sqlTablaActivos = "
    SELECT
        'EXT-' || e.id_extintor AS identificador,
        'Extintor' AS tipo_activo,
        a.nombre_area AS area,
        LEAST(e.fecha_proximo_mantenimiento, e.fecha_proxima_recarga) AS fecha_critica,
        CASE
            WHEN LEAST(e.fecha_proximo_mantenimiento, e.fecha_proxima_recarga) < CURRENT_DATE THEN 'Vencido'
            WHEN LEAST(e.fecha_proximo_mantenimiento, e.fecha_proxima_recarga) <= CURRENT_DATE + INTERVAL '30 days' THEN 'Por vencer'
            ELSE 'Al corriente'
        END AS estado
    FROM tb_extintores e
    JOIN tb_areas a ON e.id_area = a.id_area

    UNION ALL

    SELECT
        'BOT-' || b.id_botiquin AS identificador,
        'Botiquín' AS tipo_activo,
        a.nombre_area AS area,
        b.fecha_proxima_revision AS fecha_critica,
        CASE
            WHEN b.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
            WHEN b.fecha_proxima_revision <= CURRENT_DATE + INTERVAL '30 days' THEN 'Por vencer'
            ELSE 'Al corriente'
        END AS estado
    FROM tb_botiquines b
    JOIN tb_areas a ON b.id_area = a.id_area

    ORDER BY fecha_critica ASC
";

$resultadoTablaActivos = pg_query($conexion, $sqlTablaActivos);
$listaActivos = [];

if ($resultadoTablaActivos) {
    while ($fila = pg_fetch_assoc($resultadoTablaActivos)) {
        $listaActivos[] = $fila;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SIPV - Audi Center Insurgentes</title>

    <!-- BOOTSTRAP 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- FONT AWESOME -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

    <!-- CSS DEL PROYECTO (siempre después de Bootstrap) -->
       <link rel="stylesheet" href="style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="botones.css">

    <!-- HAMBURGUESA Y PERFIL EN BLANCO (va al final para ganarle a cualquier otro CSS) -->
    <style>
        nav.navbar .navbar-toggler {
            border: 1px solid rgba(255, 255, 255, 0.5) !important;
            background-color: rgba(255, 255, 255, 0.08) !important;
            color: #ffffff !important;
        }
        nav.navbar .navbar-toggler:hover {
            background-color: #bb0a21 !important;
            border-color: #bb0a21 !important;
        }
        nav.navbar .navbar-toggler .navbar-toggler-icon {
            background-image: url("data:image/svg+xml;charset=utf8,%3Csvg viewBox='0 0 30 30' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath stroke='rgb(255,255,255)' stroke-width='2' stroke-linecap='round' stroke-miterlimit='10' d='M4 7h22M4 15h22M4 23h22'/%3E%3C/svg%3E") !important;
            background-repeat: no-repeat !important;
            background-position: center !important;
            background-size: 100% 100% !important;
            filter: none !important;
            opacity: 1 !important;
        }
        nav.navbar .navbar-toggler i,
        nav.navbar .navbar-toggler .fas {
            color: #ffffff !important;
        }

        /* ==========================================================
           MENU LATERAL IGUAL AL DEL CALENDARIO (blanco, encabezado negro)
           ========================================================== */
        #offcanvasNavbar {
            width: 450px !important;
            max-width: 90vw;
            background: #ffffff !important;
            color: #212529 !important;
            border-right: none !important;
            box-shadow: 3px 0 15px rgba(0, 0, 0, .15);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        #offcanvasNavbar .offcanvas-header {
            background: #1f1f23 !important;
            color: #ffffff !important;
            padding: 30px 22px !important;
            border-bottom: 4px solid #bb0a21 !important;
        }
        #offcanvasNavbar .offcanvas-title {
            margin: 0;
            font-size: 1.3rem !important;
            font-weight: 400 !important;
            letter-spacing: 1px !important;
            text-transform: none !important;
            color: #ffffff !important;
        }
        #offcanvasNavbar .offcanvas-title i { color: #ffffff !important; }
        #offcanvasNavbar .btn-close { opacity: 1 !important; }
        #offcanvasNavbar .offcanvas-body { padding: 18px 22px !important; }

        #offcanvasNavbar .nav-link {
            display: flex;
            align-items: center;
            padding: 14px 18px !important;
            margin-bottom: 3px;
            color: #0d6efd !important;
            font-size: 1.05rem !important;
            font-weight: 400 !important;
            border-radius: 6px !important;
            background: transparent !important;
            transition: all .2s ease;
        }
        #offcanvasNavbar .nav-link i {
            width: 27px;
            font-size: 1.1rem;
            margin-right: 12px !important;
            color: #000000 !important;
            text-align: center;
        }
        #offcanvasNavbar .nav-link:hover { background: #f1f3f5 !important; color: #0a58ca !important; }
        #offcanvasNavbar .nav-link.active,
        #offcanvasNavbar .nav-link.active:hover {
            background: #bb0a21 !important;
            color: #ffffff !important;
        }
        #offcanvasNavbar .nav-link.active i { color: #ffffff !important; }

        #offcanvasNavbar .dropdown-toggle::after { margin-left: 8px; }
        #offcanvasNavbar .dropdown-menu {
            position: static !important;
            transform: none !important;
            float: none;
            border: none;
            background: transparent;
            padding-left: 25px;
        }
        #offcanvasNavbar .dropdown-item { color: #0d6efd; padding: 12px 16px; border-radius: 6px; }
        #offcanvasNavbar .dropdown-item:hover { background: #f1f3f5; }
    </style>
</head>

<body>

    <!-- ========== NAVBAR SUPERIOR ========== -->
    <nav class="navbar navbar-dark barra-sirev shadow-sm fixed-top">
        <div class="container-fluid">

            <!-- MENÚ IZQUIERDO -->
            <button class="navbar-toggler me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasNavbar">
                <span class="navbar-toggler-icon"></span>
            </button>

            <!-- LOGO SIPV -->
            <a class="navbar-brand me-3 mb-0" href="#">
                <span class="logo-sipv">SIPV</span>
            </a>

            <!-- INFORMACIÓN DE AUDI -->
            <div class="border-start ps-3 d-none d-md-block">
                <h6 class="mb-0 titulo-audi text-white">AUDI CENTER INSURGENTES</h6>
                <small class="text-white-50">Sistema Inteligente de Prevención y Verificación</small>
            </div>

            <!-- BOTONES DE LA DERECHA -->
            <div class="ms-auto d-flex align-items-center gap-2">

                <!-- PDF (descarga solo el dashboard) -->
                <button type="button" id="btnPdf" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-file-pdf text-white me-1"></i>PDF
                </button>

                <!-- PERFIL -->
                <button class="navbar-toggler btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasDerecho">
                    <i class="fas fa-user-circle text-white"></i>
                </button>

                <!-- SALIR -->
                <a href="servidor/logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Salir
                </a>

            </div>
        </div>
    </nav>

    <!-- ========== MENÚ LATERAL IZQUIERDO ========== -->
    <div class="offcanvas offcanvas-start" tabindex="-1" id="offcanvasNavbar">

        <div class="offcanvas-header menu-header text-white">
            <h5 class="offcanvas-title"><i class="fas fa-shield-alt me-2"></i>SIPV Menu</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>

        <div class="offcanvas-body">
            <ul class="navbar-nav justify-content-end flex-grow-1 pe-3">

                <li class="nav-item">
                    <a class="nav-link active" href="pruebafina.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="calendario/index.html">
                        <i class="fas fa-calendar-alt me-2"></i>Calendario
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="/recidencias/activos/activos.php">
                        <i class="fas fa-boxes me-2"></i>Activos
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="croquisSotano/principios-basicos/01-js-map/index.html">
                        <i class="fas fa-map me-2"></i>Planos
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="alertas/alertas.php">
                        <i class="fas fa-exclamation-triangle me-2"></i>Alertas
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="mantenimientos/todosactivos.php">
                        <i class="fas fa-tools me-2"></i>Mantenimientos
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="reportes/reportes.php">
                        <i class="fas fa-chart-bar me-2"></i>Reportes
                    </a>
                </li>


            </ul>
        </div>
    </div>

    <!-- ========== OFFCANVAS DERECHO ========== -->
    <div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasDerecho">

        <div class="offcanvas-header">
            <h5 class="offcanvas-title"><i class="fas fa-user-cog me-2"></i>Opciones de Perfil</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
        </div>

        <div class="offcanvas-body">

            <!-- Quién inició sesión -->
            <div class="d-flex align-items-center mb-3 pb-3 border-bottom">
                <div class="d-flex align-items-center justify-content-center rounded-circle me-3"
                     style="width:46px;height:46px;background:#0b0b0d;color:#fff;font-weight:800;font-size:1.2rem;">
                    <?= htmlspecialchars(mb_strtoupper(mb_substr($usuario, 0, 1))) ?>
                </div>
                <div>
                    <div class="fw-bold"><?= htmlspecialchars($usuario) ?></div>
                    <div class="small text-muted text-capitalize"><?= htmlspecialchars($rolUsuario) ?></div>
                </div>
            </div>

            <a href="#" class="d-block mb-3 text-decoration-none text-dark"><i class="fas fa-user me-2"></i>Perfil</a>

            <a href="alertas/alertas.php" class="d-flex align-items-center mb-3 text-decoration-none text-dark">
                <i class="fas fa-bell me-2"></i>Notificaciones
                <?php if ($vencidos > 0): ?>
                    <span class="badge rounded-pill ms-2" style="background:#bb0a21;"><?= (int)$vencidos ?></span>
                <?php endif; ?>
            </a>

            <hr>
            <a href="servidor/logout.php" class="d-block text-danger text-decoration-none"><i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión</a>
        </div>
    </div>

    <!-- ========== CONTENIDO PRINCIPAL ========== -->
    <div class="container mt-5 pt-5">

        <!-- MENSAJE DE BIENVENIDA (NO entra al PDF) -->
        <div class="card card-bienvenida shadow-sm mb-4">
            <div class="card-body">
                <h3 class="m-0"><i class="fas fa-user-check me-2"></i>Bienvenido(a), <?= htmlspecialchars($usuario, ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="text-muted m-0 mt-1">Este es el panel principal del sistema SIPV.</p>
            </div>
        </div>

        <!-- ================= LO QUE SE VA AL PDF ================= -->
        <div id="dashboardPdf" class="px-3 pb-3">

            <!-- TARJETAS DEL DASHBOARD -->
            <div class="row g-3 mb-4">

                <!-- TOTAL DE ACTIVOS -->
                <div class="col-lg-3 col-md-6">
                    <div class="card card-metric kpi-total p-3">
                        <div class="d-flex align-items-center">
                            <div class="icon-shape bg-primary me-3"><i class="fas fa-boxes"></i></div>
                            <div>
                                <small class="text-muted">Total de activos</small>
                                <h4 class="font-weight-bold m-0"><?= $total_activos ?></h4>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- AL CORRIENTE -->
                <div class="col-lg-3 col-md-6">
                    <div class="card card-metric kpi-corriente p-3">
                        <div class="d-flex align-items-center">
                            <div class="icon-shape bg-success me-3"><i class="fas fa-check-circle"></i></div>
                            <div>
                                <small class="text-muted">Al corriente</small>
                                <h4 class="font-weight-bold m-0"><?= $al_corriente ?></h4>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- POR VENCER -->
                <div class="col-lg-3 col-md-6">
                    <div class="card card-metric kpi-porvencer p-3">
                        <div class="d-flex align-items-center">
                            <div class="icon-shape bg-warning me-3"><i class="fas fa-exclamation-triangle"></i></div>
                            <div>
                                <small class="text-muted">Por vencer</small>
                                <h4 class="font-weight-bold m-0"><?= $por_vencer ?></h4>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- VENCIDOS -->
                <div class="col-lg-3 col-md-6">
                    <div class="card card-metric kpi-vencidos p-3">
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

            <!-- GRÁFICAS -->
            <div class="row g-4">

                <!-- ESTADO DE LOS ACTIVOS -->
                <div class="col-lg-6 col-md-12">
                    <div class="card shadow-sm" style="page-break-inside: avoid;">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Estado de los Activos</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="graficoActivos"></canvas>
                        </div>
                    </div>
                </div>

                <!-- ACTIVOS POR TIPO -->
                <div class="col-lg-6 col-md-12">
                    <div class="card shadow-sm" style="page-break-inside: avoid;">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="fas fa-boxes me-2"></i>Activos por Tipo</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="graficoPorTipo"></canvas>
                        </div>
                    </div>
                </div>

            </div>

        </div>
        <!-- ================= FIN DEL PDF ================= -->

    </div>

    <!-- ========== JAVASCRIPT ========== -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Sin animación para que las gráficas salgan completas en el PDF -->
    <script>Chart.defaults.animation = false;</script>

    <!-- DATOS PARA LAS GRÁFICAS -->
    <script>
        const datosActivos = {
            alCorriente: <?= $al_corriente ?>,
            porVencer: <?= $por_vencer ?>,
            vencidos: <?= $vencidos ?>
        };

        const datosPorTipo = {
            labels: [
                'Extintores',
                'Botiquines',
                'Detectores',
                'Alarmas',
                'Luces',
                'Rutas',
                'Puntos reunión',
                'Salidas'
            ],
            valores: [
                <?= $total_extintores ?>,
                <?= $total_botiquines ?>,
                <?= $total_detectores ?>,
                <?= $total_alarmas ?>,
                <?= $total_luces ?>,
                <?= $total_rutas ?>,
                <?= $total_puntos ?>,
                <?= $total_salidas ?>
            ]
        };
    </script>
    <script src="graficos.js"></script>

    <!-- BARRAS MAS GRUESAS Y CON NUMERO ENCIMA (para que se vean los activos con pocas piezas) -->
    <script>
        (function () {
            if (typeof Chart === 'undefined' || !Chart.getChart) { return; }

            // Dibuja el número arriba de cada barra
            const numeroEnBarra = {
                id: 'numeroEnBarra',
                afterDatasetsDraw: function (chart) {
                    const ctx = chart.ctx;
                    ctx.save();
                    ctx.font = 'bold 14px Arial';
                    ctx.fillStyle = '#111111';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'bottom';
                    chart.data.datasets.forEach(function (ds, i) {
                        chart.getDatasetMeta(i).data.forEach(function (barra, idx) {
                            const valor = ds.data[idx];
                            if (valor === null || valor === undefined) { return; }
                            ctx.fillText(valor, barra.x, barra.y - 4);
                        });
                    });
                    ctx.restore();
                }
            };
            Chart.register(numeroEnBarra);

            ['graficoPorTipo', 'graficoActivos'].forEach(function (id) {
                const grafica = Chart.getChart(id);
                if (!grafica) { return; }

                grafica.data.datasets.forEach(function (ds) {
                    ds.barPercentage = 0.9;        // barra más ancha
                    ds.categoryPercentage = 0.95;  // casi sin espacio entre barras
                    ds.minBarLength = 8;           // aunque valga 1, siempre se ve
                    ds.maxBarThickness = 90;
                });

                // un poco de aire arriba para que quepa el número
                grafica.options.layout = grafica.options.layout || {};
                grafica.options.layout.padding = { top: 22 };
                grafica.update();
            });
        })();
    </script>

    <!-- BUSCADOR Y FILTRO DE LA TABLA DE ACTIVOS (solo si existen en la página) -->
    <script>
        const buscador = document.getElementById('buscadorActivos');
        const filtroEstado = document.getElementById('filtroEstado');
        const filasTabla = document.querySelectorAll('#tablaActivos tbody tr');

        function filtrarTabla() {
            const textoBusqueda = buscador.value.toLowerCase();
            const estadoSeleccionado = filtroEstado.value;

            filasTabla.forEach(function (fila) {
                const texto = fila.textContent.toLowerCase();
                const estadoFila = fila.dataset.estado || '';

                const coincideTexto = texto.includes(textoBusqueda);
                const coincideEstado = (estadoSeleccionado === '') || (estadoFila === estadoSeleccionado);

                fila.style.display = (coincideTexto && coincideEstado) ? '' : 'none';
            });
        }

        if (buscador && filtroEstado) {
            buscador.addEventListener('input', filtrarTabla);
            filtroEstado.addEventListener('change', filtrarTabla);
        }
    </script>

    <!-- DESCARGAR DASHBOARD EN PDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        document.getElementById('btnPdf').addEventListener('click', async function () {
            const elemento = document.getElementById('dashboardPdf');
            const reemplazos = [];

            // Convertir cada gráfica (canvas) a imagen para que salga en el PDF
            elemento.querySelectorAll('canvas').forEach(function (canvas) {
                const img = document.createElement('img');
                img.src = canvas.toDataURL('image/png', 1.0);
                img.style.width = '100%';
                img.style.height = 'auto';
                img.style.maxWidth = '100%';
                img.style.display = 'block';
                canvas.style.display = 'none';
                canvas.parentNode.insertBefore(img, canvas);
                reemplazos.push({ canvas: canvas, img: img });
            });

            const opciones = {
                margin: [10, 10, 10, 10],
                filename: 'dashboard_' + new Date().toISOString().slice(0, 10) + '.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, scrollY: 0 },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'landscape' },
                pagebreak: { mode: ['css'], avoid: '.card' }
            };

            try {
                await html2pdf().set(opciones).from(elemento).save();
            } finally {
                // Regresar los canvas a su lugar
                reemplazos.forEach(function (r) {
                    r.img.remove();
                    r.canvas.style.display = '';
                });
            }
        });
    </script>

</body>
</html>