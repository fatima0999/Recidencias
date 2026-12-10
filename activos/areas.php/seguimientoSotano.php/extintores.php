<?php

/* ==========================================================
   CONEXIÓN
   ========================================================== */

require_once __DIR__ . '/../../../clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();


/* ==========================================================
   MENSAJES (después de eliminar)
   ========================================================== */

$mensaje = null;
$tipoMensaje = 'success';

if (isset($_GET['eliminado'])) {

    $mensaje = 'Extintor eliminado correctamente.';

} elseif (isset($_GET['error'])) {

    $tipoMensaje = 'danger';

    $mensajesError = [
        '1' => 'El identificador del extintor no es válido.',
        '2' => 'No se encontró el extintor o no pertenece al Sótano.',
        '3' => 'No se pudo eliminar el extintor porque tiene información relacionada en el sistema.',
    ];

    $mensaje = $mensajesError[$_GET['error']] ?? 'Ocurrió un error al eliminar el extintor.';
}


/* ==========================================================
   CONSULTA DE EXTINTORES DEL SÓTANO — CONTEOS
   ========================================================== */

$sql = "
    SELECT
        COUNT(*) AS total,

        COUNT(*) FILTER (
            WHERE LEAST(
                fecha_proximo_mantenimiento,
                fecha_proxima_recarga
            ) > CURRENT_DATE + INTERVAL '30 days'
        ) AS al_corriente,

        COUNT(*) FILTER (
            WHERE LEAST(
                fecha_proximo_mantenimiento,
                fecha_proxima_recarga
            ) BETWEEN CURRENT_DATE
            AND CURRENT_DATE + INTERVAL '30 days'
        ) AS por_vencer,

        COUNT(*) FILTER (
            WHERE LEAST(
                fecha_proximo_mantenimiento,
                fecha_proxima_recarga
            ) < CURRENT_DATE
        ) AS vencidos

    FROM tb_extintores e

    JOIN tb_areas a
        ON e.id_area = a.id_area

    WHERE a.nivel = 'Sótano'
";

$resultado = pg_query($conexion, $sql);

if ($resultado === false) {
    die('Error al consultar los conteos de extintores.');
}

$conteos = pg_fetch_assoc($resultado);


/* ==========================================================
   CONTEOS
   ========================================================== */

$total_extintores = (int) $conteos['total'];
$al_corriente     = (int) $conteos['al_corriente'];
$por_vencer       = (int) $conteos['por_vencer'];
$vencidos         = (int) $conteos['vencidos'];


/* ==========================================================
   PORCENTAJE DE CUMPLIMIENTO
   ========================================================== */

$cumplimiento = $total_extintores > 0
    ? round(($al_corriente / $total_extintores) * 100)
    : 0;


/* ==========================================================
   OBTENER LOS EXTINTORES DEL SÓTANO
   ========================================================== */

$sqlExtintores = "
    SELECT
        e.id_extintor,
        e.numero_folio AS identificador,

        LEAST(
            e.fecha_proximo_mantenimiento,
            e.fecha_proxima_recarga
        ) AS fecha_critica

    FROM tb_extintores e

    JOIN tb_areas a
        ON e.id_area = a.id_area

    WHERE a.nivel = 'Sótano'

    ORDER BY e.numero_folio ASC
";

$resultadoExtintores = pg_query($conexion, $sqlExtintores);

if ($resultadoExtintores === false) {
    die('Error al consultar el listado de extintores.');
}


/* ==========================================================
   LISTA DE EXTINTORES
   ========================================================== */

$listaExtintores = [];

$hoy      = date('Y-m-d');
$en30Dias = date('Y-m-d', strtotime('+30 days'));

while ($fila = pg_fetch_assoc($resultadoExtintores)) {

    $fechaCritica = $fila['fecha_critica'];

    /* DETERMINAR ESTADO */

    if (empty($fechaCritica)) {

        $estado = 'Sin fecha';
        $fechaFormateada = null;

    } else {

        $fechaFormateada = date(
            'd M Y',
            strtotime($fechaCritica)
        );

        if ($fechaCritica < $hoy) {
            $estado = 'Vencido';

        } elseif ($fechaCritica <= $en30Dias) {
            $estado = 'Por vencer';

        } else {
            $estado = 'Al corriente';
        }
    }

    $fila['estado'] = $estado;
    $fila['fecha_formateada'] = $fechaFormateada;

    $listaExtintores[] = $fila;
}

