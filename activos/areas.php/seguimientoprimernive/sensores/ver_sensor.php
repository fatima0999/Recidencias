<?php

/* ==========================================================
   FICHA DE SENSOR DE HUMO (se abre con "Ver" de la lista y con el QR)
   Ruta: recidencias/activos/areas.php/seguimientoprimernive/sensores/ver_sensor.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function fechaCorta($f): string
{
    if (empty($f)) {
        return 'No registrada';
    }

    $o = DateTime::createFromFormat('Y-m-d', substr((string) $f, 0, 10));

    return $o ? $o->format('d/m/Y') : (string) $f;
}

function valor($v): string
{
    return ($v === null || trim((string) $v) === '') ? '—' : (string) $v;
}

/* Rutas (por si cambian los nombres de tus archivos) */
$LISTADO    = 'sensoreshumo.php';
$ACTUALIZAR = 'editar_sensor.php';
$NIVEL      = 'Primer Nivel';


/* ==========================================================
   VALIDAR ID
   ========================================================== */

if (!isset($_GET['id']) || !ctype_digit((string) $_GET['id'])) {
    die('Sensor de humo no válido.');
}

$idDet = (int) $_GET['id'];


/* ==========================================================
   CONSULTAR SENSOR DE HUMO
   ========================================================== */

$sql = "
    SELECT h.*, a.nombre_area, a.nivel
    FROM public.tb_detectores_humo h
    JOIN public.tb_areas a ON h.id_area = a.id_area
    WHERE h.id_detector = $1 AND a.nivel = $2
";

$resultado = pg_query_params($conexion, $sql, [$idDet, $NIVEL]);

if ($resultado === false) {
    die('Error al consultar el sensor de humo.');
}

$sensor = pg_fetch_assoc($resultado);

if (!$sensor) {
    die('El sensor de humo no existe o no pertenece a Primer nivel.');
}

$folioSen = 'SEN-' . str_pad((string) $sensor['id_detector'], 3, '0', STR_PAD_LEFT);

/* ==========================================================
   ESTADO SEGÚN EL PRÓXIMO MANTENIMIENTO
   ========================================================== */

$dias = null;

if (!empty($sensor['fecha_proxima_revision'])) {
    $hoy = new DateTime('today');
    $prox = new DateTime($sensor['fecha_proxima_revision']);
    $dias = (int) $hoy->diff($prox)->format('%r%a');
}

if ($dias === null) {
    $estado = 'Sin fecha';
    $clase = 'sinfecha';
} elseif ($dias < 0) {
    $estado = 'Vencido';
    $clase = 'vencido';
} elseif ($dias <= 30) {
    $estado = 'Por vencer';
    $clase = 'porvencer';
} else {
    $estado = 'Al corriente';
    $clase = 'corriente';
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sensor de humo <?= h($folioSen) ?> | SIPV</title>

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
    </style>
</head>

<body>

    <div class="franja"></div>

    <div class="contenedor">

        <!-- ENCABEZADO -->
        <div class="tarjeta tarjeta-titulo">
            <h1>Sensor de humo</h1>
            <div class="folio"><?= h($folioSen) ?></div>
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
                Este sensor de humo no tiene fecha de próxima revisión registrada.
            </div>
        <?php endif; ?>

        <!-- INFORMACIÓN -->
        <div class="tarjeta">
            <div class="encabezado">Información del sensor de humo</div>

            <div class="cuerpo">
                <div class="row">
                    <div class="col-md-6 campo">
                        <strong>Identificador</strong>
                        <span><?= h($folioSen) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Tipo de detector</strong>
                        <span><?= h(valor($sensor['tipo_detector'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Marca</strong>
                        <span><?= h(valor($sensor['marca'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Modelo</strong>
                        <span><?= h(valor($sensor['modelo'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Número de serie</strong>
                        <span><?= h(valor($sensor['numero_serie'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Estado físico</strong>
                        <span><?= h(valor($sensor['estado_fisico'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Piso</strong>
                        <span><?= h(valor($sensor['nivel'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Área</strong>
                        <span><?= h(valor($sensor['nombre_area'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Fecha de instalación</strong>
                        <span><?= h(fechaCorta($sensor['fecha_instalacion'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Última revisión</strong>
                        <span><?= h(fechaCorta($sensor['fecha_ultima_revision'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Próxima revisión</strong>
                        <span><?= h(fechaCorta($sensor['fecha_proxima_revision'])) ?></span>
                    </div>
                    <div class="col-12 campo">
                        <strong>Observaciones</strong>
                        <span><?= nl2br(h(valor($sensor['observaciones']))) ?></span>
                    </div>
                </div>
                <?php if (!empty($sensor['evidencia_foto']) && strpos($sensor['evidencia_foto'], 'archivos/') === 0): ?>
                    <div class="campo">
                        <strong>Foto</strong>
                        <a href="../../../../<?= h($sensor['evidencia_foto']) ?>" target="_blank" rel="noopener">
                            <img src="../../../../<?= h($sensor['evidencia_foto']) ?>" alt="Foto del sensor de humo" style="max-width:100%;max-height:340px;border:1.5px solid #111;border-radius:8px;">
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            </div>
        </div>

        <!-- BOTONES -->
        <div class="tarjeta">
            <div class="acciones">
                <a href="<?= h($ACTUALIZAR) ?>?id=<?= (int) $idDet ?>" class="btn btn-actualizar">
                    Editar sensor de humo
                </a>

                <a href="<?= h($LISTADO) ?>" class="btn btn-regresar">
                    Regresar
                </a>
            </div>
        </div>

    </div>

</body>
</html>