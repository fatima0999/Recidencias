<?php
// =========================================================
// SIPV - Todos los documentos (solo consulta)
// Ubicación: activos/TODASLAS AREASACTI/Documentos.php
// =========================================================
session_start();
/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { header('Location: ../../index.php'); exit; }
*/
require_once __DIR__ . '/../../clases/conexion.php';
$cn = (new Conexion())->conectar();

// Un documento puede estar en varias áreas (tb_areas_documentos).
// "Por vencer" usa los días de anticipación de su tipo (dias_alerta_previa); si no tiene, 30.
// La categoría se lee con to_jsonb para que funcione aunque la columna se llame
// distinto o no exista (en ese caso sale vacía).
$sql = "
    SELECT d.id_documento, d.numero_folio, d.nombre_documento, d.autoridad_emisora,
           d.fecha_emision, d.fecha_vencimiento, d.ruta_archivo, d.observaciones,
           t.nombre_tipo, t.normativa_aplica,
           COALESCE(to_jsonb(d)->>'categoria', to_jsonb(t)->>'categoria', '') AS categoria,
           (d.fecha_vencimiento - CURRENT_DATE) AS dias,
           CASE
               WHEN d.fecha_vencimiento IS NULL THEN 'Sin fecha'
               WHEN d.fecha_vencimiento < CURRENT_DATE THEN 'Vencido'
               WHEN d.fecha_vencimiento <= CURRENT_DATE + COALESCE(t.dias_alerta_previa, 30) THEN 'Por vencer'
               ELSE 'Al corriente'
           END AS estado_doc,
           COALESCE(string_agg(DISTINCT a.nombre_area, ', '), '') AS areas,
           COALESCE(string_agg(DISTINCT a.nivel, ', '), '')       AS niveles,
           COUNT(DISTINCT a.id_area)                                AS num_areas
    FROM tb_documentos d
    LEFT JOIN tb_tipo_documentos t  ON t.id_tipo_documento = d.id_tipo_documento
    LEFT JOIN tb_areas_documentos ad ON ad.id_documento = d.id_documento
    LEFT JOIN tb_areas a            ON a.id_area = ad.id_area
    GROUP BY d.id_documento, t.id_tipo_documento
    ORDER BY d.fecha_vencimiento ASC NULLS LAST, d.id_documento";
$res = pg_query($cn, $sql);
$docs = $res ? (pg_fetch_all($res) ?: []) : [];
$error = $res ? '' : pg_last_error($cn);

// Conteos y listas para los filtros
$cuenta = ['Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0, 'Sin fecha' => 0];
$categorias = $tipos = [];
foreach ($docs as $d) {
    $cuenta[$d['estado_doc']]++;
    if ($d['categoria'] !== '')  $categorias[$d['categoria']] = true;
    if ($d['nombre_tipo'])       $tipos[$d['nombre_tipo']] = true;
}
ksort($categorias); ksort($tipos);
$NIVELES = ['Sótano', 'Planta Baja', 'Primer Nivel', 'Segundo Nivel', 'Tercer Nivel', 'Azotea'];

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$fecha = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '—';
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];

