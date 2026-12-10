<?php
/* ==========================================================
   SIPV — BOTIQUINES DE PLANTA BAJA
   ========================================================== */

require_once __DIR__ . '/../../../clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ==========================================================
   CONFIGURACIÓN
   ========================================================== */

const DIAS_REVISION = 14;
const DIAS_AVISO_REVISION = 3;
const DIAS_AVISO_CADUCIDAD = 30;

const ESTADOS_MEDICAMENTO = [
    'Vigente',
    'Próximo a caducar',
    'Caducado'
];

$puedeEditar = true;

if (empty($_SESSION['csrf_botiquines'])) {
    $_SESSION['csrf_botiquines'] = bin2hex(random_bytes(16));
}

$csrf = $_SESSION['csrf_botiquines'];

/* ==========================================================
   FUNCIONES
   ========================================================== */

function formatoFecha($fecha)
{
    if (empty($fecha)) {
        return 'Sin registrar';
    }

    $fechaObj = DateTime::createFromFormat('Y-m-d', $fecha);

    return $fechaObj
        ? $fechaObj->format('d/m/Y')
        : $fecha;
}

function diasHasta($fecha)
{
    if (empty($fecha)) {
        return null;
    }

    try {
        $hoy = new DateTime('today');
        $otra = new DateTime($fecha);

        return (int) $hoy->diff($otra)->format('%r%a');
    } catch (Exception $e) {
        return null;
    }
}

function fechaValida($fecha)
{
    if (!is_string($fecha) || $fecha === '') {
        return false;
    }

    $d = DateTime::createFromFormat('!Y-m-d', $fecha);

    // Verificar que la fecha sea válida y esté escrita como YYYY-MM-DD.
    if (!$d || $d->format('Y-m-d') !== $fecha) {
        return false;
    }

    // Permitir fechas únicamente desde 2026 hasta el 31/12/2030.
    $fechaMinima = new DateTime('2026-01-01');
    $fechaMaxima = new DateTime('2030-12-31');

    return $d >= $fechaMinima && $d <= $fechaMaxima;
}

function redirigirDetalle($idBotiquin, $mensaje)
{
    $ruta = strtok($_SERVER['REQUEST_URI'], '?');

    header(
        'Location: ' . $ruta . '?' .
        http_build_query([
            'botiquin' => (int) $idBotiquin,
            'msg' => $mensaje
        ])
    );

    exit;
}

function redirigirLista($mensaje)
{
    $ruta = strtok($_SERVER['REQUEST_URI'], '?');

    header('Location: ' . $ruta . '?' . http_build_query(['msg' => $mensaje]));

    exit;
}

/* ==========================================================
   PROCESAR FORMULARIOS
   ========================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idBot = (int) ($_POST['id_botiquin'] ?? 0);
    $accion = $_POST['accion'] ?? '';

    if (
        !$puedeEditar ||
        !hash_equals($csrf, $_POST['csrf'] ?? '')
    ) {
        redirigirDetalle($idBot, 'error');
    }

    // Verificar que el botiquín exista y pertenezca a Planta Baja.
    $verifica = pg_query_params(
        $conexion,
        "SELECT 1
         FROM public.tb_botiquines b
         JOIN public.tb_areas a ON a.id_area = b.id_area
         WHERE b.id_botiquin = $1
           AND a.nivel = 'Planta Baja'",
        [$idBot]
    );

    if (!$verifica || pg_num_rows($verifica) === 0) {
        redirigirDetalle($idBot, 'error');
    }

    /* AGREGAR / EDITAR MEDICAMENTO */

    if ($accion === 'guardar_medicamento') {

        $idMed = (int) ($_POST['id_medicamento'] ?? 0);
        $nombre = trim($_POST['nombre_medicamento'] ?? '');
        $presentacion = trim($_POST['presentacion'] ?? '');
        $cantidad = $_POST['cantidad'] ?? '';
        $minima = $_POST['cantidad_minima'] ?? '';
        $caducidad = trim($_POST['fecha_caducidad'] ?? '');
        $estado = $_POST['estado'] ?? '';

        if (
            $nombre === '' ||
            !ctype_digit((string) $cantidad) ||
            !ctype_digit((string) $minima) ||
            !fechaValida($caducidad) ||
            !in_array($estado, ESTADOS_MEDICAMENTO, true)
        ) {
            redirigirDetalle($idBot, 'invalido');
        }

        $presentacion = $presentacion === ''
            ? null
            : $presentacion;

        if ($idMed > 0) {

            $resultado = pg_query_params(
                $conexion,
                "UPDATE public.tb_medicamentos
                 SET nombre_medicamento = $1,
                     presentacion = $2,
                     cantidad = $3,
                     cantidad_minima = $4,
                     fecha_caducidad = $5,
                     estado = $6
                 WHERE id_medicamento = $7
                   AND id_botiquin = $8",
                [
                    $nombre,
                    $presentacion,
                    (int) $cantidad,
                    (int) $minima,
                    $caducidad,
                    $estado,
                    $idMed,
                    $idBot
                ]
            );

            redirigirDetalle($idBot, $resultado ? 'editado' : 'error');

        } else {

            $resultado = pg_query_params(
                $conexion,
                "INSERT INTO public.tb_medicamentos
                    (id_botiquin, nombre_medicamento, presentacion,
                     cantidad, cantidad_minima, fecha_caducidad, estado)
                 VALUES ($1, $2, $3, $4, $5, $6, $7)",
                [
                    $idBot,
                    $nombre,
                    $presentacion,
                    (int) $cantidad,
                    (int) $minima,
                    $caducidad,
                    $estado
                ]
            );

            redirigirDetalle($idBot, $resultado ? 'agregado' : 'error');
        }
    }

    /* ELIMINAR MEDICAMENTO */

    if ($accion === 'eliminar_medicamento') {

        $idMed = (int) ($_POST['id_medicamento'] ?? 0);

        $resultado = pg_query_params(
            $conexion,
            "DELETE FROM public.tb_medicamentos
             WHERE id_medicamento = $1
               AND id_botiquin = $2",
            [$idMed, $idBot]
        );

        redirigirDetalle($idBot, $resultado ? 'eliminado' : 'error');
    }

    /* ELIMINAR BOTIQUÍN (junto con sus medicamentos) */

    if ($accion === 'eliminar_botiquin') {

        pg_query($conexion, 'BEGIN');

        $okMeds = pg_query_params(
            $conexion,
            "DELETE FROM public.tb_medicamentos
             WHERE id_botiquin = $1",
            [$idBot]
        );

        $okBot = pg_query_params(
            $conexion,
            "DELETE FROM public.tb_botiquines
             WHERE id_botiquin = $1",
            [$idBot]
        );

        if ($okMeds && $okBot) {
            pg_query($conexion, 'COMMIT');
            redirigirLista('botiquin_eliminado');
        }

        pg_query($conexion, 'ROLLBACK');
        redirigirLista('error');
    }

    /* REGISTRAR REVISIÓN */

    if ($accion === 'aceptar_revision') {

        $resultado = pg_query_params(
            $conexion,
            "UPDATE public.tb_botiquines
             SET fecha_ultima_revision = CURRENT_DATE,
                 fecha_proxima_revision = CURRENT_DATE + $1::integer
             WHERE id_botiquin = $2",
            [DIAS_REVISION, $idBot]
        );

        redirigirDetalle($idBot, $resultado ? 'revisado' : 'error');
    }

    redirigirDetalle($idBot, 'error');
}

