<?php
/* ==========================================================
   SIPV — FICHA DE PUNTO DE REUNIÓN (PRIMER NIVEL)
   Ruta: .../seguimientoSotano.php/puntos/ver_punto.php?id=N
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$NIVEL = 'Primer Nivel';
$LISTADO = 'Puntos.php';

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
$punto = null;

if ($id > 0) {
    $r = pg_query_params(
        $conexion,
        "SELECT r.*, a.nombre_area AS area,
                (r.fecha_proxima_revision - CURRENT_DATE) AS dias,
                CASE
                    WHEN r.fecha_proxima_revision IS NULL THEN 'Sin fecha'
                    WHEN r.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
                    WHEN r.fecha_proxima_revision <= CURRENT_DATE + 30 THEN 'Por vencer'
                    ELSE 'Al corriente'
                END AS estado_calc
         FROM public.tb_puntos_reunion r
         JOIN public.tb_areas a ON a.id_area = r.id_area
         WHERE r.id_punto = $1 AND a.nivel = $2",
        [$id, $NIVEL]
    );
    $punto = ($r && pg_num_rows($r) > 0) ? pg_fetch_assoc($r) : null;
}

$historial = [];
if ($punto) {
    $rh = pg_query_params(
        $conexion,
        "SELECT fecha_revision, tipo_revision, resultado, responsable_externo, observaciones
         FROM public.tb_revisiones
         WHERE tipo_activo = 'puntos_reunion' AND id_activo = $1
         ORDER BY fecha_revision DESC, id_revision DESC",
        [$id]
    );
    $historial = $rh ? (pg_fetch_all($rh) ?: []) : [];
}

$clase = ['Al corriente' => 'e-ok', 'Por vencer' => 'e-pv', 'Vencido' => 'e-ve', 'Sin fecha' => 'e-sv'];
$claseRes = ['aprobado' => 'e-ok', 'con_observaciones' => 'e-pv', 'rechazado' => 'e-ve'];
$textoRes = ['aprobado' => 'Aprobado', 'con_observaciones' => 'Con observaciones', 'rechazado' => 'Rechazado'];
$textoTipo = ['preventiva' => 'Preventiva', 'correctiva' => 'Correctiva', 'recarga' => 'Recarga', 'inspeccion' => 'Inspección'];

$folio = $punto ? 'PUN-' . str_pad((string) $punto['id_punto'], 3, '0', STR_PAD_LEFT) : '';
$foto = $punto['evidencia_foto'] ?? '';
$urlFoto = ($foto && strpos($foto, 'archivos/') === 0) ? '../../../../' . $foto : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Punto de reunión <?= h($folio) ?> | SIPV</title>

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

<?php if (!$punto): ?>

    <div class="tarjeta"><div class="cuerpo text-center">
        <h4>Punto de reunión no encontrado</h4>
        <p class="text-muted">El punto de reunión no existe o no pertenece a Primer nivel.</p>
        <a class="btn btn-k" href="<?= h($LISTADO) ?>">Regresar</a>
    </div></div>

<?php else: ?>

    <div class="tarjeta cabecera">
        <h2>Punto de reunión</h2>
        <h3><?= h($folio) ?> · <?= h($punto['nombre_punto']) ?></h3>
        <span class="b <?= h($clase[$punto['estado_calc']] ?? 'e-sv') ?>"><?= h($punto['estado_calc']) ?></span>
    </div>

    <?php if ($punto['estado_calc'] === 'Vencido'): ?>
        <div class="aviso aviso-ve">La revisión de este punto de reunión está vencida desde hace <?= abs((int) $punto['dias']) ?> día(s).</div>
    <?php elseif ($punto['estado_calc'] === 'Por vencer'): ?>
        <div class="aviso aviso-pv">La próxima revisión es en <?= (int) $punto['dias'] ?> día(s).</div>
    <?php endif; ?>

    <div class="tarjeta">
        <div class="encabezado">Información del punto de reunión</div>
        <div class="cuerpo"><div class="row">
            <div class="col-md-6 v"><div class="k">Nombre</div><?= h($punto['nombre_punto']) ?></div>
            <div class="col-md-6 v"><div class="k">Área</div><?= h($punto['area']) ?></div>
            <div class="col-md-6 v"><div class="k">Capacidad</div><?= $punto['capacidad_personas'] === null ? 'Sin registrar' : (int) $punto['capacidad_personas'] . ' personas' ?></div>
            <div class="col-md-6 v"><div class="k">Ubicación (referencia)</div><?= h($punto['ubicacion'] ?: 'Sin registrar') ?></div>
            <div class="col-md-6 v"><div class="k">Estado</div><?= h($punto['estado'] ?: 'Sin registrar') ?></div>
            <div class="col-md-6 v"><div class="k">Señalización</div><?= h($punto['senalizacion'] ?: 'Sin registrar') ?></div>
            <div class="col-md-6 v"><div class="k">Días restantes</div><?= $punto['dias'] === null ? '—' : (int) $punto['dias'] ?></div>
            <div class="col-md-6 v"><div class="k">Última revisión</div><?= fecha($punto['fecha_ultima_revision']) ?></div>
            <div class="col-md-6 v"><div class="k">Próxima revisión</div><?= fecha($punto['fecha_proxima_revision']) ?></div>
            <div class="col-12 v"><div class="k">Observaciones</div><?= nl2br(h($punto['observaciones'] ?: 'Sin observaciones registradas.')) ?></div>
        </div></div>
    </div>

    <?php if ($urlFoto): ?>
    <div class="tarjeta">
        <div class="encabezado">Foto</div>
        <div class="cuerpo"><a href="<?= h($urlFoto) ?>" target="_blank" rel="noopener"><img class="foto" src="<?= h($urlFoto) ?>" alt="Foto del punto de reunión"></a></div>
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