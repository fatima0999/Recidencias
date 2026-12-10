<?php

/* ==========================================================
   CONEXIÓN
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_botiquines'])) {
    $_SESSION['csrf_botiquines'] = bin2hex(random_bytes(16));
}


$NIVEL = 'Primer Nivel';
$csrf = $_SESSION['csrf_botiquines'];

/* ==========================================================
   ELIMINAR BOTIQUIN (solo del Primer nivel)
   ========================================================== */

$rutaActual = strtok($_SERVER['REQUEST_URI'], '?');

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['accion'] ?? '') === 'eliminar_botiquin'
) {
    $idBot = (int) ($_POST['id_botiquin'] ?? 0);
    $resultadoMsg = 'error';

    if (hash_equals($csrf, $_POST['csrf'] ?? '') && $idBot > 0) {

        $verifica = pg_query_params(
            $conexion,
            "SELECT evidencia_foto
             FROM public.tb_botiquines h
             JOIN public.tb_areas a ON a.id_area = h.id_area
             WHERE h.id_botiquin = $1 AND a.nivel = $2",
            [$idBot, $NIVEL]
        );

        if ($verifica && pg_num_rows($verifica) > 0) {

            $foto = pg_fetch_result($verifica, 0, 0);

            pg_query($conexion, 'BEGIN');

            /* Historial de revisiones (si no existe, se ignora) */
            pg_query($conexion, 'SAVEPOINT historial');
            $okHist = @pg_query_params(
                $conexion,
                "DELETE FROM public.tb_revisiones
                 WHERE tipo_activo = 'botiquines' AND id_activo = $1",
                [$idBot]
            );
            if (!$okHist) {
                pg_query($conexion, 'ROLLBACK TO SAVEPOINT historial');
            }

            /* Historial propio de botiquines (los insumos se borran solos por la llave foránea) */
            pg_query($conexion, 'SAVEPOINT historial_bot');
            $okHistBot = @pg_query_params(
                $conexion,
                "DELETE FROM public.tb_revision_botiquines WHERE id_botiquin = $1",
                [$idBot]
            );
            if (!$okHistBot) {
                pg_query($conexion, 'ROLLBACK TO SAVEPOINT historial_bot');
            }

            $okBot = @pg_query_params(
                $conexion,
                "DELETE FROM public.tb_botiquines WHERE id_botiquin = $1",
                [$idBot]
            );

            if ($okBot) {
                pg_query($conexion, 'COMMIT');
                $resultadoMsg = 'eliminado';

                /* Borra la foto solo si está dentro de la carpeta archivos */
                if ($foto && strpos($foto, 'archivos/') === 0) {
                    $f = realpath(__DIR__ . '/../../../../' . $foto);
                    $baseArch = realpath(__DIR__ . '/../../../../archivos');
                    if ($f && $baseArch && strpos($f, $baseArch) === 0 && is_file($f)) {
                        @unlink($f);
                    }
                }
            } else {
                pg_query($conexion, 'ROLLBACK');
            }
        }
    }

    header('Location: ' . $rutaActual . '?msg=' . $resultadoMsg);
    exit;
}

$mensajeActual = [
    'agregado'  => ['success', 'Botiquín registrado correctamente.'],
    'editado'   => ['success', 'Botiquín actualizado correctamente.'],
    'eliminado' => ['success', 'Botiquín eliminado correctamente.'],
    'error'     => ['danger',  'No se pudo completar la acción.'],
][$_GET['msg'] ?? ''] ?? null;


/* ==========================================================
   BOTIQUINES DEL PRIMER NIVEL
   ========================================================== */

$resultadoBotiquines = pg_query_params(
    $conexion,
    "SELECT h.id_botiquin,
            'BOT-' || LPAD(h.id_botiquin::text, 3, '0') AS identificador,
            h.tipo_botiquin,
            a.nombre_area,
            h.fecha_proxima_revision AS fecha_critica
     FROM public.tb_botiquines h
     JOIN public.tb_areas a ON a.id_area = h.id_area
     WHERE a.nivel = $1
     ORDER BY h.id_botiquin ASC",
    [$NIVEL]
);

if ($resultadoBotiquines === false) {
    die('Error al consultar el listado de botiquines. ¿Ya existe la tabla tb_botiquines?');
}

$listaBotiquines = [];
$al_corriente = $por_vencer = $vencidos = 0;