/* ==========================================================
   MODO DETALLE DEL BOTIQUÍN
   ========================================================== */

$modoDetalle = isset($_GET['botiquin'])
    && ctype_digit((string) $_GET['botiquin'])
    && (int) $_GET['botiquin'] > 0;

$botiquinDetalle = null;
$medicamentos = [];
$medCaducados = [];
$medPorCaducar = [];

if ($modoDetalle) {

    $idBotiquin = (int) $_GET['botiquin'];

    $sqlDetalle = "
        SELECT
            b.id_botiquin,
            b.id_area,
            b.tipo_botiquin,
            b.estado_fisico,
            b.capacidad,
            b.fecha_instalacion,
            b.fecha_ultima_revision,
            b.fecha_proxima_revision,
            b.evidencia_foto,
            b.observaciones,
            a.nombre_area,
            a.nivel
        FROM public.tb_botiquines b
        JOIN public.tb_areas a ON a.id_area = b.id_area
        WHERE b.id_botiquin = $1
          AND a.nivel = 'Planta Baja'
        LIMIT 1
    ";

    $consulta = pg_query_params(
        $conexion,
        $sqlDetalle,
        [$idBotiquin]
    );

    if ($consulta) {
        $botiquinDetalle = pg_fetch_assoc($consulta);
    }

    if ($botiquinDetalle) {

        $consultaMedicamentos = pg_query_params(
            $conexion,
            "SELECT
                id_medicamento,
                nombre_medicamento,
                presentacion,
                cantidad,
                cantidad_minima,
                fecha_caducidad,
                estado,
                evidencia_foto
             FROM public.tb_medicamentos
             WHERE id_botiquin = $1
             ORDER BY nombre_medicamento ASC",
            [$idBotiquin]
        );

        if ($consultaMedicamentos) {

            while ($med = pg_fetch_assoc($consultaMedicamentos)) {

                $dias = diasHasta($med['fecha_caducidad']);
                $med['dias_caducidad'] = $dias;

                if ($dias !== null && $dias < 0) {
                    $medCaducados[] = $med;
                } elseif (
                    $dias !== null &&
                    $dias <= DIAS_AVISO_CADUCIDAD
                ) {
                    $medPorCaducar[] = $med;
                }

                $medicamentos[] = $med;
            }
        }
    }
}

/* ==========================================================
   CONTEOS DE BOTIQUINES DE PLANTA BAJA
   ========================================================== */

$sqlConteos = "
    SELECT
        COUNT(*) AS total,

        COUNT(*) FILTER (
            WHERE fecha_proxima_revision IS NOT NULL
              AND fecha_proxima_revision >= CURRENT_DATE
              AND fecha_proxima_revision <=
                  CURRENT_DATE + " . DIAS_AVISO_REVISION . "
        ) AS por_vencer,

        COUNT(*) FILTER (
            WHERE fecha_proxima_revision < CURRENT_DATE
        ) AS vencidos,

        COUNT(*) FILTER (
            WHERE fecha_proxima_revision >
                  CURRENT_DATE + " . DIAS_AVISO_REVISION . "
        ) AS al_corriente,

        COUNT(*) FILTER (
            WHERE fecha_proxima_revision IS NULL
        ) AS sin_fecha

    FROM public.tb_botiquines b
    JOIN public.tb_areas a ON a.id_area = b.id_area
    WHERE a.nivel = 'Planta Baja'
";

$resultadoConteos = pg_query($conexion, $sqlConteos);

$total = 0;
$alCorriente = 0;
$porVencer = 0;
$vencidos = 0;
$sinFecha = 0;

