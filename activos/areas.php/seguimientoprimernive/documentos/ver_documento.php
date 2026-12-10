<?php
/* ==========================================================
   SIPV — FICHA DE DOCUMENTO (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/documentos/ver_documento.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$NIVEL = 'Primer Nivel';
$LISTADO = 'documentos.php';
$URL_ARCHIVOS = '../../../../';   // recidencias/ (la ruta guardada empieza con "archivos/")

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

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

$d = null;

if ($id && $id > 0) {
    $r = pg_query_params(
        $conexion,
        "SELECT d.*, t.nombre_tipo, t.categoria, t.periodicidad_revision, t.normativa_aplica,
                (d.fecha_vencimiento - CURRENT_DATE) AS dias,
                CASE
                    WHEN d.fecha_vencimiento IS NULL THEN 'Sin vencimiento'
                    WHEN d.fecha_vencimiento < CURRENT_DATE THEN 'Vencido'
                    WHEN d.fecha_vencimiento <= CURRENT_DATE + COALESCE(t.dias_alerta_previa, 30)
                        THEN 'Por vencer'
                    ELSE 'Al corriente'
                END AS estado_calc
         FROM public.tb_documentos d
         LEFT JOIN public.tb_tipo_documentos t ON t.id_tipo_documento = d.id_tipo_documento
         WHERE d.id_documento = $1
           AND EXISTS (SELECT 1
                       FROM public.tb_areas_documentos ad
                       JOIN public.tb_areas a ON a.id_area = ad.id_area
                       WHERE ad.id_documento = d.id_documento
                         AND a.nivel = $2)",
        [$id, $NIVEL]
    );

    if ($r) {
        $d = pg_fetch_assoc($r) ?: null;
    }
}

$areas = [];
$estado = 'Sin vencimiento';
$clase = 'sinfecha';
$dias = null;

if ($d) {
    $ra = pg_query_params(
        $conexion,
        "SELECT a.nombre_area, a.nivel
         FROM public.tb_areas_documentos ad
         JOIN public.tb_areas a ON a.id_area = ad.id_area
         WHERE ad.id_documento = $1
         ORDER BY a.nivel, a.nombre_area",
        [$id]
    );
    if ($ra) {
        $areas = pg_fetch_all($ra) ?: [];
    }

    $estado = $d['estado_calc'];
    $dias = $d['dias'] === null ? null : (int) $d['dias'];
    $clase = [
        'Al corriente' => 'corriente',
        'Por vencer' => 'porvencer',
        'Vencido' => 'vencido',
    ][$estado] ?? 'sinfecha';
}

/* El archivo solo se enlaza si está dentro de recidencias/archivos/ */
$enlaceArchivo = null;
$esImagen = false;