$hoy      = date('Y-m-d');
$en30Dias = date('Y-m-d', strtotime('+30 days'));

while ($fila = pg_fetch_assoc($resultadoBotiquines)) {

    $fechaCritica = $fila['fecha_critica'];

    if (empty($fechaCritica)) {
        $estado = 'Sin fecha';
        $fechaFormateada = null;
    } else {
        $fechaFormateada = date('d M Y', strtotime($fechaCritica));

        if ($fechaCritica < $hoy) {
            $estado = 'Vencido';
            $vencidos++;
        } elseif ($fechaCritica <= $en30Dias) {
            $estado = 'Por vencer';
            $por_vencer++;
        } else {
            $estado = 'Al corriente';
            $al_corriente++;
        }
    }

    $fila['estado'] = $estado;
    $fila['fecha_formateada'] = $fechaFormateada;
    $listaBotiquines[] = $fila;
}

$total_botiquines = count($listaBotiquines);
$cumplimiento = $total_botiquines > 0
    ? round(($al_corriente / $total_botiquines) * 100)
    : 0;

?>


<!DOCTYPE html>

<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Botiquines - Primer nivel
    </title>


    <!-- BOOTSTRAP 5 CSS -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- FONT AWESOME -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css"
    >

    <!-- LIBRERÍA PARA GENERAR QR -->
    <script
        src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js">
    </script>


    <!-- ESTILOS (diseño unificado SIPV) -->
    <style>

        /* ==========================================================
           FONDO BLANCO · BARRA NEGRA · LETRAS NEGRAS
           Rojo Audi #bb0a21 como color de acento
           (mismo diseño que botiquines)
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
            padding-left: 20px;
            padding-right: 20px;
        }

        @media (max-width: 768px) {

            body {
                padding-top: 92px;
            }

            .contenedor-metricas {
                padding-left: 12px;
                padding-right: 12px;
            }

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
            font-size: 1.5rem;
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

        .card-header {
            font-weight: 600;
        }

        /* TARJETAS DE MÉTRICAS (línea negra gruesa arriba) */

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
           TÍTULO "ACTIVOS" Y BOTONES
           ========================================================== */

        .titulo-activos {
            font-weight: 800;
            font-size: 1.3rem;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--negro);
            border-left: 5px solid var(--audi-rojo);
            padding-left: 14px;
            margin-bottom: 0;
        }

        .botiquin-titulo {
            font-weight: 800;
            color: var(--negro);
        }

        .btn-primary {
            --bs-btn-color: #ffffff;
            --bs-btn-bg: var(--audi-rojo);
            --bs-btn-border-color: var(--audi-rojo);
            --bs-btn-hover-color: #ffffff;
            --bs-btn-hover-bg: var(--audi-rojo-claro);
            --bs-btn-hover-border-color: var(--audi-rojo-claro);
            --bs-btn-active-color: #ffffff;
            --bs-btn-active-bg: #8f0719;
            --bs-btn-active-border-color: #8f0719;
            --bs-btn-focus-shadow-rgb: 187, 10, 33;
            border-radius: 10px;
            font-weight: 700;
        }

        .btn-success {
            --bs-btn-color: #ffffff;
            --bs-btn-bg: #111111;
            --bs-btn-border-color: #111111;
            --bs-btn-hover-color: #ffffff;
            --bs-btn-hover-bg: #333333;
            --bs-btn-hover-border-color: #333333;
            --bs-btn-active-color: #ffffff;
            --bs-btn-active-bg: #000000;
            --bs-btn-active-border-color: #000000;
            --bs-btn-focus-shadow-rgb: 17, 17, 17;
            border-radius: 10px;
            font-weight: 700;
        }

        .btn-secondary {
            --bs-btn-color: #ffffff;
            --bs-btn-bg: #555a63;
            --bs-btn-border-color: #555a63;
            --bs-btn-hover-color: #ffffff;
            --bs-btn-hover-bg: #111111;
            --bs-btn-hover-border-color: #111111;
            --bs-btn-active-bg: #000000;
            --bs-btn-active-border-color: #000000;
            border-radius: 10px;
            font-weight: 700;
        }

        .btn-danger {
            --bs-btn-color: #ffffff;
            --bs-btn-bg: var(--audi-rojo);
            --bs-btn-border-color: var(--audi-rojo);
            --bs-btn-hover-color: #ffffff;
            --bs-btn-hover-bg: var(--audi-rojo-claro);
            --bs-btn-hover-border-color: var(--audi-rojo-claro);
            --bs-btn-active-bg: #8f0719;
            --bs-btn-active-border-color: #8f0719;
            --bs-btn-focus-shadow-rgb: 187, 10, 33;
            border-radius: 10px;
            font-weight: 700;
        }


        /* ==========================================================
           ENCABEZADO DE TARJETAS
           ========================================================== */

        .card-header {
            background-color: #ffffff !important;
            border-bottom: 3px solid var(--audi-rojo);
            border-radius: 14px 14px 0 0 !important;
            padding: 16px 22px;
            color: var(--negro);
        }

        .card-header h5 {
            font-weight: 800;
            color: var(--negro);
        }

        .card-header .text-primary,
        .card-header i {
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
           TABLAS
           ========================================================== */

        .table {
            --bs-table-bg: #ffffff;
            --bs-table-border-color: var(--linea);
            --bs-table-hover-bg: rgba(187, 10, 33, 0.07);
            --bs-table-hover-color: var(--negro);
            color: var(--negro);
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

        .table tbody td {
            padding: 15px 18px;
            border-color: var(--linea);
            color: var(--negro);
        }

        .table tbody td:first-child {
            font-weight: 700;
        }

        .fila-caducada > td {
            background-color: #fdf0f1 !important;
        }

        .fila-por-caducar > td {
            background-color: #fffaf0 !important;
        }


        /* ==========================================================
           BOTONES DE ACCIONES
           ========================================================== */

        .table .btn-sm {
            border-radius: 10px;
            padding: 5px 14px;
            font-weight: 700;
        }

        /* Ver / Editar */
        .btn-outline-primary {
            --bs-btn-color: #111111;
            --bs-btn-border-color: #111111;
            --bs-btn-hover-color: #ffffff;
            --bs-btn-hover-bg: #111111;
            --bs-btn-hover-border-color: #111111;
            --bs-btn-active-color: #ffffff;
            --bs-btn-active-bg: #000000;
            --bs-btn-active-border-color: #000000;
            --bs-btn-focus-shadow-rgb: 17, 17, 17;
        }

        /* QR */
        .btn-outline-dark {
            --bs-btn-color: #111111;
            --bs-btn-border-color: #9aa0aa;
            --bs-btn-hover-color: #ffffff;
            --bs-btn-hover-bg: #9aa0aa;
            --bs-btn-hover-border-color: #9aa0aa;
            --bs-btn-active-color: #ffffff;
            --bs-btn-active-bg: #6c757d;
            --bs-btn-active-border-color: #6c757d;
        }

        /* Eliminar */
        .btn-outline-danger {
            --bs-btn-color: #bb0a21;
            --bs-btn-border-color: #bb0a21;
            --bs-btn-hover-color: #ffffff;
            --bs-btn-hover-bg: #bb0a21;
            --bs-btn-hover-border-color: #bb0a21;
            --bs-btn-active-color: #ffffff;
            --bs-btn-active-bg: #8f0719;
            --bs-btn-active-border-color: #8f0719;
            --bs-btn-focus-shadow-rgb: 187, 10, 33;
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

        /* Estados de los medicamentos */

        .medicamento-vigente {
            background-color: #d1e7dd !important;
            color: #0f5132 !important;
        }

        .medicamento-proximo {
            background-color: #fff3cd !important;
            color: #664d03 !important;
        }

        .medicamento-caducado {
            background-color: #f8d7da !important;
            color: #842029 !important;
        }

        .badge-estado {
            padding: 7px 12px;
            border-radius: 20px;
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

        .modal-footer {
            background-color: #f4f5f7;
            border-top: 1px solid var(--linea);
        }

        .modal-footer .btn {
            padding: 7px 22px;
        }

        /* QR */

        .qr-container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 250px;
        }

        /* Zona de silencio blanca para que el celular lea el QR */
        .qr-container img,
        .qr-container canvas {
            background: #fff;
            padding: 16px;
            max-width: 100%;
            height: auto;
            box-sizing: content-box;
        }


        /* CONTENEDOR DEL QR */

        #contenedorQR {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 10px;
            min-height: 250px;
        }

        #contenedorQR img,
        #contenedorQR canvas {
            background: #fff;
            padding: 16px;
            max-width: 100%;
            height: auto;
            box-sizing: content-box;
        }

        .folio-qr {
            font-weight: 800;
            font-size: 1.1rem;
            margin-bottom: 10px;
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
                        Primer nivel
                    </h6>

                    <small class="subtitulo-audi">
                        Botiquines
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

            <a href="../../primerNivel.php" class="menu-link">
                <i class="fas fa-arrow-left"></i>
                Volver al Primer nivel
            </a>

            <a href="#" class="menu-link activo">
                <i class="fas fa-medkit"></i>
                Botiquines del Primer nivel
            </a>

            <div class="menu-titulo mt-4">Módulos</div>

            <a href="../../../../alertas/alertas.php" class="menu-link">
                <i class="fas fa-bell"></i>
                Centro de alertas
            </a>

            <a href="../../../../calendario/index.html" class="menu-link">
                <i class="fas fa-calendar-alt"></i>
                Calendario
            </a>

            <a href="../documentos/documentos.php" class="menu-link">
                <i class="fas fa-file-alt"></i>
                Documentos
            </a>

            <a href="../../../../reportes/reportes.php" class="menu-link">
                <i class="fas fa-chart-bar"></i>
                Reportes
            </a>

        </div>

    </div>



    <!-- =====================================================
        CONTENEDOR DE MÉTRICAS
        ===================================================== -->

    <div class="container-fluid contenedor-metricas">

        <?php if ($mensajeActual): ?>
            <div class="alert alert-<?= $mensajeActual[0] ?> alert-dismissible fade show" role="alert">
                <?= htmlspecialchars($mensajeActual[1]) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>
        <?php endif; ?>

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

        <h5 class="titulo-activos">ACTIVOS</h5>

        <a
            href="agregar_botiquin.php"
            class="btn btn-primary"
        >
            <i class="fas fa-plus me-1"></i>
            Agregar
        </a>

    </div>



    <!-- =====================================================
        TABLA DE BOTIQUINES
        ===================================================== -->

    <div class="container-fluid contenedor-metricas">

        <div class="row g-4 mt-1">

            <div class="col-12">

                <div class="card shadow-sm">

                    <div class="card-header bg-white">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2 text-primary"></i>
                            Botiquines del Primer nivel
                        </h5>
                    </div>


                    <div class="card-body">

                        <!-- BUSCADOR Y FILTRO -->
                        <div class="row g-2 mb-3">

                            <div class="col-md-6">
                                <input
                                    type="text"
                                    id="buscadorBotiquines"
                                    class="form-control"
                                    placeholder="Buscar por folio..."
                                >
                            </div>

                            <div class="col-md-4">
                                <select id="filtroEstado" class="form-select">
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
                                id="tablaBotiquines"
                            >

                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Tipo</th>
                                        <th>Área</th>
                                        <th>Próx. revisión</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>


                                <tbody>

                                    <?php foreach ($listaBotiquines as $botiquin): ?>

                                        <?php

                                        $claseEstado = 'bg-secondary';

                                        if ($botiquin['estado'] === 'Al corriente') {
                                            $claseEstado = 'bg-success';
                                        } elseif ($botiquin['estado'] === 'Por vencer') {
                                            $claseEstado = 'bg-warning text-dark';
                                        } elseif ($botiquin['estado'] === 'Vencido') {
                                            $claseEstado = 'bg-danger';
                                        }

                                        ?>

                                        <tr
                                            data-estado="<?= htmlspecialchars($botiquin['estado']) ?>"
                                        >

                                            <!-- FOLIO -->
                                            <td>
                                                <?= htmlspecialchars($botiquin['identificador']) ?>
                                            </td>

                                            <td><?= htmlspecialchars($botiquin['tipo_botiquin'] ?: '—') ?></td>
                                            <td><?= htmlspecialchars($botiquin['nombre_area'] ?: '—') ?></td>

                                            <!-- FECHA -->
                                            <td>
                                                <?= htmlspecialchars($botiquin['fecha_formateada'] ?? '—') ?>
                                            </td>

                                            <!-- ESTADO -->
                                            <td>
                                                <span class="badge <?= $claseEstado ?>">
                                                    <?= htmlspecialchars($botiquin['estado']) ?>
                                                </span>
                                            </td>

                                            <!-- ACCIONES (VER + QR) -->
                                            <td>

                                                <div class="d-flex gap-1">

                                                    <a
                                                        href="ver_botiquin.php?id=<?= (int) $botiquin['id_botiquin'] ?>"
                                                        class="btn btn-outline-primary btn-sm"
                                                        title="Ver botiquín"
                                                    >
                                                        <i class="fas fa-eye me-1"></i>
                                                        Ver
                                                    </a>

                                                    <a
                                                        href="editar_botiquin.php?id=<?= (int) $botiquin['id_botiquin'] ?>"
                                                        class="btn btn-outline-secondary btn-sm"
                                                        title="Editar botiquín"
                                                    >
                                                        <i class="fas fa-pen me-1"></i>
                                                        Editar
                                                    </a>
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-dark btn-sm"
                                                        onclick="mostrarQR(
                                                            <?= (int) $botiquin['id_botiquin'] ?>,
                                                            '<?= htmlspecialchars(
                                                                $botiquin['identificador'],
                                                                ENT_QUOTES
                                                            ) ?>'
                                                        )"
                                                    >
                                                        <i class="fas fa-qrcode me-1"></i>
                                                        QR
                                                    </button>

                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-danger btn-sm"
                                                        title="Eliminar botiquín"
                                                        data-id="<?= (int) $botiquin['id_botiquin'] ?>"
                                                        data-folio="<?= htmlspecialchars($botiquin['identificador'], ENT_QUOTES) ?>"
                                                        onclick="abrirModalEliminar(this)"
                                                    >
                                                        <i class="fas fa-trash me-1"></i>
                                                        Eliminar
                                                    </button>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>


                                    <!-- SIN REGISTROS -->
                                    <?php if (empty($listaBotiquines)): ?>

                                        <tr data-estado="">
                                            <td colspan="6" class="text-center text-muted">
                                                No hay botiquines registrados en Primer nivel.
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
                        Código QR del botiquín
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
                        la información del botiquin.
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
        MODAL ELIMINAR BOTIQUIN
        ===================================================== -->

    <div
        class="modal fade"
        id="modalEliminar"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <form method="post" class="modal-content">

                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="accion" value="eliminar_botiquin">
                <input type="hidden" name="id_botiquin" id="elimId" value="0">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>
                        Eliminar botiquín
                    </h5>
                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Cerrar"
                    ></button>
                </div>

                <div class="modal-body">
                    ¿Seguro que quieres eliminar el botiquín
                    <strong id="elimFolio"></strong>?
                    También se eliminará su historial de revisiones.
                    Esta acción no se puede deshacer.
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-danger">Eliminar</button>
                </div>

            </form>

        </div>

    </div>



    <!-- BOOTSTRAP JS -->
    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
    </script>



    <!-- =====================================================
        BUSCADOR, FILTRO Y QR
        ===================================================== -->

    <script>

        /* BUSCADOR */
        const buscador = document.getElementById('buscadorBotiquines');

        /* FILTRO DE ESTADO */
        const filtroEstado = document.getElementById('filtroEstado');

        /* FILAS DE LA TABLA */
        const filasTabla = document.querySelectorAll('#tablaBotiquines tbody tr');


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


        /* ELIMINAR BOTIQUIN */
        function abrirModalEliminar(boton) {

            document.getElementById('elimId').value = boton.dataset.id;
            document.getElementById('elimFolio').textContent =
                boton.dataset.folio;

            bootstrap.Modal.getOrCreateInstance(
                document.getElementById('modalEliminar')
            ).show();

        }


        /* GENERAR QR DEL BOTIQUIN */
        function mostrarQR(idBotiquin, folio) {

            const contenedorQR = document.getElementById("contenedorQR");

            /* LIMPIAR QR ANTERIOR */
            contenedorQR.innerHTML = "";

            /* MOSTRAR FOLIO */
            document.getElementById("folioQR").textContent =
                "Botiquín: " + folio;

            /* IP DE LA COMPUTADORA CON XAMPP */
            const ipServidor = "192.168.1.68";

            /* URL REAL DE LA FICHA DEL BOTIQUIN (ver_botiquin.php) */
            const urlBotiquin =
                "http://" +
                ipServidor +
                "/recidencias/activos/areas.php/seguimientoprimernive/botiquin/ver_botiquin.php?id=" +
                idBotiquin;

            console.log("URL DEL QR:", urlBotiquin);

            /* GENERAR QR */
            new QRCode(contenedorQR, {
                text: urlBotiquin,
                width: 250,
                height: 250
            });

            /* ABRIR MODAL */
            const modal = new bootstrap.Modal(
                document.getElementById("modalQR")
            );

            modal.show();

        }

    </script>


</body>

</html>