if ($resultadoConteos) {
    $conteos = pg_fetch_assoc($resultadoConteos);

    $total = (int) $conteos['total'];
    $alCorriente = (int) $conteos['al_corriente'];
    $porVencer = (int) $conteos['por_vencer'];
    $vencidos = (int) $conteos['vencidos'];
    $sinFecha = (int) $conteos['sin_fecha'];
}

/* ==========================================================
   PORCENTAJE DE CUMPLIMIENTO
   ========================================================== */

$cumplimiento = $total > 0
    ? round(($alCorriente / $total) * 100)
    : 0;

/* ==========================================================
   ALERTAS DE MEDICAMENTOS POR BOTIQUÍN
   ========================================================== */

$sqlAlertas = "
    SELECT
        b.id_botiquin,

        COUNT(m.id_medicamento) FILTER (
            WHERE m.fecha_caducidad < CURRENT_DATE
        ) AS caducados,

        COUNT(m.id_medicamento) FILTER (
            WHERE m.fecha_caducidad >= CURRENT_DATE
              AND m.fecha_caducidad <=
                  CURRENT_DATE + " . DIAS_AVISO_CADUCIDAD . "
        ) AS por_caducar

    FROM public.tb_botiquines b
    JOIN public.tb_areas a ON a.id_area = b.id_area
    LEFT JOIN public.tb_medicamentos m
        ON m.id_botiquin = b.id_botiquin
    WHERE a.nivel = 'Planta Baja'
    GROUP BY b.id_botiquin
";

$alertasPorBotiquin = [];
$totalCaducados = 0;
$totalPorCaducar = 0;

$resultadoAlertas = pg_query($conexion, $sqlAlertas);

if ($resultadoAlertas) {
    while ($fila = pg_fetch_assoc($resultadoAlertas)) {

        $id = (int) $fila['id_botiquin'];
        $cad = (int) $fila['caducados'];
        $porCad = (int) $fila['por_caducar'];

        $alertasPorBotiquin[$id] = [
            'caducados' => $cad,
            'por_caducar' => $porCad
        ];

        $totalCaducados += $cad;
        $totalPorCaducar += $porCad;
    }
}

/* ==========================================================
   LISTA DE BOTIQUINES DE PLANTA BAJA
   ========================================================== */

$sqlBotiquines = "
    SELECT
        b.id_botiquin AS identificador,
        b.fecha_ultima_revision,
        b.fecha_proxima_revision,
        b.estado_fisico,
        b.tipo_botiquin,
        a.nombre_area
    FROM public.tb_botiquines b
    JOIN public.tb_areas a ON a.id_area = b.id_area
    WHERE a.nivel = 'Planta Baja'
    ORDER BY b.id_botiquin ASC
";

$resultadoBotiquines = pg_query($conexion, $sqlBotiquines);

/* ==========================================================
   MENSAJES
   ========================================================== */

$mensajes = [
    'agregado' => ['success', 'Medicamento agregado correctamente.'],
    'editado' => ['success', 'Medicamento actualizado correctamente.'],
    'eliminado' => ['success', 'Medicamento eliminado correctamente.'],
    'revisado' => [
        'success',
        'Revisión registrada. La próxima revisión quedó a ' .
        DIAS_REVISION . ' días.'
    ],
    'botiquin_eliminado' => ['success', 'Botiquín eliminado correctamente.'],
    'invalido' => [
        'warning',
        'Datos incompletos o no válidos. Revisa el formulario.'
    ],
    'error' => ['danger', 'No se pudo realizar la acción.']
];

$mensajeActual = $mensajes[$_GET['msg'] ?? ''] ?? null;