?>


<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Extintores - Sótano</title>


    <!-- BOOTSTRAP 5 CSS -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- FONT AWESOME -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css"
    >

    <!-- LIBRERÍA PARA GENERAR QR -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>


    <!-- ESTILOS (MISMO DISEÑO DEL DASHBOARD DE ACTIVOS) -->
    <style>

        /* ==========================================================
           FONDO BLANCO · BARRA NEGRA · LETRAS NEGRAS
           Rojo Audi #bb0a21 como color de acento
           ========================================================== */

        :root {
            --audi-rojo: #bb0a21;
            --audi-rojo-claro: #d40f28;
            --negro: #111111;
            --linea: #e3e6ec;
            --tenue: #6c757d;
        }

        body {
            padding-top: 100px;
            background-color: #ffffff;
            color: var(--negro);
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        .contenedor-metricas {
            padding-left: 24px;
            padding-right: 24px;
        }

        .text-muted {
            color: var(--tenue) !important;
        }


        /* ==========================================================
           BARRA SUPERIOR (NEGRA, LETRAS BLANCAS)
           ========================================================== */

        .navbar {
            background: #0b0b0d !important;
            border-bottom: 3px solid var(--audi-rojo);
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.25) !important;
            min-height: 76px;
        }

        .navbar .border-start {
            border-color: rgba(255, 255, 255, 0.3) !important;
        }

        .navbar .titulo-audi {
            color: #ffffff;
            font-weight: 800;
            font-size: 1.2rem;
            letter-spacing: 1.5px;
            text-transform: uppercase;
        }

        .navbar .subtitulo-audi {
            color: #d5d7dd;
            font-size: 0.8rem;
        }

        /* BOTÓN HAMBURGUESA */

        .btn-menu {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff;
            font-size: 1.25rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.15s ease, transform 0.15s ease;
        }

        .btn-menu:hover {
            background-color: var(--audi-rojo);
            border-color: var(--audi-rojo);
            transform: scale(1.05);
        }

        .btn-menu:focus {
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(187, 10, 33, 0.4);
        }


        /* ==========================================================
           MENÚ LATERAL (NEGRO, LETRAS BLANCAS)
           ========================================================== */

        .menu-lateral {
            width: 310px !important;
            background: #0b0b0d !important;
            color: #ffffff;
            border-right: 4px solid var(--audi-rojo);
        }

        .menu-lateral .offcanvas-header {
            border-bottom: 1px solid rgba(255, 255, 255, 0.15);
            padding: 22px 20px;
            align-items: flex-start;
        }

        .menu-lateral .btn-close {
            filter: invert(1);
            opacity: 0.8;
        }

        .menu-marca {
            margin: 0;
            font-size: 2rem;
            font-weight: 900;
            letter-spacing: 3px;
            line-height: 1;
            color: var(--audi-rojo);
        }

        .menu-submarca {
            margin: 8px 0 0;
            font-size: 0.85rem;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: #ffffff;
        }

        .menu-detalle {
            font-size: 0.75rem;
            color: #b5b8c0;
        }

        .menu-titulo {
            margin: 6px 8px 10px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: #8d909a;
        }

        .menu-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 13px 16px;
            margin-bottom: 6px;
            border-radius: 12px;
            color: #ffffff;
            text-decoration: none;
            font-weight: 600;
            transition: background-color 0.15s ease, transform 0.15s ease;
        }

        .menu-link i {
            width: 22px;
            text-align: center;
            color: var(--audi-rojo);
        }

        .menu-link:hover {
            background-color: rgba(187, 10, 33, 0.3);
            color: #ffffff;
            transform: translateX(4px);
        }

        .menu-link.activo {
            background-color: var(--audi-rojo);
            color: #ffffff;
        }

        .menu-link.activo i {
            color: #ffffff;
        }


        /* ==========================================================
           TARJETAS
           ========================================================== */

        .card {
            background-color: #ffffff;
            color: var(--negro);
            border: 1.5px solid var(--negro);
            border-radius: 16px;
        }

        .card.shadow-sm {
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.08) !important;
        }

        /* TARJETAS DE MÉTRICAS (línea de color arriba) */

        .card.border-start {
            border: 1.5px solid var(--negro) !important;
            border-top: 5px solid var(--negro) !important;
            padding: 0.55rem 1rem !important;
            border-radius: 14px;
        }

        .card.border-start small {
            color: var(--negro) !important;
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .card.border-start h3 {
            color: var(--negro) !important;
            font-size: 1.5rem;
            font-weight: 800 !important;
            line-height: 1.2;
        }


        /* ==========================================================
           TÍTULO "ACTIVOS" Y BOTÓN AGREGAR
           ========================================================== */

        .contenedor-metricas.d-flex h5 {
            font-weight: 800;
            font-size: 1.3rem;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--negro);
            border-left: 5px solid var(--audi-rojo);
            padding-left: 14px;
            margin-bottom: 0;
        }

        .btn-primary {
            background-color: var(--audi-rojo);
            border: none;
            border-radius: 10px;
            font-weight: 700;
            padding: 10px 24px;
            color: #ffffff;
        }

        .btn-primary:hover,
        .btn-primary:focus {
            background-color: var(--audi-rojo-claro);
            color: #ffffff;
        }


        /* ==========================================================
           TARJETA DE LA TABLA
           ========================================================== */

        .card-header {
            background-color: #ffffff !important;
            border-bottom: 3px solid var(--audi-rojo);
            border-radius: 16px 16px 0 0 !important;
            padding: 18px 22px;
            color: var(--negro);
        }

        .card-header h5 {
            font-weight: 800;
            color: var(--negro);
        }

        .card-header .text-primary {
            color: var(--audi-rojo) !important;
        }

        /* BUSCADOR Y FILTRO */

        .form-control,
        .form-select {
            background-color: #ffffff;
            color: var(--negro);
            border: 1px solid #ced4da;
            border-radius: 12px;
            padding: 10px 16px;
        }

        .form-control::placeholder {
            color: #8a8f98;
        }

        .form-control:focus,
        .form-select:focus {
            background-color: #ffffff;
            color: var(--negro);
            border-color: var(--audi-rojo);
            box-shadow: 0 0 0 0.2rem rgba(187, 10, 33, 0.15);
        }


        /* ==========================================================
           TABLA
           ========================================================== */

        .table {
            background-color: #ffffff;
            color: var(--negro);
            border-color: var(--linea);
            margin-bottom: 0;
        }

        .table thead th {
            background-color: #f1f3f6;
            color: var(--negro);
            border-color: var(--linea);
            border-bottom: 2px solid var(--audi-rojo);
            font-weight: 800;
            text-transform: uppercase;
            font-size: 0.78rem;
            letter-spacing: 0.8px;
            vertical-align: middle;
            padding: 14px 18px;
        }

        .table thead th:first-child {
            border-top-left-radius: 10px;
        }

        .table thead th:last-child {
            border-top-right-radius: 10px;
        }

        .table tbody td {
            padding: 15px 18px;
            border-color: var(--linea);
            color: var(--negro);
        }

        .table tbody td:first-child {
            font-weight: 800;
        }

        .table-hover > tbody > tr:hover > * {
            --bs-table-accent-bg: rgba(187, 10, 33, 0.07);
            color: var(--negro);
        }


        /* ==========================================================
           BOTONES DE ACCIONES
           ========================================================== */

        .table .btn-sm {
            border-radius: 10px;
            padding: 5px 14px;
            font-weight: 700;
        }

        /* Ver */
        .btn-outline-primary {
            color: var(--negro);
            border-color: var(--negro);
        }

        .btn-outline-primary:hover {
            background-color: var(--negro);
            border-color: var(--negro);
            color: #ffffff;
        }

        /* QR */
        .btn-outline-dark {
            color: var(--negro);
            border-color: #9aa0aa;
        }

        .btn-outline-dark:hover {
            background-color: #9aa0aa;
            border-color: #9aa0aa;
            color: #ffffff;
        }

        /* Eliminar */
        .btn-outline-danger {
            color: var(--audi-rojo);
            border-color: var(--audi-rojo);
        }

        .btn-outline-danger:hover {
            background-color: var(--audi-rojo);
            border-color: var(--audi-rojo);
            color: #ffffff;
        }


        /* ==========================================================
           ESTADOS
           ========================================================== */

        .badge {
            border-radius: 10px;
            padding: 8px 14px;
            font-weight: 700;
            font-size: 0.8rem;
        }

        .badge.bg-success {
            background-color: #dff3e8 !important;
            color: #0f5132 !important;
            border: 1px solid #a9dcc0;
        }

        .badge.bg-warning {
            background-color: #fff3cd !important;
            color: #664d03 !important;
            border: 1px solid #f1d98a;
        }

        .badge.bg-danger {
            background-color: #fbe0e3 !important;
            color: #8f0719 !important;
            border: 1px solid #efa8b0;
        }

        .badge.bg-secondary {
            background-color: #e9ecef !important;
            color: #343a40 !important;
            border: 1px solid #ced4da;
        }


        /* ==========================================================
           ALERTAS
           ========================================================== */

        .alert {
            border-radius: 12px;
            color: var(--negro);
        }


        /* ==========================================================
           MODALES
           ========================================================== */

        .modal-content {
            background-color: #ffffff;
            color: var(--negro);
            border: none;
            border-radius: 16px;
            overflow: hidden;
        }

        .modal-header {
            background-color: #0b0b0d;
            color: #ffffff;
            border-bottom: 3px solid var(--audi-rojo);
        }

        .modal-header .btn-close {
            filter: invert(1);
        }

        .modal-title {
            font-weight: 700;
        }

        .modal-header .text-danger {
            color: #ffffff !important;
        }

        .modal-footer {
            background-color: #f4f5f7;
            border-top: 1px solid var(--linea);
        }

        .modal-footer .btn {
            border-radius: 10px;
            padding: 7px 22px;
            font-weight: 700;
        }

        .btn-secondary {
            background-color: #555a63;
            border-color: #555a63;
        }

        .btn-secondary:hover {
            background-color: var(--negro);
            border-color: var(--negro);
        }

        .btn-danger {
            background-color: var(--audi-rojo);
            border-color: var(--audi-rojo);
        }

        .btn-danger:hover {
            background-color: var(--audi-rojo-claro);
            border-color: var(--audi-rojo-claro);
        }

        /* CONTENEDOR DEL QR */

        #contenedorQR {
            display: flex;
            justify-content: center;
            align-items: center;
            background-color: #ffffff;
            border: 1px solid var(--linea);
            border-radius: 14px;
            padding: 16px;
            width: fit-content;
            margin: 0 auto;
        }

        #contenedorQR img {
            max-width: 250px;
            height: auto;
        }

        .folio-qr {
            font-weight: 800;
            font-size: 18px;
            margin-bottom: 15px;
            color: var(--negro);
        }


        /* ==========================================================
           RESPONSIVE
           ========================================================== */

        @media (max-width: 768px) {

            body {
                padding-top: 92px;
            }

            .contenedor-metricas {
                padding-left: 12px;
                padding-right: 12px;
            }

        }

    </style>

