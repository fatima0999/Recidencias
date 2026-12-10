<?php
/* ==========================================================
   SIPV - REPORTES (todos los activos, con filtros y descarga CSV)
   ========================================================== */

require_once __DIR__ . '/../clases/conexion.php';

$conexion = (new Conexion())->conectar();

function columnaExiste($conexion, $tabla, $columna)
{
    $r = pg_query_params(
        $conexion,
        "SELECT EXISTS (
            SELECT 1 FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name = $1 AND column_name = $2
        )",
        [$tabla, $columna]
    );
    return $r !== false && pg_fetch_result($r, 0, 0) === 't';
}

/* Tablas de activos: [tabla, llave primaria, nombre del tipo, prefijo del folio] */
$fuentes = [
    ['tb_extintores',          'id_extintor', 'Extintor',              'EXT-'],
    ['tb_botiquines',          'id_botiquin', 'Botiquín',              'BOT-'],
    ['tb_detectores_humo',     'id_detector', 'Detector de humo',      'DET-'],
    ['tb_alarmas_emergencia',  'id_alarma',   'Alarma',                'ALA-'],
    ['tb_luces_emergencia',    'id_luz',      'Luz de emergencia',     'LUZ-'],
    ['tb_hidrantes',           'id_hidrante', 'Hidrante',              'HID-'],
    ['tb_rutas_evacuacion',    'id_ruta',     'Ruta de evacuación',    'RUT-'],
    ['tb_salidas_emergencia',  'id_salida',   'Salida de emergencia',  'SAL-'],
    ['tb_puntos_reunion',      'id_punto',    'Punto de reunión',      'PUN-'],
];

$partes = [];

foreach ($fuentes as $f) {

    list($tabla, $pk, $tipo, $pref) = $f;

    if (!columnaExiste($conexion, $tabla, $pk)) {
        continue; // la tabla no existe en esta BD
    }

    // Fecha crítica
    if ($tabla === 'tb_extintores'
        && columnaExiste($conexion, $tabla, 'fecha_proximo_mantenimiento')
        && columnaExiste($conexion, $tabla, 'fecha_proxima_recarga')) {
        $fecha = 'LEAST(t.fecha_proximo_mantenimiento, t.fecha_proxima_recarga)';
    } elseif (columnaExiste($conexion, $tabla, 'fecha_proxima_revision')) {
        $fecha = 't.fecha_proxima_revision';
    } else {
        $fecha = 'NULL::date';
    }

    // Folio
    $folio = columnaExiste($conexion, $tabla, 'numero_folio')
        ? "COALESCE(NULLIF(t.numero_folio::text, ''), '$pref' || t.$pk)"
        : "'$pref' || t.$pk";

    // Área
    if (columnaExiste($conexion, $tabla, 'id_area')) {
        $join   = "LEFT JOIN public.tb_areas a ON a.id_area = t.id_area";
        $area   = "COALESCE(a.nombre_area, 'Sin área asignada')";
        $nivel  = "COALESCE(a.nivel, 'Sin nivel')";
    } else {
        $join   = '';
        $area   = "'Sin área asignada'";
        $nivel  = "'Sin nivel'";
    }

    $partes[] = "
        SELECT $folio AS identificador,
               '$tipo' AS tipo_activo,
               $area AS area,
               $nivel AS nivel,
               $fecha AS fecha_critica
        FROM public.$tabla t
        $join";
}

$todos = [];
$errorConsulta = '';

if ($partes) {
    $res = pg_query($conexion, implode(' UNION ALL ', $partes));
    if ($res) {
        $hoy = new DateTime('today');
        while ($fila = pg_fetch_assoc($res)) {
            if (empty($fila['fecha_critica'])) {
                $fila['estado'] = 'Sin fecha';
                $fila['dias']   = null;
                $fila['fecha_texto'] = 'Sin fecha registrada';
            } else {
                $f = new DateTime($fila['fecha_critica']);
                $dias = (int) $hoy->diff($f)->format('%r%a');
                $fila['dias'] = $dias;
                $fila['fecha_texto'] = $f->format('d/m/Y');
                $fila['estado'] = $dias < 0 ? 'Vencido' : ($dias <= 30 ? 'Por vencer' : 'Al corriente');
            }
            $todos[] = $fila;
        }
    } else {
        $errorConsulta = 'No se pudieron consultar los activos.';
        error_log(pg_last_error($conexion));
    }
}

