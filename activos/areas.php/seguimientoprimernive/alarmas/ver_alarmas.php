<?php

/* ==========================================================
   FICHA DE ALARMA (se abre con "Ver" de la lista y con el QR)
   Ruta: recidencias/activos/areas.php/seguimientoprimernive/alarmas/ver_alarmas.php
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
$LISTADO    = 'Alarmas.php';
$ACTUALIZAR = 'editar_alarma.php';
$NIVEL      = 'Primer Nivel';


/* ==========================================================
   VALIDAR ID
   ========================================================== */

if (!isset($_GET['id']) || !ctype_digit((string) $_GET['id'])) {
    die('Alarma no válido.');
}

$idAlarma = (int) $_GET['id'];


/* ==========================================================
   CONSULTAR ALARMA
   ========================================================== */

$sql = "
    SELECT h.*, a.nombre_area, a.nivel
    FROM public.tb_alarmas_emergencia h
    JOIN public.tb_areas a ON h.id_area = a.id_area
    WHERE h.id_alarma = $1 AND a.nivel = $2
";

$resultado = pg_query_params($conexion, $sql, [$idAlarma, $NIVEL]);

if ($resultado === false) {
    die('Error al consultar la alarma.');
}

$alarma = pg_fetch_assoc($resultado);
$folioTxt = $alarma ? 'ALM-' . str_pad((string) $alarma['id_alarma'], 3, '0', STR_PAD_LEFT) : '';

if (!$alarma) {
    die('La alarma no existe o no pertenece a Primer nivel.');
}

/* ==========================================================
   ESTADO SEGÚN EL PRÓXIMO MANTENIMIENTO
   ========================================================== */

$dias = null;

if (!empty($alarma['fecha_proxima_revision'])) {
    $hoy = new DateTime('today');
    $prox = new DateTime($alarma['fecha_proxima_revision']);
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
    <title>Alarma <?= h($folioTxt) ?> | SIPV</title>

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
            <h1>Alarma</h1>
            <div class="folio"><?= h($folioTxt) ?></div>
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
                Esta alarma no tiene fecha de próxima revisión registrada.
            </div>
        <?php endif; ?>

        <!-- INFORMACIÓN -->
        <div class="tarjeta">
            <div class="encabezado">Información de la alarma</div>

            <div class="cuerpo">
                <div class="row">
                    <div class="col-md-6 campo">
                        <strong>Folio</strong>
                        <span><?= h($folioTxt) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Tipo de alarma</strong>
                        <span><?= h(valor($alarma['tipo_alarma'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Marca</strong>
                        <span><?= h(valor($alarma['marca'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Modelo</strong>
                        <span><?= h(valor($alarma['modelo'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Estado físico</strong>
                        <span><?= h(valor($alarma['estado_fisico'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Piso</strong>
                        <span><?= h(valor($alarma['nivel'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Área</strong>
                        <span><?= h(valor($alarma['nombre_area'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Fecha de instalación</strong>
                        <span><?= h(fechaCorta($alarma['fecha_instalacion'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Última revisión</strong>
                        <span><?= h(fechaCorta($alarma['fecha_ultima_revision'])) ?></span>
                    </div>
                    <div class="col-md-6 campo">
                        <strong>Próxima revisión</strong>
                        <span><?= h(fechaCorta($alarma['fecha_proxima_revision'])) ?></span>
                    </div>
                    <div class="col-12 campo">
                        <strong>Observaciones</strong>
                        <span><?= nl2br(h(valor($alarma['observaciones']))) ?></span>
                    </div>
                </div>
                <?php if (!empty($alarma['evidencia_foto']) && strpos($alarma['evidencia_foto'], 'archivos/') === 0): ?>
                    <div class="campo">
                        <strong>Foto</strong>
                        <a href="../../../../<?= h($alarma['evidencia_foto']) ?>" target="_blank" rel="noopener">
                            <img src="../../../../<?= h($alarma['evidencia_foto']) ?>" alt="Foto de la alarma" style="max-width:100%;max-height:340px;border:1.5px solid #111;border-radius:8px;">
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            </div>
        </div>

        <!-- BOTONES -->
        <div class="tarjeta">
            <div class="acciones">
                <a href="<?= h($ACTUALIZAR) ?>?id=<?= (int) $idAlarma ?>" class="btn btn-actualizar">
                    Editar alarma
                </a>

                <a href="<?= h($LISTADO) ?>" class="btn btn-regresar">
                    Regresar
                </a>
            </div>
        </div>

    </div>

</body>
</html>