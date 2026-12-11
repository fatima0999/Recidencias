<?php
// =========================================================
// SIPV - Puntos de reunión de Segundo Nivel
// Un solo archivo con tres vistas:
//   puntos.php              -> croquis + lista (agregar, eliminar)
//   puntos.php?ver=ID       -> ficha del punto de reunión
//   puntos.php?editar=ID    -> formulario para editar el punto (y moverlo en el croquis)
// Usa tb_puntos_reunion (con nivel, pos_x, pos_y) y tb_areas_puntos_reunion (áreas del punto).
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

// Imagen del croquis de este piso (la misma que usa el módulo general de puntos)
$CROQUIS = $RAIZ . 'activos/TODASLAS AREASACTI/puntos/cuatro.jpeg';

/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { header('Location: ' . $RAIZ . 'index.php'); exit; }
*/
$cn = (new Conexion())->conectar();
$PAGINA = strtok($_SERVER['REQUEST_URI'], '?');

if (empty($_SESSION['token_puntos'])) $_SESSION['token_puntos'] = bin2hex(random_bytes(16));
$TOKEN = $_SESSION['token_puntos'];

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];
function folioPR($id) { return 'PR-' . str_pad((int)$id, 3, '0', STR_PAD_LEFT); }

$SQL_ESTADO = "
    CASE
        WHEN p.fecha_proxima_revision IS NULL THEN 'Sin fecha'
        WHEN p.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
        WHEN p.fecha_proxima_revision <= CURRENT_DATE + $DIAS_POR_VENCER THEN 'Por vencer'
        ELSE 'Al corriente'
    END";

// Áreas de este piso
$resAreas = pg_query_params($cn,
    "SELECT id_area, nombre_area FROM tb_areas WHERE nivel = $1 AND activo IS NOT FALSE ORDER BY nombre_area", [$NIVEL]);
$areas = $resAreas ? (pg_fetch_all($resAreas) ?: []) : [];
$idsAreas = array_column($areas, 'id_area');

// Trae los puntos de este piso (uno si se da $id)
function obtenerPuntos($cn, $NIVEL, $SQL_ESTADO, $id = null) {
    $r = pg_query_params($cn, "
        SELECT p.*, $SQL_ESTADO AS estado_revision,
               COALESCE(string_agg(a.nombre_area, ', ' ORDER BY a.nombre_area), '') AS areas,
               COALESCE(string_agg(a.id_area::text, ',' ORDER BY a.nombre_area), '') AS ids_areas
        FROM tb_puntos_reunion p
        LEFT JOIN tb_areas_puntos_reunion ap ON ap.id_punto = p.id_punto
        LEFT JOIN tb_areas a ON a.id_area = ap.id_area
        WHERE p.nivel = $1 AND ($2::int IS NULL OR p.id_punto = $2::int)
        GROUP BY p.id_punto
        ORDER BY p.fecha_proxima_revision ASC NULLS LAST, p.nombre_punto", [$NIVEL, $id]);
    return $r ? (pg_fetch_all($r) ?: []) : [];
}

// Lee y valida el formulario (agregar y editar)
function leerFormulario($idsAreas, $dir) {
    $f = fn($k) => trim($_POST[$k] ?? '') === '' ? null : trim($_POST[$k]);
    $d = [
        'nombre_punto' => $f('nombre_punto'), 'ubicacion' => $f('ubicacion'),
        'capacidad_personas' => $f('capacidad_personas'), 'estado' => $f('estado'),
        'senalizacion' => $f('senalizacion'),
        'fecha_ultima_revision' => $f('fecha_ultima_revision'), 'fecha_proxima_revision' => $f('fecha_proxima_revision'),
        'pos_x' => $f('pos_x'), 'pos_y' => $f('pos_y'), 'observaciones' => $f('observaciones'),
    ];
    $areasSel = array_values(array_unique(array_map('strval', (array)($_POST['areas'] ?? []))));
    $err = [];
    if (!$d['nombre_punto']) $err[] = 'escribe el nombre del punto';
    if (!$areasSel) $err[] = 'elige al menos un área';
    foreach ($areasSel as $a) if (!in_array($a, $idsAreas, true)) { $err[] = 'hay un área que no es de este piso'; break; }
    if ($d['capacidad_personas'] !== null && (!ctype_digit($d['capacidad_personas']) || (int)$d['capacidad_personas'] <= 0))
        $err[] = 'la capacidad debe ser un número entero mayor a 0';
    if ($d['estado'] !== null && !in_array($d['estado'], ['Bueno', 'Regular', 'Malo'], true)) $err[] = 'el estado no es válido';
    if ($d['senalizacion'] !== null && !in_array($d['senalizacion'], ['Visible', 'Deteriorada', 'Sin señalización'], true)) $err[] = 'la señalización no es válida';
    if ($d['pos_x'] === null || $d['pos_y'] === null) $err[] = 'marca en el croquis dónde está el punto';
    elseif (!is_numeric($d['pos_x']) || !is_numeric($d['pos_y']) || $d['pos_x'] < 0 || $d['pos_x'] > 100 || $d['pos_y'] < 0 || $d['pos_y'] > 100)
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
            $nombre = 'punto_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            if (move_uploaded_file($arch['tmp_name'], $dir . '/archivos/' . $nombre)) $d['evidencia_foto'] = 'archivos/' . $nombre;
            else $err[] = 'no se pudo guardar la foto';
        }
    }
    return [$d, $areasSel, $err];
}