/* ---------- Filtros (GET) ---------- */
$fTipo   = $_GET['tipo']   ?? '';
$fNivel  = $_GET['nivel']  ?? '';
$fEstado = $_GET['estado'] ?? '';
$fDesde  = $_GET['desde']  ?? '';
$fHasta  = $_GET['hasta']  ?? '';

$tiposDisponibles  = array_values(array_unique(array_column($todos, 'tipo_activo')));
$nivelesDisponibles = array_values(array_unique(array_column($todos, 'nivel')));
sort($tiposDisponibles);
sort($nivelesDisponibles);

$listaActivos = array_values(array_filter($todos, function ($a) use ($fTipo, $fNivel, $fEstado, $fDesde, $fHasta) {
    if ($fTipo !== ''   && $a['tipo_activo'] !== $fTipo)   return false;
    if ($fNivel !== ''  && $a['nivel'] !== $fNivel)        return false;
    if ($fEstado !== '' && $a['estado'] !== $fEstado)      return false;
    if ($fDesde !== '' || $fHasta !== '') {
        if (empty($a['fecha_critica'])) return false;
        $fc = substr($a['fecha_critica'], 0, 10);
        if ($fDesde !== '' && $fc < $fDesde) return false;
        if ($fHasta !== '' && $fc > $fHasta) return false;
    }
    return true;
}));

// Orden: primero lo más urgente; sin fecha al final
usort($listaActivos, function ($x, $y) {
    $a = $x['fecha_critica'] ?: '9999-12-31';
    $b = $y['fecha_critica'] ?: '9999-12-31';
    return strcmp($a, $b);
});