</head>


<body>


    <!-- =====================================================
         NAVBAR
         ===================================================== -->

    <nav class="navbar navbar-dark fixed-top">

        <div class="container-fluid">

            <div class="d-flex align-items-center gap-3">

                <!-- BOTÓN HAMBURGUESA -->
                <button
                    class="btn-menu"
                    type="button"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#menuLateral"
                    aria-controls="menuLateral"
                    aria-label="Abrir menú"
                >
                    <i class="fas fa-bars"></i>
                </button>

                <div class="border-start ps-3">

                    <h6 class="mb-0 titulo-audi">
                        Sótano
                    </h6>

                    <small class="subtitulo-audi">
                        Extintores
                    </small>

                </div>

            </div>

        </div>

    </nav>



    <!-- =====================================================
         MENÚ LATERAL (BOTÓN HAMBURGUESA)
         ===================================================== -->

    <div
        class="offcanvas offcanvas-start menu-lateral"
        tabindex="-1"
        id="menuLateral"
        aria-labelledby="menuLateralTitulo"
    >

        <div class="offcanvas-header">

            <div>

                <h5 class="menu-marca" id="menuLateralTitulo">SIPV</h5>

                <p class="menu-submarca">Audi Center Insurgentes</p>

                <span class="menu-detalle">
                    Sistema Inteligente de Prevención y Verificación
                </span>

            </div>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="offcanvas"
                aria-label="Cerrar"
            ></button>

        </div>


        <div class="offcanvas-body">

            <div class="menu-titulo">Navegación</div>

            <a href="../../areas.php/sotano.php" class="menu-link">
                <i class="fas fa-arrow-left"></i>
                Volver al Sótano
            </a>

            <a href="#" class="menu-link activo">
                <i class="fas fa-fire-extinguisher"></i>
                Extintores del Sótano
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



    <!-- =====================================================
         MENSAJE (eliminado / error)
         ===================================================== -->

    <?php if ($mensaje !== null): ?>

        <div class="container-fluid contenedor-metricas">

            <div class="alert alert-<?= $tipoMensaje ?> alert-dismissible fade show" role="alert">

                <?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Cerrar"
                ></button>

            </div>

        </div>

    <?php endif; ?>



    <!-- =====================================================
         CONTENEDOR DE MÉTRICAS
         ===================================================== -->

    <div class="container-fluid contenedor-metricas">

        <div class="row g-3 mb-4">

            <!-- CUMPLIMIENTO -->
            <div class="col-lg-3 col-md-6">
                <div class="card p-3 border-start border-success border-4 shadow-sm">

                    <small class="text-muted">Cumplimiento</small>

                    <h3 class="fw-bold text-success m-0">
                        <?= $cumplimiento ?>%
                    </h3>

                </div>
            </div>


            <!-- AL CORRIENTE -->
            <div class="col-lg-3 col-md-6">
                <div class="card p-3 border-start border-success border-4 shadow-sm">

                    <small class="text-muted">Al corriente</small>

                    <h3 class="fw-bold m-0">
                        <?= $al_corriente ?>
                    </h3>

                </div>
            </div>


            <!-- POR VENCER -->
            <div class="col-lg-3 col-md-6">
                <div class="card p-3 border-start border-warning border-4 shadow-sm">

                    <small class="text-muted">Por vencer</small>

                    <h3 class="fw-bold text-warning m-0">
                        <?= $por_vencer ?>
                    </h3>

                </div>
            </div>


            <!-- VENCIDOS -->
            <div class="col-lg-3 col-md-6">
                <div class="card p-3 border-start border-danger border-4 shadow-sm">

                    <small class="text-muted">Vencidos</small>

                    <h3 class="fw-bold text-danger m-0">
                        <?= $vencidos ?>
                    </h3>

                </div>
            </div>

        </div>

    </div>



    <!-- =====================================================
         ENCABEZADO ACTIVOS + BOTÓN AGREGAR
         ===================================================== -->

    <div class="container-fluid contenedor-metricas d-flex justify-content-between align-items-center mt-1 pt-3">

        <h5>ACTIVOS</h5>

        <a
            href="agregar/extintores.php"
            class="btn btn-primary"
        >
            <i class="fas fa-plus me-1"></i>
            Agregar
        </a>

    </div>



    <!-- =====================================================
         TABLA DE EXTINTORES
         ===================================================== -->

    <div class="container-fluid contenedor-metricas">

        <div class="row g-4 mt-1">

            <div class="col-12">

                <div class="card shadow-sm">

                    <div class="card-header bg-white">

                        <h5 class="mb-0">
                            <i class="fas fa-list me-2 text-primary"></i>
                            Extintores del Sótano
                        </h5>

                    </div>


                    <div class="card-body">


                        <!-- BUSCADOR Y FILTRO -->

                        <div class="row g-2 mb-3">

                            <div class="col-md-6">

                                <input
                                    type="text"
                                    id="buscadorExtintores"
                                    class="form-control"
                                    placeholder="Buscar por folio..."
                                >

                            </div>

                            <div class="col-md-4">

                                <select
                                    id="filtroEstado"
                                    class="form-select"
                                >
                                    <option value="">Todos los estados</option>
                                    <option value="Al corriente">Al corriente</option>
                                    <option value="Por vencer">Por vencer</option>
                                    <option value="Vencido">Vencido</option>
                                    <option value="Sin fecha">Sin fecha</option>
                                </select>

                            </div>

                        </div>



                        <!-- TABLA -->

                        <div class="table-responsive">

                            <table
                                class="table table-hover align-middle"
                                id="tablaExtintores"
                            >

                                <thead>
                                    <tr>
                                        <th>Folio</th>
                                        <th>Próx. mantenimiento/recarga</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>


                                <tbody>

                                    <?php foreach ($listaExtintores as $extintor): ?>

                                        <?php

                                        $claseEstado = 'bg-secondary';

                                        if ($extintor['estado'] === 'Al corriente') {

                                            $claseEstado = 'bg-success';

                                        } elseif ($extintor['estado'] === 'Por vencer') {

                                            $claseEstado = 'bg-warning text-dark';

                                        } elseif ($extintor['estado'] === 'Vencido') {

                                            $claseEstado = 'bg-danger';

                                        }

                                        ?>


                                        <tr data-estado="<?= htmlspecialchars($extintor['estado'], ENT_QUOTES, 'UTF-8') ?>">

                                            <!-- FOLIO -->
                                            <td>
                                                <?= htmlspecialchars($extintor['identificador'], ENT_QUOTES, 'UTF-8') ?>
                                            </td>


                                            <!-- FECHA -->
                                            <td>
                                                <?= htmlspecialchars($extintor['fecha_formateada'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                                            </td>


                                            <!-- ESTADO -->
                                            <td>

                                                <span class="badge <?= $claseEstado ?>">
                                                    <?= htmlspecialchars($extintor['estado'], ENT_QUOTES, 'UTF-8') ?>
                                                </span>

                                            </td>


                                            <!-- ACCIONES -->
                                            <td>

                                                <div class="d-flex gap-1">

                                                    <!-- BOTÓN VER -->
                                                    <a
                                                        href="ver_extinguidores.php?id=<?= (int) $extintor['id_extintor'] ?>"
                                                        class="btn btn-outline-primary btn-sm"
                                                        title="Ver extintor"
                                                    >
                                                        <i class="fas fa-eye me-1"></i>
                                                        Ver
                                                    </a>


                                                    <!-- BOTÓN QR -->
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-dark btn-sm"
                                                        onclick="mostrarQR(
                                                            <?= (int) $extintor['id_extintor'] ?>,
                                                            <?= htmlspecialchars(json_encode($extintor['identificador']), ENT_QUOTES, 'UTF-8') ?>
                                                        )"
                                                    >
                                                        <i class="fas fa-qrcode me-1"></i>
                                                        QR
                                                    </button>


                                                    <!-- BOTÓN ELIMINAR -->
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-danger btn-sm"
                                                        title="Eliminar extintor"
                                                        onclick="confirmarEliminar(
                                                            <?= (int) $extintor['id_extintor'] ?>,
                                                            <?= htmlspecialchars(json_encode($extintor['identificador']), ENT_QUOTES, 'UTF-8') ?>
                                                        )"
                                                    >
                                                        <i class="fas fa-trash me-1"></i>
                                                        Eliminar
                                                    </button>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>


                                    <!-- SIN REGISTROS -->
                                    <?php if (empty($listaExtintores)): ?>

                                        <tr data-estado="">
                                            <td colspan="4" class="text-center text-muted">
                                                No hay extintores registrados en el Sótano.
                                            </td>
                                        </tr>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>



    <!-- =====================================================
         MODAL DEL QR
         ===================================================== -->

    <div
        class="modal fade"
        id="modalQR"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">
                        <i class="fas fa-qrcode me-2"></i>
                        Código QR del extintor
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Cerrar"
                    ></button>

                </div>


                <div class="modal-body text-center">

                    <div id="folioQR" class="folio-qr"></div>

                    <div id="contenedorQR"></div>

                    <p class="text-muted mt-3 mb-0">
                        Escanea este código para consultar
                        la información del extintor.
                    </p>

                </div>


                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal"
                    >
                        Cerrar
                    </button>

                </div>

            </div>

        </div>

    </div>



    <!-- =====================================================
         MODAL DE CONFIRMACIÓN PARA ELIMINAR
         ===================================================== -->

    <div
        class="modal fade"
        id="modalEliminar"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form action="eliminar_extintor.php" method="POST">

                    <div class="modal-header">

                        <h5 class="modal-title text-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Eliminar extintor
                        </h5>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Cerrar"
                        ></button>

                    </div>


                    <div class="modal-body">

                        <input type="hidden" name="id_extintor" id="idEliminar">

                        <p class="mb-1">
                            ¿Seguro que quieres eliminar el extintor con folio
                            <strong id="folioEliminar"></strong>?
                        </p>

                        <small class="text-muted">
                            Esta acción no se puede deshacer.
                        </small>

                    </div>


                    <div class="modal-footer">

                        <button
                            type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal"
                        >
                            Cancelar
                        </button>

                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash me-1"></i>
                            Sí, eliminar
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>



    <!-- BOOTSTRAP JS -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>



    <!-- =====================================================
         BUSCADOR, FILTRO, QR Y ELIMINAR
         ===================================================== -->

    <script>

        /* BUSCADOR */
        const buscador = document.getElementById('buscadorExtintores');

        /* FILTRO DE ESTADO */
        const filtroEstado = document.getElementById('filtroEstado');

        /* FILAS DE LA TABLA */
        const filasTabla = document.querySelectorAll('#tablaExtintores tbody tr');


        /* FUNCIÓN PARA FILTRAR TABLA */
        function filtrarTabla() {

            const textoBusqueda = buscador.value.toLowerCase();
            const estadoSeleccionado = filtroEstado.value;

            filasTabla.forEach(function (fila) {

                const texto = fila.textContent.toLowerCase();
                const estadoFila = fila.dataset.estado || '';

                const coincideTexto = texto.includes(textoBusqueda);

                const coincideEstado =
                    estadoSeleccionado === '' ||
                    estadoFila === estadoSeleccionado;

                fila.style.display =
                    (coincideTexto && coincideEstado) ? '' : 'none';

            });

        }

        buscador.addEventListener('input', filtrarTabla);
        filtroEstado.addEventListener('change', filtrarTabla);


        /* =====================================================
           GENERAR QR DEL EXTINTOR
           ===================================================== */

        function mostrarQR(idExtintor, folio) {

            const contenedorQR = document.getElementById('contenedorQR');

            /* LIMPIAR QR ANTERIOR */
            contenedorQR.innerHTML = '';

            /* MOSTRAR FOLIO */
            document.getElementById('folioQR').textContent =
                'Extintor: ' + folio;

            /* IP DE LA COMPUTADORA CON XAMPP */
            const ipServidor = '192.168.1.68';

            /* URL DE LA FICHA DEL EXTINTOR */
            const urlExtintor =
                'http://' +
                ipServidor +
                '/recidencias/activos/seguimientoSotano.php/ver_extinguidores.php?id=' +
                idExtintor;

            console.log('URL DEL QR:', urlExtintor);

            /* GENERAR QR */
            new QRCode(contenedorQR, {
                text: urlExtintor,
                width: 250,
                height: 250
            });

            /* ABRIR MODAL */
            const modal = new bootstrap.Modal(
                document.getElementById('modalQR')
            );

            modal.show();

        }


        /* =====================================================
           CONFIRMAR ELIMINACIÓN
           ===================================================== */

        function confirmarEliminar(idExtintor, folio) {

            document.getElementById('idEliminar').value = idExtintor;
            document.getElementById('folioEliminar').textContent = folio;

            const modal = new bootstrap.Modal(
                document.getElementById('modalEliminar')
            );

            modal.show();

        }

    </script>


</body>
</html>