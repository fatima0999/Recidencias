<?php
/* ==========================================================
   SIPV - CENTRO DE ALERTAS (SOLO ACTIVOS VENCIDOS)
   Sistema Inteligente de Prevención y Verificación
   Compatible con pg_connect (pg_query / pg_query_params)
   ========================================================== */

require_once __DIR__ . '/../clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();

date_default_timezone_set('America/Mexico_City');

$hoy = date('Y-m-d');

$vencidas = [];
$omitidos = [];   // tablas o columnas que no se encontraron
$error = '';

/* ==========================================================
   CATÁLOGO DE ACTIVOS A REVISAR
   Para agregar otro activo, solo añade un bloque aquí.
   - tabla:    nombre de la tabla
   - tipo:     nombre que se muestra
   - prefijo:  prefijo del folio si la tabla no tiene numero_folio
   - pk:       llave primaria
   - fechas:   columna de fecha => motivo que se muestra
   - etiqueta: (opcional) columna a mostrar como área si la tabla
               no tiene id_area
   ========================================================== */

$activos = [
    [
        'tabla'   => 'tb_extintores',
        'tipo'    => 'Extintor',
        'prefijo' => 'EXT',
        'pk'      => 'id_extintor',
        'fechas'  => [
            'fecha_proximo_mantenimiento' => 'Mantenimiento vencido',
            'fecha_proxima_recarga'       => 'Recarga vencida',
        ],
    ],
    [
        'tabla'   => 'tb_botiquines',
        'tipo'    => 'Botiquín',
        'prefijo' => 'BOT',
        'pk'      => 'id_botiquin',
        'fechas'  => ['fecha_proxima_revision' => 'Revisión vencida'],
    ],
    [
        'tabla'   => 'tb_luces_emergencia',
        'tipo'    => 'Luz de emergencia',
        'prefijo' => 'LUZ',
        'pk'      => 'id_luz',
        'fechas'  => ['fecha_proxima_revision' => 'Revisión vencida'],
    ],
    [
        'tabla'   => 'tb_hidrantes',
        'tipo'    => 'Hidrante',
        'prefijo' => 'HID',
        'pk'      => 'id_hidrante',
        'fechas'  => ['fecha_proxima_revision' => 'Revisión vencida'],
    ],
    [
        'tabla'   => 'tb_detectores_humo',
        'tipo'    => 'Detector de humo',
        'prefijo' => 'DET',
        'pk'      => 'id_detector',
        'fechas'  => ['fecha_proxima_revision' => 'Revisión vencida'],
    ],
    [
        'tabla'   => 'tb_alarmas_emergencia',
        'tipo'    => 'Alarma de emergencia',
        'prefijo' => 'ALA',
        'pk'      => 'id_alarma',
        'fechas'  => ['fecha_proxima_revision' => 'Revisión vencida'],
    ],
    [
        'tabla'   => 'tb_rutas_evacuacion',
        'tipo'    => 'Ruta de evacuación',
        'prefijo' => 'RUT',
        'pk'      => 'id_ruta',
        'fechas'  => ['fecha_proxima_revision' => 'Revisión vencida'],
    ],
    [
        'tabla'   => 'tb_salidas_emergencia',
        'tipo'    => 'Salida de emergencia',
        'prefijo' => 'SAL',
        'pk'      => 'id_salida',
        'fechas'  => ['fecha_proxima_revision' => 'Revisión vencida'],
    ],
    [
        'tabla'    => 'tb_puntos_reunion',
        'tipo'     => 'Punto de reunión',
        'prefijo'  => 'PUN',
        'pk'       => 'id_punto',
        'fechas'   => ['fecha_proxima_revision' => 'Revisión vencida'],
        'etiqueta' => 'nombre_punto',
    ],
    [
        'tabla'    => 'tb_documentos',
        'tipo'     => 'Documento',
        'prefijo'  => 'DOC',
        'pk'       => 'id_documento',
        'fechas'   => ['fecha_vencimiento' => 'Documento vencido'],
        'etiqueta' => 'nombre_documento',
    ],
];

/* ==========================================================
   FUNCIONES AUXILIARES
   ========================================================== */

/**
 * Ejecuta una consulta y lanza excepción si falla.
 */
function consultar($conexion, $sql, $params = [])
{
    $resultado = empty($params)
        ? @pg_query($conexion, $sql)
        : @pg_query_params($conexion, $sql, $params);

    if ($resultado === false) {
        throw new Exception(pg_last_error($conexion));
    }

    return $resultado;
}