if ($d && !empty($d['ruta_archivo']) && strpos($d['ruta_archivo'], 'archivos/') === 0
    && strpos($d['ruta_archivo'], '..') === false) {
    $enlaceArchivo = $URL_ARCHIVOS . $d['ruta_archivo'];
    $esImagen = (bool) preg_match('/\.(jpe?g|png)$/i', $d['ruta_archivo']);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $d ? h($d['nombre_documento']) . ' - ' : '' ?>Documento | SIPV</title>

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

        .archivo-box {
            border: 1.5px solid #111; border-radius: 8px; padding: 14px; display: flex;
            align-items: center; gap: 12px; flex-wrap: wrap;
        }
        .chip-area {
            display: inline-block; background: #f1f1f4; border: 1px solid #d9d9de;
            border-radius: 8px; padding: 4px 10px; margin: 0 6px 6px 0; font-weight: 600; font-size: .9rem;
        }
    </style>
</head>

<body>

    <div class="franja"></div>

    <div class="contenedor">

    <?php if (!$d): ?>

        <div class="tarjeta">
            <div class="encabezado">Documento no encontrado</div>
            <div class="cuerpo">
                <p>No se encontró el documento solicitado o no pertenece a Primer nivel.</p>
            </div>
            <div class="acciones">
                <a href="<?= h($LISTADO) ?>" class="btn btn-regresar">Regresar</a>
            </div>
        </div>

    <?php else: ?>

        <div class="tarjeta tarjeta-titulo">
            <h1>Documento</h1>
            <div class="folio"><?= h($d['nombre_documento']) ?></div>
            <span class="badge-e b-<?= h($clase) ?>"><?= h($estado) ?></span>
        </div>

        <?php if ($dias !== null && $dias < 0): ?>
            <div class="alert alert-danger"><strong>Documento vencido.</strong> Hace <?= abs($dias) ?> día(s).</div>
        <?php elseif ($estado === 'Por vencer'): ?>
            <div class="alert alert-warning">Vence en <?= (int) $dias ?> día(s).</div>
        <?php elseif ($dias === null): ?>
            <div class="alert alert-secondary">Este documento no tiene fecha de vencimiento registrada.</div>
        <?php endif; ?>

        <div class="tarjeta">
            <div class="encabezado">Información del documento</div>
            <div class="cuerpo">
                <div class="row">

                    <div class="col-md-6 campo"><strong>Número o folio</strong><span><?= h(valor($d['numero_folio'])) ?></span></div>
                    <div class="col-md-6 campo"><strong>Tipo de documento</strong><span><?= h(valor($d['nombre_tipo'])) ?></span></div>
                    <div class="col-md-6 campo"><strong>Categoría</strong><span><?= h(valor($d['categoria'])) ?></span></div>
                    <div class="col-md-6 campo"><strong>Autoridad emisora</strong><span><?= h(valor($d['autoridad_emisora'])) ?></span></div>
                    <div class="col-md-6 campo"><strong>Fecha de emisión</strong><span><?= h(fechaCorta($d['fecha_emision'])) ?></span></div>
                    <div class="col-md-6 campo"><strong>Fecha de vencimiento</strong><span><?= h(fechaCorta($d['fecha_vencimiento'])) ?></span></div>
                    <div class="col-md-6 campo"><strong>Días restantes</strong><span><?= $dias === null ? 'Sin vencimiento' : (int) $dias ?></span></div>
                    <div class="col-md-6 campo"><strong>Normativa aplicable</strong><span><?= h(valor($d['normativa_aplica'])) ?></span></div>

                    <div class="col-12 campo">
                        <strong>Descripción</strong>
                        <span><?= h(valor($d['descripcion'] ?? null)) ?></span>
                    </div>

                    <div class="col-12 campo">
                        <strong>Áreas relacionadas</strong>
                        <div class="mt-1">
                            <?php foreach ($areas as $a): ?>
                                <span class="chip-area"><?= h($a['nombre_area']) ?> <small class="text-muted">· <?= h($a['nivel']) ?></small></span>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-12 campo">
                        <strong>Observaciones</strong>
                        <span><?= !empty($d['observaciones']) ? nl2br(h($d['observaciones'])) : 'Sin observaciones registradas.' ?></span>
                    </div>

                </div>
            </div>
        </div>

        <div class="tarjeta">
            <div class="encabezado">Archivo</div>
            <div class="cuerpo">
                <?php if ($enlaceArchivo): ?>
                    <div class="archivo-box mb-3">
                        <span><?= h(basename($d['ruta_archivo'])) ?></span>
                        <a class="btn btn-actualizar ms-auto" href="<?= h($enlaceArchivo) ?>" target="_blank" rel="noopener">Abrir archivo</a>
                    </div>
                    <?php if ($esImagen): ?>
                        <img src="<?= h($enlaceArchivo) ?>" alt="Archivo del documento" class="img-fluid mb-3" style="max-height:520px;border:1.5px solid #111;border-radius:6px">
                    <?php endif; ?>
                <?php else: ?>
                    <div class="vacio">Este documento no tiene archivo adjunto.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="tarjeta">
            <div class="acciones">
                <a href="<?= h($LISTADO) ?>" class="btn btn-regresar">Regresar</a>
            </div>
        </div>

    <?php endif; ?>

    </div>

</body>
</html>