// Guarda las áreas del punto (borra las anteriores y pone las nuevas)
function guardarAreas($cn, $idPunto, $areasSel) {
    if (!pg_query_params($cn, 'DELETE FROM tb_areas_puntos_reunion WHERE id_punto = $1', [$idPunto])) return false;
    foreach ($areasSel as $a)
        if (!pg_query_params($cn, 'INSERT INTO tb_areas_puntos_reunion (id_area, id_punto) VALUES ($1, $2)', [$a, $idPunto])) return false;
    return true;
}

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id = (int)($_POST['id_punto'] ?? 0);
    $destino = $PAGINA;
    $msg = ['tipo' => 'danger', 'texto' => 'No se pudo completar la acción.'];

    if (!hash_equals($TOKEN, $_POST['token'] ?? '')) {
        $msg['texto'] = 'La sesión expiró, intenta de nuevo.';

    } elseif ($accion === 'agregar') {
        [$d, $areasSel, $err] = leerFormulario($idsAreas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
        } else {
            $d['nivel'] = $NIVEL;
            $cols = array_keys($d);
            pg_query($cn, 'BEGIN');
            $ok = pg_query_params($cn,
                'INSERT INTO tb_puntos_reunion (' . implode(', ', $cols) . ') VALUES (' .
                implode(', ', array_map(fn($n) => '$' . $n, range(1, count($cols)))) . ') RETURNING id_punto', array_values($d));
            $nuevo = $ok ? (int)pg_fetch_result($ok, 0, 0) : 0;
            $ok = $ok && guardarAreas($cn, $nuevo, $areasSel);
            pg_query($cn, $ok ? 'COMMIT' : 'ROLLBACK');
            $msg = $ok ? ['tipo' => 'success', 'texto' => "Punto de reunión {$d['nombre_punto']} registrado correctamente."]
                       : ['tipo' => 'danger',  'texto' => 'Error al guardar: ' . pg_last_error($cn)];
        }

    } elseif ($accion === 'actualizar' && obtenerPuntos($cn, $NIVEL, $SQL_ESTADO, $id)) {
        [$d, $areasSel, $err] = leerFormulario($idsAreas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
            $destino = "$PAGINA?editar=$id";
        } else {
            $sets = []; $vals = [];
            foreach ($d as $col => $val) { $vals[] = $val; $sets[] = "$col = $" . count($vals); }
            $vals[] = $id;
            pg_query($cn, 'BEGIN');
            $ok = pg_query_params($cn,
                'UPDATE tb_puntos_reunion SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id_punto = $' . count($vals), $vals)
                && guardarAreas($cn, $id, $areasSel);
            pg_query($cn, $ok ? 'COMMIT' : 'ROLLBACK');
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Punto de reunión actualizado correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al actualizar: ' . pg_last_error($cn)];
            $destino = $ok ? "$PAGINA?ver=$id" : "$PAGINA?editar=$id";
        }

    } elseif ($accion === 'eliminar' && obtenerPuntos($cn, $NIVEL, $SQL_ESTADO, $id)) {
        pg_query($cn, 'BEGIN');
        $ok = pg_query_params($cn, 'DELETE FROM tb_areas_puntos_reunion WHERE id_punto = $1', [$id])
           && pg_query_params($cn, 'DELETE FROM tb_puntos_reunion WHERE id_punto = $1', [$id]);
        pg_query($cn, $ok ? 'COMMIT' : 'ROLLBACK');
        $msg = $ok ? ['tipo' => 'success', 'texto' => 'Punto de reunión ' . folioPR($id) . ' eliminado.']
                   : ['tipo' => 'danger',  'texto' => 'No se pudo eliminar el punto: ' . pg_last_error($cn)];
    }

    $_SESSION['msg_puntos'] = $msg;
    header('Location: ' . $destino);
    exit;
}
$msg = $_SESSION['msg_puntos'] ?? null;
unset($_SESSION['msg_puntos']);

