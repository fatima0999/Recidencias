<?php
// =========================================================
// SIPV - Todas las alarmas (solo consulta)
// Ubicación: activos/TODASLAS AREASACTI/ALARMAS.PHP
// =========================================================
session_start();
/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { header('Location: ../../index.php'); exit; }
*/
require_once __DIR__ . '/../../clases/conexion.php';
$cn = (new Conexion())->conectar();

$DIAS_POR_VENCER = 30;   // margen de anticipación para "Por vencer"

// Se lee cada fila con to_jsonb para tomar folio y tipo aunque las columnas
// se llamen distinto (numero_folio / folio, tipo_alarma / tipo).
$sql = "
    SELECT x.id_alarma,
           COALESCE(j->>'numero_folio', j->>'folio', x.id_alarma::text) AS folio,
           COALESCE(j->>'tipo_alarma', j->>'tipo', 'Alarma')              AS tipo,
           x.fecha_proxima_revision,
           a.nombre_area, a.nivel,
           CASE
               WHEN x.fecha_proxima_revision IS NULL THEN 'Sin fecha'
               WHEN x.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
               WHEN x.fecha_proxima_revision <= CURRENT_DATE + $1::int THEN 'Por vencer'
               ELSE 'Al corriente'
           END AS estado_revision
    FROM tb_alarmas_emergencia x
    CROSS JOIN LATERAL to_jsonb(x) AS j
    LEFT JOIN tb_areas a ON a.id_area = NULLIF(j->>'id_area', '')::int
    ORDER BY x.fecha_proxima_revision ASC NULLS LAST, x.id_alarma";
$res = pg_query_params($cn, $sql, [$DIAS_POR_VENCER]);
$alarmas = $res ? (pg_fetch_all($res) ?: []) : [];
$error = $res ? '' : pg_last_error($cn);

