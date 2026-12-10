<?php
/* ==========================================================
   SIPV — FICHA DE SEÑALIZACIÓN (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/senalizaciones/ver_senalizacion.php?id=N
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$NIVEL = 'Primer Nivel';
$LISTADO = 'Senalizaciones.php';

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function fecha($f): string
{
    if (empty($f)) {
        return 'Sin registrar';
    }
    $o = DateTime::createFromFormat('Y-m-d', substr((string) $f, 0, 10));
    return $o ? $o->format('d/m/Y') : 'Sin registrar';
}

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$ruta = null;

if ($id > 0) {
    $r = pg_query_params(
        $conexion,
        "SELECT r.*, a.nombre_area AS area,
                (r.fecha_proxima_revision - CURRENT_DATE) AS dias,
                CASE
                    WHEN r.fecha_proxima_revision IS NULL THEN 'Sin fecha'
                    WHEN r.fecha_proxima_revision < CURRENT_DATE THEN 'Vencida'
                    WHEN r.fecha_proxima_revision <= CURRENT_DATE + 30 THEN 'Por vencer'
                    ELSE 'Al corriente'
                END AS estado_calc
         FROM public.tb_senalizaciones r
         JOIN public.tb_areas a ON a.id_area = r.id_area
         WHERE r.id_senalizacion = $1 AND a.nivel = $2",
        [$id, $NIVEL]
    );
    $ruta = ($r && pg_num_rows($r) > 0) ? pg_fetch_assoc($r) : null;
}

$historial = [];
if ($ruta) {
    $rh = pg_query_params(
        $conexion,
        "SELECT fecha_revision, tipo_revision, resultado, responsable_externo, observaciones
         FROM public.tb_revisiones
         WHERE tipo_activo = 'senalizaciones' AND id_activo = $1
         ORDER BY fecha_revision DESC, id_revision DESC",
        [$id]
    );
    $historial = $rh ? (pg_fetch_all($rh) ?: []) : [];
}

$clase = ['Al corriente' => 'e-ok', 'Por vencer' => 'e-pv', 'Vencida' => 'e-ve', 'Sin fecha' => 'e-sv'];
$claseRes = ['aprobado' => 'e-ok', 'con_observaciones' => 'e-pv', 'rechazado' => 'e-ve'];
$textoRes = ['aprobado' => 'Aprobado', 'con_observaciones' => 'Con observaciones', 'rechazado' => 'Rechazado'];
$textoTipo = ['preventiva' => 'Preventiva', 'correctiva' => 'Correctiva', 'recarga' => 'Recarga', 'inspeccion' => 'Inspección'];

$folio = $ruta ? 'SEN-' . str_pad((string) $ruta['id_senalizacion'], 3, '0', STR_PAD_LEFT) : '';
$foto = $ruta['evidencia_foto'] ?? '';
$urlFoto = ($foto && strpos($foto, 'archivos/') === 0) ? '../../../../' . $foto : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Señalización <?= h($folio) ?> | SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --negro: #0b0b0d; --rojo: #bb0a21; }

        body { background: #f7f8fa; color: #111; font-family: "Segoe UI", system-ui, sans-serif; border-top: 10px solid var(--negro); }
        body::before { content: ""; display: block; height: 3px; background: var(--rojo); }

        .cont { max-width: 1100px; margin: 0 auto; padding: 28px 16px 40px; }

        .tarjeta { background: #fff; border: 1.5px solid #111; border-top: 5px solid #111; border-radius: 6px; margin-bottom: 20px; }
        .encabezado { background: #f6f6f6; border-bottom: 1.5px solid #111; padding: 12px 18px; font-weight: 700; }
        .cuerpo { padding: 18px; }

        .cabecera { text-align: center; padding: 22px; }
        .cabecera h2 { font-weight: 400; margin: 0; }
        .cabecera h3 { color: var(--rojo); font-weight: 800; margin: 4px 0 10px; }

        .k { font-weight: 700; }
        .v { margin-bottom: 14px; }

        .b { display: inline-block; padding: 4px 12px; border-radius: 8px; font-weight: 700; font-size: .8rem; }
        .e-ok { background: #e3f6ec; color: #0f6b3a; }
        .e-pv { background: #fff4d6; color: #8a5a00; }
        .e-ve { background: #fde4e7; color: #a3081c; }
        .e-sv { background: #eceef2; color: #4b5563; }

        .aviso { border-radius: 8px; padding: 12px 16px; margin-bottom: 20px; font-weight: 600; }
        .aviso-pv { background: #fff4d6; color: #8a5a00; border: 1px solid #ecd48a; }
        .aviso-ve { background: #fde4e7; color: #a3081c; border: 1px solid #f1b8bf; }

        .foto { max-width: 100%; max-height: 340px; border: 1.5px solid #111; border-radius: 8px; }

        .btn-k { border: 2px solid #111; color: #111; font-weight: 700; border-radius: 8px; background: #fff; padding: 8px 22px; }
        .btn-k:hover { background: #111; color: #fff; }
        table th { font-size: .82rem; text-transform: uppercase; letter-spacing: .4px; }
    </style>
</head>
<body>
<main class="cont">

<?php if (!$ruta): ?>

    <div class="tarjeta"><div class="cuerpo text-center">
        <h4>Señalización no encontrada</h4>
        <p class="text-muted">La señalización no existe o no pertenece a Primer nivel.</p>
        <a class="btn btn-k" href="<?= h($LISTADO) ?>">Regresar</a>
    </div></div>

<?php else: ?>

    <div class="tarjeta cabecera">
        <h2>Señalización</h2>
        <h3><?= h($folio) ?> · <?= h($ruta['tipo_senalizacion']) ?></h3>
        <span class="b <?= h($clase[$ruta['estado_calc']] ?? 'e-sv') ?>"><?= h($ruta['estado_calc']) ?></span>
    </div>

    <?php if ($ruta['estado_calc'] === 'Vencida'): ?>
        <div class="aviso aviso-ve">La revisión de esta señalización está vencida desde hace <?= abs((int) $ruta['dias']) ?> día(s).</div>
    <?php elseif ($ruta['estado_calc'] === 'Por vencer'): ?>
        <div class="aviso aviso-pv">La próxima revisión es en <?= (int) $ruta['dias'] ?> día(s).</div>
    <?php endif; ?>

    <div class="tarjeta">
        <div class="encabezado">Información de la señalización</div>
        <div class="cuerpo"><div class="row">
            <div class="col-md-6 v"><div class="k">Tipo</div><?= h($ruta['tipo_senalizacion']) ?></div>
            <div class="col-md-6 v"><div class="k">Área</div><?= h($ruta['area']) ?></div>
            <div class="col-12 v"><div class="k">Descripción</div><?= nl2br(h($ruta['descripcion'] ?: 'Sin registrar')) ?></div>
            <div class="col-md-6 v"><div class="k">Estado</div><?= h($ruta['estado'] ?: 'Sin registrar') ?></div>
            <div class="col-md-6 v"><div class="k">Fecha de instalación</div><?= fecha($ruta['fecha_instalacion']) ?></div>
            <div class="col-md-6 v"><div class="k">Días restantes</div><?= $ruta['dias'] === null ? '—' : (int) $ruta['dias'] ?></div>
            <div class="col-md-6 v"><div class="k">Última revisión</div><?= fecha($ruta['fecha_ultima_revision']) ?></div>
            <div class="col-md-6 v"><div class="k">Próxima revisión</div><?= fecha($ruta['fecha_proxima_revision']) ?></div>
            <div class="col-12 v"><div class="k">Observaciones</div><?= nl2br(h($ruta['observaciones'] ?: 'Sin observaciones registradas.')) ?></div>
        </div></div>
    </div>

    <?php if ($urlFoto): ?>
    <div class="tarjeta">
        <div class="encabezado">Foto</div>
        <div class="cuerpo"><a href="<?= h($urlFoto) ?>" target="_blank" rel="noopener"><img class="foto" src="<?= h($urlFoto) ?>" alt="Foto de la señalización"></a></div>
    </div>
    <?php endif; ?>

    <div class="tarjeta">
        <div class="encabezado">Historial de revisiones</div>
        <div class="cuerpo table-responsive">
            <table class="table mb-0 align-middle">
                <thead><tr><th>Fecha</th><th>Tipo</th><th>Resultado</th><th>Responsable</th><th>Observaciones</th></tr></thead>
                <tbody>
                <?php if (empty($historial)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">Aún no hay revisiones registradas.</td></tr>
                <?php endif; ?>
                <?php foreach ($historial as $x): ?>
                    <tr>
                        <td><?= fecha($x['fecha_revision']) ?></td>
                        <td><?= h($textoTipo[$x['tipo_revision']] ?? $x['tipo_revision']) ?></td>
                        <td><span class="b <?= h($claseRes[$x['resultado']] ?? 'e-sv') ?>"><?= h($textoRes[$x['resultado']] ?? $x['resultado']) ?></span></td>
                        <td><?= h($x['responsable_externo'] ?: '—') ?></td>
                        <td><?= h($x['observaciones'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="text-center"><a class="btn btn-k" href="<?= h($LISTADO) ?>">Regresar</a></div>

<?php endif; ?>

</main>
</body>
</html>