// ---------- ¿Qué vista se muestra? ----------
$vista = isset($_GET['ver']) ? 'ver' : (isset($_GET['editar']) ? 'editar' : 'lista');
if ($vista === 'lista') {
    $puntos = obtenerPuntos($cn, $NIVEL, $SQL_ESTADO);
} else {
    $x = obtenerPuntos($cn, $NIVEL, $SQL_ESTADO, (int)($_GET['ver'] ?? $_GET['editar']))[0] ?? null;
}

// Selector de posición: croquis donde se da clic para poner el punto
function selectorCroquis($x, $CROQUIS, $e) {
    $px = $x['pos_x'] ?? ''; $py = $x['pos_y'] ?? '';
    ob_start(); ?>
    <label class="form-label">Ubicación en el croquis * <small class="text-muted fw-normal">(da clic donde está el punto)</small></label>
    <div class="selector-croquis">
      <img src="<?= $e($CROQUIS) ?>" alt="Croquis">
      <div class="pin-nuevo <?= $px === '' ? 'd-none' : '' ?>" style="left: <?= $e($px) ?>%; top: <?= $e($py) ?>%;"></div>
    </div>
    <input type="hidden" name="pos_x" value="<?= $e($px) ?>">
    <input type="hidden" name="pos_y" value="<?= $e($py) ?>">
    <?php return ob_get_clean();
}