$rutaActual = strtok($_SERVER['REQUEST_URI'], '?');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Botiquines - Planta Baja | SIPV</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <style>

        /* ==========================================================
           FONDO BLANCO · BARRA NEGRA · LETRAS NEGRAS
           Rojo Audi #bb0a21 como color de acento
           (mismo diseño que extintores)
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
                    <i class="bi bi-list"></i>
                </button>

                <div class="border-start ps-3">

                    <h6 class="mb-0 titulo-audi">
                        Planta Baja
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

            <a href="../../areas.php/plantaBaja.php" class="menu-link">
                <i class="bi bi-arrow-left"></i>
                Volver a Planta Baja
            </a>

            <a href="<?php echo htmlspecialchars($rutaActual); ?>" class="menu-link activo">
                <i class="bi bi-bandaid"></i>
                Botiquines de Planta Baja
            </a>

            <div class="menu-titulo mt-4">Módulos</div>

            <a href="../../../alertas/alertas.php" class="menu-link">
                <i class="bi bi-bell"></i>
                Centro de alertas
            </a>

            <a href="../../../calendario/index.html" class="menu-link">
                <i class="bi bi-calendar3"></i>
                Calendario
            </a>

            <a href="../../../documentos/documentos.php" class="menu-link">
                <i class="bi bi-file-earmark-text"></i>
                Documentos
            </a>

        </div>

    </div>


<div class="container-fluid contenedor-metricas">

<?php if ($mensajeActual): ?>
    <div class="alert alert-<?php echo $mensajeActual[0]; ?> alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($mensajeActual[1]); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endif; ?>


<?php if ($modoDetalle): ?>

    <?php if ($botiquinDetalle): ?>

        <?php
        $codigoBotiquin = 'BOT-' .
            str_pad($botiquinDetalle['id_botiquin'], 3, '0', STR_PAD_LEFT);

        $diasRevision = diasHasta(
            $botiquinDetalle['fecha_proxima_revision']
        );
        ?>

        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="botiquin-titulo mb-1">
                    <i class="bi bi-bandaid"></i>
                    Botiquín <?php echo htmlspecialchars($codigoBotiquin); ?>
                </h2>
                <p class="text-muted mb-0">Información del botiquín de Planta Baja</p>
            </div>

        </div>

        <?php if ($diasRevision !== null && $diasRevision < 0): ?>
            <div class="alert alert-danger">
                <strong>Revisión vencida.</strong>
                Hace <?php echo abs($diasRevision); ?> día(s).
                Revisa el botiquín y pulsa «Aceptar revisión».
            </div>
        <?php elseif ($diasRevision !== null && $diasRevision <= DIAS_AVISO_REVISION): ?>
            <div class="alert alert-warning">
                La próxima revisión es en <?php echo $diasRevision; ?> día(s).
            </div>
        <?php elseif ($diasRevision === null): ?>
            <div class="alert alert-secondary">
                Este botiquín no tiene fecha de revisión registrada.
            </div>
        <?php endif; ?>

        <?php if (count($medCaducados) > 0): ?>
            <div class="alert alert-danger">
                <h5><?php echo count($medCaducados); ?> medicamento(s) caducado(s)</h5>
                <ul class="mb-0">
                    <?php foreach ($medCaducados as $med): ?>
                        <li>
                            <strong><?php echo htmlspecialchars($med['nombre_medicamento']); ?></strong>
                            — caducó el <?php echo formatoFecha($med['fecha_caducidad']); ?>.
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (count($medPorCaducar) > 0): ?>
            <div class="alert alert-warning">
                <h5><?php echo count($medPorCaducar); ?> medicamento(s) por caducar</h5>
                <ul class="mb-0">
                    <?php foreach ($medPorCaducar as $med): ?>
                        <li>
                            <strong><?php echo htmlspecialchars($med['nombre_medicamento']); ?></strong>
                            — caduca el <?php echo formatoFecha($med['fecha_caducidad']); ?>.
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>


        <div class="row g-4">

            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header bg-white">
                        <i class="bi bi-info-circle"></i>
                        Información del botiquín
                    </div>

                    <div class="card-body">
                        <div class="row g-3">

                            <div class="col-md-6">
                                <strong>Identificador:</strong>
                                <div><?php echo htmlspecialchars($codigoBotiquin); ?></div>
                            </div>

                            <div class="col-md-6">
                                <strong>Área:</strong>
                                <div><?php echo htmlspecialchars($botiquinDetalle['nombre_area'] ?? 'Sin registrar'); ?></div>
                            </div>

                            <div class="col-md-6">
                                <strong>Nivel:</strong>
                                <div><?php echo htmlspecialchars($botiquinDetalle['nivel'] ?? 'Planta Baja'); ?></div>
                            </div>

                            <div class="col-md-6">
                                <strong>Tipo de botiquín:</strong>
                                <div><?php echo htmlspecialchars($botiquinDetalle['tipo_botiquin'] ?? 'Sin registrar'); ?></div>
                            </div>

                            <div class="col-md-6">
                                <strong>Estado físico:</strong>
                                <div><?php echo htmlspecialchars($botiquinDetalle['estado_fisico'] ?? 'Sin registrar'); ?></div>
                            </div>

                            <div class="col-md-6">
                                <strong>Capacidad:</strong>
                                <div><?php echo htmlspecialchars($botiquinDetalle['capacidad'] ?? 'Sin registrar'); ?></div>
                            </div>

                            <div class="col-md-6">
                                <strong>Fecha de última revisión:</strong>
                                <div><?php echo formatoFecha($botiquinDetalle['fecha_ultima_revision']); ?></div>
                            </div>

                            <div class="col-md-6">
                                <strong>Próxima revisión:</strong>
                                <div><?php echo formatoFecha($botiquinDetalle['fecha_proxima_revision']); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


        </div>


        <div class="card shadow-sm mt-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span>
                    <i class="bi bi-capsule"></i>
                    Medicamentos del botiquín
                </span>

                <?php if ($puedeEditar): ?>
                    <button type="button"
                            class="btn btn-primary btn-sm"
                            onclick="abrirModalMedicamento()">
                        <i class="bi bi-plus-circle"></i>
                        Agregar medicamento
                    </button>
                <?php endif; ?>
            </div>

            <div class="card-body">

                <?php if (count($medicamentos) > 0): ?>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Medicamento</th>
                                    <th>Presentación</th>
                                    <th>Cantidad</th>
                                    <th>Cantidad mínima</th>
                                    <th>Fecha de caducidad</th>
                                    <th>Estado</th>
                                    <?php if ($puedeEditar): ?>
                                        <th class="text-center">Acciones</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>

                            <tbody>
                            <?php foreach ($medicamentos as $med): ?>

                                <?php
                                $estado = trim($med['estado'] ?? '');
                                $dias = $med['dias_caducidad'];

                                $claseEstado = '';

                                if ($estado === 'Vigente') {
                                    $claseEstado = 'medicamento-vigente';
                                } elseif ($estado === 'Próximo a caducar') {
                                    $claseEstado = 'medicamento-proximo';
                                } elseif ($estado === 'Caducado') {
                                    $claseEstado = 'medicamento-caducado';
                                }

                                $claseFila = '';

                                if ($dias !== null && $dias < 0) {
                                    $claseFila = 'fila-caducada';
                                } elseif ($dias !== null && $dias <= DIAS_AVISO_CADUCIDAD) {
                                    $claseFila = 'fila-por-caducar';
                                }
                                ?>

                                <tr class="<?php echo $claseFila; ?>">
                                    <td><?php echo htmlspecialchars($med['nombre_medicamento']); ?></td>

                                    <td><?php echo htmlspecialchars($med['presentacion'] ?? 'Sin registrar'); ?></td>

                                    <td><?php echo (int) $med['cantidad']; ?></td>

                                    <td><?php echo (int) $med['cantidad_minima']; ?></td>

                                    <td>
                                        <?php echo formatoFecha($med['fecha_caducidad']); ?>

                                        <?php if ($dias !== null && $dias < 0): ?>
                                            <br>
                                            <small class="text-danger fw-semibold">
                                                Caducó hace <?php echo abs($dias); ?> día(s)
                                            </small>
                                        <?php elseif ($dias !== null && $dias <= DIAS_AVISO_CADUCIDAD): ?>
                                            <br>
                                            <small class="text-warning-emphasis fw-semibold">
                                                Caduca en <?php echo $dias; ?> día(s)
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="badge badge-estado <?php echo $claseEstado; ?>">
                                            <?php echo htmlspecialchars($estado); ?>
                                        </span>
                                    </td>

                                    <?php if ($puedeEditar): ?>
                                        <td class="text-center text-nowrap">

                                            <button
                                                type="button"
                                                class="btn btn-outline-primary btn-sm"
                                                title="Editar"
                                                data-id="<?php echo (int) $med['id_medicamento']; ?>"
                                                data-nombre="<?php echo htmlspecialchars($med['nombre_medicamento'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-presentacion="<?php echo htmlspecialchars($med['presentacion'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                data-cantidad="<?php echo (int) $med['cantidad']; ?>"
                                                data-minima="<?php echo (int) $med['cantidad_minima']; ?>"
                                                data-caducidad="<?php echo htmlspecialchars($med['fecha_caducidad'] ?? ''); ?>"
                                                data-estado="<?php echo htmlspecialchars($estado, ENT_QUOTES, 'UTF-8'); ?>"
                                                onclick="abrirModalMedicamento(this)">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>

                                            <button
                                                type="button"
                                                class="btn btn-outline-danger btn-sm"
                                                title="Eliminar"
                                                data-id="<?php echo (int) $med['id_medicamento']; ?>"
                                                data-nombre="<?php echo htmlspecialchars($med['nombre_medicamento'], ENT_QUOTES, 'UTF-8'); ?>"
                                                onclick="abrirModalEliminar(this)">
                                                <i class="bi bi-trash"></i>
                                            </button>

                                        </td>
                                    <?php endif; ?>
                                </tr>

                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php else: ?>

                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle"></i>
                        Este botiquín todavía no tiene medicamentos registrados.
                    </div>

                <?php endif; ?>

            </div>
        </div>


        

        <!-- ======================================================
             BOTONES AL FINAL DE LOS DETALLES DEL BOTIQUÍN
             ====================================================== -->
        <div class="d-flex justify-content-end align-items-center gap-2 flex-wrap mt-4 mb-4">

            <?php if ($puedeEditar): ?>
                <form method="post"
                      class="m-0"
                      onsubmit="return confirmarRevision(<?php echo count($medCaducados); ?>);">

                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                    <input type="hidden" name="accion" value="aceptar_revision">
                    <input type="hidden" name="id_botiquin" value="<?php echo (int) $botiquinDetalle['id_botiquin']; ?>">

                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check2-circle"></i>
                        Aceptar revisión
                    </button>
                </form>
            <?php endif; ?>

            <a href="<?php echo htmlspecialchars($rutaActual); ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i>
                Regresar
            </a>

        </div>

        <?php if ($puedeEditar): ?>

        <!-- MODAL AGREGAR / EDITAR MEDICAMENTO -->

        <div class="modal fade" id="modalMedicamento" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">

                <form method="post" class="modal-content">

                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                    <input type="hidden" name="accion" value="guardar_medicamento">
                    <input type="hidden" name="id_botiquin"
                           value="<?php echo (int) $botiquinDetalle['id_botiquin']; ?>">
                    <input type="hidden" name="id_medicamento" id="medId" value="0">

                    <div class="modal-header">
                        <h5 class="modal-title" id="medTitulo">Agregar medicamento</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row g-3">

                            <div class="col-12">
                                <label class="form-label" for="medNombre">Medicamento</label>
                                <input type="text" class="form-control"
                                       name="nombre_medicamento" id="medNombre"
                                       maxlength="150" required>
                            </div>

                            <div class="col-12">
                                <label class="form-label" for="medPresentacion">Presentación</label>
                                <input type="text" class="form-control"
                                       name="presentacion" id="medPresentacion"
                                       maxlength="150" placeholder="Ej. Tabletas 500 mg">
                            </div>

                            <div class="col-6">
                                <label class="form-label" for="medCantidad">Cantidad</label>
                                <input type="number" class="form-control"
                                       name="cantidad" id="medCantidad"
                                       min="0" step="1" required>
                            </div>

                            <div class="col-6">
                                <label class="form-label" for="medMinima">Cantidad mínima</label>
                                <input type="number" class="form-control"
                                       name="cantidad_minima" id="medMinima"
                                       min="0" step="1" required>
                            </div>

                            <div class="col-6">
                                <label class="form-label" for="medCaducidad">Fecha de caducidad</label>
                                <input type="date" class="form-control"
                                       name="fecha_caducidad" id="medCaducidad"
                                       min="2026-01-01" max="2030-12-31" required>
                                <small class="form-text text-muted">
                                    Selecciona una fecha entre 2026 y 2030.
                                </small>
                            </div>

                            <div class="col-6">
                                <label class="form-label" for="medEstado">Estado</label>
                                <select class="form-select" name="estado" id="medEstado" required>
                                    <?php foreach (ESTADOS_MEDICAMENTO as $opcion): ?>
                                        <option value="<?php echo htmlspecialchars($opcion); ?>">
                                            <?php echo htmlspecialchars($opcion); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Cancelar
                        </button>
                        <button type="submit" class="btn btn-primary">Guardar</button>
                    </div>

                </form>
            </div>
        </div>


        <!-- MODAL ELIMINAR MEDICAMENTO -->

        <div class="modal fade" id="modalEliminar" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">

                <form method="post" class="modal-content">

                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                    <input type="hidden" name="accion" value="eliminar_medicamento">
                    <input type="hidden" name="id_botiquin"
                           value="<?php echo (int) $botiquinDetalle['id_botiquin']; ?>">
                    <input type="hidden" name="id_medicamento" id="elimId" value="0">

                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-trash"></i>
                            Eliminar medicamento
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        ¿Seguro que quieres eliminar
                        <strong id="elimNombre"></strong>?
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

        <?php endif; ?>


    <?php else: ?>

        <div class="alert alert-danger">
            <h4><i class="bi bi-exclamation-triangle"></i> Botiquín no encontrado</h4>
            <p>No se encontró el botiquín solicitado o no pertenece a Planta Baja.</p>
            <a href="<?php echo htmlspecialchars($rutaActual); ?>" class="btn btn-secondary">
                Regresar a botiquines
            </a>
        </div>

    <?php endif; ?>


<?php else: ?>

    <!-- =====================================================
        VISTA PRINCIPAL (mismo diseño que extintores)
        ===================================================== -->

    <?php if ($totalCaducados > 0): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle-fill"></i>
            Hay <strong><?php echo $totalCaducados; ?></strong>
            medicamento(s) caducado(s) en los botiquines de Planta Baja.
        </div>
    <?php endif; ?>

    <?php if ($totalPorCaducar > 0): ?>
        <div class="alert alert-warning">
            <i class="bi bi-hourglass-split"></i>
            Hay <strong><?php echo $totalPorCaducar; ?></strong>
            medicamento(s) por caducar en los próximos
            <?php echo DIAS_AVISO_CADUCIDAD; ?> días.
        </div>
    <?php endif; ?>


    <!-- MÉTRICAS -->

    <div class="row g-3 mb-4">

        <!-- CUMPLIMIENTO -->
        <div class="col-lg-3 col-md-6">
            <div class="card p-3 border-start border-success border-4 shadow-sm">
                <small class="text-muted">Cumplimiento</small>
                <h3 class="fw-bold text-success m-0">
                    <?php echo $cumplimiento; ?>%
                </h3>
            </div>
        </div>

        <!-- AL CORRIENTE -->
        <div class="col-lg-3 col-md-6">
            <div class="card p-3 border-start border-success border-4 shadow-sm">
                <small class="text-muted">Al corriente</small>
                <h3 class="fw-bold m-0">
                    <?php echo $alCorriente; ?>
                </h3>
            </div>
        </div>

        <!-- POR VENCER -->
        <div class="col-lg-3 col-md-6">
            <div class="card p-3 border-start border-warning border-4 shadow-sm">
                <small class="text-muted">Por vencer</small>
                <h3 class="fw-bold text-warning m-0">
                    <?php echo $porVencer; ?>
                </h3>
            </div>
        </div>

        <!-- VENCIDOS -->
        <div class="col-lg-3 col-md-6">
            <div class="card p-3 border-start border-danger border-4 shadow-sm">
                <small class="text-muted">Vencidos</small>
                <h3 class="fw-bold text-danger m-0">
                    <?php echo $vencidos; ?>
                </h3>
            </div>
        </div>

    </div>


    <!-- ENCABEZADO ACTIVOS + BOTÓN AGREGAR -->

    <div class="d-flex justify-content-between align-items-center mt-1 pt-3">

        <h5 class="titulo-activos">ACTIVOS</h5>

        <!-- Ajusta la ruta a tu archivo para agregar botiquines -->
        <a
            href="../../agre.botiquines/botiquines.php"
            class="btn btn-primary"
        >
            <i class="bi bi-plus-lg me-1"></i>
            Agregar
        </a>

    </div>


    <!-- TABLA DE BOTIQUINES -->

    <div class="row g-4 mt-1">

        <div class="col-12">

            <div class="card shadow-sm">

                <div class="card-header bg-white">
                    <h5 class="mb-0">
                        <i class="bi bi-list-check me-2 text-primary"></i>
                        Botiquines de Planta Baja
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
                                placeholder="Buscar por folio o área..."
                            >
                        </div>

                        <div class="col-md-4">
                            <select id="filtroEstado" class="form-select">
                                <option value="">Todos los estados</option>
                                <option value="al corriente">Al corriente</option>
                                <option value="por vencer">Por vencer</option>
                                <option value="vencido">Vencido</option>
                                <option value="sin fecha">Sin fecha</option>
                            </select>
                        </div>

                    </div>


                    <!-- TABLA -->
                    <div class="table-responsive">

                        <table class="table table-hover align-middle" id="tablaBotiquines">

                            <thead>
                                <tr>
                                    <th>Folio</th>
                                    <th>Área</th>
                                    <th>Última revisión</th>
                                    <th>Próx. revisión</th>
                                    <th>Estado</th>
                                    <th>Medicamentos</th>
                                    <th class="text-center">Acciones</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php
                            $hayBotiquines = false;

                            if ($resultadoBotiquines):
                                while ($botiquin = pg_fetch_assoc($resultadoBotiquines)):

                                    $hayBotiquines = true;

                                    $numeroBotiquin = (int) $botiquin['identificador'];

                                    $codigo = 'BOT-' .
                                        str_pad($numeroBotiquin, 3, '0', STR_PAD_LEFT);

                                    $diferencia = diasHasta(
                                        $botiquin['fecha_proxima_revision']
                                    );

                                    $estadoRevision = 'Sin fecha';
                                    $claseEstado = 'bg-secondary';

                                    if ($diferencia !== null) {
                                        if ($diferencia < 0) {
                                            $estadoRevision = 'Vencido';
                                            $claseEstado = 'bg-danger';
                                        } elseif ($diferencia <= DIAS_AVISO_REVISION) {
                                            $estadoRevision = 'Por vencer';
                                            $claseEstado = 'bg-warning text-dark';
                                        } else {
                                            $estadoRevision = 'Al corriente';
                                            $claseEstado = 'bg-success';
                                        }
                                    }

                                    $alerta = $alertasPorBotiquin[$numeroBotiquin]
                                        ?? ['caducados' => 0, 'por_caducar' => 0];
                            ?>

                                <tr data-estado="<?php echo strtolower($estadoRevision); ?>">

                                    <!-- FOLIO -->
                                    <td>
                                        <strong><?php echo htmlspecialchars($codigo); ?></strong>
                                    </td>

                                    <!-- ÁREA -->
                                    <td><?php echo htmlspecialchars($botiquin['nombre_area']); ?></td>

                                    <!-- ÚLTIMA REVISIÓN -->
                                    <td><?php echo formatoFecha($botiquin['fecha_ultima_revision']); ?></td>

                                    <!-- PRÓXIMA REVISIÓN -->
                                    <td><?php echo formatoFecha($botiquin['fecha_proxima_revision']); ?></td>

                                    <!-- ESTADO -->
                                    <td>
                                        <span class="badge <?php echo $claseEstado; ?>">
                                            <?php echo htmlspecialchars($estadoRevision); ?>
                                        </span>
                                    </td>

                                    <!-- MEDICAMENTOS -->
                                    <td>
                                        <?php if ($alerta['caducados'] > 0): ?>
                                            <span class="badge bg-danger">
                                                <?php echo $alerta['caducados']; ?> caducado(s)
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($alerta['por_caducar'] > 0): ?>
                                            <span class="badge bg-warning text-dark">
                                                <?php echo $alerta['por_caducar']; ?> por caducar
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($alerta['caducados'] === 0 && $alerta['por_caducar'] === 0): ?>
                                            <span class="text-muted">Sin alertas</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- ACCIONES (VER + QR) -->
                                    <td>

                                        <div class="d-flex gap-1">

                                            <a
                                                class="btn btn-outline-primary btn-sm"
                                                title="Ver botiquín"
                                                href="<?php echo htmlspecialchars($rutaActual); ?>?botiquin=<?php echo $numeroBotiquin; ?>"
                                            >
                                                <i class="bi bi-eye me-1"></i>
                                                Ver
                                            </a>

                                            <button
                                                type="button"
                                                class="btn btn-outline-dark btn-sm"
                                                onclick="mostrarQR(<?php echo $numeroBotiquin; ?>)"
                                            >
                                                <i class="bi bi-qr-code me-1"></i>
                                                QR
                                            </button>

                                            <?php if ($puedeEditar): ?>
                                            <button
                                                type="button"
                                                class="btn btn-outline-danger btn-sm"
                                                title="Eliminar botiquín"
                                                data-id="<?php echo $numeroBotiquin; ?>"
                                                data-nombre="<?php echo htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8'); ?>"
                                                onclick="abrirModalEliminarBotiquin(this)"
                                            >
                                                <i class="bi bi-trash me-1"></i>
                                                Eliminar
                                            </button>
                                            <?php endif; ?>

                                        </div>

                                    </td>

                                </tr>

                            <?php
                                endwhile;
                            endif;
                            ?>

                            <!-- SIN REGISTROS -->
                            <?php if (!$hayBotiquines): ?>

                                <tr data-estado="">
                                    <td colspan="7" class="text-center text-muted">
                                        No hay botiquines registrados en Planta Baja.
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

<?php endif; ?>

</div>


<!-- MODAL DEL QR -->

<div class="modal fade" id="modalQR" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title" id="tituloQR">QR Botiquín</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body text-center">
                <div id="codigoQR" class="qr-container"></div>

                <p class="text-muted mt-3 mb-0">
                    Escanea este código para consultar la información del botiquín.
                </p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Cerrar
                </button>
            </div>

        </div>
    </div>
</div>


<?php if ($puedeEditar): ?>
<!-- MODAL ELIMINAR BOTIQUÍN -->

<div class="modal fade" id="modalEliminarBotiquin" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">

        <form method="post" class="modal-content">

            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
            <input type="hidden" name="accion" value="eliminar_botiquin">
            <input type="hidden" name="id_botiquin" id="elimBotId" value="0">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-trash"></i>
                    Eliminar botiquín
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                ¿Seguro que quieres eliminar el botiquín
                <strong id="elimBotNombre"></strong>?
                También se eliminarán todos sus medicamentos.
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
<?php endif; ?>


<!-- LIBRERÍAS -->

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<script>
/* ==========================================================
   CONFIGURACIÓN DEL SERVIDOR
   ========================================================== */