/* ---------- Descarga CSV (abre en Excel) ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="reporte_activos_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF"; // para que Excel respete los acentos
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Folio', 'Tipo', 'Área', 'Nivel', 'Próxima revisión', 'Días', 'Estado']);
    foreach ($listaActivos as $a) {
        fputcsv($out, [
            $a['identificador'], $a['tipo_activo'], $a['area'], $a['nivel'],
            $a['fecha_texto'], $a['dias'] === null ? '' : $a['dias'], $a['estado']
        ]);
    }
    fclose($out);
    exit;
}

/* ---------- Conteos ---------- */
$total = count($listaActivos);
$cuenta = ['Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0, 'Sin fecha' => 0];
foreach ($listaActivos as $a) { $cuenta[$a['estado']]++; }

$queryCsv = http_build_query(array_filter([
    'tipo' => $fTipo, 'nivel' => $fNivel, 'estado' => $fEstado, 'desde' => $fDesde, 'hasta' => $fHasta,
], function ($v) { return $v !== ''; }) + ['export' => 'csv']);

function h($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>SIPV | Reportes</title>

    <!-- Bootstrap 5 -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <style>
        :root {
            --audi-rojo: #BB0A30;
            --audi-grafito: #1f1f23;
            --alto-barra: 78px;
        }

        body {
            background: #f4f6f9;
            color: #343a40;
            font-family: Arial, sans-serif;
            padding-top: var(--alto-barra);
        }

        .contenido {
            padding: 30px;
        }

        /* =========================================
           TARJETA DE TÍTULO (como el dashboard)
        ========================================= */
        .card-titulo {
            border: none;
            border-left: 5px solid var(--audi-rojo);
            border-radius: 6px;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
        }

        .card-titulo h2 {
            color: var(--audi-grafito);
            font-weight: 600;
            font-size: 1.75rem;
            margin: 0;
        }

        .card-titulo h2 i {
            color: var(--audi-rojo);
        }

        .subtitulo {
            color: #6c757d;
        }

        /* =========================================
           TARJETAS DE RESUMEN (como el dashboard)
        ========================================= */
        .tarjeta-resumen {
            background: #fff;
            border: none;
            border-top: 4px solid transparent;
            border-radius: 6px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
            height: 100%;
        }

        .tarjeta-resumen .card-body {
            display: flex;
            align-items: center;
            padding: 22px;
        }

        .metric-azul     { border-top-color: #0d6efd; }
        .metric-verde    { border-top-color: #198754; }
        .metric-amarillo { border-top-color: #ffc107; }
        .metric-rojo     { border-top-color: var(--audi-rojo); }
        .metric-gris     { border-top-color: #6c757d; }

        .icon-shape {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: #fff;
            flex-shrink: 0;
            margin-right: 16px;
        }

        .icon-azul     { background: #0d6efd; }
        .icon-verde    { background: #198754; }
        .icon-amarillo { background: #ffc107; }
        .icon-rojo     { background: #dc3545; }
        .icon-gris     { background: #6c757d; }

        .texto-resumen {
            color: #6c757d;
            font-size: 14px;
            margin: 0 0 2px;
        }

        .numero-resumen {
            font-size: 2rem;
            font-weight: 600;
            line-height: 1.1;
            color: var(--audi-grafito);
            margin: 0;
        }

        /* =========================================
           TABLA
        ========================================= */
        .tarjeta-tabla {
            border: none;
            border-radius: 6px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
            overflow: hidden;
        }

        .tarjeta-tabla .card-header {
            padding: 20px;
            border-bottom: 1px solid #edf0f2;
        }

        .tabla-reporte thead th {
            background: #f8f9fa;
            color: #495057;
            font-size: 13px;
            text-transform: uppercase;
            white-space: nowrap;
            padding: 15px;
        }

        .tabla-reporte tbody td {
            padding: 15px;
            vertical-align: middle;
        }

        .tabla-reporte tbody tr:hover {
            background: #f8fbff;
        }

        .folio {
            font-weight: 700;
            color: #0d6efd;
        }

        .estado-badge {
            border-radius: 20px;
            padding: 7px 12px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .buscador {
            min-width: 230px;
        }

        @media (max-width: 768px) {

            .contenido {
                padding: 15px;
            }

            .numero-resumen {
                font-size: 1.6rem;
            }

            .tarjeta-resumen .card-body {
                padding: 16px;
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

        /* ----- Ancho del contenido ----- */
        .contenido { padding: 30px 40px; }

        /* ----- Título ----- */
        .card-titulo {
            border: 1.5px solid var(--negro);
            border-left: 8px solid var(--acento);
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
        }
        .card-titulo h2 { color: var(--negro); font-weight: 800; font-size: 1.5rem; }
        .card-titulo h2 i { color: var(--acento); }

        /* ----- Tarjetas de resumen (línea negra gruesa arriba) ----- */
        .tarjeta-resumen {
            border: 1.5px solid var(--negro);
            border-top: 5px solid var(--negro);
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
        }
        .metric-azul, .metric-verde, .metric-amarillo, .metric-rojo, .metric-gris {
            border-top-color: var(--negro);
        }
        .tarjeta-resumen .card-body { padding: 16px 20px; }
        .icon-shape {
            width: 48px; height: 48px; border-radius: 12px; font-size: 1.2rem;
            background: #f1f3f6 !important; color: var(--negro);
        }
        .icon-rojo { color: var(--acento); }
        .texto-resumen {
            color: var(--negro); font-size: .78rem; font-weight: 600;
            text-transform: uppercase; letter-spacing: .5px;
        }
        .numero-resumen { font-size: 1.7rem; font-weight: 800; color: var(--negro); }

        /* ----- Tarjeta de la tabla ----- */
        .tarjeta-tabla {
            border: 1.5px solid var(--negro);
            border-top: 5px solid var(--negro);
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .08);
        }
        .tarjeta-tabla .card-header {
            background: #f1f3f6 !important;
            border-bottom: 1.5px solid var(--negro);
        }
        .tarjeta-tabla .card-header h5 {
            font-weight: 800; font-size: 1.05rem; text-transform: uppercase; letter-spacing: .5px;
            color: var(--negro);
        }
        .tarjeta-tabla .card-header h5 i { color: var(--acento) !important; }
        .tarjeta-tabla .card-header small { color: #495057 !important; }

        /* ----- Buscador y filtro ----- */
        .tarjeta-tabla .form-label { font-weight: 700; color: var(--negro); }
        .tarjeta-tabla .form-control,
        .tarjeta-tabla .form-select,
        .tarjeta-tabla .input-group-text {
            border: 1px solid #ced4da; min-height: 42px; color: var(--negro);
        }
        .tarjeta-tabla .form-select { border-radius: 10px; }
        .tarjeta-tabla .input-group-text { border-radius: 10px 0 0 10px; }
        .tarjeta-tabla .input-group .form-control { border-radius: 0 10px 10px 0; }
        .tarjeta-tabla .form-control:focus,
        .tarjeta-tabla .form-select:focus {
            border-color: var(--acento);
            box-shadow: 0 0 0 .2rem rgba(187, 10, 33, .15);
        }

        /* ----- Tabla ----- */
        .tabla-reporte thead th {
            background: #ffffff;
            color: var(--negro);
            font-size: 15px;
            font-weight: 800;
            letter-spacing: .6px;
            padding: 18px 15px;
            border-bottom: 2px solid var(--negro);
        }
        .tabla-reporte tbody td {
            font-size: 1.05rem; padding: 16px 15px;
            border-color: var(--borde); color: var(--negro);
        }
        .tabla-reporte tbody tr:hover { background: #faf1f2; }
        .tabla-reporte.table-hover > tbody > tr:hover > * { background: #faf1f2; color: var(--negro); }
        .tabla-reporte .text-muted { color: var(--acento) !important; }
        .folio { font-weight: 800; color: var(--negro); }

        /* ----- Estados en colores suaves ----- */
        .estado-badge { border-radius: 10px; padding: 7px 14px; font-size: .85rem; font-weight: 700; }
        .estado-badge.bg-success   { background: #dff3e8 !important; color: #0f5132 !important; border: 1px solid #a9dcc0; }
        .estado-badge.bg-warning   { background: #fff3cd !important; color: #664d03 !important; border: 1px solid #f1d98a; }
        .estado-badge.bg-danger    { background: #fbe0e3 !important; color: #8f0719 !important; border: 1px solid #efa8b0; }
        .estado-badge.bg-secondary { background: #e9ecef !important; color: #343a40 !important; border: 1px solid #ced4da; }

        @media (max-width: 768px) {
            .contenido { padding: 15px 12px; }
        }


        /* ---------- REPORTES ---------- */
        .filtros-reporte .form-label { font-weight: 700; font-size: .9rem; color: #111; }
        .filtros-reporte .form-select, .filtros-reporte .form-control { border: 1.5px solid #cfd3da; border-radius: 10px; }
        .filtros-reporte .form-select:focus, .filtros-reporte .form-control:focus { border-color: #bb0a21; box-shadow: 0 0 0 .2rem rgba(187,10,33,.2); }
        .btn-rojo { background:#fff; color:#bb0a21; border:1.5px solid #bb0a21; border-radius:50rem; font-weight:700; padding:7px 20px; }
        .btn-rojo:hover { background:#bb0a21; color:#fff; }
        .btn-negro { background:#111; color:#fff; border:1.5px solid #111; border-radius:50rem; font-weight:700; padding:7px 20px; }
        .btn-negro:hover { background:#fff; color:#111; }
        .dias-texto { color:#6c757d; font-size:.9rem; }
        @media print {
            .no-imprimir { display: none !important; }
            .contenido { padding: 0 !important; }
        }
        /* Al imprimir / guardar como PDF no se muestran barra ni menú */
        @media print {
            #barraSIPV, #menuSIPV, #fondoMenuSIPV { display: none !important; }
            body { padding-top: 0; }
        }
    </style>

</head>

<body>

<nav id="barraSIPV" class="no-imprimir">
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
        <a href="../pruebafina.php" class="btn-barra"><i class="fas fa-arrow-left"></i> Volver</a>
    </div>
</nav>

<div id="fondoMenuSIPV"></div>

<aside id="menuSIPV" aria-hidden="true">

    <div class="menu-sipv-header">
        <h5><i class="fas fa-shield-halved" style="margin-right:8px;"></i> SIPV Menu</h5>
        <button type="button" class="cerrar-menu-sipv" id="btnCerrarMenu" aria-label="Cerrar menú">
            <i class="fas fa-times"></i>
        </button>
    </div>

    <div class="menu-sipv-contenido">
        <a href="/recidencias/pruebafina.php" class="menu-sipv-link"><i class="fas fa-gauge-high"></i> Dashboard</a>
        <a href="/recidencias/calendario/index.html" class="menu-sipv-link"><i class="fas fa-calendar-days"></i> Calendario</a>
        <a href="/recidencias/activos/activos.php" class="menu-sipv-link"><i class="fas fa-boxes-stacked"></i> Activos</a>
        <a href="/recidencias/croquisSotano/principios-basicos/01-js-map/index.html" class="menu-sipv-link"><i class="fas fa-map"></i> Planos</a>
        <a href="/recidencias/alertas/alertas.php" class="menu-sipv-link"><i class="fas fa-triangle-exclamation"></i> Alertas</a>
        <a href="/recidencias/mantenimientos/todosactivos.php" class="menu-sipv-link"><i class="fas fa-screwdriver-wrench"></i> Mantenimientos</a>
        <a href="/recidencias/reportes/reportes.php" class="menu-sipv-link activo"><i class="fas fa-chart-column"></i> Reportes</a>
    </div>

</aside>

<div class="container-fluid contenido">

    <div class="card card-titulo mb-4">
        <div class="card-body">
            <h2><i class="fas fa-chart-column me-2"></i> Reportes</h2>
            <p class="subtitulo mb-0 mt-1">Consulta los activos por tipo, nivel, estado y fecha, y descarga el resultado.</p>
        </div>
    </div>

<?php if ($errorConsulta !== '') { ?>

    <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i><?= h($errorConsulta) ?></div>

<?php } else { ?>

    <!-- FILTROS -->
    <div class="card tarjeta-tabla mb-4 no-imprimir">
        <div class="card-body p-3 p-md-4">
            <form method="GET" class="filtros-reporte row g-3 align-items-end">

                <div class="col-12 col-md-6 col-xl-2">
                    <label class="form-label" for="tipo">Tipo de activo</label>
                    <select name="tipo" id="tipo" class="form-select">
                        <option value="">Todos</option>
                        <?php foreach ($tiposDisponibles as $t) { ?>
                            <option value="<?= h($t) ?>" <?= $fTipo === $t ? 'selected' : '' ?>><?= h($t) ?></option>
                        <?php } ?>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-xl-2">
                    <label class="form-label" for="nivel">Nivel</label>
                    <select name="nivel" id="nivel" class="form-select">
                        <option value="">Todos</option>
                        <?php foreach ($nivelesDisponibles as $n) { ?>
                            <option value="<?= h($n) ?>" <?= $fNivel === $n ? 'selected' : '' ?>><?= h($n) ?></option>
                        <?php } ?>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-xl-2">
                    <label class="form-label" for="estado">Estado</label>
                    <select name="estado" id="estado" class="form-select">
                        <option value="">Todos</option>
                        <?php foreach (['Vencido', 'Por vencer', 'Al corriente', 'Sin fecha'] as $e) { ?>
                            <option value="<?= h($e) ?>" <?= $fEstado === $e ? 'selected' : '' ?>><?= h($e) ?></option>
                        <?php } ?>
                    </select>
                </div>

                <div class="col-6 col-xl-2">
                    <label class="form-label" for="desde">Revisión desde</label>
                    <input type="date" name="desde" id="desde" class="form-control" value="<?= h($fDesde) ?>">
                </div>

                <div class="col-6 col-xl-2">
                    <label class="form-label" for="hasta">Revisión hasta</label>
                    <input type="date" name="hasta" id="hasta" class="form-control" value="<?= h($fHasta) ?>">
                </div>

                <div class="col-12 col-xl-2 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn-rojo"><i class="fas fa-filter me-1"></i> Filtrar</button>
                    <a href="reportes.php" class="btn-negro text-decoration-none">Limpiar</a>
                </div>

            </form>
        </div>
    </div>

    <!-- TARJETAS DE RESUMEN -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl">
            <div class="card tarjeta-resumen metric-azul"><div class="card-body">
                <div class="icon-shape icon-azul"><i class="fas fa-boxes-stacked"></i></div>
                <div><p class="texto-resumen">Total en el reporte</p><p class="numero-resumen"><?= $total ?></p></div>
            </div></div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card tarjeta-resumen metric-verde"><div class="card-body">
                <div class="icon-shape icon-verde"><i class="fas fa-circle-check"></i></div>
                <div><p class="texto-resumen">Al corriente</p><p class="numero-resumen"><?= $cuenta['Al corriente'] ?></p></div>
            </div></div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card tarjeta-resumen metric-amarillo"><div class="card-body">
                <div class="icon-shape icon-amarillo"><i class="fas fa-triangle-exclamation"></i></div>
                <div><p class="texto-resumen">Por vencer</p><p class="numero-resumen"><?= $cuenta['Por vencer'] ?></p></div>
            </div></div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card tarjeta-resumen metric-rojo"><div class="card-body">
                <div class="icon-shape icon-rojo"><i class="fas fa-circle-xmark"></i></div>
                <div><p class="texto-resumen">Vencidos</p><p class="numero-resumen"><?= $cuenta['Vencido'] ?></p></div>
            </div></div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card tarjeta-resumen metric-gris"><div class="card-body">
                <div class="icon-shape icon-gris"><i class="fas fa-calendar-xmark"></i></div>
                <div><p class="texto-resumen">Sin fecha</p><p class="numero-resumen"><?= $cuenta['Sin fecha'] ?></p></div>
            </div></div>
        </div>
    </div>

    <!-- TABLA -->
    <div class="card tarjeta-tabla">

        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-1"><i class="fas fa-list me-2"></i> Resultado del reporte</h5>
                <small class="text-muted">Generado el <?= date('d/m/Y H:i') ?></small>
            </div>
            <a href="reportes.php?<?= h($queryCsv) ?>" class="btn-rojo text-decoration-none no-imprimir">
                <i class="fas fa-file-csv me-1"></i> Descargar Excel (CSV)
            </a>
        </div>

        <div class="card-body p-3 p-md-4">

            <div class="table-responsive">
                <table class="table table-hover tabla-reporte mb-0" id="tablaActivos">
                    <thead>
                        <tr>
                            <th>Folio</th>
                            <th>Tipo</th>
                            <th>Área</th>
                            <th>Nivel</th>
                            <th>Próxima revisión</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($listaActivos) { foreach ($listaActivos as $a) {
                        $clase = 'bg-secondary';
                        if ($a['estado'] === 'Al corriente') $clase = 'bg-success';
                        elseif ($a['estado'] === 'Por vencer') $clase = 'bg-warning text-dark';
                        elseif ($a['estado'] === 'Vencido') $clase = 'bg-danger';

                        if ($a['dias'] === null)      $leyenda = '';
                        elseif ($a['dias'] < 0)       $leyenda = abs($a['dias']) . ' día(s) de atraso';
                        elseif ($a['dias'] === 0)     $leyenda = 'vence hoy';
                        else                          $leyenda = 'en ' . $a['dias'] . ' día(s)';
                    ?>
                        <tr>
                            <td class="folio"><?= h($a['identificador']) ?></td>
                            <td><?= h($a['tipo_activo']) ?></td>
                            <td><?= h($a['area']) ?></td>
                            <td><?= h($a['nivel']) ?></td>
                            <td>
                                <?= h($a['fecha_texto']) ?>
                                <?php if ($leyenda !== '') { ?><div class="dias-texto"><?= h($leyenda) ?></div><?php } ?>
                            </td>
                            <td><span class="badge estado-badge <?= $clase ?>"><?= h($a['estado']) ?></span></td>
                        </tr>
                    <?php } } else { ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                <i class="fas fa-inbox me-2"></i> No hay activos con esos filtros.
                            </td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-3 text-muted small">Total de registros: <strong><?= $total ?></strong></div>

        </div>
    </div>

<?php } ?>

</div>

<script>
(function () {
    const menu = document.getElementById("menuSIPV");
    const fondo = document.getElementById("fondoMenuSIPV");
    const btnAbrir = document.getElementById("btnAbrirMenu");

    function abrirMenu() {
        menu.classList.add("abierto"); fondo.classList.add("mostrar");
        menu.setAttribute("aria-hidden", "false"); btnAbrir.setAttribute("aria-expanded", "true");
        document.body.style.overflow = "hidden";
    }
    function cerrarMenu() {
        menu.classList.remove("abierto"); fondo.classList.remove("mostrar");
        menu.setAttribute("aria-hidden", "true"); btnAbrir.setAttribute("aria-expanded", "false");
        document.body.style.overflow = "";
    }

    btnAbrir.addEventListener("click", abrirMenu);
    document.getElementById("btnCerrarMenu").addEventListener("click", cerrarMenu);
    fondo.addEventListener("click", cerrarMenu);
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") cerrarMenu(); });

    // PDF: abre la ventana de imprimir (ahí eliges "Guardar como PDF")
    document.getElementById("btnPdf").addEventListener("click", function () { window.print(); });
})();
</script>

</body>
</html>