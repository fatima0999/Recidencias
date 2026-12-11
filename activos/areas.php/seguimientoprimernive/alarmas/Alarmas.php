<?php
// =========================================================
// SIPV - Alarmas de Primer Nivel
// Un solo archivo: lista, agrega, muestra la ficha y elimina.
// =========================================================
session_start();

$NIVEL = 'Primer Nivel';   // piso que muestra esta página
$DIAS_POR_VENCER = 30;     // margen de anticipación para "Por vencer"

// ---------- Busca la carpeta "recidencias" (donde está clases/conexion.php) ----------
// Así el archivo funciona aunque lo pongas en otra carpeta.
$dir = __DIR__; $RAIZ = '';
for ($i = 0; $i < 6 && !file_exists($dir . '/clases/conexion.php'); $i++) {
    $dir = dirname($dir); $RAIZ .= '../';
}
require_once $dir . '/clases/conexion.php';

/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { header('Location: ' . $RAIZ . 'index.php'); exit; }
*/
$cn = (new Conexion())->conectar();

// Token para que los formularios solo se envíen desde esta página
if (empty($_SESSION['token_alarmas'])) $_SESSION['token_alarmas'] = bin2hex(random_bytes(16));
$TOKEN = $_SESSION['token_alarmas'];

// Áreas de este piso (para el formulario y para validar)
$resAreas = pg_query_params($cn,
    "SELECT id_area, nombre_area FROM tb_areas WHERE nivel = $1 AND activo IS NOT FALSE ORDER BY nombre_area",
    [$NIVEL]);
$areas = $resAreas ? (pg_fetch_all($resAreas) ?: []) : [];
$idsAreas = array_column($areas, 'id_area');

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $msg = ['tipo' => 'danger', 'texto' => 'No se pudo completar la acción.'];

    if (!hash_equals($TOKEN, $_POST['token'] ?? '')) {
        $msg['texto'] = 'La sesión expiró, intenta de nuevo.';

    } elseif (($_POST['accion'] ?? '') === 'agregar') {
        $f = fn($k) => trim($_POST[$k] ?? '') === '' ? null : trim($_POST[$k]);
        $idArea  = $f('id_area');
        $tipo    = $f('tipo_alarma');
        $fUltima = $f('fecha_ultima_revision');
        $fProx   = $f('fecha_proxima_revision');
        $errores = [];
        if (!in_array($idArea, $idsAreas, true)) $errores[] = 'elige un área de Primer Nivel';
        if (!$tipo)                              $errores[] = 'escribe el tipo de alarma';
        if ($fUltima && $fProx && $fProx <= $fUltima) $errores[] = 'la próxima revisión debe ser después de la última';

        // Foto de evidencia (opcional): solo imágenes de hasta 5 MB
        $foto = null;
        if (!$errores && !empty($_FILES['evidencia_foto']['name'])) {
            $arch = $_FILES['evidencia_foto'];
            $ext = strtolower(pathinfo($arch['name'], PATHINFO_EXTENSION));
            $esImagen = $arch['error'] === UPLOAD_ERR_OK && @getimagesize($arch['tmp_name']) !== false;
            if (!$esImagen || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || $arch['size'] > 5 * 1024 * 1024) {
                $errores[] = 'la evidencia debe ser una imagen JPG, PNG o WEBP de máximo 5 MB';
            } else {
                if (!is_dir($dir . '/archivos')) mkdir($dir . '/archivos', 0775, true);
                $nombre = 'alarma_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($arch['tmp_name'], $dir . '/archivos/' . $nombre)) $foto = 'archivos/' . $nombre;
                else $errores[] = 'no se pudo guardar la foto';
            }
        }

        if ($errores) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $errores) . '.';
        } else {
            $ok = pg_query_params($cn,
                "INSERT INTO tb_alarmas_emergencia
                    (id_area, tipo_alarma, marca, modelo, estado_fisico, fecha_instalacion,
                     fecha_ultima_revision, fecha_proxima_revision, evidencia_foto, observaciones)
                 VALUES ($1, $2, $3, $4, COALESCE($5, 'Bueno'), $6, $7, $8, $9, $10)",
                [$idArea, $tipo, $f('marca'), $f('modelo'), $f('estado_fisico'), $f('fecha_instalacion'),
                 $fUltima, $fProx, $foto, $f('observaciones')]);
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Alarma registrada correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al guardar: ' . pg_last_error($cn)];
        }

    } elseif (($_POST['accion'] ?? '') === 'eliminar') {
        // Solo borra alarmas que pertenecen a un área de este piso
        $ok = pg_query_params($cn,
            "DELETE FROM tb_alarmas_emergencia x USING tb_areas a
              WHERE x.id_area = a.id_area AND a.nivel = $2 AND x.id_alarma = $1",
            [(int)($_POST['id_alarma'] ?? 0), $NIVEL]);
        $msg = ($ok && pg_affected_rows($ok) === 1)
            ? ['tipo' => 'success', 'texto' => 'Alarma eliminada.']
            : ['tipo' => 'danger',  'texto' => 'No se pudo eliminar la alarma.'];
    }

    $_SESSION['msg_alarmas'] = $msg;
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));   // evita reenviar el formulario al recargar
    exit;
}
$msg = $_SESSION['msg_alarmas'] ?? null;
unset($_SESSION['msg_alarmas']);

