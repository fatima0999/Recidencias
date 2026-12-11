<?php
// =========================================================
// SIPV - Señalizaciones de Segundo Nivel
// Un solo archivo con tres vistas:
//   senalizaciones.php              -> croquis + lista (agregar, eliminar)
//   senalizaciones.php?ver=ID       -> ficha de la señal
//   senalizaciones.php?editar=ID    -> formulario para editar la señal (y moverla en el croquis)
// Usa tb_senalizaciones (coord_x, coord_y en % de la imagen). El piso es el de su área.
// =========================================================
session_start();

$NIVEL = 'Segundo Nivel';  // piso que muestra esta página
$DIAS_POR_VENCER = 30;     // margen de anticipación para "Por vencer"

// ---------- Busca la carpeta "recidencias" (donde está clases/conexion.php) ----------
$dir = __DIR__; $RAIZ = '';
for ($i = 0; $i < 6 && !file_exists($dir . '/clases/conexion.php'); $i++) {
    $dir = dirname($dir); $RAIZ .= '../';
}
require_once $dir . '/clases/conexion.php';

// Imagen del croquis de este piso (la de la carpeta del módulo general de puntos)
$CROQUIS = $RAIZ . 'activos/TODASLAS AREASACTI/puntos/cuatro.jpeg';

/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { header('Location: ' . $RAIZ . 'index.php'); exit; }
*/
$cn = (new Conexion())->conectar();
$PAGINA = strtok($_SERVER['REQUEST_URI'], '?');

if (empty($_SESSION['token_senal'])) $_SESSION['token_senal'] = bin2hex(random_bytes(16));
$TOKEN = $_SESSION['token_senal'];

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];
function folioSE($id) { return 'SEN-' . str_pad((int)$id, 3, '0', STR_PAD_LEFT); }

$SQL_ESTADO = "
    CASE
        WHEN s.fecha_proxima_revision IS NULL THEN 'Sin fecha'
        WHEN s.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
        WHEN s.fecha_proxima_revision <= CURRENT_DATE + $DIAS_POR_VENCER THEN 'Por vencer'
        ELSE 'Al corriente'
    END";

// Áreas de este piso
$resAreas = pg_query_params($cn,
    "SELECT id_area, nombre_area FROM tb_areas WHERE nivel = $1 AND activo IS NOT FALSE ORDER BY nombre_area", [$NIVEL]);
$areas = $resAreas ? (pg_fetch_all($resAreas) ?: []) : [];
$idsAreas = array_column($areas, 'id_area');

