<?php
// ==================== LÓGICA PHP ====================
// TODO: Reemplazar estos valores fijos por la consulta real a PostgreSQL
// Ejemplo:
// $result = pg_query($conn, "SELECT COUNT(*) FROM extintores WHERE sucursal='sotano'");
// $total_activos = pg_fetch_result($result, 0, 0);

$total_activos = $total_activos ?? 0;
$al_corriente  = $al_corriente ?? 0;
$por_vencer    = $por_vencer ?? 0;
$vencidos      = $vencidos ?? 0;

// Ruta del PDF a descargar (ajusta cuando tengas el generador de reportes)
$archivo_pdf = $archivo_pdf ?? '#';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css"
          rel="stylesheet"
          integrity="sha384-EVSTQN3/azprG1Anm3QDgpJLIm9Nao0Yz1ztcQTwFspd3yD65VohhpuuCOmLASjC"
          crossorigin="anonymous">

    <link rel="stylesheet" href="activos.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">

    <title>ACTIVOS - Sótano</title>

    <style>
        /* ==========================================================
           FONDO BLANCO · BARRA NEGRA · LETRAS NEGRAS · ROJO AUDI
           (mismo diseño que extintores, botiquines, luces y detectores)
           ========================================================== */
        :root {
            --negro: #111111;
            --acento: #bb0a21;
            --acento-claro: #d40f28;
            --borde: #e3e6ec;
            --suave: #6c757d;
        }

        body {
            padding-top: 100px;
            background: #ffffff !important;
            color: var(--negro);
            font-family: "Segoe UI", system-ui, sans-serif;
        }

        a { text-decoration: none; }

        /* ---------- BARRA SUPERIOR ---------- */
        .navbar {
            background: #0b0b0d !important;
            border-bottom: 3px solid var(--acento);
            box-shadow: 0 3px 12px rgba(0, 0, 0, .25) !important;
            min-height: 76px;
        }
        .navbar .border-start { border-color: rgba(255, 255, 255, .3) !important; }
        .navbar .titulo-audi {
            color: #ffffff; font-weight: 800; font-size: 1.2rem;
            letter-spacing: 1.5px; text-transform: uppercase;
        }
        .navbar .subtitulo-audi { color: #d5d7dd; font-size: .8rem; }

        .btn-menu {
            width: 48px; height: 48px; border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, .3);
            background-color: rgba(255, 255, 255, .08);
            color: #ffffff; font-size: 1.25rem;
            display: flex; align-items: center; justify-content: center;
            transition: background-color .15s ease, transform .15s ease;
        }
        .btn-menu:hover { background-color: var(--acento); border-color: var(--acento); transform: scale(1.05); }
        .btn-menu:focus { outline: none; box-shadow: 0 0 0 .2rem rgba(187, 10, 33, .4); }

        .btn-barra {
            background: transparent; color: #ffffff; font-weight: 700;
            border: 1px solid rgba(255, 255, 255, .45); border-radius: 10px; padding: 8px 16px;
        }
        .btn-barra:hover { background: var(--acento); border-color: var(--acento); color: #ffffff; }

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

        /* ---------- TÍTULO DE SECCIÓN ---------- */
        .titulo-seccion {
            font-size: 1.4rem; font-weight: 800; letter-spacing: 1px; text-transform: uppercase;
            margin: 6px 0 18px; color: var(--negro);
            border-left: 5px solid var(--acento); padding-left: 14px;
        }

        /* ---------- MÉTRICAS (línea negra gruesa arriba) ---------- */
        .card-metric {
            background: #ffffff;
            border: 1.5px solid var(--negro) !important;
            border-top: 5px solid var(--negro) !important;
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
        }
        .card-metric:hover { transform: none !important; box-shadow: 0 3px 12px rgba(0, 0, 0, .08) !important; }
        .card-metric small {
            color: var(--negro) !important; font-size: .78rem; font-weight: 600;
            text-transform: uppercase; letter-spacing: .5px;
        }
        .card-metric h4 { font-size: 1.5rem; font-weight: 800 !important; color: var(--negro); }
        .card-metric .icon-shape {
            width: 44px; height: 44px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            background: #f1f3f6 !important; color: var(--negro); font-size: 1.2rem;
        }

        /* ---------- TARJETAS DE CATEGORÍAS ---------- */
        .tarjeta-cat {
            width: 100%; height: 15rem;
            background: #ffffff;
            border: 1.5px solid var(--negro) !important;
            border-top: 5px solid var(--negro) !important;
            border-radius: 16px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
            transition: transform .25s ease, box-shadow .25s ease, border-top-color .25s ease;
        }
        .tarjeta-cat:hover {
            transform: translateY(-8px) !important;
            border-top-color: var(--acento) !important;
            box-shadow: 0 18px 36px rgba(0, 0, 0, .18) !important;
        }
        .tarjeta-cat .card-title { font-size: 1.15rem; font-weight: 700; color: var(--negro); }
        .texto-suave { color: var(--suave); font-size: .9rem; }
        .tarjeta-cat .btn-ver-mas { font-size: .95rem; padding: 4px 20px; }
        .icono-circulo svg, .icono-circulo animated-icons, .icono-circulo i { transform: scale(1.3); }

        .icono-circulo {
            width: 76px; height: 76px; border-radius: 50%;
            background: #f1f3f6;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto;
        }

        .btn-ver-mas {
            background: #ffffff; color: var(--acento);
            border: 1.5px solid var(--acento); border-radius: 50rem;
            font-weight: 700; padding: 4px 20px; font-size: .9rem;
        }
        .btn-ver-mas:hover { background: var(--acento); color: #ffffff; }


        /* ---------- REJILLA: usa todo el ancho y no deja tarjetas solas ---------- */
        .rejilla-cat {
            display: grid;
            gap: 1.5rem;
            grid-template-columns: repeat(3, 1fr);
        }
        @media (max-width: 767px)  { .rejilla-cat { grid-template-columns: 1fr; } }
        @media (min-width: 768px) and (max-width: 1199px) { .rejilla-cat { grid-template-columns: repeat(2, 1fr); } }
        @media (min-width: 1200px) { .rejilla-cat { grid-template-columns: repeat(5, 1fr); } }

        @media (max-width: 600px) {
            body { padding-top: 92px; }
            .tarjeta-cat { width: 100%; }
        }
    </style>
</head>
<body>

    <!-- ==================== NAVBAR ==================== -->
    <nav class="navbar navbar-dark fixed-top">
        <div class="container-fluid">

            <div class="d-flex align-items-center gap-3">

                <!-- BOTÓN HAMBURGUESA -->
                <button class="btn-menu" type="button"
                        data-bs-toggle="offcanvas"
                        data-bs-target="#menuLateral"
                        aria-controls="menuLateral"
                        aria-label="Abrir menú">
                    <i class="fa-solid fa-bars"></i>
                </button>

                <div class="border-start ps-3">
                    <h6 class="mb-0 titulo-audi">Sótano</h6>
                    <small class="subtitulo-audi">Activos</small>
                </div>

            </div>

            <div class="ms-auto d-flex align-items-center gap-2">
                <a href="<?= htmlspecialchars($archivo_pdf) ?>" download="Reporte" class="btn-barra">
                    <i class="fa-solid fa-file-pdf me-1"></i> PDF
                </a>

                <a href="../activos.php" class="btn-barra">
                    <i class="fa-solid fa-arrow-left me-1"></i> Volver
                </a>
            </div>

        </div>
    </nav>

    <!-- ==================== MENÚ LATERAL (niveles) ==================== -->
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

            <div class="menu-titulo">Niveles</div>

            <a class="menu-link activo" href="sotano.php"><i class="fa-solid fa-building"></i> Sótano</a>
            <a class="menu-link" href="plantaBaja.php"><i class="fa-solid fa-building"></i> Planta baja</a>
            <a class="menu-link" href="primerNivel.php"><i class="fa-solid fa-building"></i> Primer nivel</a>
            <a class="menu-link" href="SegundoNivel.php"><i class="fa-solid fa-building"></i> Segundo nivel</a>
            <a class="menu-link" href="TercerNivel.php"><i class="fa-solid fa-building"></i> Tercer nivel</a>
            <a class="menu-link" href="azotea.php"><i class="fa-solid fa-building"></i> Azotea</a>

            <div class="menu-titulo mt-4">Módulos</div>

            <a href="../../alertas/alertas.php" class="menu-link">
                <i class="fa-solid fa-bell"></i> Centro de alertas
            </a>

            <a href="../../calendario/index.html" class="menu-link">
                <i class="fa-solid fa-calendar-days"></i> Calendario
            </a>

            <a href="../../documentos/documentos.php" class="menu-link">
                <i class="fa-solid fa-file-lines"></i> Documentos
            </a>

        </div>
    </div>

    <!-- ==================== CONTENIDO PRINCIPAL ==================== -->
    <div class="container-fluid px-4 mt-2">

        <h2 class="titulo-seccion">Activos del sótano</h2>

        <!-- ==================== TARJETAS DE CATEGORÍAS ==================== -->
        <div class="rejilla-cat">
            <!-- Extintores -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" width="35" height="35" fill="#bb0a21">
                                <path d="M576 96C576 86.4 571.7 77.3 564.3 71.3C556.9 65.3 547.1 62.7 537.7 64.6L377.7 96.6C365.5 99.1 356 108.3 353 120L288 120L288 96C288 78.3 273.7 64 256 64L224 64C206.3 64 192 78.3 192 96L192 124.4C136.7 136.7 90.7 173.9 66.5 223.5C60.7 235.4 65.6 249.8 77.6 255.6C89.6 261.4 103.9 256.5 109.7 244.5C126 210.9 155.8 185.1 192 174L192 202.8C154.2 220.8 128 259.3 128 304L128 432L352 432L352 304C352 259.3 325.8 220.8 288 202.8L288 168L353 168C356 179.7 365.5 188.9 377.7 191.4L537.7 223.4C547.1 225.3 556.8 222.8 564.3 216.8C571.8 210.8 576 201.6 576 192L576 96zM352 512L352 480L128 480L128 512C128 547.3 156.7 576 192 576L288 576C323.3 576 352 547.3 352 512z"/>
                            </svg>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Extintores</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de extintores</p>
                        <a href="../areas.php/seguimientoSotano.php/extintores.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Botiquines -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <animated-icons
                                src="https://animatedicons.co/get-icon?name=medicine%20box&style=minimalistic&token=15c6e5ba-de9c-4e4a-a7dc-58484b5043bb"
                                trigger="click"
                                attributes='{"variationThumbColour":"#bb0a21","variationName":"Two Tone","variationNumber":2,"numberOfGroups":2,"backgroundIsGroup":false,"strokeWidth":1.18,"defaultColours":{"group-1":"#000000","group-2":"#bb0a21","background":"#FFFFFF"}}'
                                height="42"
                                width="42">
                            </animated-icons>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Botiquines</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de botiquines</p>
                        <a href="../areas.php/seguimientoSotano.php/botiquines.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Luces de emergencia -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="40" height="40">
                                <path d="M439.466 416.367l-35.157-244.481c-6.007-41.635-42.262-73.031-84.315-73.031H192.111c-42.053 0-78.307 31.396-84.315 72.979L72.535 416.367c-41.008 6.687-72.509 42.262-72.509 85.15 0 5.799 4.702 10.448 10.448 10.448h491.052c5.799 0 10.448-4.649 10.448-10.448C511.974 458.629 480.526 423.053 439.466 416.367zM128.483 174.811c4.545-31.396 31.918-55.061 63.628-55.061h127.882c31.762 0 59.083 23.665 63.628 55.113l34.53 240.197H266.448V342.97c35.993-5.12 63.732-36.045 63.732-73.397 0-40.904-33.277-74.18-74.18-74.18-40.903 0-74.18 33.277-74.18 74.18 0 37.351 27.791 68.277 63.732 73.397v72.091H93.848L128.483 174.811zM256.012 68.288c5.77 0 10.448-4.678 10.448-10.448V10.483c0-5.77-4.678-10.448-10.448-10.448-5.77 0-10.448 4.678-10.448 10.448V57.84c0 5.77 4.678 10.448 10.448 10.448zM339.479 64.936l29.943-32.354c3.921-4.234 3.663-10.846-.571-14.764-4.237-3.923-10.848-3.663-14.764.571l-29.943 32.354c-3.921 4.234-3.663 10.846.571 14.764 4.237 3.922 10.85 3.665 14.764-.571zM172.547 64.936c3.919 4.235 10.532 4.492 14.764.571 4.234-3.918 4.492-10.53.571-14.764L157.938 18.39c-3.913-4.234-10.53-4.494-14.764-.571-4.234 3.918-4.492 10.53-.571 14.764L172.547 64.936z"
                                      fill="#bb0a21"></path>
                            </svg>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Luces de emergencia</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de luces</p>
                        <a href="../areas.php/seguimientoSotano.php/lucesDeEmergencia.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Sensores de Humo -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <animated-icons
                                src="https://animatedicons.co/get-icon?name=Sensor&style=minimalistic&token=d2e63307-9111-4ea1-a108-0fd228efa70c"
                                trigger="click"
                                attributes='{"variationThumbColour":"#bb0a21","variationName":"Two Tone","variationNumber":2,"numberOfGroups":2,"backgroundIsGroup":false,"strokeWidth":1.1,"defaultColours":{"group-1":"#000000","group-2":"#bb0a21","background":"#FFFFFF"}}'
                                height="42"
                                width="42">
                            </animated-icons>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Sensores de Humo</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de sensores</p>
                        <a href="../areas.php/seguimientoSotano.php/DectectoresdeHumo.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Punto de reunión -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <animated-icons
                                src="https://animatedicons.co/get-icon?name=location&style=minimalistic&token=45b3e531-a5b4-4725-afdf-330d67562c0e"
                                trigger="click"
                                attributes='{"variationThumbColour":"#bb0a21","variationName":"Two Tone","variationNumber":2,"numberOfGroups":2,"backgroundIsGroup":false,"strokeWidth":1.1,"defaultColours":{"group-1":"#000000","group-2":"#bb0a21","background":"#FFFFFF"}}'
                                height="42"
                                width="42">
                            </animated-icons>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Punto de reunión</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de puntos</p>
                        <a href="../areas.php/seguimientoSotano.php/puntos/Puntos.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Documentos -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <animated-icons
                                src="https://animatedicons.co/get-icon?name=note&style=minimalistic&token=cb234c69-9f56-4cf2-844e-2c2109b81513"
                                trigger="click"
                                attributes='{"variationThumbColour":"#bb0a21","variationName":"Two Tone","variationNumber":2,"numberOfGroups":2,"backgroundIsGroup":false,"strokeWidth":1.1,"defaultColours":{"group-1":"#000000","group-2":"#bb0a21","background":"#FFFFFF"}}'
                                height="42"
                                width="42">
                            </animated-icons>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Documentos</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de documentos</p>
                        <a href="../areas.php/seguimientoSotano.php/documentos.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Rutas de evacuación -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo">
                            <i class="fa-solid fa-person-walking-arrow-right fa-2x" style="color:#bb0a21"></i>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Rutas de evacuación</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de rutas</p>
                        <a href="../areas.php/seguimientoSotano.php/rutas/RutasEvacuacion.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Señalizaciones -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <animated-icons
                                src="https://animatedicons.co/get-icon?name=Alert&style=minimalistic&token=4ff92fe8-3f2e-471b-beff-2c28789b1813"
                                trigger="click"
                                attributes='{"variationThumbColour":"#bb0a21","variationName":"Two Tone","variationNumber":2,"numberOfGroups":2,"backgroundIsGroup":false,"strokeWidth":1.1,"defaultColours":{"group-1":"#000000","group-2":"#bb0a21","background":"#FFFFFF"}}'
                                height="42"
                                width="42">
                            </animated-icons>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Señalizaciones</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de señalizaciones</p>
                        <a href="../areas.php/seguimientoSotano.php/señalizaciones/Senalizaciones.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Hidrantes -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <i class="fa-solid fa-fire-extinguisher fa-2x" style="color:#bb0a21"></i>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Hidrantes</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de hidrantes</p>
                        <a href="../areas.php/seguimientoSotano.php/hidrantes/hidratantes.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

            <!-- Alarmas -->
            <div class="d-flex">
                <div class="card tarjeta-cat">
                    <div class="card-body text-center d-flex flex-column align-items-center justify-content-center p-2">
                        <div class="icono-circulo"
                             >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 22.511 22.521" width="42" height="42">
                                <path fill="#bb0a21" d="M.332,10.919H2.051a.342.342,0,0,1,0,.683H.332A.342.342,0,0,1,.332,10.919Zm19.777.341a.342.342,0,0,0,.342.342H22.17a.342.342,0,0,0,0-.683H20.451A.342.342,0,0,0,20.109,11.26ZM11.251,2.4a.341.341,0,0,0,.341-.342V.341a.341.341,0,1,0-.682,0V2.06A.342.342,0,0,0,11.251,2.4ZM3.113,15.564l-1.489.86a.343.343,0,0,0,.171.637,16,16,0,0,0,1.659-.906A.341.341,0,0,0,3.113,15.564ZM19.219,7a16.388,16.388,0,0,0,1.659-.9.342.342,0,0,0-.342-.592l-1.488.86A.343.343,0,0,0,19.219,7ZM6.356,3.464a.342.342,0,0,0,.591-.342l-.86-1.488a.341.341,0,0,0-.591.341Zm9.324.124a.34.34,0,0,0,.466-.124l.86-1.489a.341.341,0,1,0-.591-.341l-.859,1.488A.34.34,0,0,0,15.68,3.588ZM1.624,6.1l1.489.859a.341.341,0,0,0,.341-.591l-1.488-.86A.342.342,0,0,0,1.624,6.1ZM19.048,16.155l1.488.86a.341.341,0,0,0,.342-.591l-1.489-.86A.341.341,0,0,0,19.048,16.155Zm3.122,6.366H.332a.341.341,0,0,1,0-.682H2.745A2.62,2.62,0,0,1,5,19.588V11.26a6.256,6.256,0,0,1,12.512,0v8.328a2.619,2.619,0,0,1,2.25,2.25H22.17A.342.342,0,0,1,22.17,22.521ZM5.678,19.563H9.09v-8.3a2.161,2.161,0,0,1,4.322,0v8.3h3.412v-8.3c-.26-7.374-10.884-7.377-11.146,0Zm4.094-8.3V19.563H12.73v-8.3A1.479,1.479,0,0,0,9.772,11.26Zm9.3,10.578a1.937,1.937,0,0,0-1.9-1.592H5.337a1.937,1.937,0,0,0-1.9,1.592ZM11.592,7.393a.341.341,0,0,0-.341-.341A4.213,4.213,0,0,0,7.043,11.26a.341.341,0,1,0,.682,0,3.529,3.529,0,0,1,3.526-3.525A.341.341,0,0,0,11.592,7.393Z"/>
                            </svg>
                        </div>
                        <h5 class="card-title mt-2 mb-1">Alarmas</h5>
                        <p class="card-text small mb-1 texto-suave">Gestión de alarmas</p>
                        <a href="../areas.php/seguimientoSotano.php/alarmas/Alarmas.php" class="btn btn-sm btn-ver-mas">Ver más</a>
                    </div>
                </div>
            </div>

        </div><!-- /.row tarjetas -->
    </div><!-- /.container -->

    <!-- ==================== SCRIPTS ==================== -->
    <script src="https://animatedicons.co/scripts/embed-animated-icons.js"></script>
    <script src="js/tu-script.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"
            integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM"
            crossorigin="anonymous"></script>
</body>
</html>