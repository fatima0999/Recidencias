<?php
// =========================================================
// SIPV - Rutas de evacuación de Segundo Nivel
// Un solo archivo con tres vistas:
//   rutas.php              -> croquis con las rutas + lista (agregar, eliminar)
//   rutas.php?ver=ID       -> ficha de la ruta
//   rutas.php?editar=ID    -> formulario para editar la ruta (y volver a trazarla)
// Usa tb_rutas_evacuacion con la columna "trazo" (puntos x,y en % separados por espacio).
// El piso de la ruta es el de su área de origen.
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

if (empty($_SESSION['token_rutas'])) $_SESSION['token_rutas'] = bin2hex(random_bytes(16));
$TOKEN = $_SESSION['token_rutas'];

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];
function folioRE($id) { return 'RE-' . str_pad((int)$id, 3, '0', STR_PAD_LEFT); }

$SQL_ESTADO = "
    CASE
        WHEN r.fecha_proxima_revision IS NULL THEN 'Sin fecha'
        WHEN r.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
        WHEN r.fecha_proxima_revision <= CURRENT_DATE + $DIAS_POR_VENCER THEN 'Por vencer'
        ELSE 'Al corriente'
    END";

// Áreas de este piso (origen) y de todos los pisos (destino)
$resAreas = pg_query_params($cn,
    "SELECT id_area, nombre_area FROM tb_areas WHERE nivel = $1 AND activo IS NOT FALSE ORDER BY nombre_area", [$NIVEL]);
$areas = $resAreas ? (pg_fetch_all($resAreas) ?: []) : [];
$idsAreas = array_column($areas, 'id_area');
$resTodas = pg_query($cn, "SELECT id_area, nombre_area, nivel FROM tb_areas WHERE activo IS NOT FALSE ORDER BY nivel, nombre_area");
$todasAreas = $resTodas ? (pg_fetch_all($resTodas) ?: []) : [];
$idsTodas = array_column($todasAreas, 'id_area');

// ¿Ya existe la columna trazo? (se agrega con 01_rutas_evacuacion.sql)
$hayTrazo = pg_fetch_result(pg_query($cn,
    "SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_name = 'tb_rutas_evacuacion' AND column_name = 'trazo')"), 0, 0) === 't';