// Trae las señales de este piso (una si se da $id)
function obtenerSenales($cn, $NIVEL, $SQL_ESTADO, $id = null) {
    $r = pg_query_params($cn, "
        SELECT s.*, $SQL_ESTADO AS estado_revision, a.nombre_area, a.nivel
        FROM tb_senalizaciones s JOIN tb_areas a ON a.id_area = s.id_area
        WHERE a.nivel = $1 AND ($2::int IS NULL OR s.id_senalizacion = $2::int)
        ORDER BY s.fecha_proxima_revision ASC NULLS LAST, s.id_senalizacion", [$NIVEL, $id]);
    return $r ? (pg_fetch_all($r) ?: []) : [];
}
function tituloSenal($x) { return $x['tipo_senalizacion'] ?: 'Señalización'; }

// Lee y valida el formulario (agregar y editar)
function leerFormulario($idsAreas, $dir) {
    $f = fn($k) => trim($_POST[$k] ?? '') === '' ? null : trim($_POST[$k]);
    $d = [
        'id_area' => $f('id_area'), 'tipo_senalizacion' => $f('tipo_senalizacion'),
        'descripcion' => $f('descripcion'), 'estado' => $f('estado'),
        'fecha_instalacion' => $f('fecha_instalacion'),
        'fecha_ultima_revision' => $f('fecha_ultima_revision'), 'fecha_proxima_revision' => $f('fecha_proxima_revision'),
        'coord_x' => $f('coord_x'), 'coord_y' => $f('coord_y'), 'observaciones' => $f('observaciones'),
    ];
    $err = [];
    if (!in_array($d['id_area'], $idsAreas, true)) $err[] = 'elige un área de este piso';
    if (!$d['tipo_senalizacion']) $err[] = 'escribe el tipo de señal';
    if ($d['estado'] !== null && !in_array($d['estado'], ['Bueno', 'Regular', 'Malo'], true)) $err[] = 'el estado no es válido';
    if ($d['coord_x'] === null || $d['coord_y'] === null) $err[] = 'marca en el croquis dónde está la señal';
    elseif (!is_numeric($d['coord_x']) || !is_numeric($d['coord_y']) || $d['coord_x'] < 0 || $d['coord_x'] > 100 || $d['coord_y'] < 0 || $d['coord_y'] > 100)
        $err[] = 'la posición en el croquis no es válida';
    if ($d['fecha_ultima_revision'] && $d['fecha_proxima_revision'] && $d['fecha_proxima_revision'] <= $d['fecha_ultima_revision'])
        $err[] = 'la próxima revisión debe ser después de la última';
    if (!$err && !empty($_FILES['evidencia_foto']['name'])) {
        $arch = $_FILES['evidencia_foto'];
        $ext = strtolower(pathinfo($arch['name'], PATHINFO_EXTENSION));
        $esImagen = $arch['error'] === UPLOAD_ERR_OK && @getimagesize($arch['tmp_name']) !== false;
        if (!$esImagen || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || $arch['size'] > 5 * 1024 * 1024) {
            $err[] = 'la evidencia debe ser una imagen JPG, PNG o WEBP de máximo 5 MB';
        } else {
            if (!is_dir($dir . '/archivos')) mkdir($dir . '/archivos', 0775, true);
            $nombre = 'senal_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            if (move_uploaded_file($arch['tmp_name'], $dir . '/archivos/' . $nombre)) $d['evidencia_foto'] = 'archivos/' . $nombre;
            else $err[] = 'no se pudo guardar la foto';
        }
    }
    return [$d, $err];
}

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id = (int)($_POST['id_senalizacion'] ?? 0);
    $destino = $PAGINA;
    $msg = ['tipo' => 'danger', 'texto' => 'No se pudo completar la acción.'];

    if (!hash_equals($TOKEN, $_POST['token'] ?? '')) {
        $msg['texto'] = 'La sesión expiró, intenta de nuevo.';

    } elseif ($accion === 'agregar') {
        [$d, $err] = leerFormulario($idsAreas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
        } else {
            $cols = array_keys($d);
            $ok = pg_query_params($cn,
                'INSERT INTO tb_senalizaciones (' . implode(', ', $cols) . ') VALUES (' .
                implode(', ', array_map(fn($n) => '$' . $n, range(1, count($cols)))) . ') RETURNING id_senalizacion', array_values($d));
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Señal ' . folioSE(pg_fetch_result($ok, 0, 0)) . ' registrada correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al guardar: ' . pg_last_error($cn)];
        }

    } elseif ($accion === 'actualizar' && obtenerSenales($cn, $NIVEL, $SQL_ESTADO, $id)) {
        [$d, $err] = leerFormulario($idsAreas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
            $destino = "$PAGINA?editar=$id";
        } else {
            $sets = []; $vals = [];
            foreach ($d as $col => $val) { $vals[] = $val; $sets[] = "$col = $" . count($vals); }
            $vals[] = $id;
            $ok = pg_query_params($cn,
                'UPDATE tb_senalizaciones SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id_senalizacion = $' . count($vals), $vals);
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Señal actualizada correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al actualizar: ' . pg_last_error($cn)];
            $destino = $ok ? "$PAGINA?ver=$id" : "$PAGINA?editar=$id";
        }

    } elseif ($accion === 'eliminar' && obtenerSenales($cn, $NIVEL, $SQL_ESTADO, $id)) {
        $ok = pg_query_params($cn, 'DELETE FROM tb_senalizaciones WHERE id_senalizacion = $1', [$id]);
        $msg = $ok ? ['tipo' => 'success', 'texto' => 'Señal ' . folioSE($id) . ' eliminada.']
                   : ['tipo' => 'danger',  'texto' => 'No se pudo eliminar la señal: ' . pg_last_error($cn)];
    }

    $_SESSION['msg_senal'] = $msg;
    header('Location: ' . $destino);
    exit;
}
$msg = $_SESSION['msg_senal'] ?? null;
unset($_SESSION['msg_senal']);

