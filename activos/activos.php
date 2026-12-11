<?php
session_start();
/* TEMPORAL: revisión de sesión desactivada
if (empty($_SESSION['id_usuario'])) {
    header('Location: ../index.php');
    exit;
}
*/

// ==========================================
// TARJETAS DE ACTIVOS
// ==========================================

$activos = [
    ['titulo' => 'Extintores', 'desc' => 'Gestión de extintores', 'icono' => 'fa-fire-extinguisher', 'color' => 'danger', 'fondo' => '#f8d7da', 'acento' => '#dc3545', 'href' => '../activos/TODASLAS AREASACTI/EXTINTORES.PHP'],
    ['titulo' => 'Botiquines', 'desc' => 'Gestión de botiquines', 'icono' => 'fa-kit-medical', 'color' => 'success', 'fondo' => '#d1e7dd', 'acento' => '#198754', 'href' => '../activos/TODASLAS AREASACTI/BOTIQUINES.PHP'],
    ['titulo' => 'Luces Emergencia', 'desc' => 'Gestión de luces', 'icono' => 'fa-lightbulb', 'color' => 'warning', 'fondo' => '#fff3cd', 'acento' => '#ffc107', 'href' => '../activos/TODASLAS AREASACTI/LUCES.PHP'],
    ['titulo' => 'Detectores Humo', 'desc' => 'Gestión de detectores', 'icono' => 'fa-smog', 'color' => 'secondary', 'fondo' => '#e2e3e5', 'acento' => '#6c757d', 'href' => '../activos/TODASLAS AREASACTI/HUMO.PHP'],
    ['titulo' => 'Puntos de Reunión', 'desc' => 'Gestión de puntos', 'icono' => 'fa-location-dot', 'color' => 'primary', 'fondo' => '#cfe2ff', 'acento' => '#0d6efd', 'href' => '../activos/TODASLAS AREASACTI/puntos/puntos.php'],
    ['titulo' => 'Documentos', 'desc' => 'Gestión de documentos', 'icono' => 'fa-file-lines', 'color' => 'primary', 'fondo' => '#cfe2ff', 'acento' => '#0d6efd', 'href' => '../activos/TODASLAS AREASACTI/Documentos.php'],
    ['titulo' => 'Rutas Evacuación', 'desc' => 'Gestión de rutas', 'icono' => 'fa-person-walking-arrow-right', 'color' => 'success', 'fondo' => '#d1e7dd', 'acento' => '#198754', 'href' => '../activos/TODASLAS AREASACTI/rutas/rutas.php'],
    ['titulo' => 'Señalizaciones', 'desc' => 'Gestión de señales', 'icono' => 'fa-triangle-exclamation', 'color' => 'warning', 'fondo' => '#fff3cd', 'acento' => '#ffc107', 'href' => '../activos/TODASLAS AREASACTI/senalizaciones/senalizaciones.php'],
    ['titulo' => 'Hidrantes', 'desc' => 'Gestión de hidrantes', 'icono' => 'fa-faucet-drip', 'color' => 'info', 'fondo' => '#cff4fc', 'acento' => '#0dcaf0', 'href' => '../activos/TODASLAS AREASACTI/Hidratantes/Hidratantes.php'],
    ['titulo' => 'Alarmas', 'desc' => 'Gestión de alarmas', 'icono' => 'fa-bell', 'color' => 'danger', 'fondo' => '#f8d7da', 'acento' => '#dc3545', 'href' => '../activos/TODASLAS AREASACTI/ALARMAS.PHP'],
];
?>