// Conteos para las tarjetas
$cuenta = ['Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0, 'Sin fecha' => 0];
foreach ($alarmas as $h) { $cuenta[$h['estado_revision']]++; }

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$fecha = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '—';
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Todas las alarmas</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    :root { --rojo-audi: #bb0a21; }
    body { background: #fff; color: #111; }

    /* Barra superior */
    .sipv-nav { background: #000; height: 76px; border-bottom: 4px solid var(--rojo-audi); }
    .btn-menu { color: #fff; border: 1px solid #444; font-size: 1.5rem; padding: .35rem .9rem; }
    .btn-menu:hover { color: #fff; background: #222; }
    .sipv-logo { color: var(--rojo-audi); font-weight: 900; font-size: 2.2rem; letter-spacing: 3px; }
    .sipv-titulo { color: #fff; font-weight: 800; letter-spacing: 1px; font-size: 1.3rem; }
    .sipv-subtitulo { color: #ddd; font-size: .9rem; }
    .btn-nav { background: transparent; color: #fff; font-weight: 700; border: 1px solid #fff; border-radius: 8px; padding: .45rem 1rem; }
    .btn-nav:hover { background: #fff; color: #000; }

    /* Encabezado de la página */
    .encabezado { border: 1px solid #000; border-left: 6px solid var(--rojo-audi); border-radius: 10px; padding: 1.2rem 1.6rem; }
    .encabezado h2 { font-weight: 900; margin: 0; }
    .encabezado h2 i { color: var(--rojo-audi); margin-right: .6rem; }

    /* Tarjetas de resumen */
    .tarjeta { border: 1px solid #000; border-top: 5px solid #000; border-radius: 12px; padding: 1.1rem 1.2rem; display: flex; align-items: center; gap: 1rem; height: 100%; }
    .tarjeta .icono { width: 48px; height: 48px; border-radius: 10px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; }
    .tarjeta .icono .fa-circle-xmark { color: var(--rojo-audi); }
    .tarjeta span { font-weight: 600; font-size: .9rem; text-transform: uppercase; }
    .tarjeta strong { display: block; font-size: 2rem; font-weight: 900; line-height: 1.1; }

    /* Registro general */
    .registro { border: 1px solid #000; border-top: 5px solid #000; border-radius: 12px; overflow: hidden; }
    .registro-cabecera { background: #f2f3f5; padding: 1.2rem 1.4rem; border-bottom: 1px solid #000; }
    .registro-cabecera h5 { font-weight: 900; text-transform: uppercase; letter-spacing: .5px; margin: 0; }
    .registro-cabecera h5 i { color: var(--rojo-audi); margin-right: .6rem; }
    .registro-cuerpo { padding: 1.6rem 2rem; }
    .form-label { font-weight: 700; }

    .tabla thead th { font-weight: 900; font-size: .85rem; text-transform: uppercase; border-bottom: 2px solid #000; padding: 1rem; }
    .tabla td { padding: 1.1rem 1rem; vertical-align: middle; }
    .tabla .folio { font-weight: 800; }
    .tabla .fa-bell, .tabla .fa-calendar { color: var(--rojo-audi); margin-right: .5rem; }

    .estado { font-weight: 700; padding: .3rem .8rem; border-radius: 6px; border: 1px solid; font-size: .9rem; white-space: nowrap; }
    .estado.corriente { color: #146c43; background: #e8f5ee; border-color: #b7e0c8; }
    .estado.porvencer { color: #8a6100; background: #fff6dd; border-color: #f3dc9b; }
    .estado.vencido   { color: #b02a37; background: #fdeaec; border-color: #f3bcc2; }
    .estado.sinfecha  { color: #555;    background: #f0f0f0; border-color: #d5d5d5; }

    /* Menú lateral (igual que Activos) */
    .menu-sipv { background: #fff; width: 450px; }
    .menu-encabezado { background: #000; color: #fff; height: 95px; padding: 0 1.5rem; border-bottom: 3px solid var(--rojo-audi); }
    .menu-encabezado h4 { font-weight: 700; }
    .menu-sipv .offcanvas-body { padding: 2rem 1.4rem; }
    .menu-sipv .nav-link { color: #0d6efd; font-size: 1.25rem; padding: .6rem 1rem; border-radius: 6px; margin-bottom: .3rem; }
    .menu-sipv .nav-link i { color: #000; margin-right: 1rem; width: 26px; text-align: center; }
    .menu-sipv .nav-link:hover, .menu-sipv .nav-link.activo { background: var(--rojo-audi); color: #fff; }
    .menu-sipv .nav-link:hover i, .menu-sipv .nav-link.activo i { color: #fff; }

    /* PDF */
    @media print {
      .btn-menu, .btn-nav, .filtros, .offcanvas { display: none !important; }
      .sipv-nav, .estado, .tarjeta .icono { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .col-md { flex: 1 0 0; }
    }
  </style>
</head>
<body>

  <!-- ===== Barra superior ===== -->
  <nav class="sipv-nav d-flex align-items-center px-4">
    <button class="btn btn-menu me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral">
      <i class="fas fa-bars"></i>
    </button>
    <span class="sipv-logo me-3">SIPV</span>
    <div class="border-start border-secondary ps-3">
      <div class="sipv-titulo">AUDI CENTER INSURGENTES</div>
      <div class="sipv-subtitulo">Sistema Inteligente de Prevención y Verificación</div>
    </div>
    <div class="ms-auto d-flex gap-2">
      <button type="button" class="btn btn-nav" onclick="window.print()"><i class="fas fa-file-pdf"></i> PDF</button>
      <a href="../activos.php" class="btn btn-nav"><i class="fas fa-arrow-left"></i> Volver</a>
    </div>
  </nav>

  <!-- ===== Menú lateral (igual que Activos) ===== -->
  <div class="offcanvas offcanvas-start menu-sipv" tabindex="-1" id="menuLateral">
    <div class="offcanvas-header menu-encabezado">
      <h4 class="mb-0"><i class="fas fa-shield-halved me-2"></i>SIPV Menu</h4>
      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
      <nav class="nav flex-column">
        <a class="nav-link" href="../../dashboard/dashboard.php"><i class="fas fa-gauge-high"></i> Dashboard</a>
        <a class="nav-link" href="../../calendario/index.html"><i class="fas fa-calendar-days"></i> Calendario</a>
        <a class="nav-link activo" href="../activos.php"><i class="fas fa-boxes-stacked"></i> Activos</a>
        <a class="nav-link" href="../../planos/planos.php"><i class="fas fa-map"></i> Planos</a>
        <a class="nav-link" href="../../alertas/alertas.php"><i class="fas fa-triangle-exclamation"></i> Alertas</a>
        <a class="nav-link" href="../../mantenimientos/mantenimientos.php"><i class="fas fa-screwdriver-wrench"></i> Mantenimientos</a>
        <a class="nav-link" href="../../reportes/reportes.php"><i class="fas fa-chart-bar"></i> Reportes</a>
      </nav>
    </div>
  </div>

  <main class="container-fluid px-4 py-4">

    <?php if ($error): ?>
      <div class="alert alert-danger">Error al consultar las alarmas: <?= $e($error) ?></div>
    <?php endif; ?>

    <!-- Encabezado -->
    <div class="encabezado mb-4">
      <h2><i class="fas fa-bell"></i>Todas las alarmas</h2>
      <p class="text-muted mb-0 mt-1">Alarmas registradas en todas las áreas.</p>
    </div>

    <!-- Tarjetas de resumen -->
    <div class="row g-3 mb-4">
      <div class="col-md"><div class="tarjeta"><div class="icono"><i class="fas fa-bell"></i></div><div><span>Total de alarmas</span><strong><?= count($alarmas) ?></strong></div></div></div>
      <div class="col-md"><div class="tarjeta"><div class="icono"><i class="fas fa-circle-check"></i></div><div><span>Al corriente</span><strong><?= $cuenta['Al corriente'] ?></strong></div></div></div>
      <div class="col-md"><div class="tarjeta"><div class="icono"><i class="fas fa-triangle-exclamation"></i></div><div><span>Por vencer</span><strong><?= $cuenta['Por vencer'] ?></strong></div></div></div>
      <div class="col-md"><div class="tarjeta"><div class="icono"><i class="fas fa-circle-xmark"></i></div><div><span>Vencidos</span><strong><?= $cuenta['Vencido'] ?></strong></div></div></div>
      <div class="col-md"><div class="tarjeta"><div class="icono"><i class="fas fa-calendar-xmark"></i></div><div><span>Sin fecha</span><strong><?= $cuenta['Sin fecha'] ?></strong></div></div></div>
    </div>

    <!-- Registro general -->
    <div class="registro">
      <div class="registro-cabecera">
        <h5><i class="fas fa-list-ul"></i>Registro general de alarmas</h5>
        <div class="text-muted mt-1">Consulta y seguimiento de las alarmas registradas.</div>
      </div>
      <div class="registro-cuerpo">

        <div class="row g-3 mb-4 filtros">
          <div class="col-md-7">
            <label class="form-label" for="buscador">Buscar alarma</label>
            <div class="input-group">
              <span class="input-group-text bg-white"><i class="fas fa-magnifying-glass"></i></span>
              <input type="text" class="form-control" id="buscador" placeholder="Folio, tipo o área...">
            </div>
          </div>
          <div class="col-md-5">
            <label class="form-label" for="filtroEstado">Filtrar por estado</label>
            <select class="form-select" id="filtroEstado">
              <option value="">Todos los estados</option>
              <option>Al corriente</option>
              <option>Por vencer</option>
              <option>Vencido</option>
              <option>Sin fecha</option>
            </select>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table tabla mb-0">
            <thead>
              <tr>
                <th>Folio</th>
                <th>Tipo</th>
                <th>Área</th>
                <th>Fecha crítica</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody id="cuerpoTabla">
              <?php foreach ($alarmas as $h): ?>
                <tr data-estado="<?= $e($h['estado_revision']) ?>"
                    data-texto="<?= $e(mb_strtolower($h['folio'] . ' ' . $h['tipo'] . ' ' . $h['nombre_area'] . ' ' . $h['nivel'])) ?>">
                  <td class="folio"><?= $e($h['folio']) ?></td>
                  <td><i class="fas fa-bell"></i><?= $e($h['tipo']) ?></td>
                  <td><?= $e($h['nombre_area'] ?: 'Sin área') ?><?php if ($h['nivel']): ?><small class="d-block text-muted"><?= $e($h['nivel']) ?></small><?php endif; ?></td>
                  <td><i class="far fa-calendar"></i><?= $fecha($h['fecha_proxima_revision']) ?></td>
                  <td><span class="estado <?= $claseEstado[$h['estado_revision']] ?>"><?= $e($h['estado_revision']) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="text-muted text-center my-4 <?= $alarmas ? 'd-none' : '' ?>" id="sinResultados">
            No hay alarmas que mostrar.
          </p>
        </div>
      </div>
    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Buscador y filtro por estado (sin recargar la página)
    const buscador = document.getElementById('buscador');
    const filtro = document.getElementById('filtroEstado');
    function filtrar() {
      const texto = buscador.value.toLowerCase().trim();
      let visibles = 0;
      document.querySelectorAll('#cuerpoTabla tr').forEach(tr => {
        const ok = (!texto || tr.dataset.texto.includes(texto)) &&
                   (!filtro.value || tr.dataset.estado === filtro.value);
        tr.classList.toggle('d-none', !ok);
        if (ok) visibles++;
      });
      document.getElementById('sinResultados').classList.toggle('d-none', visibles > 0);
    }
    buscador.addEventListener('input', filtrar);
    filtro.addEventListener('change', filtrar);
  </script>
</body>
</html>