// Usa la IPv4 actual de la computadora donde está XAMPP
// (córrelo con "ipconfig" en CMD si el router la cambió).
const IP_SERVIDOR = '192.168.1.65';


/* ==========================================================
   GENERAR LA URL DEL BOTIQUÍN
   ========================================================== */

function generarUrlBotiquin(numero) {

    let host = window.location.hostname;

    if (host === 'localhost' || host === '127.0.0.1') {
        host = IP_SERVIDOR;
    }

    const protocolo = window.location.protocol;
    const puerto = window.location.port
        ? ':' + window.location.port
        : '';

    return protocolo + '//' + host + puerto +
           window.location.pathname +
           '?botiquin=' + encodeURIComponent(numero);
}


/* ==========================================================
   CREAR QR (una sola función para el modal y el detalle)
   ========================================================== */

function crearQR(contenedor, url) {

    contenedor.innerHTML = '';

    new QRCode(contenedor, {
        text: url,
        width: 300,
        height: 300,
        colorDark: '#000000',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.L
    });
}


/* ==========================================================
   MOSTRAR QR EN EL MODAL
   ========================================================== */

function mostrarQR(identificador) {

    const numero = parseInt(identificador, 10);

    if (!Number.isInteger(numero) || numero <= 0) {
        alert('El identificador del botiquín no es válido.');
        return;
    }

    if (typeof QRCode === 'undefined') {
        alert('No se pudo cargar la librería QR. Revisa tu conexión a Internet.');
        return;
    }

    const contenedor = document.getElementById('codigoQR');
    const titulo = document.getElementById('tituloQR');

    if (!contenedor || !titulo) {
        alert('No se encontró el espacio para mostrar el código QR.');
        return;
    }

    const url = generarUrlBotiquin(numero);

    // Para depurar: abre F12 > Consola y revisa que la URL lleve tu IP.
    console.log('URL generada por QR:', url);

    titulo.textContent = 'BOT-' + String(numero).padStart(3, '0');

    crearQR(contenedor, url);

    bootstrap.Modal.getOrCreateInstance(
        document.getElementById('modalQR')
    ).show();
}