<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Activos</title>

    <!-- BOOTSTRAP -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css"
          rel="stylesheet"
          integrity="sha384-EVSTQN3/azprG1Anm3QDgpJLIm9Nao0Yz1ztcQTwFspd3yD65VohhpuuCOmLASjC"
          crossorigin="anonymous">

    <!-- FONT AWESOME -->
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>

        /* ===== PALETA AUDI ===== */

        :root {
            --audi-rojo: #BB0A30;
            --audi-rojo-oscuro: #8f0824;
            --audi-grafito: #1f1f23;
            --audi-gris: #f4f6f9;
        }

        /* ===== BASE ===== */

        body {
            width: 100%;
            min-height: 100vh;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background-color: var(--audi-gris);
            margin: 0;
            padding: 0;
            padding-top: 90px;
        }

        /* ===== NAVBAR ===== */

        .navbar {
            z-index: 1030 !important;
        }

        .barra-sirev {
            background-color: var(--audi-grafito) !important;
            border-bottom: 4px solid var(--audi-rojo) !important;
        }

        .barra-sirev .logo-sipv {
            font-size: 2rem;
            font-weight: 800;
            color: var(--audi-rojo) !important;
            letter-spacing: 2px;
        }

        .barra-sirev .titulo-audi {
            font-weight: 700;
            letter-spacing: 1px;
            color: #fff !important;
        }

        .barra-sirev .border-start {
            border-color: rgba(255, 255, 255, .3) !important;
        }

        .barra-sirev .btn-outline-secondary,
        .barra-sirev .btn-outline-danger,
        .barra-sirev .btn-campana {
            color: #fff !important;
            border: 1px solid rgba(255, 255, 255, .5) !important;
            background: transparent;
        }

        .barra-sirev .btn-outline-secondary:hover,
        .barra-sirev .btn-outline-danger:hover,
        .barra-sirev .btn-campana:hover {
            background-color: var(--audi-rojo) !important;
            border-color: var(--audi-rojo) !important;
            color: #fff !important;
        }

        /* ==========================================
           MENÚ LATERAL SIPV
        ========================================== */

        #offcanvasNavbar {
            width: 450px;
            max-width: 85%;
            background-color: #ffffff;
        }

        /* Encabezado oscuro */

        #offcanvasNavbar .menu-header {
            background-color: var(--audi-grafito);
            color: #ffffff;
            padding: 25px 23px;
            border-bottom: 4px solid var(--audi-rojo);
        }

        /* Título */


        /* Botón cerrar */

        #offcanvasNavbar .btn-close {
            filter: invert(1);
            opacity: 0.7;
        }

        /* Espaciado del menú */

        #offcanvasNavbar .offcanvas-body {
            padding: 23px;
        }

        /* Opciones */

       /* Título SIPV Menu */
         #offcanvasNavbar .offcanvas-title {
            font-size: 1.4rem;
            font-weight: 700;
        }

        /* Letras de las opciones */
        #offcanvasNavbar .nav-link {
            font-size: 1.05rem;
            padding: 10px 14px;
            margin-bottom: 3px;
            border-radius: 7px;
            transition: all 0.2s ease;
        }

        /* Iconos */
        #offcanvasNavbar .nav-link i {
            width: 25px;
            margin-right: 8px;
            font-size: 1.1rem;
        }

        /* Iconos */

        #offcanvasNavbar .nav-link i {
            width: 30px;
            margin-right: 8px;
            text-align: center;
            color: #111111;
        }

        /* Opción activa */

        #offcanvasNavbar .nav-link.active {
            background-color: var(--audi-rojo);
            color: #ffffff;
        }

        #offcanvasNavbar .nav-link.active i {
            color: #ffffff;
        }

        /* Efecto al pasar el cursor */

        #offcanvasNavbar .nav-link:hover {
            background-color: var(--audi-rojo);
            color: #ffffff;
        }

        #offcanvasNavbar .nav-link:hover i {
            color: #ffffff;
        }

        /* Menú desplegable */

        #offcanvasNavbar .dropdown-menu {
            border-radius: 8px;
        }

        #offcanvasNavbar .dropdown-item {
            font-size: 1rem;
            padding: 10px 20px;
        }

        #offcanvasNavbar .dropdown-item:hover {
            background-color: var(--audi-gris);
            color: var(--audi-rojo);
        }

        /* ===== ENCABEZADO DE LA PÁGINA ===== */

        .titulo-pagina {
            margin: 0;
            padding-left: 12px;
            border-left: 6px solid var(--audi-rojo);
            color: var(--audi-grafito);
            font-weight: 700;
            letter-spacing: 1px;
        }

        /* ===== BOTÓN AGREGAR ===== */

        .bn30 {
            background-color: var(--audi-rojo);
            color: #fff;
            border: none;
            padding: 8px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: background-color .25s ease, transform .25s ease;
        }

        .bn30:hover {
            background-color: var(--audi-rojo-oscuro);
            transform: translateY(-2px);
        }

        .dropdown-item:hover,
        .dropdown-item:focus {
            background-color: var(--audi-gris);
            color: var(--audi-rojo);
        }

        .dropdown-item:active {
            background-color: var(--audi-rojo);
            color: #fff;
        }

        /* ===== BOTONES DE FILTRO ===== */

        .btn-nivel {
            background-color: var(--audi-grafito);
            color: #fff;
            border: 2px solid var(--audi-grafito);
            transition: all 0.25s ease;
        }

        .btn-nivel:hover {
            background-color: var(--audi-rojo);
            border-color: var(--audi-rojo);
            color: #fff;
            transform: translateY(-3px);
            box-shadow: 0 6px 16px rgba(187, 10, 48, 0.35);
        }

        .btn-nivel.activo {
            background-color: var(--audi-rojo);
            border-color: var(--audi-rojo);
        }

        /* ===== ANIMATED ICONS ===== */

        animated-icons {
            display: block;
            width: fit-content;
            margin: 0 auto;
        }

        /* ===== TARJETAS ===== */

        .card-activo {
            height: 12rem;
            border: 0 !important;
            border-top: 4px solid var(--acento) !important;
            border-radius: 16px !important;
            background-color: #ffffff !important;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: all 0.35s cubic-bezier(0.34, 1.56, 0.64, 1) !important;
        }

        .card-activo:hover {
            transform: translateY(-10px) scale(1.04) !important;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.18) !important;
            z-index: 20;
        }

        .card-activo:active {
            transform: translateY(-4px) scale(1.02) !important;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.14) !important;
        }

        /* Brillo */

        .card-activo::before {
            content: '';
            position: absolute;
            top: 0;
            left: -80%;
            width: 50%;
            height: 100%;
            background: linear-gradient(
                to right,
                rgba(255, 255, 255, 0) 0%,
                rgba(255, 255, 255, 0.45) 50%,
                rgba(255, 255, 255, 0) 100%
            );
            transform: skewX(-25deg);
            transition: left 0.65s ease;
            pointer-events: none;
            z-index: 1;
        }

        .card-activo:hover::before {
            left: 130%;
        }

        /* Círculo del icono */

        .card-activo .circulo-icono {
            width: 60px;
            height: 60px;
            transition: transform 0.35s ease;
        }

        .card-activo:hover .circulo-icono {
            transform: scale(1.15);
        }

        /* Botón Ver más */

        .card-activo .btn {
            transition: all 0.25s ease;
            position: relative;
            z-index: 2;
        }

        .card-activo:hover .btn {
            transform: scale(1.08);
        }

        .card-activo .card-title {
            font-size: 1.05rem;
            font-weight: 600;
            color: var(--audi-grafito);
        }

        .card-activo .card-text {
            font-size: 0.8rem;
        }

        /* ==========================================================
           ESTILO UNIFICADO SIPV
           Fondo blanco · barra negra · contornos negros · rojo Audi
           (el botón y el menú de hamburguesa se quedan como estaban)
           ========================================================== */

        body {
            background-color: #ffffff;
            color: #111111;
        }

        /* ----- Barra superior ----- */
        .barra-sirev {
            background-color: #0b0b0d !important;
            border-bottom: 3px solid #bb0a21 !important;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .25) !important;
        }
        .barra-sirev .logo-sipv { font-weight: 900; letter-spacing: 3px; color: #bb0a21 !important; }
        .barra-sirev .titulo-audi { font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; }
        .barra-sirev .btn-outline-secondary {
            font-weight: 700; padding: 8px 16px; border-radius: 10px;
        }

        /* ----- Título y botón Agregar ----- */
        .titulo-pagina {
            font-size: 1.4rem; font-weight: 800; letter-spacing: 1px;
            border-left: 5px solid #bb0a21; color: #111111;
        }
        .bn30 { background-color: #bb0a21; border-radius: 10px; padding: 10px 22px; font-weight: 700; }
        .bn30:hover { background-color: #d40f28; }

        /* ----- Menú desplegable de Agregar ----- */
        .dropdown-menu {
            border: 1.5px solid #111111; border-radius: 12px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .18);
        }
        .dropdown-item { font-weight: 600; padding: 9px 18px; }
        .dropdown-item i { color: #bb0a21; }

        /* ----- Botones de niveles (negros, el activo en rojo) ----- */
        .btn-nivel { background-color: #0b0b0d; border-color: #0b0b0d; font-weight: 600; padding: 8px 22px; }
        .btn-nivel:hover, .btn-nivel.activo { background-color: #bb0a21; border-color: #bb0a21; color: #fff; }

        /* ----- Tarjetas: contorno negro + línea gruesa de su color arriba ----- */
        .card-activo {
            height: 13rem;
            border: 1.5px solid #111111 !important;
            border-top: 5px solid var(--acento) !important;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08) !important;
        }
        .card-activo:hover {
            transform: translateY(-8px) scale(1.03) !important;
            box-shadow: 0 18px 36px rgba(0, 0, 0, .18) !important;
        }
        .card-activo .card-title { font-size: 1.1rem; font-weight: 700; color: #111111; }
        .card-activo .card-text { font-size: .85rem; }
        .card-activo .circulo-icono { width: 64px; height: 64px; }

        /* ----- Sin colores por categoría: todo en negro y rojo Audi ----- */
        .card-activo { border-top-color: #111111 !important; }
        .card-activo:hover { border-top-color: #bb0a21 !important; }
        .card-activo .circulo-icono { background-color: #f1f3f6 !important; }
        .card-activo .circulo-icono i { color: #bb0a21 !important; }
        .card-activo .btn {
            background: #ffffff; color: #bb0a21; border: 1.5px solid #bb0a21;
            font-weight: 700; padding: 4px 20px;
        }
        .card-activo .btn:hover { background: #bb0a21; color: #ffffff; }

        /* RESPONSIVE */

        @media (max-width: 768px) {

            .card-activo {
                height: auto;
                min-height: 11rem;
            }

            .card-activo:hover {
                transform: translateY(-6px) scale(1.02) !important;
            }

        }

    </style>

</head>

<body>

    <!-- ==========================================
         NAVBAR SUPERIOR
    ========================================== -->

    <nav class="navbar navbar-dark barra-sirev shadow-sm fixed-top">

        <div class="container-fluid">

            <!-- BOTÓN MENÚ -->

            <button class="navbar-toggler me-3"
                    type="button"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#offcanvasNavbar"
                    aria-controls="offcanvasNavbar">

                <span class="navbar-toggler-icon"></span>

            </button>

            <!-- LOGO SIPV -->

            <a class="navbar-brand me-3 mb-0" href="#">
                <span class="logo-sipv">SIPV</span>
            </a>

            <!-- INFORMACIÓN AUDI -->

            <div class="border-start ps-3 d-none d-md-block">

                <h6 class="mb-0 titulo-audi text-white">
                    AUDI CENTER INSURGENTES
                </h6>

                <small class="text-white-50">
                    Sistema Inteligente de Prevención y Verificación
                </small>

            </div>

            <!-- BOTONES DERECHA -->

            <div class="ms-auto d-flex align-items-center gap-2">

                <button type="button"
                        id="btnPdf"
                        class="btn btn-outline-secondary btn-sm">

                    <i class="fas fa-file-pdf text-white me-1"></i>
                    PDF

                </button>

            </div>

        </div>

    </nav>


    <!-- ==========================================
         MENÚ LATERAL IZQUIERDO SIPV
    ========================================== -->

    <div class="offcanvas offcanvas-start"
         tabindex="-1"
         id="offcanvasNavbar"
         aria-labelledby="offcanvasNavbarLabel">

        <!-- ENCABEZADO -->

        <div class="offcanvas-header menu-header text-white">

            <h5 class="offcanvas-title" id="offcanvasNavbarLabel">

                <i class="fas fa-shield-alt me-2"></i>
                SIPV Menu

            </h5>

            <button type="button"
                    class="btn-close btn-close-white"
                    data-bs-dismiss="offcanvas"
                    aria-label="Cerrar">
            </button>

        </div>

        <!-- OPCIONES DEL MENÚ -->

        <div class="offcanvas-body">

            <ul class="navbar-nav justify-content-end flex-grow-1">

                <li class="nav-item">

                    <a class="nav-link" href="../pruebafina.php">

                        <i class="fas fa-tachometer-alt"></i>
                        Dashboard

                    </a>

                </li>

                <li class="nav-item">

                    <a class="nav-link" href="../calendario/index.html">

                        <i class="fas fa-calendar-alt"></i>
                        Calendario

                    </a>

                </li>

                <li class="nav-item">

                    <a class="nav-link active" href="../activos/activos.php">

                        <i class="fas fa-boxes"></i>
                        Activos

                    </a>

                </li>

                <li class="nav-item">

                    <a class="nav-link" href="../croquisSotano/principios-basicos/01-js-map/index.html">

                        <i class="fas fa-map"></i>
                        Planos

                    </a>

                </li>

                <li class="nav-item">

                    <a class="nav-link" href="../alertas/alertas.php">

                        <i class="fas fa-exclamation-triangle"></i>
                        Alertas

                    </a>

                </li>

                <li class="nav-item">

                    <a class="nav-link" href="../mantenimientos/todosactivos.php">

                        <i class="fas fa-tools"></i>
                        Mantenimientos

                    </a>

                </li>

                <li class="nav-item">

                    <a class="nav-link" href="../reportes/reportes.php">

                        <i class="fas fa-chart-bar"></i>
                        Reportes

                    </a>

                </li>

            </ul>

        </div>

    </div>


    <!-- ==========================================
         TÍTULO Y BOTÓN AGREGAR
    ========================================== -->

    <div class="container-fluid px-4 px-lg-5 d-flex justify-content-between align-items-center mt-1 pt-3">

        <h5 class="titulo-pagina">
            ACTIVOS
        </h5>

        <div class="dropdown">

            <button class="bn30 dropdown-toggle"
                    type="button"
                    data-bs-toggle="dropdown"
                    aria-expanded="false">

                <i class="fa-solid fa-plus"></i>
                Agregar

            </button>

            <ul class="dropdown-menu dropdown-menu-end">

                <li>
                    <a class="dropdown-item" href="./agre.extintores/extintore1.php">
                        <i class="fa-solid fa-fire-extinguisher me-2"></i>
                        Agregar extintor
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.botiquines/botiquines.php">
                        <i class="fa-solid fa-kit-medical me-2"></i>
                        Agregar botiquín
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.luc.Emegen/luc.Emeregencia.php">
                        <i class="fa-solid fa-lightbulb me-2"></i>
                        Agregar luz de emergencia
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.senHumo/sen.Humo.php">
                        <i class="fa-solid fa-smog me-2"></i>
                        Agregar detector de humo
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.puntReunion/punt_reunion.php">
                        <i class="fa-solid fa-location-dot me-2"></i>
                        Agregar Puntos de Reunion
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.documentos/documentos.php">
                        <i class="fa-solid fa-file-lines me-2"></i>
                        Agregar documentos
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.rutasEvacu/rut.Evacuacion.php">
                        <i class="fa-solid fa-person-walking-arrow-right me-2"></i>
                        Agregar rutas de evacuación
                    </a>
                </li>

                <li>
                    <!-- PENDIENTE: este enlace abre el formulario de detector de humo; cámbialo por el de señalizaciones -->
                    <a class="dropdown-item" href="./agre.senHumo/sen.Humo.php">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i>
                        Agregar señalizaciones
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.hidratantes/hidratantes.php">
                        <i class="fa-solid fa-faucet-drip me-2"></i>
                        Agregar hidrante
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="./agre.alar.Sismicas/alarmas.php">
                        <i class="fa-solid fa-bell me-2"></i>
                        Agregar alarma de emergencia
                    </a>
                </li>

            </ul>

        </div>

    </div>


    <!-- ==========================================
         MENÚ DERECHO DE NIVELES
    ========================================== -->

    <div class="offcanvas offcanvas-end"
         tabindex="-1"
         id="offcanvasDerecho"
         aria-labelledby="offcanvasDerechoLabel">

        <div class="offcanvas-header">

            <h5 class="offcanvas-title" id="offcanvasDerechoLabel">
                Menú
            </h5>

            <button type="button"
                    class="btn-close text-reset"
                    data-bs-dismiss="offcanvas"
                    aria-label="Cerrar">
            </button>

        </div>

        <div class="offcanvas-body">

            <ul class="navbar-nav">

                <li class="nav-item">
                    <a class="nav-link" href="areas.php/sotano.php">
                        <i class="fa-solid fa-building"></i>
                        Sótano
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="areas.php/plantaBaja.php">
                        <i class="fa-solid fa-building"></i>
                        Planta baja
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="areas.php/primerNivel.php">
                        <i class="fa-solid fa-building"></i>
                        Primer nivel
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="areas.php/SegundoNivel.php">
                        <i class="fa-solid fa-building"></i>
                        Segundo nivel
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="areas.php/TercerNivel.php">
                        <i class="fa-solid fa-building"></i>
                        Tercer nivel
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="areas.php/azotea.php">
                        <i class="fa-solid fa-building"></i>
                        Azotea
                    </a>
                </li>

            </ul>

        </div>

    </div>


    <!-- ==========================================
         CONTENIDO PRINCIPAL
    ========================================== -->

    <div class="container-fluid px-4 px-lg-5 mt-2 pt-2">

        <!-- FILTROS DE NIVELES -->

        <div class="row mb-4">

            <div class="col-12">

                <div class="d-flex gap-3 flex-wrap">

                    <a href="activos.php"
                       class="btn btn-nivel activo rounded-pill">
                        Todas
                    </a>

                    <a href="areas.php/sotano.php"
                       class="btn btn-nivel rounded-pill">
                        Sótano
                    </a>

                    <a href="areas.php/plantaBaja.php"
                       class="btn btn-nivel rounded-pill">
                        Planta baja
                    </a>

                    <a href="areas.php/primerNivel.php"
                       class="btn btn-nivel rounded-pill">
                        Primer nivel
                    </a>

                    <a href="areas.php/SegundoNivel.php"
                       class="btn btn-nivel rounded-pill">
                        Segundo nivel
                    </a>

                    <a href="areas.php/TercerNivel.php"
                       class="btn btn-nivel rounded-pill">
                        Tercer nivel
                    </a>

                    <a href="areas.php/azotea.php"
                       class="btn btn-nivel rounded-pill">
                        Azotea
                    </a>

                </div>

            </div>

        </div>


        <!-- ==========================================
             TARJETAS DE ACTIVOS
        ========================================== -->

        <div class="row g-4 row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-5">

            <?php foreach ($activos as $a): ?>

                <div class="col">

                    <div class="card card-activo shadow-sm"
                         style="--acento: <?= $a['acento'] ?>;">

                        <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">

                            <div class="circulo-icono d-flex justify-content-center align-items-center mx-auto mb-2 rounded-circle"
                                 style="background-color: <?= $a['fondo'] ?>;">

                                <i class="fa-solid <?= $a['icono'] ?> fa-2x text-<?= $a['color'] ?>"></i>

                            </div>

                            <h5 class="card-title mt-1 mb-1">
                                <?= htmlspecialchars($a['titulo']) ?>
                            </h5>

                            <p class="card-text small text-muted mb-1">
                                <?= htmlspecialchars($a['desc']) ?>
                            </p>

                            <a href="<?= htmlspecialchars($a['href']) ?>"
                               class="btn btn-sm btn-outline-<?= $a['color'] ?> rounded-pill">

                                Ver más

                            </a>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    </div>


    <!-- ==========================================
         SCRIPTS
    ========================================== -->

    <script src="https://animatedicons.co/scripts/embed-animated-icons.js"></script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"
            integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM"
            crossorigin="anonymous"></script>

</body>
</html>