// Ruta del archivo vista desde esta carpeta (2 niveles abajo de recidencias)
function rutaArchivo($r) {
    if (!$r) return '';
    if (preg_match('#^(https?:)?/#', $r)) return $r;
    return '../../' . preg_replace('#^(\.\./)+#', '', str_replace('\\', '/', $r));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Todos los documentos</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    :root { --rojo-audi: #bb0a21; }
    body { background: #fff; color: #111; }

    /* Barra superior */
    .sipv-nav { background: #000; min-height: 60px; border-bottom: 3px solid var(--rojo-audi); }
    .btn-menu { background: var(--rojo-audi); color: #fff; border: none; border-radius: 8px; font-size: 1.4rem; padding: .3rem .7rem; }
    .btn-menu:hover { background: #8f0819; color: #fff; }
    .sipv-logo { color: var(--rojo-audi); font-weight: 900; font-size: 1.8rem; letter-spacing: 3px; }
    .sipv-titulo { color: #fff; font-weight: 800; text-transform: uppercase; }
    .sipv-subtitulo { color: #ddd; font-size: .9rem; }
    .btn-nav { background: transparent; color: #fff; font-weight: 700; border: 1px solid #fff; border-radius: 8px; padding: .4rem 1rem; }
    .btn-nav:hover { background: #fff; color: #000; }

    /* Tarjetas de resumen */
    .tarjeta { border: 1px solid #000; border-top: 4px solid #000; border-radius: 6px; padding: 1.2rem 1rem; height: 100%; }
    .tarjeta span { color: #444; }
    .tarjeta strong { display: block; font-size: 2rem; font-weight: 900; }

    /* Cajas */
    .caja { border: 1px solid #000; border-top: 4px solid #000; border-radius: 6px; }
    .caja-filtros { padding: 1rem 1.2rem; }
    .form-label { font-weight: 700; margin-bottom: .2rem; }
    .caja-cabecera { background: #f2f2f2; padding: .9rem 1.2rem; border-bottom: 1px solid #000; }
    .caja-cabecera h5 { font-weight: 800; margin: 0; }

    .tabla thead th { font-size: .85rem; font-weight: 800; text-transform: uppercase; letter-spacing: .5px; padding: 1rem .6rem; }
    .tabla td { padding: .9rem .6rem; vertical-align: middle; }
    .tabla .folio { font-weight: 800; }
    .tabla small { color: #666; display: block; }
    .chip-cat { background: #eee; border: 1px solid #ddd; border-radius: 6px; padding: .2rem .7rem; font-size: .85rem; display: inline-block; }

    .estado { font-weight: 700; padding: .3rem .7rem; border-radius: 6px; font-size: .85rem; white-space: nowrap; }
    .estado.corriente { color: #146c43; background: #e8f5ee; }
    .estado.porvencer { color: #8a6100; background: #fff3cd; }
    .estado.vencido   { color: #b02a37; background: #fdeaec; }
    .estado.sinfecha  { color: #555;    background: #f0f0f0; }
    .dias.vencido { color: #b02a37; font-weight: 700; }

    .btn-ver { color: var(--rojo-audi); border: 2px solid var(--rojo-audi); font-weight: 700; padding: .2rem .7rem; }
    .btn-ver:hover { background: var(--rojo-audi); color: #fff; }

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
      .btn-menu, .btn-nav, .caja-filtros, .offcanvas, .col-acciones { display: none !important; }
      .sipv-nav, .estado, .chip-cat { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>

  <!-- ===== Barra superior ===== -->
  <nav class="sipv-nav d-flex align-items-center px-3 py-2">
    <button class="btn btn-menu me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral">
      <i class="bi bi-list"></i>
    </button>
    <span class="sipv-logo me-3">SIPV</span>
    <div class="border-start border-secondary ps-3">
      <div class="sipv-titulo">Documentos · Todas las áreas</div>
      <div class="sipv-subtitulo">Audi Center Insurgentes</div>
    </div>
    <div class="ms-auto d-flex gap-2">
      <button type="button" class="btn btn-nav" onclick="window.print()"><i class="bi bi-file-earmark-pdf"></i> PDF</button>
      <a href="../activos.php" class="btn btn-nav"><i class="bi bi-arrow-left"></i> Volver</a>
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
      <div class="alert alert-danger">Error al consultar los documentos: <?= $e($error) ?></div>
    <?php endif; ?>

    <!-- Tarjetas de resumen -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg"><div class="tarjeta"><span>Total de documentos</span><strong><?= count($docs) ?></strong></div></div>
      <div class="col-6 col-lg"><div class="tarjeta"><span>Al corriente</span><strong><?= $cuenta['Al corriente'] ?></strong></div></div>
      <div class="col-6 col-lg"><div class="tarjeta"><span>Por vencer</span><strong><?= $cuenta['Por vencer'] ?></strong></div></div>
      <div class="col-6 col-lg"><div class="tarjeta"><span>Vencidos</span><strong><?= $cuenta['Vencido'] ?></strong></div></div>
    </div>

    <!-- Filtros -->
    <div class="caja caja-filtros mb-4">
      <div class="row g-2 align-items-end">
        <div class="col-lg-4">
          <label class="form-label" for="buscador">Buscar</label>
          <input type="text" class="form-control" id="buscador" placeholder="Nombre, folio o autoridad">
        </div>
        <div class="col-6 col-lg-2">
          <label class="form-label" for="fNivel">Nivel</label>
          <select class="form-select" id="fNivel">
            <option value="">Todos</option>
            <?php foreach ($NIVELES as $n): ?><option><?= $e($n) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-lg-2">
          <label class="form-label" for="fCategoria">Categoría</label>
          <select class="form-select" id="fCategoria">
            <option value="">Todas</option>
            <?php foreach (array_keys($categorias) as $c): ?><option><?= $e($c) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-lg-2">
          <label class="form-label" for="fTipo">Tipo</label>
          <select class="form-select" id="fTipo">
            <option value="">Todos</option>
            <?php foreach (array_keys($tipos) as $t): ?><option><?= $e($t) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-lg-2">
          <label class="form-label" for="fEstado">Estado</label>
          <select class="form-select" id="fEstado">
            <option value="">Todos</option>
            <option>Al corriente</option><option>Por vencer</option><option>Vencido</option><option>Sin fecha</option>
          </select>
        </div>
      </div>
    </div>

    <!-- Tabla -->
    <div class="caja">
      <div class="caja-cabecera">
        <h5>Documentos de todas las áreas</h5>
      </div>
      <div class="table-responsive px-3">
        <table class="table tabla mb-0">
          <thead>
            <tr>
              <th>Folio</th>
              <th>Documento</th>
              <th>Tipo</th>
              <th>Áreas</th>
              <th>Nivel</th>
              <th>Vencimiento</th>
              <th>Días</th>
              <th>Estado</th>
              <th class="col-acciones">Acciones</th>
            </tr>
          </thead>
          <tbody id="cuerpoTabla">
            <?php foreach ($docs as $i => $d): ?>
              <tr data-i="<?= $i ?>"
                  data-estado="<?= $e($d['estado_doc']) ?>"
                  data-tipo="<?= $e($d['nombre_tipo']) ?>"
                  data-categoria="<?= $e($d['categoria']) ?>"
                  data-niveles="<?= $e($d['niveles']) ?>"
                  data-texto="<?= $e(mb_strtolower($d['nombre_documento'] . ' ' . $d['numero_folio'] . ' ' . $d['autoridad_emisora'])) ?>">
                <td class="folio"><?= $e($d['numero_folio'] ?: '—') ?></td>
                <td><?= $e($d['nombre_documento']) ?><small><?= $e($d['autoridad_emisora']) ?></small></td>
                <td>
                  <?php if ($d['categoria'] !== ''): ?><span class="chip-cat"><?= $e($d['categoria']) ?></span><?php endif; ?>
                  <small><?= $e($d['nombre_tipo'] ?: '—') ?></small>
                </td>
                <td><?= $e($d['areas'] ?: 'Sin área') ?>
                  <?php if ($d['num_areas'] > 1): ?><small>Relacionado con <?= (int)$d['num_areas'] ?> áreas</small><?php endif; ?>
                </td>
                <td><?= $e($d['niveles'] ?: '—') ?></td>
                <td><?= $fecha($d['fecha_vencimiento']) ?></td>
                <td class="dias <?= $d['estado_doc'] === 'Vencido' ? 'vencido' : '' ?>"><?= $d['dias'] !== null ? (int)$d['dias'] : '—' ?></td>
                <td><span class="estado <?= $claseEstado[$d['estado_doc']] ?>"><?= $e($d['estado_doc']) ?></span></td>
                <td class="col-acciones">
                  <button class="btn btn-sm btn-ver" onclick="verDocumento(<?= $i ?>)"><i class="bi bi-eye"></i> Ver</button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <p class="text-muted text-center my-4 <?= $docs ? 'd-none' : '' ?>" id="sinResultados">No hay documentos que mostrar.</p>
      </div>
    </div>
  </main>

  <!-- ===== Modal: ficha del documento (solo lectura) ===== -->
  <div class="modal fade" id="modalFicha" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="fichaTitulo"></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="fichaCuerpo"></div>
        <div class="modal-footer">
          <a class="btn btn-ver d-none" id="fichaArchivo" target="_blank"><i class="bi bi-file-earmark-text"></i> Abrir archivo</a>
          <button class="btn btn-outline-dark" data-bs-dismiss="modal">Cerrar</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const DOCS = <?= json_encode(array_map(fn($d) => $d + ['archivo' => rutaArchivo($d['ruta_archivo'])], $docs), JSON_UNESCAPED_UNICODE) ?>;
    const $ = (id) => document.getElementById(id);
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) =>
      ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const formatoFecha = (f) => f ? f.split('-').reverse().join('/') : '—';
    const modal = new bootstrap.Modal($('modalFicha'));

    // ---------- Filtros (sin recargar la página) ----------
    function filtrar() {
      const texto = $('buscador').value.toLowerCase().trim();
      const nivel = $('fNivel').value, cat = $('fCategoria').value,
            tipo = $('fTipo').value, estado = $('fEstado').value;
      let visibles = 0;
      document.querySelectorAll('#cuerpoTabla tr').forEach(tr => {
        const d = tr.dataset;
        const ok = (!texto || d.texto.includes(texto)) &&
                   (!nivel || d.niveles.split(', ').includes(nivel)) &&
                   (!cat || d.categoria === cat) &&
                   (!tipo || d.tipo === tipo) &&
                   (!estado || d.estado === estado);
        tr.classList.toggle('d-none', !ok);
        if (ok) visibles++;
      });
      $('sinResultados').classList.toggle('d-none', visibles > 0);
    }
    $('buscador').addEventListener('input', filtrar);
    ['fNivel', 'fCategoria', 'fTipo', 'fEstado'].forEach(id => $(id).addEventListener('change', filtrar));

    // ---------- Ficha ----------
    function verDocumento(i) {
      const d = DOCS[i];
      $('fichaTitulo').textContent = d.nombre_documento || 'Documento';
      $('fichaCuerpo').innerHTML = `
        <table class="table table-sm">
          <tr><th>Folio</th><td>${esc(d.numero_folio || '—')}</td></tr>
          <tr><th>Autoridad emisora</th><td>${esc(d.autoridad_emisora || '—')}</td></tr>
          <tr><th>Tipo</th><td>${esc(d.nombre_tipo || '—')}</td></tr>
          <tr><th>Categoría</th><td>${esc(d.categoria || '—')}</td></tr>
          <tr><th>Normativa</th><td>${esc(d.normativa_aplica || '—')}</td></tr>
          <tr><th>Áreas</th><td>${esc(d.areas || '—')}</td></tr>
          <tr><th>Nivel</th><td>${esc(d.niveles || '—')}</td></tr>
          <tr><th>Emisión</th><td>${formatoFecha(d.fecha_emision)}</td></tr>
          <tr><th>Vencimiento</th><td>${formatoFecha(d.fecha_vencimiento)}</td></tr>
          <tr><th>Estado</th><td>${esc(d.estado_doc)}${d.dias !== null ? ` (${d.dias} días)` : ''}</td></tr>
          <tr><th>Observaciones</th><td>${esc(d.observaciones || '—')}</td></tr>
        </table>`;
      const a = $('fichaArchivo');
      a.classList.toggle('d-none', !d.archivo);
      if (d.archivo) a.href = d.archivo;
      modal.show();
    }
  </script>
</body>
</html>