// Trae las rutas de este piso (una si se da $id)
function obtenerRutas($cn, $NIVEL, $SQL_ESTADO, $id = null) {
    $r = pg_query_params($cn, "
        SELECT r.*, $SQL_ESTADO AS estado_revision,
               ao.nombre_area AS area_origen, ao.nivel,
               ad.nombre_area AS area_destino, ad.nivel AS nivel_destino
        FROM tb_rutas_evacuacion r
        JOIN tb_areas ao ON ao.id_area = r.id_area_origen
        LEFT JOIN tb_areas ad ON ad.id_area = r.id_area_destino
        WHERE ao.nivel = $1 AND ($2::int IS NULL OR r.id_ruta = $2::int)
        ORDER BY r.fecha_proxima_revision ASC NULLS LAST, r.id_ruta", [$NIVEL, $id]);
    return $r ? (pg_fetch_all($r) ?: []) : [];
}
function nombreRuta($r) { return ($r['area_origen'] ?? 'Sin origen') . ' → ' . ($r['area_destino'] ?? 'Sin destino'); }

// Lee y valida el formulario (agregar y editar)
function leerFormulario($idsAreas, $idsTodas, $dir) {
    $f = fn($k) => trim($_POST[$k] ?? '') === '' ? null : trim($_POST[$k]);
    $d = [
        'id_area_origen' => $f('id_area_origen'), 'id_area_destino' => $f('id_area_destino'),
        'descripcion_ruta' => $f('descripcion_ruta'), 'distancia_metros' => $f('distancia_metros'),
        'estado' => $f('estado'), 'senalizacion' => $f('senalizacion'),
        'fecha_ultima_revision' => $f('fecha_ultima_revision'), 'fecha_proxima_revision' => $f('fecha_proxima_revision'),
        'trazo' => $f('trazo'), 'observaciones' => $f('observaciones'),
    ];
    $err = [];
    if (!in_array($d['id_area_origen'], $idsAreas, true)) $err[] = 'elige el área de origen (de este piso)';
    if ($d['id_area_destino'] !== null && !in_array($d['id_area_destino'], $idsTodas, true)) $err[] = 'el área de destino no es válida';
    if ($d['distancia_metros'] !== null && (!is_numeric($d['distancia_metros']) || $d['distancia_metros'] <= 0))
        $err[] = 'la distancia debe ser un número mayor a 0';
    if ($d['estado'] !== null && !in_array($d['estado'], ['Bueno', 'Regular', 'Malo'], true)) $err[] = 'el estado no es válido';
    if ($d['senalizacion'] !== null && !in_array($d['senalizacion'], ['Visible', 'Deteriorada', 'Sin señalización'], true)) $err[] = 'la señalización no es válida';
    // Trazo: mínimo 2 puntos "x,y" entre 0 y 100
    $pts = $d['trazo'] ? preg_split('/\s+/', $d['trazo']) : [];
    $trazoOk = count($pts) >= 2;
    foreach ($pts as $p) {
        $xy = explode(',', $p);
        if (count($xy) !== 2 || !is_numeric($xy[0]) || !is_numeric($xy[1]) || $xy[0] < 0 || $xy[0] > 100 || $xy[1] < 0 || $xy[1] > 100) $trazoOk = false;
    }
    if (!$trazoOk) $err[] = 'traza la ruta en el croquis (mínimo 2 puntos)';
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
            $nombre = 'ruta_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            if (move_uploaded_file($arch['tmp_name'], $dir . '/archivos/' . $nombre)) $d['evidencia_foto'] = 'archivos/' . $nombre;
            else $err[] = 'no se pudo guardar la foto';
        }
    }
    return [$d, $err];
}

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id = (int)($_POST['id_ruta'] ?? 0);
    $destino = $PAGINA;
    $msg = ['tipo' => 'danger', 'texto' => 'No se pudo completar la acción.'];

    if (!hash_equals($TOKEN, $_POST['token'] ?? '')) {
        $msg['texto'] = 'La sesión expiró, intenta de nuevo.';

    } elseif (!$hayTrazo) {
        $msg['texto'] = 'Primero ejecuta 01_rutas_evacuacion.sql en pgAdmin (agrega la columna trazo).';

    } elseif ($accion === 'agregar') {
        [$d, $err] = leerFormulario($idsAreas, $idsTodas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
        } else {
            $cols = array_keys($d);
            $ok = pg_query_params($cn,
                'INSERT INTO tb_rutas_evacuacion (' . implode(', ', $cols) . ') VALUES (' .
                implode(', ', array_map(fn($n) => '$' . $n, range(1, count($cols)))) . ') RETURNING id_ruta', array_values($d));
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Ruta ' . folioRE(pg_fetch_result($ok, 0, 0)) . ' registrada correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al guardar: ' . pg_last_error($cn)];
        }

    } elseif ($accion === 'actualizar' && obtenerRutas($cn, $NIVEL, $SQL_ESTADO, $id)) {
        [$d, $err] = leerFormulario($idsAreas, $idsTodas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
            $destino = "$PAGINA?editar=$id";
        } else {
            $sets = []; $vals = [];
            foreach ($d as $col => $val) { $vals[] = $val; $sets[] = "$col = $" . count($vals); }
            $vals[] = $id;
            $ok = pg_query_params($cn,
                'UPDATE tb_rutas_evacuacion SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id_ruta = $' . count($vals), $vals);
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Ruta actualizada correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al actualizar: ' . pg_last_error($cn)];
            $destino = $ok ? "$PAGINA?ver=$id" : "$PAGINA?editar=$id";
        }

    } elseif ($accion === 'eliminar' && obtenerRutas($cn, $NIVEL, $SQL_ESTADO, $id)) {
        $ok = pg_query_params($cn, 'DELETE FROM tb_rutas_evacuacion WHERE id_ruta = $1', [$id]);
        $msg = $ok ? ['tipo' => 'success', 'texto' => 'Ruta ' . folioRE($id) . ' eliminada.']
                   : ['tipo' => 'danger',  'texto' => 'No se pudo eliminar la ruta: ' . pg_last_error($cn)];
    }

    $_SESSION['msg_rutas'] = $msg;
    header('Location: ' . $destino);
    exit;
}
$msg = $_SESSION['msg_rutas'] ?? null;
unset($_SESSION['msg_rutas']);

