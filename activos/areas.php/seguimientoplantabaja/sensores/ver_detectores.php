<?php
/* ==========================================================
   FICHA DE DETECTOR DE HUMO (PLANTA BAJA)
   Ruta: recidencias/activos/areas.php/seguimientoplantabaja/sensores/ver_detectores.php
   Se abre con el botón "Ver" de la lista y con el QR (?id=)
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$conexion = (new Conexion())->conectar();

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

$LISTADO = '../sensoresdehumo.php';

/* Archivo para actualizar (busca por prefijo, sin importar mayúsculas) */
$ACTUALIZAR = 'actualizar_detector.php';

foreach (glob(__DIR__ . '/*') ?: [] as $f) {
    if (is_file($f) && stripos(basename($f), 'actualizar_') === 0) {
        $ACTUALIZAR = basename($f);
        break;
    }
}

/* ---------- Detector solicitado ---------- */

$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

$d = null;

if ($id > 0 && $conexion) {
    $r = pg_query_params(
        $conexion,
        "SELECT d.*, a.nombre_area, a.nivel
         FROM public.tb_detectores_humo d
         INNER JOIN public.tb_areas a ON a.id_area = d.id_area
         WHERE d.id_detector = $1
           AND a.nivel = 'Planta Baja'
         LIMIT 1",
        [$id]
    );

    if ($r) {
        $d = pg_fetch_assoc($r) ?: null;
    }
}

/* ---------- Estado y folio ---------- */

$folio = '';
$estado = 'Sin fecha';
$clase = 'sinfecha';
$dias = null;
$historial = [];

if ($d) {

    $folio = !empty($d['numero_folio'])
        ? (string) $d['numero_folio']
        : 'DET-' . str_pad((string) $d['id_detector'], 3, '0', STR_PAD_LEFT);

    $prox = $d['fecha_proxima_revision'] ?? null;

    if (!empty($prox)) {
        $dias = (int) (new DateTime('today'))->diff(new DateTime($prox))->format('%r%a');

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

    /* Historial de revisiones (si la tabla existe) */
    $rh = @pg_query_params(
        $conexion,
        "SELECT fecha_revision, fecha_proxima_revision, tipo_revision, resultado, observaciones
         FROM public.tb_revisiones
         WHERE tipo_activo = 'detectores_humo'
           AND id_activo = $1
         ORDER BY fecha_revision DESC, id_revision DESC",
        [$id]
    );

    if ($rh) {
        while ($f = pg_fetch_assoc($rh)) {
            $historial[] = $f;
        }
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
    <title><?= $d ? h($folio) . ' - ' : '' ?>Detector de humo | SIPV</title>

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

    <?php if (!$d): ?>

        <div class="tarjeta">
            <div class="encabezado">Detector no encontrado</div>
            <div class="cuerpo">
                <p>No se encontró el detector solicitado o no pertenece a Planta Baja.</p>
            </div>
            <div class="acciones">
                <a href="<?= h($LISTADO) ?>" class="btn btn-regresar">Regresar</a>
            </div>
        </div>

    <?php else: ?>

        <div class="tarjeta tarjeta-titulo">
            <h1>Detector de humo</h1>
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
                Este detector no tiene fecha de próxima revisión registrada.
            </div>
        <?php endif; ?>

        <div class="tarjeta">
            <div class="encabezado">Información del detector</div>

            <div class="cuerpo">
                <div class="row">

                    <div class="col-md-6 campo">
                        <strong>Folio</strong>
                        <span><?= h($folio) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Tipo de detector</strong>
                        <span><?= h(valor($d['tipo_detector'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Marca</strong>
                        <span><?= h(valor($d['marca'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Modelo</strong>
                        <span><?= h(valor($d['modelo'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Número de serie</strong>
                        <span><?= h(valor($d['numero_serie'] ?? null)) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Estado físico</strong>
                        <span><?= h(valor($d['estado_fisico'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Piso</strong>
                        <span><?= h(valor($d['nivel'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Área</strong>
                        <span><?= h(valor($d['nombre_area'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Fecha de instalación</strong>
                        <span><?= h(fechaCorta($d['fecha_instalacion'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Última revisión</strong>
                        <span><?= h(fechaCorta($d['fecha_ultima_revision'])) ?></span>
                    </div>

                    <div class="col-md-6 campo">
                        <strong>Próxima revisión</strong>
                        <span><?= h(fechaCorta($d['fecha_proxima_revision'])) ?></span>
                    </div>

                    <div class="col-12 campo">
                        <strong>Observaciones</strong>
                        <span>
                            <?= !empty($d['observaciones'])
                                ? nl2br(h($d['observaciones']))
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

                <div class="vacio">Este detector aún no tiene revisiones registradas.</div>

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
                <a href="<?= h($ACTUALIZAR) ?>?id=<?= (int) $d['id_detector'] ?>" class="btn btn-actualizar">
                    Actualizar detector
                </a>

                <a href="<?= h($LISTADO) ?>" class="btn btn-regresar">
                    Regresar
                </a>
            </div>
        </div>

    <?php endif; ?>

    </div>

</body>

</html>