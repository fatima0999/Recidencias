<?php
/* ==========================================================
   FICHA DE LUZ DE EMERGENCIA
   Se abre con el botón "Ver" de la lista y con el QR (?id=)
   Carpeta: luces/   (funciona igual en Sótano y Planta Baja)
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function fechaCorta($f): string
{
    if (empty($f)) {
        return 'No registrada';
    }
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($f);
    return date('j', $t) . ' ' . $meses[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
}

function valor($v): string
{
    return ($v === null || trim((string) $v) === '') ? 'Sin registrar' : (string) $v;
}

/* Rutas */
$LISTADO = '../lucesDeEmergencia.php';

$ACTUALIZAR = 'actualizar_luz.php';

foreach (glob(__DIR__ . '/*') ?: [] as $f) {
    if (is_file($f) && stripos(basename($f), 'actualizar_') === 0) {
        $ACTUALIZAR = basename($f);
        break;
    }
}

/* ---------- Luz solicitada ---------- */

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: ' . $LISTADO . '?msg=error');
    exit;
}

$res = pg_query_params(
    $conexion,
    "SELECT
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
        a.nombre_area,
        a.nivel
     FROM public.tb_luces_emergencia l
     INNER JOIN public.tb_areas a ON l.id_area = a.id_area
     WHERE l.id_luz = $1",
    [$id]
);

$luz = $res ? pg_fetch_assoc($res) : false;

if (!$luz) {
    header('Location: ' . $LISTADO . '?msg=error');
    exit;
}

/* ---------- Estado ---------- */

$folio = $luz['folio'];
$estado = 'Sin fecha';
$clase = 'sinfecha';
$dias = null;

if (!empty($luz['fecha_proxima_revision'])) {
    $dias = (int) (new DateTime('today'))
        ->diff(new DateTime($luz['fecha_proxima_revision']))
        ->format('%r%a');

    if ($dias < 0) {
        $estado = 'Vencido';
        $clase = 'vencido';
    } elseif ($dias <= 30) {
        $estado = 'Por vencer';
        $clase = 'porvencer';
    } else {
        $estado = 'Al corriente';
        $clase = 'corriente';
    }
}

/* ---------- Historial de revisiones ---------- */

$historial = [];

$rh = @pg_query_params(
    $conexion,
    "SELECT fecha_revision, fecha_proxima_revision, tipo_revision, resultado, observaciones
     FROM public.tb_revisiones
     WHERE tipo_activo = 'luces_emergencia'
       AND id_activo = $1
     ORDER BY fecha_revision DESC, id_revision DESC",
    [$id]
);

if ($rh) {
    while ($f = pg_fetch_assoc($rh)) {
        $historial[] = $f;
    }
}