// ---------- ¿Qué vista se muestra? ----------
$vista = isset($_GET['ver']) ? 'ver' : (isset($_GET['editar']) ? 'editar' : 'lista');
if ($vista === 'lista') {
    $senales = obtenerSenales($cn, $NIVEL, $SQL_ESTADO);
} else {
    $x = obtenerSenales($cn, $NIVEL, $SQL_ESTADO, (int)($_GET['ver'] ?? $_GET['editar']))[0] ?? null;
}

// Selector de posición: croquis donde se da clic para poner la señal
function selectorCroquis($x, $CROQUIS, $e) {
    $px = $x['coord_x'] ?? ''; $py = $x['coord_y'] ?? '';
    ob_start(); ?>
    <label class="form-label">Ubicación en el croquis * <small class="text-muted fw-normal">(da clic donde está la señal)</small></label>
    <div class="selector-croquis">
      <img src="<?= $e($CROQUIS) ?>" alt="Croquis">
      <div class="pin-nuevo <?= $px === '' ? 'd-none' : '' ?>" style="left: <?= $e($px) ?>%; top: <?= $e($py) ?>%;"></div>
    </div>
    <input type="hidden" name="coord_x" value="<?= $e($px) ?>">
    <input type="hidden" name="coord_y" value="<?= $e($py) ?>">
    <?php return ob_get_clean();
}

