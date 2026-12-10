<?php

/* ==========================================================
   CONEXIÓN A POSTGRESQL
   ========================================================== */

require_once __DIR__ . '/../../../clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();

if (!$conexion) {
    die("Error: No se pudo conectar con PostgreSQL.");
}


/* ==========================================================
   FUNCIÓN PARA PROTEGER LOS DATOS
   ========================================================== */

function e($valor) {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}


/* ==========================================================
   IP DE ESTA PC EN LA RED (para que el celular abra el QR)
   Si la detección falla, escribe tu IP a mano en $IP_MANUAL
   (la ves con "ipconfig", adaptador Wi-Fi, "Dirección IPv4")
   ========================================================== */

$IP_MANUAL = '';   // Ej. '192.168.1.68'

function detectarIpLocal() {

    /* Truco UDP: no envía nada, solo pregunta con qué IP saldría a la red */
    $s = @stream_socket_client('udp://8.8.8.8:53', $errno, $errstr, 1);

    if ($s) {
        $nombre = stream_socket_get_name($s, false);
        fclose($s);

        if ($nombre) {
            $ip = explode(':', $nombre)[0];
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ip;
            }
        }
    }

    return gethostbyname(gethostname());
}

$ipServidor = $IP_MANUAL !== '' ? $IP_MANUAL : detectarIpLocal();


/* ==========================================================
   AVISO DESPUÉS DE GUARDAR / ELIMINAR (parámetro ?msg=)
   ========================================================== */

$mensajes = [
    'guardado'  => ['ok',  'Luz de emergencia guardada correctamente.'],
    'eliminado' => ['ok',  'Luz de emergencia eliminada correctamente.'],
    'error'     => ['bad', 'No se pudo completar la acción.'],
];

$aviso = $mensajes[$_GET['msg'] ?? ''] ?? null;


/* ==========================================================
   CONSULTA DE LUCES DE EMERGENCIA DEL SÓTANO
   ========================================================== */

$sql = "
    SELECT
        l.id_luz,
        COALESCE(
            NULLIF(l.numero_folio, ''),
            'LUZ-' || LPAD(l.id_luz::text, 3, '0')
        ) AS folio,
        l.tipo_iluminacion,
        l.marca,
        l.modelo,
        l.duracion_bateria,
        l.estado_fisico,
        l.fecha_instalacion,
        l.fecha_ultima_revision,
        l.fecha_proxima_revision,
        l.observaciones,
        l.ubicacion_detalle,
        a.nombre_area
    FROM public.tb_luces_emergencia l
    INNER JOIN public.tb_areas a
        ON l.id_area = a.id_area
    WHERE a.nivel = 'Sótano'
      AND a.activo = TRUE
    ORDER BY
        l.fecha_proxima_revision ASC NULLS LAST,
        l.id_luz ASC
";

$res = pg_query($conexion, $sql);

if (!$res) {
    die(
        "Error al consultar las luces de emergencia: " .
        pg_last_error($conexion)
    );
}

/* ==========================================================
   PREPARAR LOS DATOS
   ========================================================== */

$meses = [
    'ene', 'feb', 'mar', 'abr', 'may', 'jun',
    'jul', 'ago', 'sep', 'oct', 'nov', 'dic'
];

$hoy = date('Y-m-d');
$limite = date('Y-m-d', strtotime('+30 days'));

$lista = [];
$areas = [];

$conteo = [
    'Al corriente' => 0,
    'Por vencer' => 0,
    'Vencido' => 0,
    'Sin fecha' => 0
];

while ($f = pg_fetch_assoc($res)) {

    $fecha = $f['fecha_proxima_revision'];

    if (empty($fecha)) {

        $estado = 'Sin fecha';
        $f['fecha_txt'] = '—';

    } else {

        $t = strtotime($fecha);

        $f['fecha_txt'] =
            date('j', $t) . ' ' .
            $meses[(int)date('n', $t) - 1] . ' ' .
            date('Y', $t);

        if ($fecha < $hoy) {
            $estado = 'Vencido';
        } elseif ($fecha <= $limite) {
            $estado = 'Por vencer';
        } else {
            $estado = 'Al corriente';
        }
    }

    $f['estado'] = $estado;

    $conteo[$estado]++;

    $areas[$f['nombre_area']] = true;

    $lista[] = $f;
}

ksort($areas);

$total = count($lista);

$cumplimiento = $total > 0
    ? round(($conteo['Al corriente'] / $total) * 100)
    : 0;