function tablaExiste($conexion, $tabla)
{
    $resultado = consultar(
        $conexion,
        "SELECT EXISTS (
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = 'public'
              AND table_name = $1
        )",
        [$tabla]
    );

    return pg_fetch_result($resultado, 0, 0) === 't';
}

function columnaExiste($conexion, $tabla, $columna)
{
    $resultado = consultar(
        $conexion,
        "SELECT EXISTS (
            SELECT 1
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = $1
              AND column_name = $2
        )",
        [$tabla, $columna]
    );

    return pg_fetch_result($resultado, 0, 0) === 't';
}

function diasVencido($fecha, $hoy)
{
    if (empty($fecha)) {
        return 0;
    }

    return (int) (new DateTime($fecha))->diff(new DateTime($hoy))->days;
}

function claseGravedad($dias)
{
    if ($dias > 90) {
        return 'bg-danger';               // crítico
    }

    if ($dias > 30) {
        return 'bg-warning text-dark';    // alto
    }

    return 'bg-secondary';                // reciente
}

function escapar($valor)
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

/* ==========================================================
   CONSULTAR ACTIVOS VENCIDOS
   ========================================================== */

try {
    foreach ($activos as $activo) {

        $tabla = $activo['tabla'];

        if (!tablaExiste($conexion, $tabla)) {
            $omitidos[] = $tabla;
            continue;
        }

        $tieneArea  = columnaExiste($conexion, $tabla, 'id_area');
        $tieneFolio = columnaExiste($conexion, $tabla, 'numero_folio');
        $tienePk    = columnaExiste($conexion, $tabla, $activo['pk']);
        $tieneEtiqueta = !empty($activo['etiqueta'])
            && columnaExiste($conexion, $tabla, $activo['etiqueta']);

        foreach ($activo['fechas'] as $columna => $motivo) {

            if (!columnaExiste($conexion, $tabla, $columna)) {
                $omitidos[] = $tabla . '.' . $columna;
                continue;
            }

            $colId    = $tienePk ? "t.{$activo['pk']}" : 'NULL';
            $colFolio = $tieneFolio ? 't.numero_folio' : 'NULL';

            if ($tieneArea) {
                $colArea  = 'a.nombre_area';
                $colNivel = 'a.nivel';
                $join     = 'LEFT JOIN public.tb_areas a ON a.id_area = t.id_area';
            } else {
                $colArea  = $tieneEtiqueta ? "t.{$activo['etiqueta']}" : 'NULL';
                $colNivel = 'NULL';
                $join     = '';
            }

            $sql = "
                SELECT
                    $colId    AS id,
                    $colFolio AS folio,
                    $colArea  AS area,
                    $colNivel AS nivel,
                    t.$columna AS fecha
                FROM public.$tabla t
                $join
                WHERE t.$columna IS NOT NULL
                  AND t.$columna < $1
            ";

            $consulta = consultar($conexion, $sql, [$hoy]);

            while ($fila = pg_fetch_assoc($consulta)) {
                $folio = $fila['folio'];

                if (empty($folio)) {
                    $folio = $fila['id'] !== null
                        ? $activo['prefijo'] . '-' . $fila['id']
                        : 'Sin folio';
                }

                $vencidas[] = [
                    'folio'  => $folio,
                    'tipo'   => $activo['tipo'],
                    'area'   => $fila['area'] ?: 'Sin área asignada',
                    'nivel'  => $fila['nivel'] ?: 'Sin nivel',
                    'motivo' => $motivo,
                    'fecha'  => substr($fila['fecha'], 0, 10),
                ];
            }
        }
    }
} catch (Throwable $e) {
    error_log('Error en Centro de alertas SIPV: ' . $e->getMessage());
    $error = 'No fue posible consultar las alertas. Revisa el registro de errores de PHP.';
}

// Los más atrasados primero (fecha más antigua)
usort($vencidas, fn($a, $b) => strcmp($a['fecha'], $b['fecha']));

$vencidasFiltradas = $vencidas;