$textoResultado = [
    'aprobado' => 'Aprobado',
    'con_observaciones' => 'Con observaciones',
    'rechazado' => 'Rechazado',
];
$claseResultado = [
    'aprobado' => 'corriente',
    'con_observaciones' => 'porvencer',
    'rechazado' => 'vencido',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($folio) ?> - Luz de emergencia | SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root {
            --negro: #0b0b0d;
            --rojo: #bb0a21;
        }

        body {
            background: #f8f9fa;
            color: #111111;
            font-family: "Segoe UI", system-ui, sans-serif;
        }

        .franja {
            height: 8px;
            background: var(--negro);
            border-bottom: 3px solid var(--rojo);
            box-sizing: content-box;
        }

        .contenedor {
            max-width: 1290px;
            margin: 30px auto 40px;
            padding: 0 16px;
        }

        .tarjeta {
            background: #fff;
            border: 1.5px solid #111;
            border-top: 5px solid #111;
            border-radius: 6px;
            margin-bottom: 30px;
        }

        .tarjeta-titulo {
            text-align: center;
            padding: 26px 20px 22px;
        }

        .tarjeta-titulo h1 {
            font-size: 2.2rem;
            font-weight: 500;
            margin: 0;
        }

        .tarjeta-titulo .folio {
            font-size: 1.9rem;
            font-weight: 700;
            color: var(--rojo);
            line-height: 1.3;
        }

        .encabezado {
            background: #f6f6f6;
            border-bottom: 1.5px solid #111;
            padding: 14px 20px;
            font-weight: 700;
            font-size: 1.15rem;
        }

        .cuerpo {
            padding: 20px 20px 6px;
        }

        .campo {
            margin-bottom: 22px;
        }

        .campo strong {
            display: block;
            font-size: 1.1rem;
        }

        .campo span {
            display: block;
            font-size: 1.05rem;
        }

        .badge-e {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 8px;
            font-weight: 700;
            font-size: .85rem;
            margin-top: 8px;
        }

        .b-corriente { background: #e3f6ec; color: #0f6b3a; }
        .b-porvencer { background: #fff4d6; color: #8a5a00; }
        .b-vencido   { background: #fde4e7; color: #a3081c; }
        .b-sinfecha  { background: #eceef2; color: #4b5563; }

        .acciones {
            text-align: center;
            padding: 20px;
        }

        .btn-actualizar,
        .btn-regresar {
            border-width: 2px;
            font-weight: 700;
            padding: 8px 20px;
            margin: 0 3px;
        }

        .btn-actualizar {
            --bs-btn-color: var(--rojo);
            --bs-btn-border-color: var(--rojo);
            --bs-btn-hover-bg: var(--rojo);
            --bs-btn-hover-border-color: var(--rojo);
            --bs-btn-hover-color: #fff;
            --bs-btn-active-bg: var(--rojo);
            --bs-btn-active-border-color: var(--rojo);
            --bs-btn-active-color: #fff;
        }

        .btn-regresar {
            --bs-btn-color: #111;
            --bs-btn-border-color: #111;
            --bs-btn-hover-bg: #111;
            --bs-btn-hover-border-color: #111;
            --bs-btn-hover-color: #fff;
            --bs-btn-active-bg: #111;
            --bs-btn-active-border-color: #111;
            --bs-btn-active-color: #fff;
        }

        .item-hist {
            padding: 14px 0;
            border-bottom: 1px solid #e3e6ec;
        }

        .item-hist:last-child { border-bottom: 0; }

        .vacio {
            text-align: center;
            color: #6b7280;
            padding: 14px 0 20px;
        }
    </style>
</head>

<body>

    <div class="franja"></div>

    <div class="contenedor">

        <div class="tarjeta tarjeta-titulo">
            <h1>Luz de emergencia</h1>
            <div class="folio"><?= h($folio) ?></div>
            <span class="badge-e b-<?= h($clase) ?>"><?= h($estado) ?></span>
        </div>

        <?php if ($dias !== null && $dias < 0): ?>
            <div class="alert alert-danger">
                <strong>Revisión vencida.</strong> Hace <?= abs($dias) ?> día(s).
            </div>
        <?php elseif ($dias !== null && $dias <= 30): ?>
            <div class="alert alert-warning">
                La próxima revisión es en <?= $dias ?> día(s).
            </div>
        <?php elseif ($dias === null): ?>
            <div class="alert alert-secondary">
                Esta luz no tiene fecha de próxima revisión registrada.
            </div>
        <?php endif; ?>

        <div class="tarjeta">
            <div class="encabezado">Información de la luz de emergencia</div>

            <div class="cuerpo">
                <div class="row">

                    <div class="col-md-6 campo">
                        <strong>Folio</strong>
                        <span><?= h($folio) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Tipo de iluminación</strong>
                        <span><?= h(valor($luz['tipo_iluminacion'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Marca</strong>
                        <span><?= h(valor($luz['marca'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Modelo</strong>
                        <span><?= h(valor($luz['modelo'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Duración de batería</strong>
                        <span><?= h(valor($luz['duracion_bateria'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Estado físico</strong>
                        <span><?= h(valor($luz['estado_fisico'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Piso</strong>
                        <span><?= h(valor($luz['nivel'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Área</strong>
                        <span><?= h(valor($luz['nombre_area'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Ubicación</strong>
                        <span><?= h(valor($luz['ubicacion_detalle'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Fecha de instalación</strong>
                        <span><?= h(fechaCorta($luz['fecha_instalacion'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Última revisión</strong>
                        <span><?= h(fechaCorta($luz['fecha_ultima_revision'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Próxima revisión</strong>
                        <span><?= h(fechaCorta($luz['fecha_proxima_revision'])) ?></span>
                    </div>

                    <div class="col-12 campo">
                        <strong>Observaciones</strong>
                        <span>
                            <?= !empty($luz['observaciones'])
                                ? nl2br(h($luz['observaciones']))
                                : 'Sin observaciones registradas.' ?>
                        </span>
                    </div>

                </div>
            </div>
        </div>

        <div class="tarjeta">
            <div class="encabezado">Historial de revisiones</div>

            <div class="cuerpo">

            <?php if (empty($historial)): ?>

                <div class="vacio">Esta luz aún no tiene revisiones registradas.</div>

            <?php else: ?>

                <?php foreach ($historial as $r): ?>
                    <?php
                    $res = $r['resultado'] ?? '';
                    $cl = $claseResultado[$res] ?? 'sinfecha';
                    ?>
                    <div class="item-hist">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <strong><?= h(fechaCorta($r['fecha_revision'])) ?></strong>
                            <span class="badge-e b-<?= h($cl) ?>" style="margin-top:0">
                                <?= h($textoResultado[$res] ?? valor($res)) ?>
                            </span>
                        </div>

                        <div class="text-muted small">
                            <?= h(ucfirst((string) ($r['tipo_revision'] ?? ''))) ?>
                            · Próxima: <?= h(fechaCorta($r['fecha_proxima_revision'])) ?>
                        </div>

                        <?php if (!empty($r['observaciones'])): ?>
                            <div class="small mt-1"><?= h($r['observaciones']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

            <?php endif; ?>

            </div>
        </div>

        <div class="tarjeta">
            <div class="acciones">
                <a href="<?= h($ACTUALIZAR) ?>?id=<?= (int) $luz['id_luz'] ?>" class="btn btn-actualizar">
                    Actualizar luz de emergencia
                </a>

                <a href="<?= h($LISTADO) ?>" class="btn btn-regresar">
                    Regresar
                </a>
            </div>
        </div>

    </div>

</body>
</html>