// ---------- ¿Qué vista se muestra? ----------
$vista = isset($_GET['ver']) ? 'ver' : (isset($_GET['editar']) ? 'editar' : 'lista');
if ($vista === 'lista') {
    $rutas = obtenerRutas($cn, $NIVEL, $SQL_ESTADO);
} else {
    $x = obtenerRutas($cn, $NIVEL, $SQL_ESTADO, (int)($_GET['ver'] ?? $_GET['editar']))[0] ?? null;
}

// Lienzo con el croquis y las rutas dibujadas (SVG). $rutas: [[trazo, clase, id, nombre], ...]
function lienzoRutas($CROQUIS, $rutas, $e, $id = 'lienzo', $clic = false) {
    ob_start(); ?>
    <div class="lienzo <?= $clic ? 'trazable' : '' ?>" id="<?= $e($id) ?>">
      <img src="<?= $e($CROQUIS) ?>" alt="Croquis">
      <svg class="capa-rutas" data-rutas="<?= $e(json_encode($rutas, JSON_UNESCAPED_UNICODE)) ?>"></svg>
    </div>
    <?php return ob_get_clean();
}

// Campos del formulario (agregar y editar)
function camposFormulario($x, $areas, $todasAreas, $e) {
    $v = fn($k) => $e($x[$k] ?? '');
    $sel = fn($k, $val) => (string)($x[$k] ?? '') === (string)$val ? 'selected' : '';
    ob_start(); ?>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Área de origen *</label>
        <select name="id_area_origen" class="form-select" required>
          <option value="">Selecciona un área</option>
          <?php foreach ($areas as $ar): ?>
            <option value="<?= (int)$ar['id_area'] ?>" <?= $sel('id_area_origen', $ar['id_area']) ?>><?= $e($ar['nombre_area']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6">
        <label class="form-label">Área de destino</label>
        <select name="id_area_destino" class="form-select">
          <option value="">Sin destino</option>
          <?php $grupo = null; foreach ($todasAreas as $ar):
              if ($ar['nivel'] !== $grupo) { if ($grupo !== null) echo '</optgroup>'; $grupo = $ar['nivel']; echo '<optgroup label="' . $e($grupo ?: 'Sin nivel') . '">'; } ?>
            <option value="<?= (int)$ar['id_area'] ?>" <?= $sel('id_area_destino', $ar['id_area']) ?>><?= $e($ar['nombre_area']) ?></option>
          <?php endforeach; if ($grupo !== null) echo '</optgroup>'; ?>
        </select>
      </div>
      <div class="col-12">
        <label class="form-label">Descripción de la ruta</label>
        <input type="text" name="descripcion_ruta" class="form-control" placeholder="Ej. Por el pasillo central hacia la escalera de emergencia" value="<?= $v('descripcion_ruta') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Distancia (m)</label>
        <input type="number" name="distancia_metros" class="form-control" min="0.01" step="0.01" value="<?= $v('distancia_metros') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Estado</label>
        <select name="estado" class="form-select">
          <option value="">—</option>
          <?php foreach (['Bueno', 'Regular', 'Malo'] as $op): ?><option <?= $sel('estado', $op) ?>><?= $op ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label">Señalización</label>
        <select name="senalizacion" class="form-select">
          <option value="">—</option>
          <?php foreach (['Visible', 'Deteriorada', 'Sin señalización'] as $op): ?><option <?= $sel('senalizacion', $op) ?>><?= $op ?></option><?php endforeach; ?>
        </select>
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

// Bloque para trazar la ruta en el croquis
function trazador($x, $CROQUIS, $e, $id) {
    ob_start(); ?>
    <label class="form-label">Trazo de la ruta * <small class="text-muted fw-normal">(da clic desde el origen hasta la salida; el último clic es la punta de la flecha)</small></label>
    <?= lienzoRutas($CROQUIS, [], $e, $id, true) ?>
    <input type="hidden" name="trazo" value="<?= $e($x['trazo'] ?? '') ?>">
    <div class="d-flex gap-2 mt-2">
      <button type="button" class="btn-mini" data-accion="deshacer"><i class="fas fa-rotate-left me-1"></i>Deshacer punto</button>
      <button type="button" class="btn-mini" data-accion="limpiar"><i class="fas fa-eraser me-1"></i>Limpiar trazo</button>
    </div>
    <?php return ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Rutas de evacuación · <?= $e($NIVEL) ?></title>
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

    /* Croquis con rutas */
    .capa-rutas { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .ruta { cursor: pointer; }
    .ruta .linea { fill: none; stroke-width: 5; stroke-linecap: round; stroke-linejoin: round; }
    .ruta .zona-clic { fill: none; stroke: transparent; stroke-width: 22; }
    .ruta .inicio { stroke: #fff; stroke-width: 2; }
    .ruta:hover .linea { stroke-width: 7; }
    .ruta.resaltada .linea { stroke-width: 8; stroke-dasharray: 14 8; animation: avanzar .8s linear infinite; }
    @keyframes avanzar { to { stroke-dashoffset: -22; } }
    .st-corriente { stroke: var(--corriente); } .fl-corriente { fill: var(--corriente); }
    .st-porvencer { stroke: var(--porvencer); } .fl-porvencer { fill: var(--porvencer); }
    .st-vencido { stroke: var(--vencido); } .fl-vencido { fill: var(--vencido); }
    .st-sinfecha { stroke: var(--sinfecha); } .fl-sinfecha { fill: var(--sinfecha); }
    .st-nuevo { stroke: #0d6efd; } .fl-nuevo { fill: #0d6efd; }
    .lienzo.trazable { border: 1px solid #111; border-radius: 4px; cursor: crosshair; }
    .lienzo.trazable .capa-rutas { pointer-events: none; }
    .vertice { fill: #fff; stroke: #0d6efd; stroke-width: 2; }
    .marco-croquis { border: 1px solid #111; border-radius: 4px; margin: 1rem; }
    .lienzo { position: relative; }
    .lienzo img { width: 100%; display: block; user-select: none; }
    .leyenda { display: flex; flex-wrap: wrap; gap: 1rem; font-size: .9rem; padding: 0 1rem 1rem; }
    .leyenda i { font-size: .7rem; margin-right: .25rem; }
    .txt-corriente { color: var(--corriente); } .txt-porvencer { color: var(--porvencer); }
    .txt-vencido { color: var(--vencido); } .txt-sinfecha { color: var(--sinfecha); }

    /* Lista de rutas */
    .item-ruta { border: 1px solid #ddd; border-left: 5px solid var(--sinfecha); border-radius: 6px; padding: .6rem .75rem; margin-bottom: .6rem; cursor: pointer; }
    .item-ruta:hover { background: #f7f7f7; }
    .item-ruta.corriente { border-left-color: var(--corriente); } .item-ruta.porvencer { border-left-color: var(--porvencer); }
    .item-ruta.vencido { border-left-color: var(--vencido); }
    .item-ruta .nombre { font-weight: 700; }
    .item-ruta small { color: #666; display: block; }
    .estado { font-weight: 700; padding: .2rem .6rem; border-radius: 6px; font-size: .8rem; white-space: nowrap; }
    .estado.corriente { color: #146c43; background: #e8f5ee; } .estado.porvencer { color: #8a6100; background: #fff3cd; }
    .estado.vencido { color: #b02a37; background: #fdeaec; } .estado.sinfecha { color: #555; background: #f0f0f0; }
    .btn-mini { font-size: .8rem; font-weight: 700; padding: .15rem .55rem; border-radius: 6px; border: 1.5px solid #111; background: #fff; color: #111; }
    .btn-mini:hover { background: #111; color: #fff; }
    .btn-mini.gris { color: #6c757d; border-color: #c8c8c8; } .btn-mini.gris:hover { background: #6c757d; color: #fff; }
    .btn-mini.rojo { color: var(--rojo-audi); border-color: var(--rojo-audi); } .btn-mini.rojo:hover { background: var(--rojo-audi); color: #fff; }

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
      <div class="nav-titulo">Rutas de evacuación · <?= $e($NIVEL) ?></div>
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
        <a class="nav-link activo" href="<?= $e($PAGINA) ?>"><i class="fas fa-person-walking-arrow-right"></i>Rutas de evacuación</a>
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

    <?php if (!$hayTrazo): ?>
      <div class="alert alert-warning">Falta la columna <b>trazo</b> en <b>tb_rutas_evacuacion</b>. Ejecuta <b>01_rutas_evacuacion.sql</b> en pgAdmin para poder dibujar y guardar rutas.</div>
    <?php endif; ?>
    <?php if ($msg): ?>
      <div class="alert alert-<?= $e($msg['tipo']) ?> alert-dismissible fade show <?= $vista !== 'lista' ? 'ficha' : '' ?>">
        <?= $e($msg['texto']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

<?php if ($vista !== 'lista' && !$x): ?>
    <div class="ficha">
      <div class="alert alert-warning">No se encontró la ruta en <?= $e($NIVEL) ?>.</div>
      <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
    </div>

<?php elseif ($vista === 'ver'):
    $f = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '—';
    $datos = [
        'ID' => folioRE($x['id_ruta']), 'Piso' => $x['nivel'],
        'Área de origen' => $x['area_origen'],
        'Área de destino' => $x['area_destino'] ? $x['area_destino'] . ($x['nivel_destino'] !== $x['nivel'] ? ' (' . $x['nivel_destino'] . ')' : '') : null,
        'Descripción' => $x['descripcion_ruta'], 'Distancia' => $x['distancia_metros'] ? (float)$x['distancia_metros'] . ' m' : null,
        'Estado' => $x['estado'], 'Señalización' => $x['senalizacion'],
        'Última revisión' => $f($x['fecha_ultima_revision']), 'Próxima revisión' => $f($x['fecha_proxima_revision']),
        'Observaciones' => $x['observaciones'],
    ];
    $resH = @pg_query_params($cn, "SELECT fecha_revision, tipo_revision, resultado FROM tb_revisiones
                                    WHERE tipo_activo = 'rutas_evacuacion' AND id_activo = $1 ORDER BY fecha_revision DESC", [(int)$x['id_ruta']]);
    $historial = $resH ? (pg_fetch_all($resH) ?: []) : [];
?>
    <!-- ================= Ficha de la ruta ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Ruta de evacuación</h1>
        <div class="num"><?= $e(nombreRuta($x)) ?></div>
        <span class="estado <?= $claseEstado[$x['estado_revision']] ?>"><?= $e($x['estado_revision']) ?></span>
      </div>
      <div class="bloque">
        <div class="bloque-titulo">Información de la ruta</div>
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
        <div class="bloque-titulo">Trazo en el croquis</div>
        <div class="p-3">
          <?= lienzoRutas($CROQUIS, [[$x['trazo'] ?? '', $claseEstado[$x['estado_revision']], (int)$x['id_ruta'], nombreRuta($x)]], $e, 'lienzoFicha') ?>
          <?php if (empty($x['trazo'])): ?><p class="text-muted mt-2 mb-0">Esta ruta todavía no tiene trazo.</p><?php endif; ?>
        </div>
      </div>
      <?php if ($historial): ?>
      <div class="bloque">
        <div class="bloque-titulo">Historial de revisiones</div>
        <div class="table-responsive p-3">
          <table class="table table-sm mb-0">
            <tr><th>Fecha</th><th>Tipo</th><th>Resultado</th></tr>
            <?php foreach ($historial as $h): ?>
              <tr><td><?= $f($h['fecha_revision']) ?></td><td><?= $e(ucfirst($h['tipo_revision'])) ?></td><td><?= $e(ucfirst(str_replace('_', ' ', $h['resultado']))) ?></td></tr>
            <?php endforeach; ?>
          </table>
        </div>
      </div>
      <?php endif; ?>
      <div class="bloque p-3 text-center">
        <a href="<?= $e($PAGINA) ?>?editar=<?= (int)$x['id_ruta'] ?>" class="btn btn-accion rojo me-2">Editar ruta</a>
        <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
      </div>
    </div>

<?php elseif ($vista === 'editar'): ?>
    <!-- ================= Editar ruta ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Editar ruta de evacuación</h1>
        <div class="num"><?= $e(folioRE($x['id_ruta'])) ?></div>
      </div>
      <form class="bloque form-ruta" method="post" enctype="multipart/form-data">
        <div class="bloque-titulo">Datos de la ruta</div>
        <div class="p-3">
          <input type="hidden" name="token" value="<?= $TOKEN ?>">
          <input type="hidden" name="accion" value="actualizar">
          <input type="hidden" name="id_ruta" value="<?= (int)$x['id_ruta'] ?>">
          <?= camposFormulario($x, $areas, $todasAreas, $e) ?>
          <div class="mt-3"><?= trazador($x, $CROQUIS, $e, 'trazadorEditar') ?></div>
        </div>
        <div class="p-3 text-center border-top">
          <button type="submit" class="btn btn-accion rojo me-2"><i class="fas fa-save me-1"></i> Guardar cambios</button>
          <a href="<?= $e($PAGINA) ?>?ver=<?= (int)$x['id_ruta'] ?>" class="btn btn-accion">Cancelar</a>
        </div>
      </form>
    </div>

<?php else: ?>
    <!-- ================= Croquis + lista ================= -->
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="caja">
          <div class="caja-cabecera">Croquis de <?= $e($NIVEL) ?> · rutas de evacuación</div>
          <div class="marco-croquis">
            <?= lienzoRutas($CROQUIS, array_map(fn($r) => [$r['trazo'] ?? '', $claseEstado[$r['estado_revision']], (int)$r['id_ruta'], nombreRuta($r)], $rutas), $e) ?>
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
            <span>Rutas de evacuación</span>
            <button class="btn-rojo-borde" data-bs-toggle="modal" data-bs-target="#modalAgregar"><i class="fas fa-plus me-1"></i>Agregar ruta</button>
          </div>
          <div class="p-3">
            <input type="text" class="form-control mb-3" id="buscador" placeholder="Buscar folio, origen, destino o descripción">
            <div id="listaRutas">
              <?php foreach ($rutas as $r): $folio = folioRE($r['id_ruta']); ?>
                <div class="item-ruta <?= $claseEstado[$r['estado_revision']] ?>" data-id="<?= (int)$r['id_ruta'] ?>"
                     data-texto="<?= $e(mb_strtolower($folio . ' ' . nombreRuta($r) . ' ' . $r['descripcion_ruta'])) ?>">
                  <div class="d-flex justify-content-between align-items-start gap-2">
                    <span class="nombre"><?= $e(nombreRuta($r)) ?></span>
                    <span class="estado <?= $claseEstado[$r['estado_revision']] ?>"><?= $e($r['estado_revision']) ?></span>
                  </div>
                  <small><?= $e($folio) ?><?= $r['distancia_metros'] ? ' · ' . $e((float)$r['distancia_metros']) . ' m' : '' ?><?= empty($r['trazo']) ? ' · Sin trazo en croquis' : '' ?></small>
                  <small>Próx. revisión: <?= $r['fecha_proxima_revision'] ? date('d M Y', strtotime($r['fecha_proxima_revision'])) : '—' ?></small>
                  <div class="mt-2 d-flex gap-1">
                    <a class="btn-mini text-decoration-none" href="<?= $e($PAGINA) ?>?ver=<?= (int)$r['id_ruta'] ?>"><i class="fas fa-eye me-1"></i>Ver</a>
                    <a class="btn-mini gris text-decoration-none" href="<?= $e($PAGINA) ?>?editar=<?= (int)$r['id_ruta'] ?>"><i class="fas fa-pen me-1"></i>Editar</a>
                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar la ruta <?= $e($folio) ?>? Esta acción no se puede deshacer.');">
                      <input type="hidden" name="token" value="<?= $TOKEN ?>">
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id_ruta" value="<?= (int)$r['id_ruta'] ?>">
                      <button class="btn-mini rojo"><i class="fas fa-trash me-1"></i>Eliminar</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <p class="text-muted text-center my-4 <?= $rutas ? 'd-none' : '' ?>" id="sinResultados">
              Aún no hay rutas de evacuación registradas en el <?= $e($NIVEL) ?>.
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== Modal: Agregar ruta ===== -->
    <div class="modal fade" id="modalAgregar" tabindex="-1">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content form-ruta" method="post" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-person-walking-arrow-right me-2"></i>Agregar ruta de evacuación · <?= $e($NIVEL) ?></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="token" value="<?= $TOKEN ?>">
            <input type="hidden" name="accion" value="agregar">
            <div class="row g-4">
              <div class="col-lg-6"><?= camposFormulario([], $areas, $todasAreas, $e) ?></div>
              <div class="col-lg-6"><?= trazador([], $CROQUIS, $e, 'trazadorAgregar') ?></div>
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
    const SVG_NS = 'http://www.w3.org/2000/svg';
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const leerTrazo = (t) => (t || '').trim().split(/\s+/).map(p => p.split(',').map(Number)).filter(p => p.length === 2 && !p.some(isNaN));
    const MARCAS = ['corriente', 'porvencer', 'vencido', 'sinfecha', 'nuevo'].map(c =>
      `<marker id="fl-${c}" viewBox="0 0 10 10" refX="6" refY="5" markerWidth="4" markerHeight="4" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" class="fl-${c}"/></marker>`).join('');

    // Dibuja en un lienzo las rutas [[trazo, clase, id, nombre], ...] (en %, se convierten a pixeles)
    function dibujar(lienzo, rutas, vertices = false) {
      const img = lienzo.querySelector('img'), svg = lienzo.querySelector('svg');
      const w = img.clientWidth, h = img.clientHeight;
      if (!w || !h) return;
      svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
      let html = `<defs>${MARCAS}</defs>`;
      rutas.forEach(([trazo, clase, id, nombre]) => {
        const p = leerTrazo(trazo); if (!p.length) return;
        const pts = p.map(([x, y]) => `${x * w / 100},${y * h / 100}`).join(' ');
        html += `<g class="ruta" data-id="${id}"><title>${esc(nombre)}</title>
          ${p.length > 1 ? `<polyline class="zona-clic" points="${pts}"/><polyline class="linea st-${clase}" points="${pts}" marker-end="url(#fl-${clase})"/>` : ''}
          <circle class="inicio fl-${clase}" cx="${p[0][0] * w / 100}" cy="${p[0][1] * h / 100}" r="7"/>
          ${vertices ? p.map(([x, y]) => `<circle class="vertice" cx="${x * w / 100}" cy="${y * h / 100}" r="4"/>`).join('') : ''}</g>`;
      });
      svg.innerHTML = html;
    }

    // Lienzos de solo ver (lista y ficha): clic en una ruta abre su ficha
    document.querySelectorAll('.lienzo:not(.trazable)').forEach(lienzo => {
      const rutas = JSON.parse(lienzo.querySelector('svg').dataset.rutas);
      const pintar = () => dibujar(lienzo, rutas);
      lienzo.querySelector('img').complete ? pintar() : lienzo.querySelector('img').addEventListener('load', pintar);
      window.addEventListener('resize', pintar);
      lienzo.addEventListener('click', ev => {
        const g = ev.target.closest('.ruta');
        if (g && lienzo.id === 'lienzo') location.href = '?ver=' + g.dataset.id;
      });
    });

    // Trazadores (agregar y editar): cada clic agrega un punto
    document.querySelectorAll('.form-ruta').forEach(form => {
      const lienzo = form.querySelector('.lienzo.trazable'), campo = form.trazo;
      let puntos = leerTrazo(campo.value);
      const pintar = () => { campo.value = puntos.map(p => p.join(',')).join(' '); dibujar(lienzo, [[campo.value, 'nuevo', 0, 'Ruta']], true); };
      lienzo.querySelector('img').complete ? pintar() : lienzo.querySelector('img').addEventListener('load', pintar);
      form.closest('.modal')?.addEventListener('shown.bs.modal', pintar);   // el modal mide 0 hasta que se abre
      window.addEventListener('resize', pintar);
      lienzo.addEventListener('click', ev => {
        const r = lienzo.getBoundingClientRect();
        puntos.push([Math.round((ev.clientX - r.left) / r.width * 10000) / 100, Math.round((ev.clientY - r.top) / r.height * 10000) / 100]);
        pintar();
      });
      form.querySelector('[data-accion="deshacer"]').addEventListener('click', () => { puntos.pop(); pintar(); });
      form.querySelector('[data-accion="limpiar"]').addEventListener('click', () => { puntos = []; pintar(); });
      form.addEventListener('submit', ev => {
        if (puntos.length < 2) { ev.preventDefault(); alert('Traza la ruta en el croquis: da al menos 2 clics (origen y salida).'); }
      });
    });

    // Lista: buscador y resaltar la ruta en el croquis
    const buscador = document.getElementById('buscador');
    if (buscador) {
      const items = document.querySelectorAll('.item-ruta');
      buscador.addEventListener('input', () => {
        const t = buscador.value.toLowerCase().trim(); let visibles = 0;
        items.forEach(it => { const ok = !t || it.dataset.texto.includes(t); it.classList.toggle('d-none', !ok); if (ok) visibles++; });
        const sin = document.getElementById('sinResultados');
        sin.classList.toggle('d-none', visibles > 0);
        if (items.length) sin.textContent = 'No hay rutas que coincidan con la búsqueda.';
      });
      items.forEach(it => it.addEventListener('click', ev => {
        if (ev.target.closest('a, button, form')) return;
        const g = document.querySelector(`#lienzo .ruta[data-id="${it.dataset.id}"]`);
        if (g) { g.classList.add('resaltada'); setTimeout(() => g.classList.remove('resaltada'), 2500); }
      }));
    }
  </script>
</body>
</html>