$totalVencidas = count($vencidas);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activos vencidos | SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <!-- ICONOS (para la barra y el menú) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>
        :root {
            --azul: #102c46;
            --azul-claro: #174b73;
            --fondo: #f3f6fa;
            --texto: #263445;

            --audi-rojo: #BB0A30;
            --audi-grafito: #1f1f23;
            --alto-barra: 78px;
        }

        body {
            background: var(--fondo);
            color: var(--texto);
            font-family: Arial, sans-serif;
            padding-top: var(--alto-barra);
        }

        .contenedor {
            max-width: 1450px;
            margin: auto;
            padding: 25px;
        }

        .tarjeta {
            background: white;
            border: none;
            border-radius: 14px;
            box-shadow: 0 4px 18px #152b4010;
        }

        .numero {
            font-size: 32px;
            font-weight: 800;
        }

        .icono-tarjeta {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-size: 23px;
        }

        .filtro {
            background: white;
            padding: 20px;
            border-radius: 14px;
            box-shadow: 0 4px 18px #152b4010;
        }

        .tabla-contenedor {
            background: white;
            border-radius: 14px;
            box-shadow: 0 4px 18px #152b4010;
            overflow: hidden;
        }

        .table thead th {
            background: #edf2f7;
            color: #394c60;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
            padding: 15px;
        }

        .table tbody td {
            padding: 14px 15px;
            vertical-align: middle;
        }

        @media (max-width: 768px) {
            .contenedor {
                padding: 15px;
            }

            .numero {
                font-size: 27px;
            }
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
            background: #ffffff;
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

        /* ----- Contenido ----- */
        .contenedor { max-width: 1800px; padding: 25px 40px; }

        .titulo-pagina {
            font-size: 1.4rem; font-weight: 800; letter-spacing: 1px; text-transform: uppercase;
            margin: 0 0 20px; color: var(--negro);
            border-left: 5px solid var(--acento); padding-left: 14px;
        }
        .titulo-pagina i { color: var(--acento); margin-right: 8px; }

        /* ----- Tarjeta del listado (contorno negro + línea gruesa arriba) ----- */
        .tabla-contenedor {
            background: #ffffff;
            border: 1.5px solid var(--negro);
            border-top: 5px solid var(--negro);
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
            overflow: hidden;
        }
        .tabla-contenedor > .border-bottom {
            background: #f1f3f6;
            border-bottom: 1.5px solid var(--negro) !important;
        }
        .tabla-contenedor h2 {
            font-weight: 800 !important; text-transform: uppercase; letter-spacing: .5px;
            color: var(--negro);
        }
        .tabla-contenedor .text-secondary { color: #495057 !important; }
        .tabla-contenedor .bi-list-ul { color: var(--acento) !important; }

        /* ----- Tabla ----- */
        .table thead th {
            background: #ffffff;
            color: var(--negro);
            font-size: 15px;
            font-weight: 800;
            letter-spacing: .6px;
            padding: 18px 15px;
            border-bottom: 2px solid var(--negro);
        }
        .table tbody td { border-color: var(--borde); color: var(--negro); font-size: 1.05rem; padding: 16px 15px; }
        .table-hover > tbody > tr:hover > * { background: #faf1f2; color: var(--negro); }

        /* ----- Días de atraso: colores suaves ----- */
        .badge {
            padding: 7px 14px; border-radius: 10px; font-size: .85rem; font-weight: 700;
        }
        .badge.bg-danger {
            background: #fbe0e3 !important; color: #8f0719 !important; border: 1px solid #efa8b0;
        }
        .badge.bg-warning {
            background: #fff3cd !important; color: #664d03 !important; border: 1px solid #f1d98a;
        }
        .badge.bg-secondary {
            background: #e9ecef !important; color: #343a40 !important; border: 1px solid #ced4da;
        }

        /* ----- Avisos ----- */
        .alert { border-radius: 12px; font-weight: 600; }

        @media (max-width: 768px) {
            .contenedor { padding: 15px 12px; }
        }

        /* Al imprimir / guardar como PDF no se muestran barra ni menú */
        @media print {
            #barraSIPV, #menuSIPV, #fondoMenuSIPV { display: none !important; }
            body { padding-top: 0; }
        }
    </style>
</head>

<body>

<!-- =========================================
     BARRA SUPERIOR SIPV
========================================= -->
<nav id="barraSIPV">
    <button type="button" class="btn-toggler" id="btnAbrirMenu" aria-label="Abrir menú" aria-expanded="false">
        <span class="icono-toggler"></span>
    </button>

    <a class="logo-barra" href="../pruebafina.php">SIPV</a>

    <div class="info-barra">
        <h6 class="titulo-audi">AUDI CENTER INSURGENTES</h6>
        <small class="subtitulo-audi">Sistema Inteligente de Prevención y Verificación</small>
    </div>

    <div class="botones-barra">
        <button type="button" class="btn-barra" id="btnPdf"><i class="fas fa-file-pdf"></i> PDF</button>
        
    </div>
</nav>

<!-- =========================================
     FONDO DEL MENÚ
========================================= -->
<div id="fondoMenuSIPV"></div>

<!-- =========================================
     MENÚ LATERAL SIPV
========================================= -->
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

        <a href="../pruebafina.php" class="menu-sipv-link">
            <i class="fas fa-gauge-high"></i>
            Dashboard
        </a>

        <a href="../calendario/index.html" class="menu-sipv-link">
            <i class="fas fa-calendar-days"></i>
            Calendario
        </a>

        <a href="../activos/activos.php" class="menu-sipv-link">
            <i class="fas fa-boxes-stacked"></i>
            Activos
        </a>

        <a href="../croquisSotano/principios-basicos/01-js-map/index.html" class="menu-sipv-link">
            <i class="fas fa-map"></i>
            Planos
        </a>

        <a href="alertas.php" class="menu-sipv-link activo">
            <i class="fas fa-triangle-exclamation"></i>
            Alertas
        </a>

        <a href="../mantenimientos/todosactivos.php" class="menu-sipv-link">
            <i class="fas fa-screwdriver-wrench"></i>
            Mantenimientos
        </a>

        <a href="../reportes/reportes.php" class="menu-sipv-link">
            <i class="fas fa-chart-column"></i>
            Reportes
        </a>

    </div>

</aside>

<main class="contenedor">

    <h1 class="titulo-pagina"><i class="fas fa-triangle-exclamation"></i>Centro de alertas</h1>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <?= escapar($error) ?>
        </div>
    <?php endif; ?>

    <?php if (count($omitidos) > 0): ?>
        <div class="alert alert-warning small">
            <i class="bi bi-exclamation-circle-fill me-2"></i>
            No se encontraron estas tablas o columnas y no se revisaron:
            <strong><?= escapar(implode(', ', $omitidos)) ?></strong>.
            Revisa que el nombre coincida con tu base de datos.
        </div>
    <?php endif; ?>


    <div class="tabla-contenedor">
        <div class="p-4 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h2 class="h5 fw-bold mb-1">Listado de activos vencidos</h2>
                <p class="small text-secondary mb-0">
                    Total de activos vencidos al <?= date('d/m/Y') ?>: <?= $totalVencidas ?>
                </p>
            </div>

            <i class="bi bi-list-ul fs-4 text-secondary"></i>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Folio / ID</th>
                        <th>Tipo de activo</th>
                        <th>Área</th>
                        <th>Nivel</th>
                        <th>Motivo</th>
                        <th>Venció el</th>
                        <th>Días de atraso</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (count($vencidasFiltradas) > 0): ?>

                    <?php foreach ($vencidasFiltradas as $v): ?>
                        <?php $dias = diasVencido($v['fecha'], $hoy); ?>
                        <tr>
                            <td class="fw-semibold"><?= escapar($v['folio']) ?></td>
                            <td><?= escapar($v['tipo']) ?></td>
                            <td><?= escapar($v['area']) ?></td>
                            <td><?= escapar($v['nivel']) ?></td>
                            <td><?= escapar($v['motivo']) ?></td>
                            <td>
                                <?= $v['fecha']
                                    ? escapar(date('d/m/Y', strtotime($v['fecha'])))
                                    : 'Sin fecha' ?>
                            </td>
                            <td>
                                <span class="badge <?= claseGravedad($dias) ?>">
                                    <?= $dias ?> día<?= $dias === 1 ? '' : 's' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>
                    <tr>
                        <td colspan="7" class="text-center py-5">
                            <i class="bi bi-check-circle fs-1 text-success d-block mb-3"></i>
                            <div class="fw-semibold">No hay activos vencidos</div>
                            <div class="small text-secondary mt-1">
                                Todos tus activos y documentos están al corriente.
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <p class="text-secondary small mt-4">
        <i class="bi bi-info-circle me-1"></i>
        Los vencidos se calculan al abrir o actualizar esta página. Este módulo no modifica los registros de los activos.
    </p>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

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

    // PDF: descarga directa del listado de alertas
    document.getElementById("btnPdf").addEventListener("click", function () {
        const contenido = document.querySelector("main.contenedor");
        const fecha = new Date().toISOString().slice(0, 10);
        html2pdf().set({
            margin: 8,
            filename: "alertas_sipv_" + fecha + ".pdf",
            image: { type: "jpeg", quality: 0.95 },
            html2canvas: { scale: 2, useCORS: true },
            jsPDF: { unit: "mm", format: "letter", orientation: "landscape" },
            pagebreak: { mode: ["css", "legacy"], avoid: "tr" }
        }).from(contenido).save();
    });
})();
</script>

</body>
</html>