$clases = [
    'Al corriente' => 'ok',
    'Por vencer' => 'warn',
    'Vencido' => 'bad',
    'Sin fecha' => 'none'
];

$flagsJson =
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_UNESCAPED_UNICODE;

$jsonLista = json_encode($lista, $flagsJson);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Luces de emergencia - Sótano</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css"
    >

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

    <style>

        /* ==========================================================
           FONDO BLANCO · BARRA NEGRA · LETRAS NEGRAS
           Rojo Audi #bb0a21 como color de acento
           (mismo diseño que extintores y botiquines)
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
        }

        body {
            padding-top: 100px;
            background: var(--bg);
            color: var(--texto);
            font-family: "Segoe UI", system-ui, sans-serif;
        }

        a {
            text-decoration: none;
        }


        /* ==========================================================
           BARRA SUPERIOR (NEGRA, LETRAS BLANCAS)
           ========================================================== */

        .navbar {
            background: #0b0b0d !important;
            border-bottom: 3px solid var(--acento);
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
            background-color: var(--acento);
            border-color: var(--acento);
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
            border-right: 4px solid var(--acento);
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
            color: var(--acento);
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
            color: var(--acento);
        }

        .menu-link:hover {
            background-color: rgba(187, 10, 33, 0.3);
            color: #ffffff;
            transform: translateX(4px);
        }

        .menu-link.activo {
            background-color: var(--acento);
            color: #ffffff;
        }

        .menu-link.activo i {
            color: #ffffff;
        }


        /* ==========================================================
           CABECERA Y FILTROS
           ========================================================== */

        .cabecera {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
            padding: 8px 24px 20px;
        }

        .cabecera h2 {
            font-size: 1.4rem;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin: 0;
            color: var(--negro);
            border-left: 5px solid var(--acento);
            padding-left: 14px;
        }

        .cabecera h2 i {
            color: var(--acento) !important;
        }

        .filtros {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
        }

        .campo {
            background: #ffffff;
            color: var(--texto);
            border: 1px solid #ced4da;
            border-radius: 12px;
            padding: 10px 16px;
            min-width: 160px;
        }

        .campo::placeholder {
            color: #8a8f98;
        }

        .campo:focus {
            outline: none;
            border-color: var(--acento);
            box-shadow: 0 0 0 0.2rem rgba(187, 10, 33, 0.15);
        }

        .btn-agregar {
            display: inline-flex;
            align-items: center;
            background: var(--acento);
            color: #ffffff;
            border-radius: 10px;
            padding: 10px 22px;
            font-weight: 700;
            border: 0;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }

        .btn-agregar:hover {
            background: var(--acento-claro);
            color: #ffffff;
        }


        /* ==========================================================
           AVISO (guardado / eliminado / error)
           ========================================================== */

        .aviso {
            margin: 0 24px 18px;
            padding: 12px 18px;
            border-radius: 12px;
            font-weight: 600;
        }

        .aviso-ok {
            background: #dff3e8;
            color: #0f5132;
            border: 1px solid #a9dcc0;
        }

        .aviso-bad {
            background: #fbe0e3;
            color: #8f0719;
            border: 1px solid #efa8b0;
        }


        /* ==========================================================
           TARJETAS DE RESUMEN (línea negra gruesa arriba)
           ========================================================== */

        .tarjetas {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            padding: 0 24px 24px;
        }

        .tarjeta {
            background: #ffffff;
            border: 1.5px solid var(--negro);
            border-top: 5px solid var(--negro);
            border-radius: 14px;
            padding: 10px 18px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.08);
        }

        .tarjeta small {
            color: var(--negro);
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .tarjeta .num {
            font-size: 1.5rem;
            font-weight: 800;
            line-height: 1.2;
            color: var(--negro);
        }

        .c-ok,
        .c-warn,
        .c-bad {
            color: var(--negro);
        }


        /* ==========================================================
           LISTADO
           ========================================================== */

        .lista {
            background: #ffffff;
            border: 1.5px solid var(--negro);
            border-radius: 16px;
            margin: 0 24px 40px;
            padding: 6px 28px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.08);
        }

        .fila {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding: 20px 0;
            border-bottom: 1px solid var(--borde);
        }

        .fila:last-child {
            border-bottom: 0;
        }

        .fila:hover {
            background: #faf1f2;
        }

        .icono {
            width: 50px;
            height: 50px;
            flex: none;
            display: grid;
            place-items: center;
            background: #f1f3f6;
            border-radius: 12px;
            color: var(--negro);
            font-size: 1.2rem;
        }

        .info {
            flex: 1;
            min-width: 0;
        }

        .titulo {
            font-size: 1.15rem;
            font-weight: 700;
            color: var(--negro);
        }

        .sub {
            color: var(--suave);
        }

        .lado {
            text-align: right;
            color: var(--negro);
        }

        .badge-e {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 10px;
            font-weight: 700;
            margin-top: 6px;
        }

        /* Estado + botón Eliminar en la misma línea */

        .lado-acciones {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 8px;
            margin-top: 6px;
        }

        .lado-acciones .badge-e {
            margin-top: 0;
        }

        .btn-accion {
            display: inline-block;
            text-decoration: none;
            background: #ffffff;
            color: var(--negro);
            border: 1px solid var(--negro);
            border-radius: 10px;
            padding: 5px 14px;
            font-weight: 700;
            cursor: pointer;
            line-height: 1.5;
        }

        .btn-accion:hover {
            background: var(--negro);
            color: #ffffff;
        }

        /* QR */
        .btn-accion.btn-qr {
            border-color: #9aa0aa;
        }

        .btn-accion.btn-qr:hover {
            background: #9aa0aa;
            border-color: #9aa0aa;
            color: #ffffff;
        }

        /* Eliminar */
        .btn-eliminar {
            color: var(--acento);
            border-color: var(--acento);
        }

        .btn-eliminar:hover {
            background: var(--acento);
            border-color: var(--acento);
            color: #ffffff;
        }

        .btn-accion:focus-visible {
            outline: 2px solid var(--acento);
            outline-offset: 2px;
        }

        /* ESTADOS */

        .b-ok {
            background: #dff3e8;
            color: #0f5132;
            border: 1px solid #a9dcc0;
        }

        .b-warn {
            background: #fff3cd;
            color: #664d03;
            border: 1px solid #f1d98a;
        }

        .b-bad {
            background: #fbe0e3;
            color: #8f0719;
            border: 1px solid #efa8b0;
        }

        .b-none {
            background: #e9ecef;
            color: #343a40;
            border: 1px solid #ced4da;
        }

        .vacio {
            text-align: center;
            color: var(--suave);
            padding: 40px 0;
        }


        /* ==========================================================
           MODALES
           ========================================================== */

        .modal-content {
            background: #ffffff;
            color: var(--texto);
            border: none;
            border-radius: 16px;
            overflow: hidden;
        }

        .modal-header {
            background: #0b0b0d;
            color: #ffffff;
            border: 0;
            border-bottom: 3px solid var(--acento);
            padding: 18px 24px !important;
        }

        .modal-header .sub {
            color: #d5d7dd;
        }

        .modal-header i.fa-exclamation-triangle {
            color: #ffffff !important;
        }

        .modal-footer {
            background: #f4f5f7;
            border: 0;
            border-top: 1px solid var(--borde);
        }

        .cerrar {
            background: transparent;
            border: 1px solid rgba(255, 255, 255, 0.4);
            color: #ffffff;
            border-radius: 10px;
            width: 44px;
            height: 44px;
        }

        .cerrar:hover {
            background: var(--acento);
            border-color: var(--acento);
        }

        .pestanas {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 22px;
        }

        .pestana {
            background: #ffffff;
            color: var(--texto);
            border: 1px solid #ced4da;
            border-radius: 10px;
            padding: 8px 16px;
            font-weight: 600;
        }

        .pestana:hover {
            border-color: var(--acento);
        }

        .pestana.activa {
            color: #ffffff;
            border-color: var(--acento);
            background: var(--acento);
        }

        .rejilla {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px 30px;
        }

        .rejilla small {
            display: block;
            color: var(--suave);
        }

        .rejilla strong {
            font-size: 1.1rem;
            color: var(--negro);
        }

        .acciones {
            display: flex;
            gap: 10px;
            margin-top: 26px;
            flex-wrap: wrap;
        }

        .btn-sec {
            background: #ffffff;
            color: var(--texto);
            border: 2px solid var(--negro);
            border-radius: 10px;
            padding: 8px 18px;
            font-weight: 700;
        }

        .btn-sec:hover {
            background: var(--negro);
            border-color: var(--negro);
            color: #ffffff;
        }

        #contenedorQR {
            display: flex;
            justify-content: center;
            padding: 16px;
            background: #ffffff;
            border: 1px solid var(--borde);
            border-radius: 14px;
            width: fit-content;
            margin: 12px auto;
        }

        .panel-tab {
            display: none;
        }

        .panel-tab.activo {
            display: block;
        }

        /* HISTORIAL */

        .rev {
            padding: 14px 0;
            border-bottom: 1px solid var(--borde);
        }

        .rev:last-child {
            border-bottom: 0;
        }

        .rev .fecha {
            font-weight: 700;
        }

        .rev .obs {
            color: var(--suave);
            font-size: .9rem;
            margin-top: 2px;
        }


        /* ==========================================================
           RESPONSIVE
           ========================================================== */

        @media (max-width: 992px) {
            .tarjetas {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {

            body {
                padding-top: 92px;
            }

            .tarjetas {
                grid-template-columns: 1fr;
                padding: 0 12px 20px;
            }

            .cabecera {
                padding-left: 12px;
                padding-right: 12px;
            }

            .aviso {
                margin-left: 12px;
                margin-right: 12px;
            }

            .lista {
                margin: 0 12px 30px;
                padding: 6px 16px;
            }

            .fila {
                flex-wrap: wrap;
            }

            .lado {
                text-align: left;
                width: 100%;
            }

            .lado-acciones {
                justify-content: flex-start;
            }

            .rejilla {
                grid-template-columns: 1fr;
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
                        Luces de emergencia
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

            <a href="../sotano.php" class="menu-link">
                <i class="fas fa-arrow-left"></i>
                Volver al Sótano
            </a>

            <a href="#" class="menu-link activo">
                <i class="fas fa-lightbulb"></i>
                Luces de emergencia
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


    <!-- CABECERA Y FILTROS -->

    <div class="cabecera">

        <h2>
            <i class="fas fa-lightbulb me-2" style="color:var(--amarillo)"></i>
            Luces de emergencia
        </h2>

        <div class="filtros">

            <input
                type="text"
                id="buscador"
                class="campo"
                placeholder="Buscar folio, marca, modelo..."
            >

            <select
                id="filtroEstado"
                class="campo"
                aria-label="Filtrar por estado"
            >

                <option value="">Estado</option>

                <?php foreach (array_keys($conteo) as $est): ?>

                    <option value="<?= e($est) ?>">
                        <?= e($est) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <select
                id="filtroArea"
                class="campo"
                aria-label="Filtrar por área"
            >

                <option value="">Área</option>

                <?php foreach (array_keys($areas) as $ar): ?>

                    <option value="<?= e($ar) ?>">
                        <?= e($ar) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <!-- RUTA PARA AGREGAR -->
            <a
                href="./luces/lucesemergencia.php"
                class="btn-agregar"
            >
                + Agregar
            </a>

        </div>

    </div>

    <!-- AVISO (guardado / eliminado / error) -->

    <?php if ($aviso): ?>

        <div class="aviso aviso-<?= e($aviso[0]) ?>" role="alert">
            <?= e($aviso[1]) ?>
        </div>

    <?php endif; ?>

    <!-- TARJETAS DE RESUMEN -->

    <div class="tarjetas">

        <div class="tarjeta t-ok">
            <small>Cumplimiento</small>
            <div class="num c-ok">
                <?= $cumplimiento ?>%
            </div>
        </div>

        <div class="tarjeta t-ok">
            <small>Al corriente</small>
            <div class="num">
                <?= $conteo['Al corriente'] ?>
            </div>
        </div>

        <div class="tarjeta t-warn">
            <small>Por vencer</small>
            <div class="num c-warn">
                <?= $conteo['Por vencer'] ?>
            </div>
        </div>

        <div class="tarjeta t-bad">
            <small>Vencidos</small>
            <div class="num c-bad">
                <?= $conteo['Vencido'] ?>
            </div>
        </div>

    </div>

    <!-- LISTADO DE LUCES -->

    <div class="lista" id="lista">

        <?php foreach ($lista as $i => $l): ?>

            <div
                class="fila"
                data-i="<?= $i ?>"
                data-estado="<?= e($l['estado']) ?>"
                data-area="<?= e($l['nombre_area']) ?>"
                data-texto="<?= e(strtolower(
                    $l['folio'] . ' ' .
                    $l['marca'] . ' ' .
                    $l['modelo'] . ' ' .
                    $l['tipo_iluminacion'] . ' ' .
                    $l['nombre_area'] . ' ' .
                    $l['ubicacion_detalle']
                )) ?>"
            >

                <div class="icono">
                    <i class="fas fa-lightbulb"></i>
                </div>

                <div class="info">

                    <div class="titulo">
                        Luz de emergencia
                        <?= e($l['tipo_iluminacion']) ?>
                    </div>

                    <div class="sub">

                        <?= e($l['folio']) ?>
                        ·
                        <?= e($l['nombre_area']) ?>

                        <?php if (!empty($l['ubicacion_detalle'])): ?>

                            · <?= e($l['ubicacion_detalle']) ?>

                        <?php endif; ?>

                    </div>

                </div>

                <div class="lado">

                    Próx. revisión:
                    <?= e($l['fecha_txt']) ?>

                    <div class="lado-acciones">

                        <span class="badge-e b-<?= $clases[$l['estado']] ?>">
                            <?= e($l['estado']) ?>
                        </span>

                        <!-- BOTÓN VER -->
                        <a
                            href="./luces/Ver.php?id=<?= (int) $l['id_luz'] ?>"
                            class="btn-accion btn-ver"
                            title="Ver luz de emergencia"
                        >
                            <i class="fas fa-eye me-1"></i>
                            Ver
                        </a>

                        <!-- BOTÓN QR -->
                        <button
                            type="button"
                            class="btn-accion btn-qr"
                            title="Ver código QR"
                        >
                            <i class="fas fa-qrcode me-1"></i>
                            QR
                        </button>

                        <!-- BOTÓN ELIMINAR -->
                        <button
                            type="button"
                            class="btn-accion btn-eliminar"
                            title="Eliminar luz de emergencia"
                            data-id="<?= (int) $l['id_luz'] ?>"
                            data-folio="<?= e($l['folio']) ?>"
                        >
                            <i class="fas fa-trash me-1"></i>
                            Eliminar
                        </button>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

        <div
            class="vacio"
            id="vacio"
            <?= empty($lista) ? '' : 'style="display:none"' ?>
        >

            <?= empty($lista)
                ? 'Aún no hay luces de emergencia en el Sótano. Usa “+ Agregar” para registrar la primera.'
                : 'Ninguna luz coincide con los filtros.'
            ?>

        </div>

    </div>

    <!-- MODAL DEL QR (solo el código, como en botiquines) -->

    <div
        class="modal fade"
        id="modalQR"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <div class="modal-header align-items-center p-4 py-3">

                    <h5 class="mb-0" id="tituloQR">QR Luz de emergencia</h5>

                    <button
                        type="button"
                        class="cerrar"
                        data-bs-dismiss="modal"
                        aria-label="Cerrar"
                    >
                        <i class="fas fa-times"></i>
                    </button>

                </div>

                <div class="modal-body p-4 text-center">

                    <div id="contenedorQR"></div>

                    <small class="sub d-block">
                        Escanéalo con el celular (conectado al mismo wifi)
                    </small>

                    <a
                        id="mUrlQR"
                        href="#"
                        target="_blank"
                        class="d-block small mt-2"
                        style="word-break:break-all; color:var(--suave)"
                    ></a>

                </div>

                <div class="modal-footer p-3">

                    <button
                        type="button"
                        class="btn-sec"
                        data-bs-dismiss="modal"
                    >
                        Cerrar
                    </button>

                </div>

            </div>

        </div>

    </div>

    <!-- MODAL DE CONFIRMACIÓN PARA ELIMINAR -->

    <div
        class="modal fade"
        id="modalEliminar"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form action="./luces/eliminar_luz.php" method="POST">

                    <div class="modal-header align-items-start p-4 pb-0">

                        <h5 class="mb-0">
                            <i
                                class="fas fa-exclamation-triangle me-2"
                                style="color:var(--rojo)"
                            ></i>
                            Eliminar luz de emergencia
                        </h5>

                        <button
                            type="button"
                            class="cerrar"
                            data-bs-dismiss="modal"
                            aria-label="Cerrar"
                        >
                            <i class="fas fa-times"></i>
                        </button>

                    </div>

                    <div class="modal-body p-4">

                        <input
                            type="hidden"
                            name="id_luz"
                            id="elimId"
                            value="0"
                        >

                        <p class="mb-1">
                            ¿Seguro que quieres eliminar
                            <strong id="elimFolio"></strong>?
                        </p>

                        <small class="sub">
                            Se eliminará también su historial de revisiones.
                            Esta acción no se puede deshacer.
                        </small>

                    </div>

                    <div class="modal-footer p-4 pt-0">

                        <button
                            type="button"
                            class="btn-sec"
                            data-bs-dismiss="modal"
                        >
                            Cancelar
                        </button>

                        <button type="submit" class="btn-agregar">
                            <i class="fas fa-trash me-1"></i>
                            Sí, eliminar
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>

        const luces = <?= $jsonLista ?>;

        const clases = {
            'Al corriente': 'ok',
            'Por vencer': 'warn',
            'Vencido': 'bad',
            'Sin fecha': 'none'
        };

        /* IP de esta PC en la red (detectada por PHP).
           Se usa solo si abres el sistema por localhost. */
        const IP_SERVIDOR = <?= json_encode($ipServidor) ?>;

        /* ==================================================
           FILTROS
           ================================================== */

        const filas = document.querySelectorAll('#lista .fila');

        const buscador = document.getElementById('buscador');
        const fEstado = document.getElementById('filtroEstado');
        const fArea = document.getElementById('filtroArea');

        function filtrar() {

            const q = buscador.value.toLowerCase().trim();

            let visibles = 0;

            filas.forEach(f => {

                const coincideTexto =
                    f.dataset.texto.includes(q);

                const coincideEstado =
                    !fEstado.value ||
                    f.dataset.estado === fEstado.value;

                const coincideArea =
                    !fArea.value ||
                    f.dataset.area === fArea.value;

                const mostrar =
                    coincideTexto &&
                    coincideEstado &&
                    coincideArea;

                f.style.display = mostrar ? '' : 'none';

                if (mostrar) {
                    visibles++;
                }

            });

            const vacio = document.getElementById('vacio');

            vacio.style.display =
                visibles === 0 ? '' : 'none';

            if (filas.length > 0) {
                vacio.textContent =
                    'Ninguna luz coincide con los filtros.';
            }

        }

        [buscador, fEstado, fArea].forEach(el => {
            el.addEventListener('input', filtrar);
            el.addEventListener('change', filtrar);
        });

        /* ==================================================
           QR (solo se abre con el botón QR)
           ================================================== */

        const modalQR = new bootstrap.Modal(
            document.getElementById('modalQR')
        );

        function mostrarQR(luz) {

            const cont = document.getElementById('contenedorQR');

            cont.innerHTML = '';

            document.getElementById('tituloQR').textContent =
                'QR ' + luz.folio;

            /* Si abres el sistema por localhost usa la IP de la red;
               si ya lo abriste por IP, usa esa misma */
            const host = (
                location.hostname === 'localhost' ||
                location.hostname === '127.0.0.1'
            )
                ? IP_SERVIDOR
                : location.host;

            const urlFicha =
                location.protocol + '//' + host +
                '/recidencias/activos/areas.php/seguimientoSotano.php/luces/ficha_luz.php?id=' +
                encodeURIComponent(luz.id_luz);

            if (typeof QRCode === 'undefined') {
                cont.textContent =
                    'No cargó la librería del QR (revisa tu conexión a internet).';
            } else {
                new QRCode(cont, {
                    text: urlFicha,
                    width: 260,
                    height: 260,
                    correctLevel: QRCode.CorrectLevel.L
                });
            }

            /* Link escrito debajo del QR para probarlo a mano */
            const enlace = document.getElementById('mUrlQR');

            enlace.href = urlFicha;
            enlace.textContent = urlFicha;

            modalQR.show();
        }

        /* ==================================================
           BOTÓN QR
           ================================================== */

        filas.forEach(f => {

            const luz = luces[Number(f.dataset.i)];

            f.querySelector('.btn-qr').addEventListener('click', ev => {
                ev.stopPropagation();
                mostrarQR(luz);
            });

        });

        /* ==================================================
           ELIMINAR LUZ DE EMERGENCIA
           (el clic en el botón NO debe abrir el detalle)
           ================================================== */

        const modalEliminar = new bootstrap.Modal(
            document.getElementById('modalEliminar')
        );

        document.querySelectorAll('.btn-eliminar').forEach(b => {

            b.addEventListener('click', ev => {

                ev.stopPropagation();

                document.getElementById('elimId').value =
                    b.dataset.id;

                document.getElementById('elimFolio').textContent =
                    b.dataset.folio;

                modalEliminar.show();

            });

            /* Evita que Enter/Espacio abran también el detalle de la fila */
            b.addEventListener('keydown', ev => {
                ev.stopPropagation();
            });

        });

    </script>

</body>
</html>