/* ==========================================================
   AGREGAR / EDITAR MEDICAMENTO
   ========================================================== */

function abrirModalMedicamento(boton) {

    const modalEl = document.getElementById('modalMedicamento');

    if (!modalEl) return;

    const esEdicion = Boolean(boton);

    document.getElementById('medTitulo').textContent =
        esEdicion ? 'Editar medicamento' : 'Agregar medicamento';

    document.getElementById('medId').value =
        esEdicion ? boton.dataset.id : '0';

    document.getElementById('medNombre').value =
        esEdicion ? boton.dataset.nombre : '';

    document.getElementById('medPresentacion').value =
        esEdicion ? boton.dataset.presentacion : '';

    document.getElementById('medCantidad').value =
        esEdicion ? boton.dataset.cantidad : '';

    document.getElementById('medMinima').value =
        esEdicion ? boton.dataset.minima : '';

    document.getElementById('medCaducidad').value =
        esEdicion ? boton.dataset.caducidad : '';

    document.getElementById('medEstado').value =
        esEdicion ? boton.dataset.estado : 'Vigente';

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}


/* ==========================================================
   ELIMINAR MEDICAMENTO
   ========================================================== */

function abrirModalEliminar(boton) {

    const modalEl = document.getElementById('modalEliminar');

    if (!modalEl) return;

    document.getElementById('elimId').value = boton.dataset.id;
    document.getElementById('elimNombre').textContent =
        boton.dataset.nombre;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}