// ---------- Consulta de las alarmas del piso ----------
$res = pg_query_params($cn, "
    SELECT x.*, a.nombre_area,
           CASE
               WHEN x.fecha_proxima_revision IS NULL THEN 'Sin fecha'
               WHEN x.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
               WHEN x.fecha_proxima_revision <= CURRENT_DATE + $2::int THEN 'Por vencer'
               ELSE 'Al corriente'
           END AS estado_revision
    FROM tb_alarmas_emergencia x
    JOIN tb_areas a ON a.id_area = x.id_area
    WHERE a.nivel = $1
    ORDER BY x.fecha_proxima_revision ASC NULLS LAST, x.id_alarma", [$NIVEL, $DIAS_POR_VENCER]);
$alarmas = $res ? (pg_fetch_all($res) ?: []) : [];

$cuenta = ['Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0, 'Sin fecha' => 0];
foreach ($alarmas as $a) $cuenta[$a['estado_revision']]++;
$cumplimiento = $alarmas ? round($cuenta['Al corriente'] * 100 / count($alarmas)) : 0;

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$fecha = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '—';
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Alarmas · Primer Nivel</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <style>
    :root { --rojo-audi: #bb0a21; }
    body { background: #fff; color: #111; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }

    /* Barra superior */
    .sipv-nav { background: #0b0b0d; min-height: 80px; border-bottom: 3px solid var(--rojo-audi); }
    .btn-menu { background: #1f1f23; color: #fff; border: 1px solid #555; border-radius: 10px; font-size: 1.4rem; padding: .35rem .7rem; }
    .btn-menu:hover { background: var(--rojo-audi); color: #fff; }
    .nav-titulo { color: #fff; font-weight: 900; font-size: 1.6rem; letter-spacing: 1px; text-transform: uppercase; line-height: 1.1; }
    .nav-subtitulo { color: #ddd; font-size: .95rem; }
    .btn-nav { background: transparent; color: #fff; font-weight: 700; border: 1px solid #fff; border-radius: 10px; padding: .45rem 1rem; }
    .btn-nav:hover { background: var(--rojo-audi); border-color: var(--rojo-audi); color: #fff; }

    /* Tarjetas de resumen */
    .tarjeta { border: 1.5px solid #111; border-top: 6px solid #111; border-radius: 12px; padding: 1rem 1.3rem; height: 100%; }
    .tarjeta span { font-weight: 600; font-size: .9rem; text-transform: uppercase; }
    .tarjeta strong { display: block; font-size: 1.9rem; font-weight: 900; line-height: 1.2; }

    /* Título y botón Agregar */
    .titulo-pagina { font-size: 1.6rem; font-weight: 900; letter-spacing: 2px; border-left: 5px solid var(--rojo-audi); padding-left: 14px; margin: 0; }
    .btn-agregar { background: var(--rojo-audi); color: #fff; font-weight: 700; border-radius: 10px; padding: .55rem 1.2rem; font-size: 1.05rem; }
    .btn-agregar:hover { background: #d40f28; color: #fff; }

    /* Caja de la tabla */
    .caja { border: 1.5px solid #111; border-radius: 12px; overflow: hidden; }
    .caja-cabecera { padding: 1rem 1.3rem; border-bottom: 3px solid var(--rojo-audi); }
    .caja-cabecera h5 { font-weight: 900; margin: 0; }
    .caja-cabecera i { color: var(--rojo-audi); margin-right: .6rem; }
    .tabla thead th { background: #f2f3f5; font-weight: 900; font-size: .85rem; text-transform: uppercase; letter-spacing: .5px; border-bottom: 2px solid var(--rojo-audi); padding: 1rem; }
    .tabla td { padding: .9rem 1rem; vertical-align: middle; }
    .tabla .folio { font-weight: 800; }
    .sin-registros { color: #666; font-weight: 600; }

    .estado { font-weight: 700; padding: .3rem .8rem; border-radius: 6px; font-size: .85rem; white-space: nowrap; }
    .estado.corriente { color: #146c43; background: #e8f5ee; }
    .estado.porvencer { color: #8a6100; background: #fff3cd; }
    .estado.vencido   { color: #b02a37; background: #fdeaec; }
    .estado.sinfecha  { color: #555;    background: #f0f0f0; }
    .btn-accion { color: var(--rojo-audi); border: 2px solid var(--rojo-audi); font-weight: 700; padding: .2rem .7rem; }
    .btn-accion:hover { background: var(--rojo-audi); color: #fff; }

    .modal-header { background: #0b0b0d; color: #fff; border-bottom: 3px solid var(--rojo-audi); }
    .form-label { font-weight: 700; }
    .foto-evidencia { max-width: 100%; max-height: 260px; border-radius: 8px; border: 1px solid #ccc; }

    /* Menú lateral (igual que Activos) */
    .menu-sipv { background: #fff; width: 450px; max-width: 85%; }
    .menu-encabezado { background: #1f1f23; color: #fff; padding: 25px 23px; border-bottom: 4px solid var(--rojo-audi); }
    .menu-encabezado h5 { font-size: 1.4rem; font-weight: 700; margin: 0; }
    .menu-sipv .offcanvas-body { padding: 23px; }
    .menu-sipv .nav-link { color: #0d6efd; font-size: 1.05rem; padding: 10px 14px; border-radius: 7px; margin-bottom: 3px; }
    .menu-sipv .nav-link i { width: 30px; margin-right: 8px; text-align: center; color: #111; }
    .menu-sipv .nav-link:hover, .menu-sipv .nav-link.activo { background: var(--rojo-audi); color: #fff; }
    .menu-sipv .nav-link:hover i, .menu-sipv .nav-link.activo i { color: #fff; }
  </style>
</head>
<body>

  <!-- ===== Barra superior ===== -->
  <nav class="sipv-nav d-flex align-items-center px-3">
    <button class="btn btn-menu me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral">
      <i class="fas fa-bars"></i>
    </button>
    <div class="border-start border-secondary ps-3">
      <div class="nav-titulo">Primer Nivel</div>
      <div class="nav-subtitulo">Alarmas</div>
    </div>
    <div class="ms-auto">
      <a href="<?= $RAIZ ?>activos/activos.php" class="btn btn-nav"><i class="fas fa-arrow-left"></i> Volver</a>
    </div>
  </nav>

  <!-- ===== Menú lateral (igual que Activos) ===== -->
  <div class="offcanvas offcanvas-start menu-sipv" tabindex="-1" id="menuLateral">
    <div class="offcanvas-header menu-encabezado">
      <h5><i class="fas fa-shield-alt me-2"></i>SIPV Menu</h5>
      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
      <nav class="nav flex-column">
        <a class="nav-link" href="<?= $RAIZ ?>pruebafina.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a class="nav-link" href="<?= $RAIZ ?>calendario/index.html"><i class="fas fa-calendar-alt"></i> Calendario</a>
        <a class="nav-link activo" href="<?= $RAIZ ?>activos/activos.php"><i class="fas fa-boxes"></i> Activos</a>
        <a class="nav-link" href="<?= $RAIZ ?>croquisSotano/principios-basicos/01-js-map/index.html"><i class="fas fa-map"></i> Planos</a>
        <a class="nav-link" href="<?= $RAIZ ?>alertas/alertas.php"><i class="fas fa-exclamation-triangle"></i> Alertas</a>
        <a class="nav-link" href="<?= $RAIZ ?>mantenimientos/todosactivos.php"><i class="fas fa-tools"></i> Mantenimientos</a>
        <a class="nav-link" href="<?= $RAIZ ?>reportes/reportes.php"><i class="fas fa-chart-bar"></i> Reportes</a>
      </nav>
    </div>
  </div>

  <main class="container-fluid px-3 py-3">

    <?php if ($msg): ?>
      <div class="alert alert-<?= $e($msg['tipo']) ?> alert-dismissible fade show">
        <?= $e($msg['texto']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

    <!-- Tarjetas de resumen -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Cumplimiento</span><strong><?= $cumplimiento ?>%</strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Al corriente</span><strong><?= $cuenta['Al corriente'] ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Por vencer</span><strong><?= $cuenta['Por vencer'] ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Vencidos</span><strong><?= $cuenta['Vencido'] ?></strong></div></div>
    </div>

    <!-- Título + Agregar -->
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="titulo-pagina">ACTIVOS</h2>
      <button class="btn btn-agregar" data-bs-toggle="modal" data-bs-target="#modalAgregar">
        <i class="fas fa-plus"></i> Agregar
      </button>
    </div>

    <!-- Tabla -->
    <div class="caja">
      <div class="caja-cabecera">
        <h5><i class="fas fa-list-ul"></i>Alarmas de Primer Nivel</h5>
      </div>
      <div class="p-3">
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <input type="text" class="form-control form-control-lg" id="buscador" placeholder="Buscar por folio, tipo o área...">
          </div>
          <div class="col-md-4">
            <select class="form-select form-select-lg" id="filtroEstado">
              <option value="">Todos los estados</option>
              <option>Al corriente</option><option>Por vencer</option><option>Vencido</option><option>Sin fecha</option>
            </select>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table tabla mb-0">
            <thead>
              <tr><th>Folio</th><th>Tipo</th><th>Área</th><th>Próx. revisión</th><th>Estado</th><th>Acciones</th></tr>
            </thead>
            <tbody id="cuerpoTabla">
              <?php foreach ($alarmas as $i => $a): ?>
                <tr data-estado="<?= $e($a['estado_revision']) ?>"
                    data-texto="<?= $e(mb_strtolower($a['id_alarma'] . ' ' . $a['tipo_alarma'] . ' ' . $a['nombre_area'])) ?>">
                  <td class="folio"><?= (int)$a['id_alarma'] ?></td>
                  <td><?= $e($a['tipo_alarma']) ?></td>
                  <td><?= $e($a['nombre_area']) ?></td>
                  <td><?= $fecha($a['fecha_proxima_revision']) ?></td>
                  <td><span class="estado <?= $claseEstado[$a['estado_revision']] ?>"><?= $e($a['estado_revision']) ?></span></td>
                  <td class="text-nowrap">
                    <button class="btn btn-sm btn-accion" onclick="verAlarma(<?= $i ?>)"><i class="fas fa-eye"></i> Ver</button>
                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar la alarma <?= (int)$a['id_alarma'] ?>? Esta acción no se puede deshacer.');">
                      <input type="hidden" name="token" value="<?= $TOKEN ?>">
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id_alarma" value="<?= (int)$a['id_alarma'] ?>">
                      <button class="btn btn-sm btn-accion"><i class="fas fa-trash"></i> Eliminar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="text-center my-3 sin-registros <?= $alarmas ? 'd-none' : '' ?>" id="sinResultados">
            No hay alarmas registradas en Primer Nivel.
          </p>
        </div>
      </div>
    </div>
  </main>

  <!-- ===== Modal: Agregar alarma ===== -->
  <div class="modal fade" id="modalAgregar" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <form class="modal-content" method="post" enctype="multipart/form-data">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fas fa-bell me-2"></i>Agregar alarma · Primer Nivel</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="token" value="<?= $TOKEN ?>">
          <input type="hidden" name="accion" value="agregar">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Área *</label>
              <select name="id_area" class="form-select" required>
                <option value="">Selecciona un área</option>
                <?php foreach ($areas as $ar): ?>
                  <option value="<?= (int)$ar['id_area'] ?>"><?= $e($ar['nombre_area']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Tipo de alarma *</label>
              <input type="text" name="tipo_alarma" class="form-control" list="tiposAlarma" maxlength="50" required placeholder="Ej. Sísmica">
              <datalist id="tiposAlarma"><option value="Sísmica"><option value="Incendio"></datalist>
            </div>
            <div class="col-md-4">
              <label class="form-label">Marca</label>
              <input type="text" name="marca" class="form-control" maxlength="50">
            </div>
            <div class="col-md-4">
              <label class="form-label">Modelo</label>
              <input type="text" name="modelo" class="form-control" maxlength="50">
            </div>
            <div class="col-md-4">
              <label class="form-label">Estado físico</label>
              <select name="estado_fisico" class="form-select">
                <option>Bueno</option><option>Regular</option><option>Malo</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Fecha de instalación</label>
              <input type="date" name="fecha_instalacion" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Última revisión</label>
              <input type="date" name="fecha_ultima_revision" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Próxima revisión</label>
              <input type="date" name="fecha_proxima_revision" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Foto de evidencia</label>
              <input type="file" name="evidencia_foto" class="form-control" accept="image/jpeg,image/png,image/webp">
            </div>
            <div class="col-md-6">
              <label class="form-label">Observaciones</label>
              <textarea name="observaciones" class="form-control" rows="2"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-dark" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-agregar"><i class="fas fa-save"></i> Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ===== Modal: Ver alarma ===== -->
  <div class="modal fade" id="modalVer" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="verTitulo"></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="verCuerpo"></div>
        <div class="modal-footer">
          <button class="btn btn-outline-dark" data-bs-dismiss="modal">Cerrar</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const ALARMAS = <?= json_encode($alarmas, JSON_UNESCAPED_UNICODE) ?>;
    const RAIZ = <?= json_encode($RAIZ) ?>;
    const $ = (id) => document.getElementById(id);
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) =>
      ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const formatoFecha = (f) => f ? f.split('-').reverse().join('/') : '—';

    // ---------- Buscador y filtro ----------
    function filtrar() {
      const texto = $('buscador').value.toLowerCase().trim(), estado = $('filtroEstado').value;
      let visibles = 0;
      document.querySelectorAll('#cuerpoTabla tr').forEach(tr => {
        const ok = (!texto || tr.dataset.texto.includes(texto)) && (!estado || tr.dataset.estado === estado);
        tr.classList.toggle('d-none', !ok);
        if (ok) visibles++;
      });
      $('sinResultados').classList.toggle('d-none', visibles > 0);
      $('sinResultados').textContent = ALARMAS.length ? 'No hay alarmas que coincidan con la búsqueda.'
                                                     : 'No hay alarmas registradas en Primer Nivel.';
    }
    $('buscador').addEventListener('input', filtrar);
    $('filtroEstado').addEventListener('change', filtrar);

    // ---------- Ficha ----------
    const modalVer = new bootstrap.Modal($('modalVer'));
    function verAlarma(i) {
      const a = ALARMAS[i];
      $('verTitulo').textContent = `Alarma ${a.id_alarma} · ${a.tipo_alarma}`;
      $('verCuerpo').innerHTML = `
        <table class="table table-sm">
          <tr><th>Folio</th><td>${esc(a.id_alarma)}</td></tr>
          <tr><th>Tipo</th><td>${esc(a.tipo_alarma)}</td></tr>
          <tr><th>Área</th><td>${esc(a.nombre_area)}</td></tr>
          <tr><th>Marca</th><td>${esc(a.marca || '—')}</td></tr>
          <tr><th>Modelo</th><td>${esc(a.modelo || '—')}</td></tr>
          <tr><th>Estado físico</th><td>${esc(a.estado_fisico || '—')}</td></tr>
          <tr><th>Instalación</th><td>${formatoFecha(a.fecha_instalacion)}</td></tr>
          <tr><th>Última revisión</th><td>${formatoFecha(a.fecha_ultima_revision)}</td></tr>
          <tr><th>Próxima revisión</th><td>${formatoFecha(a.fecha_proxima_revision)}</td></tr>
          <tr><th>Estado</th><td>${esc(a.estado_revision)}</td></tr>
          <tr><th>Observaciones</th><td>${esc(a.observaciones || '—')}</td></tr>
        </table>
        ${a.evidencia_foto ? `<img class="foto-evidencia" src="${esc(RAIZ + a.evidencia_foto)}" alt="Evidencia">` : ''}`;
      modalVer.show();
    }
  </script>
</body>
</html>