// Campos del formulario (agregar y editar)
function camposFormulario($x, $areas, $e) {
    $v = fn($k) => $e($x[$k] ?? '');
    $sel = fn($k, $val) => (string)($x[$k] ?? '') === (string)$val ? 'selected' : '';
    ob_start(); ?>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Tipo de señal *</label>
        <input type="text" name="tipo_senalizacion" class="form-control" list="tiposSenal" maxlength="100" required value="<?= $v('tipo_senalizacion') ?>">
        <datalist id="tiposSenal">
          <option value="Salida de emergencia"><option value="Ruta de evacuación"><option value="Extintor"><option value="Botiquín">
          <option value="Punto de reunión"><option value="Riesgo eléctrico"><option value="Prohibido fumar"><option value="Uso obligatorio de EPP">
        </datalist>
      </div>
      <div class="col-md-6">
        <label class="form-label">Área *</label>
        <select name="id_area" class="form-select" required>
          <option value="">Selecciona un área</option>
          <?php foreach ($areas as $ar): ?>
            <option value="<?= (int)$ar['id_area'] ?>" <?= $sel('id_area', $ar['id_area']) ?>><?= $e($ar['nombre_area']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12">
        <label class="form-label">Descripción</label>
        <input type="text" name="descripcion" class="form-control" placeholder="Ej. Flecha de salida junto a la escalera" value="<?= $v('descripcion') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Estado</label>
        <select name="estado" class="form-select">
          <option value="">—</option>
          <?php foreach (['Bueno', 'Regular', 'Malo'] as $op): ?><option <?= $sel('estado', $op) ?>><?= $op ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6">
        <label class="form-label">Fecha de instalación</label>
        <input type="date" name="fecha_instalacion" class="form-control" value="<?= $v('fecha_instalacion') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Última revisión</label>
        <input type="date" name="fecha_ultima_revision" class="form-control" value="<?= $v('fecha_ultima_revision') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Próxima revisión</label>
        <input type="date" name="fecha_proxima_revision" class="form-control" value="<?= $v('fecha_proxima_revision') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Foto de evidencia<?= !empty($x['evidencia_foto']) ? ' (deja vacío para conservar la actual)' : '' ?></label>
        <input type="file" name="evidencia_foto" class="form-control" accept="image/jpeg,image/png,image/webp">
      </div>
      <div class="col-md-6">
        <label class="form-label">Observaciones</label>
        <textarea name="observaciones" class="form-control" rows="2"><?= $v('observaciones') ?></textarea>
      </div>
    </div>
    <?php return ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Señalizaciones · <?= $e($NIVEL) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <style>
    :root { --rojo-audi: #bb0a21; --corriente: #198754; --porvencer: #9a6b00; --vencido: #bb0a21; --sinfecha: #6c757d; }
    body { background: #fff; color: #111; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
    body.fondo-gris { background: #f6f7f9; }

    /* Barra superior */
    .sipv-nav { background: #0b0b0d; min-height: 64px; border-bottom: 3px solid var(--rojo-audi); }
    .btn-menu { background: #1f1f23; color: #fff; border: 1px solid #666; border-radius: 8px; font-size: 1.2rem; padding: .25rem .6rem; }
    .btn-menu:hover { background: var(--rojo-audi); color: #fff; }
    .sipv-logo { color: var(--rojo-audi); font-weight: 900; font-size: 1.6rem; letter-spacing: 3px; }
    .nav-titulo { color: #fff; font-weight: 800; text-transform: uppercase; line-height: 1.1; }
    .nav-subtitulo { color: #ddd; font-size: .9rem; }

    /* Cajas */
    .caja { border: 1px solid #111; border-top: 4px solid #111; border-radius: 6px; background: #fff; }
    .caja-cabecera { background: #f4f4f4; padding: .8rem 1rem; border-bottom: 1px solid #111; font-weight: 700; display: flex; justify-content: space-between; align-items: center; gap: .5rem; }
    .btn-rojo-borde { color: var(--rojo-audi); border: 1.5px solid var(--rojo-audi); background: #fff; font-weight: 700; padding: .25rem .7rem; border-radius: 6px; }
    .btn-rojo-borde:hover { background: var(--rojo-audi); color: #fff; }

    /* Croquis con pines */
    .marco-croquis { border: 1px solid #111; border-radius: 4px; margin: 1rem; }
    .lienzo { position: relative; }
    .lienzo img { width: 100%; display: block; user-select: none; }
    .pin { position: absolute; width: 22px; height: 22px; border-radius: 50%; border: 3px solid #fff;
           box-shadow: 0 0 0 2px rgba(0,0,0,.45), 0 2px 6px rgba(0,0,0,.4); transform: translate(-50%, -50%); cursor: pointer; }
    .pin .etiqueta { display: none; position: absolute; bottom: 26px; left: 50%; transform: translateX(-50%); background: #111; color: #fff;
                     font-size: .75rem; padding: 2px 8px; border-radius: 6px; white-space: nowrap; }
    .pin:hover .etiqueta, .pin.resaltado .etiqueta { display: block; }
    .pin.resaltado { box-shadow: 0 0 0 4px var(--rojo-audi), 0 2px 8px rgba(0,0,0,.5); z-index: 5; }
    .bg-corriente { background: var(--corriente); } .bg-porvencer { background: var(--porvencer); }
    .bg-vencido { background: var(--vencido); } .bg-sinfecha { background: var(--sinfecha); }
    .leyenda { display: flex; flex-wrap: wrap; gap: 1rem; font-size: .9rem; padding: 0 1rem 1rem; }
    .leyenda i { font-size: .7rem; margin-right: .25rem; }
    .txt-corriente { color: var(--corriente); } .txt-porvencer { color: var(--porvencer); }
    .txt-vencido { color: var(--vencido); } .txt-sinfecha { color: var(--sinfecha); }

    /* Lista de señales */
    .item-senal { border: 1px solid #ddd; border-left: 5px solid var(--sinfecha); border-radius: 6px; padding: .6rem .75rem; margin-bottom: .6rem; cursor: pointer; }
    .item-senal:hover { background: #f7f7f7; }
    .item-senal.corriente { border-left-color: var(--corriente); } .item-senal.porvencer { border-left-color: var(--porvencer); }
    .item-senal.vencido { border-left-color: var(--vencido); }
    .item-senal .nombre { font-weight: 700; }
    .item-senal small { color: #666; display: block; }
    .estado { font-weight: 700; padding: .2rem .6rem; border-radius: 6px; font-size: .8rem; white-space: nowrap; }
    .estado.corriente { color: #146c43; background: #e8f5ee; } .estado.porvencer { color: #8a6100; background: #fff3cd; }
    .estado.vencido { color: #b02a37; background: #fdeaec; } .estado.sinfecha { color: #555; background: #f0f0f0; }
    .btn-mini { font-size: .8rem; font-weight: 700; padding: .15rem .55rem; border-radius: 6px; border: 1.5px solid #111; background: #fff; color: #111; }
    .btn-mini:hover { background: #111; color: #fff; }
    .btn-mini.gris { color: #6c757d; border-color: #c8c8c8; } .btn-mini.gris:hover { background: #6c757d; color: #fff; }
    .btn-mini.rojo { color: var(--rojo-audi); border-color: var(--rojo-audi); } .btn-mini.rojo:hover { background: var(--rojo-audi); color: #fff; }

    /* Selector de posición (formularios) */
    .selector-croquis { position: relative; border: 1px solid #111; border-radius: 4px; cursor: crosshair; }
    .selector-croquis img { width: 100%; display: block; user-select: none; pointer-events: none; }
    .pin-nuevo { position: absolute; width: 24px; height: 24px; border-radius: 50%; background: var(--rojo-audi); border: 3px solid #fff;
                 box-shadow: 0 0 0 2px #111; transform: translate(-50%, -50%); pointer-events: none; }
    .areas-check { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: .3rem .8rem;
                   border: 1px solid #dee2e6; border-radius: 6px; padding: .6rem .8rem; }
    .form-label { font-weight: 700; }
    .modal-header { background: #0b0b0d; color: #fff; border-bottom: 3px solid var(--rojo-audi); }
    .modal-header .modal-title { font-weight: 800; }

    /* Ficha */
    .ficha { max-width: 1050px; margin: 0 auto; }
    .ficha .bloque { background: #fff; border: 1.5px solid #111; border-top: 4px solid #111; border-radius: 8px; margin-bottom: 1.5rem; }
    .ficha .encabezado { text-align: center; padding: 1.5rem; }
    .ficha .encabezado h1 { font-weight: 600; margin: 0; }
    .ficha .encabezado .num { color: var(--rojo-audi); font-size: 2rem; font-weight: 800; line-height: 1.2; }
    .ficha .bloque-titulo { background: #f4f4f4; padding: .9rem 1.1rem; border-bottom: 1px solid #111; font-weight: 700; font-size: 1.1rem; }
    .ficha .dato { margin-bottom: 1.1rem; }
    .ficha .dato b { display: block; font-size: 1.05rem; }
    .ficha .foto { max-width: 100%; max-height: 320px; border-radius: 8px; border: 1px solid #ccc; }
    .btn-accion { color: #111; border: 1.5px solid #111; font-weight: 700; padding: .3rem .8rem; border-radius: 8px; background: #fff; }
    .btn-accion:hover { background: #111; color: #fff; }
    .btn-accion.rojo { color: var(--rojo-audi); border-color: var(--rojo-audi); }
    .btn-accion.rojo:hover { background: var(--rojo-audi); color: #fff; }

    /* Menú lateral (negro, igual que el de los módulos del Sótano) */
    .menu-sipv { --bs-offcanvas-width: 280px; background: #0b0b0d; color: #fff; border-right: 3px solid var(--rojo-audi); }
    .menu-sipv .offcanvas-header { align-items: flex-start; padding: 1.2rem 1.1rem 1rem; border-bottom: 1px solid #2a2a2e; }
    .menu-sipv .menu-logo { color: var(--rojo-audi); font-weight: 900; font-size: 2rem; letter-spacing: 3px; line-height: 1; }
    .menu-sipv .menu-empresa { font-weight: 800; font-size: .9rem; letter-spacing: .5px; margin-top: .5rem; }
    .menu-sipv .menu-sistema { color: #cfcfcf; font-size: .75rem; margin-top: .3rem; }
    .menu-sipv .offcanvas-body { padding: 1rem .9rem; }
    .menu-sipv .menu-seccion { color: #9a9aa0; font-size: .75rem; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; margin: .6rem .4rem .5rem; }
    .menu-sipv .nav-link { color: #fff; font-weight: 600; font-size: 1.02rem; padding: .65rem .9rem; border-radius: 8px; margin-bottom: .3rem; }
    .menu-sipv .nav-link i { color: var(--rojo-audi); width: 24px; margin-right: .6rem; text-align: center; }
    .menu-sipv .nav-link:hover { background: #1f1f23; color: #fff; }
    .menu-sipv .nav-link.activo { background: var(--rojo-audi); color: #fff; }
    .menu-sipv .nav-link.activo i { color: #fff; }
  </style>
</head>
<body class="<?= $vista === 'lista' ? '' : 'fondo-gris' ?>">

  <!-- ===== Barra superior ===== -->
  <nav class="sipv-nav d-flex align-items-center px-3">
    <button class="btn btn-menu me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral"><i class="fas fa-bars"></i></button>
    <span class="sipv-logo me-3">SIPV</span>
    <div class="border-start border-secondary ps-3">
      <div class="nav-titulo">Señalizaciones · <?= $e($NIVEL) ?></div>
      <div class="nav-subtitulo">Audi Center Insurgentes</div>
    </div>
  </nav>

  <!-- ===== Menú lateral ===== -->
  <div class="offcanvas offcanvas-start menu-sipv" tabindex="-1" id="menuLateral">
    <div class="offcanvas-header">
      <div>
        <div class="menu-logo">SIPV</div>
        <div class="menu-empresa">AUDI CENTER<br>INSURGENTES</div>
        <div class="menu-sistema">Sistema Inteligente de Prevención y Verificación</div>
      </div>
      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
      <div class="menu-seccion">Navegación</div>
      <nav class="nav flex-column">
        <a class="nav-link" href="<?= $RAIZ ?>activos/areas.php/SegundoNivel.php"><i class="fas fa-arrow-left"></i>Volver al <?= $e($NIVEL) ?></a>
        <a class="nav-link activo" href="<?= $e($PAGINA) ?>"><i class="fas fa-triangle-exclamation"></i>Señalizaciones</a>
      </nav>
      <div class="menu-seccion mt-3">Módulos</div>
      <nav class="nav flex-column">
        <a class="nav-link" href="<?= $RAIZ ?>alertas/alertas.php"><i class="fas fa-bell"></i>Centro de alertas</a>
        <a class="nav-link" href="<?= $RAIZ ?>calendario/index.html"><i class="fas fa-calendar-days"></i>Calendario</a>
        <a class="nav-link" href="documentos.php"><i class="fas fa-file-lines"></i>Documentos</a>
      </nav>
    </div>
  </div>

  <main class="container-fluid px-4 py-4">

    <?php if ($msg): ?>
      <div class="alert alert-<?= $e($msg['tipo']) ?> alert-dismissible fade show <?= $vista !== 'lista' ? 'ficha' : '' ?>">
        <?= $e($msg['texto']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

<?php if ($vista !== 'lista' && !$x): ?>
    <div class="ficha">
      <div class="alert alert-warning">No se encontró la señal en <?= $e($NIVEL) ?>.</div>
      <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
    </div>

<?php elseif ($vista === 'ver'):
    $f = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '—';
    $datos = [
        'ID' => folioSE($x['id_senalizacion']), 'Tipo' => $x['tipo_senalizacion'],
        'Descripción' => $x['descripcion'], 'Estado' => $x['estado'],
        'Piso' => $x['nivel'], 'Área' => $x['nombre_area'],
        'Fecha de instalación' => $f($x['fecha_instalacion']), 'Última revisión' => $f($x['fecha_ultima_revision']),
        'Próxima revisión' => $f($x['fecha_proxima_revision']), 'Observaciones' => $x['observaciones'],
    ];
?>
    <!-- ================= Ficha de la señal ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Señalización</h1>
        <div class="num"><?= $e(tituloSenal($x)) ?></div>
        <span class="estado <?= $claseEstado[$x['estado_revision']] ?>"><?= $e($x['estado_revision']) ?></span>
      </div>
      <div class="bloque">
        <div class="bloque-titulo">Información de la señal · <?= $e(folioSE($x['id_senalizacion'])) ?></div>
        <div class="row p-3 pb-0">
          <?php foreach ($datos as $etq => $val): ?>
            <div class="col-md-6 dato"><b><?= $e($etq) ?></b><span><?= $e($val !== null && $val !== '' ? $val : '—') ?></span></div>
          <?php endforeach; ?>
          <?php if ($x['evidencia_foto']): ?>
            <div class="col-12 dato"><b>Evidencia</b><img class="foto mt-1" src="<?= $e($RAIZ . $x['evidencia_foto']) ?>" alt="Evidencia"></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="bloque">
        <div class="bloque-titulo">Ubicación en el croquis</div>
        <div class="p-3">
          <div class="lienzo">
            <img src="<?= $e($CROQUIS) ?>" alt="Croquis">
            <?php if ($x['coord_x'] !== null && $x['coord_y'] !== null): ?>
              <div class="pin resaltado bg-<?= $claseEstado[$x['estado_revision']] ?>" style="left: <?= $e($x['coord_x']) ?>%; top: <?= $e($x['coord_y']) ?>%;">
                <span class="etiqueta"><?= $e(tituloSenal($x)) ?></span>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="bloque p-3 text-center">
        <a href="<?= $e($PAGINA) ?>?editar=<?= (int)$x['id_senalizacion'] ?>" class="btn btn-accion rojo me-2">Editar señal</a>
        <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
      </div>
    </div>

<?php elseif ($vista === 'editar'): ?>
    <!-- ================= Editar señal ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Editar señalización</h1>
        <div class="num"><?= $e(folioSE($x['id_senalizacion'])) ?></div>
      </div>
      <form class="bloque" method="post" enctype="multipart/form-data">
        <div class="bloque-titulo">Datos de la señal</div>
        <div class="p-3">
          <input type="hidden" name="token" value="<?= $TOKEN ?>">
          <input type="hidden" name="accion" value="actualizar">
          <input type="hidden" name="id_senalizacion" value="<?= (int)$x['id_senalizacion'] ?>">
          <?= camposFormulario($x, $areas, $e) ?>
          <div class="mt-3"><?= selectorCroquis($x, $CROQUIS, $e) ?></div>
        </div>
        <div class="p-3 text-center border-top">
          <button type="submit" class="btn btn-accion rojo me-2"><i class="fas fa-save me-1"></i> Guardar cambios</button>
          <a href="<?= $e($PAGINA) ?>?ver=<?= (int)$x['id_senalizacion'] ?>" class="btn btn-accion">Cancelar</a>
        </div>
      </form>
    </div>

<?php else: ?>
    <!-- ================= Croquis + lista ================= -->
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="caja">
          <div class="caja-cabecera">Croquis de <?= $e($NIVEL) ?> · señalizaciones</div>
          <div class="marco-croquis">
            <div class="lienzo" id="lienzo">
              <img src="<?= $e($CROQUIS) ?>" alt="Croquis de <?= $e($NIVEL) ?>">
              <?php foreach ($senales as $p): if ($p['coord_x'] === null || $p['coord_y'] === null) continue; ?>
                <div class="pin bg-<?= $claseEstado[$p['estado_revision']] ?>" data-id="<?= (int)$p['id_senalizacion'] ?>"
                     style="left: <?= $e($p['coord_x']) ?>%; top: <?= $e($p['coord_y']) ?>%;"
                     onclick="location.href='<?= $e($PAGINA) ?>?ver=<?= (int)$p['id_senalizacion'] ?>'">
                  <span class="etiqueta"><?= $e(tituloSenal($p)) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="leyenda">
            <span><i class="fas fa-circle txt-corriente"></i>Al corriente</span>
            <span><i class="fas fa-circle txt-porvencer"></i>Por vencer</span>
            <span><i class="fas fa-circle txt-vencido"></i>Vencido</span>
            <span><i class="fas fa-circle txt-sinfecha"></i>Sin fecha</span>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="caja">
          <div class="caja-cabecera">
            <span>Señalizaciones</span>
            <button class="btn-rojo-borde" data-bs-toggle="modal" data-bs-target="#modalAgregar"><i class="fas fa-plus me-1"></i>Agregar señal</button>
          </div>
          <div class="p-3">
            <input type="text" class="form-control mb-3" id="buscador" placeholder="Buscar folio, tipo, descripción o área">
            <div id="listaSenales">
              <?php foreach ($senales as $p): $folio = folioSE($p['id_senalizacion']); ?>
                <div class="item-senal <?= $claseEstado[$p['estado_revision']] ?>" data-id="<?= (int)$p['id_senalizacion'] ?>"
                     data-texto="<?= $e(mb_strtolower($folio . ' ' . $p['tipo_senalizacion'] . ' ' . $p['descripcion'] . ' ' . $p['nombre_area'])) ?>">
                  <div class="d-flex justify-content-between align-items-start gap-2">
                    <span class="nombre"><?= $e(tituloSenal($p)) ?></span>
                    <span class="estado <?= $claseEstado[$p['estado_revision']] ?>"><?= $e($p['estado_revision']) ?></span>
                  </div>
                  <small><?= $e($folio) ?> · <?= $e($p['nombre_area']) ?><?= $p['coord_x'] === null || $p['coord_y'] === null ? ' · Sin ubicación en croquis' : '' ?></small>
                  <?php if ($p['descripcion']): ?><small><?= $e($p['descripcion']) ?></small><?php endif; ?>
                  <small>Próx. revisión: <?= $p['fecha_proxima_revision'] ? date('d M Y', strtotime($p['fecha_proxima_revision'])) : '—' ?></small>
                  <div class="mt-2 d-flex gap-1">
                    <a class="btn-mini text-decoration-none" href="<?= $e($PAGINA) ?>?ver=<?= (int)$p['id_senalizacion'] ?>"><i class="fas fa-eye me-1"></i>Ver</a>
                    <a class="btn-mini gris text-decoration-none" href="<?= $e($PAGINA) ?>?editar=<?= (int)$p['id_senalizacion'] ?>"><i class="fas fa-pen me-1"></i>Editar</a>
                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar la señal <?= $e($folio) ?>? Esta acción no se puede deshacer.');">
                      <input type="hidden" name="token" value="<?= $TOKEN ?>">
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id_senalizacion" value="<?= (int)$p['id_senalizacion'] ?>">
                      <button class="btn-mini rojo"><i class="fas fa-trash me-1"></i>Eliminar</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <p class="text-muted text-center my-4 <?= $senales ? 'd-none' : '' ?>" id="sinResultados">
              Aún no hay señalizaciones registradas en el <?= $e($NIVEL) ?>.
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== Modal: Agregar señal ===== -->
    <div class="modal fade" id="modalAgregar" tabindex="-1">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="post" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-triangle-exclamation me-2"></i>Agregar señalización · <?= $e($NIVEL) ?></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="token" value="<?= $TOKEN ?>">
            <input type="hidden" name="accion" value="agregar">
            <div class="row g-4">
              <div class="col-lg-6"><?= camposFormulario([], $areas, $e) ?></div>
              <div class="col-lg-6"><?= selectorCroquis([], $CROQUIS, $e) ?></div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-dark" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-accion rojo"><i class="fas fa-save me-1"></i> Guardar</button>
          </div>
        </form>
      </div>
    </div>
<?php endif; ?>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // ---------- Selector de posición: clic en el croquis = posición de la señal (en %) ----------
    document.querySelectorAll('.selector-croquis').forEach(sel => {
      const form = sel.closest('form'), pin = sel.querySelector('.pin-nuevo');
      sel.addEventListener('click', ev => {
        const r = sel.getBoundingClientRect();
        const x = Math.round((ev.clientX - r.left) / r.width * 10000) / 100;
        const y = Math.round((ev.clientY - r.top) / r.height * 10000) / 100;
        form.coord_x.value = x; form.coord_y.value = y;
        pin.style.left = x + '%'; pin.style.top = y + '%'; pin.classList.remove('d-none');
      });
      // Avisa antes de enviar si falta marcar la señal en el croquis
      form.addEventListener('submit', ev => {
        if (!form.coord_x.value) { ev.preventDefault(); alert('Da clic en el croquis para marcar dónde está la señal.'); }
      });
    });

    // ---------- Lista: buscador y resaltar el pin ----------
    const buscador = document.getElementById('buscador');
    if (buscador) {
      const items = document.querySelectorAll('.item-senal');
      buscador.addEventListener('input', () => {
        const t = buscador.value.toLowerCase().trim(); let visibles = 0;
        items.forEach(it => { const ok = !t || it.dataset.texto.includes(t); it.classList.toggle('d-none', !ok); if (ok) visibles++; });
        const sin = document.getElementById('sinResultados');
        sin.classList.toggle('d-none', visibles > 0);
        if (items.length) sin.textContent = 'No hay señales que coincidan con la búsqueda.';
      });
      items.forEach(it => it.addEventListener('click', ev => {
        if (ev.target.closest('a, button, form')) return;
        document.querySelectorAll('.pin').forEach(p => p.classList.toggle('resaltado', p.dataset.id === it.dataset.id));
      }));
    }
  </script>
</body>
</html>