/* ==========================================================
   ELIMINAR BOTIQUÍN
   ========================================================== */

function abrirModalEliminarBotiquin(boton) {

    const modalEl = document.getElementById('modalEliminarBotiquin');

    if (!modalEl) return;

    document.getElementById('elimBotId').value = boton.dataset.id;
    document.getElementById('elimBotNombre').textContent =
        boton.dataset.nombre;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}


/* ==========================================================
   CONFIRMAR REVISIÓN
   ========================================================== */

function confirmarRevision(caducados) {

    let texto =
        '¿Confirmas que ya revisaste este botiquín?\n' +
        'La próxima revisión quedará a 14 días.';

    if (caducados > 0) {
        texto =
            'Todavía hay ' + caducados +
            ' medicamento(s) caducado(s).\n\n' + texto;
    }

    return confirm(texto);
}


/* ==========================================================
   BUSCADOR Y FILTRO
   ========================================================== */

function filtrarBotiquines() {

    const buscador = document.getElementById('buscadorBotiquines');
    const filtroEstado = document.getElementById('filtroEstado');

    if (!buscador || !filtroEstado) return;

    const texto = buscador.value.toLowerCase();
    const filtro = filtroEstado.value.toLowerCase();

    document.querySelectorAll('#tablaBotiquines tbody tr')
        .forEach(function (fila) {

            const contenido = fila.textContent.toLowerCase();
            const estado = fila.dataset.estado || '';

            const coincideTexto = contenido.includes(texto);
            const coincideEstado = filtro === '' || estado === filtro;

            fila.style.display =
                coincideTexto && coincideEstado ? '' : 'none';
        });
}


/* ==========================================================
   INICIALIZAR EVENTOS Y QR DEL DETALLE
   ========================================================== */

document.addEventListener('DOMContentLoaded', function () {

    document.getElementById('buscadorBotiquines')
        ?.addEventListener('input', filtrarBotiquines);

    document.getElementById('filtroEstado')
        ?.addEventListener('change', filtrarBotiquines);

});
</script>

</body>
</html>