// Campos del formulario (agregar y editar)
function camposFormulario($x, $areas, $e) {
    $v = fn($k) => $e($x[$k] ?? '');
    $sel = fn($k, $val) => (string)($x[$k] ?? '') === (string)$val ? 'selected' : '';
    $marcadas = array_filter(explode(',', $x['ids_areas'] ?? ''));
    ob_start(); ?>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Nombre del punto *</label>
        <input type="text" name="nombre_punto" class="form-control" maxlength="100" required value="<?= $v('nombre_punto') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Ubicación (referencia)</label>
        <input type="text" name="ubicacion" class="form-control" maxlength="150" placeholder="Ej. Junto a la escalera norte" value="<?= $v('ubicacion') ?>">
      </div>
      <div class="col-12">
        <label class="form-label">Áreas que usan este punto *</label>
        <div class="areas-check">
          <?php foreach ($areas as $ar): ?>
            <label class="form-check">
              <input class="form-check-input" type="checkbox" name="areas[]" value="<?= (int)$ar['id_area'] ?>"
                     <?= in_array((string)$ar['id_area'], $marcadas, true) ? 'checked' : '' ?>>
              <span class="form-check-label"><?= $e($ar['nombre_area']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="col-md-4">
        <label class="form-label">Capacidad (personas)</label>
        <input type="number" name="capacidad_personas" class="form-control" min="1" step="1" value="<?= $v('capacidad_personas') ?>">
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
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Puntos de reunión · <?= $e($NIVEL) ?></title>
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

    /* Lista de puntos */
    .item-punto { border: 1px solid #ddd; border-left: 5px solid var(--sinfecha); border-radius: 6px; padding: .6rem .75rem; margin-bottom: .6rem; cursor: pointer; }
    .item-punto:hover { background: #f7f7f7; }
    .item-punto.corriente { border-left-color: var(--corriente); } .item-punto.porvencer { border-left-color: var(--porvencer); }
    .item-punto.vencido { border-left-color: var(--vencido); }
    .item-punto .nombre { font-weight: 700; }
    .item-punto small { color: #666; display: block; }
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
      <div class="nav-titulo">Puntos de reunión · <?= $e($NIVEL) ?></div>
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
        <a class="nav-link activo" href="<?= $e($PAGINA) ?>"><i class="fas fa-location-dot"></i>Puntos de reunión</a>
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
      <div class="alert alert-warning">No se encontró el punto de reunión en <?= $e($NIVEL) ?>.</div>
      <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
    </div>

<?php elseif ($vista === 'ver'):
    $f = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '—';
    $datos = [
        'ID' => folioPR($x['id_punto']), 'Nombre' => $x['nombre_punto'],
        'Ubicación' => $x['ubicacion'], 'Áreas' => $x['areas'],
        'Capacidad' => $x['capacidad_personas'] ? $x['capacidad_personas'] . ' personas' : null, 'Estado' => $x['estado'],
        'Señalización' => $x['senalizacion'], 'Piso' => $x['nivel'],
        'Última revisión' => $f($x['fecha_ultima_revision']), 'Próxima revisión' => $f($x['fecha_proxima_revision']),
        'Observaciones' => $x['observaciones'],
    ];
?>
    <!-- ================= Ficha del punto ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Punto de reunión</h1>
        <div class="num"><?= $e($x['nombre_punto']) ?></div>
        <span class="estado <?= $claseEstado[$x['estado_revision']] ?>"><?= $e($x['estado_revision']) ?></span>
      </div>
      <div class="bloque">
        <div class="bloque-titulo">Información del punto de reunión</div>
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
            <?php if ($x['pos_x'] !== null): ?>
              <div class="pin resaltado bg-<?= $claseEstado[$x['estado_revision']] ?>" style="left: <?= $e($x['pos_x']) ?>%; top: <?= $e($x['pos_y']) ?>%;">
                <span class="etiqueta"><?= $e($x['nombre_punto']) ?></span>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="bloque p-3 text-center">
        <a href="<?= $e($PAGINA) ?>?editar=<?= (int)$x['id_punto'] ?>" class="btn btn-accion rojo me-2">Editar punto</a>
        <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
      </div>
    </div>

<?php elseif ($vista === 'editar'): ?>
    <!-- ================= Editar punto ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Editar punto de reunión</h1>
        <div class="num"><?= $e(folioPR($x['id_punto'])) ?></div>
      </div>
      <form class="bloque" method="post" enctype="multipart/form-data">
        <div class="bloque-titulo">Datos del punto de reunión</div>
        <div class="p-3">
          <input type="hidden" name="token" value="<?= $TOKEN ?>">
          <input type="hidden" name="accion" value="actualizar">
          <input type="hidden" name="id_punto" value="<?= (int)$x['id_punto'] ?>">
          <?= camposFormulario($x, $areas, $e) ?>
          <div class="mt-3"><?= selectorCroquis($x, $CROQUIS, $e) ?></div>
        </div>
        <div class="p-3 text-center border-top">
          <button type="submit" class="btn btn-accion rojo me-2"><i class="fas fa-save me-1"></i> Guardar cambios</button>
          <a href="<?= $e($PAGINA) ?>?ver=<?= (int)$x['id_punto'] ?>" class="btn btn-accion">Cancelar</a>
        </div>
      </form>
    </div>

<?php else: ?>
    <!-- ================= Croquis + lista ================= -->
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="caja">
          <div class="caja-cabecera">Croquis de <?= $e($NIVEL) ?> · puntos de reunión</div>
          <div class="marco-croquis">
            <div class="lienzo" id="lienzo">
              <img src="<?= $e($CROQUIS) ?>" alt="Croquis de <?= $e($NIVEL) ?>">
              <?php foreach ($puntos as $p): if ($p['pos_x'] === null || $p['pos_y'] === null) continue; ?>
                <div class="pin bg-<?= $claseEstado[$p['estado_revision']] ?>" data-id="<?= (int)$p['id_punto'] ?>"
                     style="left: <?= $e($p['pos_x']) ?>%; top: <?= $e($p['pos_y']) ?>%;"
                     onclick="location.href='<?= $e($PAGINA) ?>?ver=<?= (int)$p['id_punto'] ?>'">
                  <span class="etiqueta"><?= $e($p['nombre_punto']) ?></span>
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
            <span>Puntos de reunión</span>
            <button class="btn-rojo-borde" data-bs-toggle="modal" data-bs-target="#modalAgregar"><i class="fas fa-plus me-1"></i>Agregar punto de reunión</button>
          </div>
          <div class="p-3">
            <input type="text" class="form-control mb-3" id="buscador" placeholder="Buscar folio, nombre o área">
            <div id="listaPuntos">
              <?php foreach ($puntos as $p): $folio = folioPR($p['id_punto']); ?>
                <div class="item-punto <?= $claseEstado[$p['estado_revision']] ?>" data-id="<?= (int)$p['id_punto'] ?>"
                     data-texto="<?= $e(mb_strtolower($folio . ' ' . $p['nombre_punto'] . ' ' . $p['areas'])) ?>">
                  <div class="d-flex justify-content-between align-items-start gap-2">
                    <span class="nombre"><?= $e($p['nombre_punto']) ?></span>
                    <span class="estado <?= $claseEstado[$p['estado_revision']] ?>"><?= $e($p['estado_revision']) ?></span>
                  </div>
                  <small><?= $e($folio) ?> · <?= $e($p['areas'] ?: 'Sin área') ?></small>
                  <small>Próx. revisión: <?= $p['fecha_proxima_revision'] ? date('d M Y', strtotime($p['fecha_proxima_revision'])) : '—' ?></small>
                  <div class="mt-2 d-flex gap-1">
                    <a class="btn-mini text-decoration-none" href="<?= $e($PAGINA) ?>?ver=<?= (int)$p['id_punto'] ?>"><i class="fas fa-eye me-1"></i>Ver</a>
                    <a class="btn-mini gris text-decoration-none" href="<?= $e($PAGINA) ?>?editar=<?= (int)$p['id_punto'] ?>"><i class="fas fa-pen me-1"></i>Editar</a>
                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar el punto de reunión <?= $e(addslashes($p['nombre_punto'])) ?>? Esta acción no se puede deshacer.');">
                      <input type="hidden" name="token" value="<?= $TOKEN ?>">
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id_punto" value="<?= (int)$p['id_punto'] ?>">
                      <button class="btn-mini rojo"><i class="fas fa-trash me-1"></i>Eliminar</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <p class="text-muted text-center my-4 <?= $puntos ? 'd-none' : '' ?>" id="sinResultados">
              Aún no hay puntos de reunión registrados en el <?= $e($NIVEL) ?>.
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== Modal: Agregar punto ===== -->
    <div class="modal fade" id="modalAgregar" tabindex="-1">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="post" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-location-dot me-2"></i>Agregar punto de reunión · <?= $e($NIVEL) ?></h5>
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
    // ---------- Selector de posición: clic en el croquis = posición del punto (en %) ----------
    document.querySelectorAll('.selector-croquis').forEach(sel => {
      const form = sel.closest('form'), pin = sel.querySelector('.pin-nuevo');
      sel.addEventListener('click', ev => {
        const r = sel.getBoundingClientRect();
        const x = Math.round((ev.clientX - r.left) / r.width * 10000) / 100;
        const y = Math.round((ev.clientY - r.top) / r.height * 10000) / 100;
        form.pos_x.value = x; form.pos_y.value = y;
        pin.style.left = x + '%'; pin.style.top = y + '%'; pin.classList.remove('d-none');
      });
      // Avisa antes de enviar si falta marcar el punto o elegir un área
      form.addEventListener('submit', ev => {
        if (!form.pos_x.value) { ev.preventDefault(); alert('Da clic en el croquis para marcar dónde está el punto de reunión.'); }
        else if (!form.querySelector('input[name="areas[]"]:checked')) { ev.preventDefault(); alert('Elige al menos un área.'); }
      });
    });

    // ---------- Lista: buscador y resaltar el pin ----------
    const buscador = document.getElementById('buscador');
    if (buscador) {
      const items = document.querySelectorAll('.item-punto');
      buscador.addEventListener('input', () => {
        const t = buscador.value.toLowerCase().trim(); let visibles = 0;
        items.forEach(it => { const ok = !t || it.dataset.texto.includes(t); it.classList.toggle('d-none', !ok); if (ok) visibles++; });
        const sin = document.getElementById('sinResultados');
        sin.classList.toggle('d-none', visibles > 0);
        if (items.length) sin.textContent = 'No hay puntos que coincidan con la búsqueda.';
      });
      items.forEach(it => it.addEventListener('click', ev => {
        if (ev.target.closest('a, button, form')) return;
        document.querySelectorAll('.pin').forEach(p => p.classList.toggle('resaltado', p.dataset.id === it.dataset.id));
      }));
    }
  </script>
</body>
</html>