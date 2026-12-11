<?php
// =========================================================
// SIPV - Botiquines de Segundo Nivel
// Un solo archivo con tres vistas:
//   botiquines.php              -> lista (agregar, QR, eliminar)
//   botiquines.php?ver=ID       -> ficha del botiquín con sus insumos (también la abre el QR)
//   botiquines.php?editar=ID    -> formulario para editar el botiquín
// =========================================================
session_start();

$NIVEL = 'Segundo Nivel';  // piso que muestra esta página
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
$PAGINA = strtok($_SERVER['REQUEST_URI'], '?');

// Token para que los formularios solo se envíen desde esta página
if (empty($_SESSION['token_botiquines'])) $_SESSION['token_botiquines'] = bin2hex(random_bytes(16));
$TOKEN = $_SESSION['token_botiquines'];

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];

// Estado calculado con la próxima revisión
$SQL_ESTADO = "
    CASE
        WHEN x.fecha_proxima_revision IS NULL THEN 'Sin fecha'
        WHEN x.fecha_proxima_revision < CURRENT_DATE THEN 'Vencido'
        WHEN x.fecha_proxima_revision <= CURRENT_DATE + $DIAS_POR_VENCER THEN 'Por vencer'
        ELSE 'Al corriente'
    END";
// La tabla no tiene folio: se muestra como BOT-005 a partir del id
function folioBot($id) { return 'BOT-' . str_pad((int)$id, 3, '0', STR_PAD_LEFT); }

// Áreas de este piso (para el formulario y para validar)
$resAreas = pg_query_params($cn,
    "SELECT id_area, nombre_area FROM tb_areas WHERE nivel = $1 AND activo IS NOT FALSE ORDER BY nombre_area",
    [$NIVEL]);
$areas = $resAreas ? (pg_fetch_all($resAreas) ?: []) : [];
$idsAreas = array_column($areas, 'id_area');

// Trae un botiquín de este piso (o null)
function obtenerBotiquin($cn, $id, $NIVEL, $SQL_ESTADO) {
    $r = pg_query_params($cn, "
        SELECT x.*, a.nombre_area, a.nivel, $SQL_ESTADO AS estado_revision
        FROM tb_botiquines x JOIN tb_areas a ON a.id_area = x.id_area
        WHERE x.id_botiquin = $1 AND a.nivel = $2", [(int)$id, $NIVEL]);
    return $r ? (pg_fetch_assoc($r) ?: null) : null;
}

// Lee y valida los datos del formulario (agregar y editar)
function leerFormulario($cn, $idsAreas, $dir) {
    $f = fn($k) => trim($_POST[$k] ?? '') === '' ? null : trim($_POST[$k]);
    $d = [
        'id_area' => $f('id_area'), 'tipo_botiquin' => $f('tipo_botiquin'),
        'estado_fisico' => $f('estado_fisico') ?? 'Bueno', 'capacidad' => $f('capacidad'),
        'fecha_instalacion' => $f('fecha_instalacion'),
        'fecha_ultima_revision' => $f('fecha_ultima_revision'), 'fecha_proxima_revision' => $f('fecha_proxima_revision'),
        'observaciones' => $f('observaciones'),
    ];
    $err = [];
    if (!in_array($d['id_area'], $idsAreas, true)) $err[] = 'elige un área de este piso';
    if (!$d['tipo_botiquin']) $err[] = 'escribe el tipo de botiquín';
    if (!in_array($d['estado_fisico'], ['Bueno', 'Regular', 'Malo'], true)) $err[] = 'el estado físico no es válido';
    if ($d['fecha_ultima_revision'] && $d['fecha_proxima_revision'] && $d['fecha_proxima_revision'] <= $d['fecha_ultima_revision'])
        $err[] = 'la próxima revisión debe ser después de la última';
    // Foto de evidencia (opcional): solo imágenes de hasta 5 MB
    if (!$err && !empty($_FILES['evidencia_foto']['name'])) {
        $arch = $_FILES['evidencia_foto'];
        $ext = strtolower(pathinfo($arch['name'], PATHINFO_EXTENSION));
        $esImagen = $arch['error'] === UPLOAD_ERR_OK && @getimagesize($arch['tmp_name']) !== false;
        if (!$esImagen || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || $arch['size'] > 5 * 1024 * 1024) {
            $err[] = 'la evidencia debe ser una imagen JPG, PNG o WEBP de máximo 5 MB';
        } else {
            if (!is_dir($dir . '/archivos')) mkdir($dir . '/archivos', 0775, true);
            $nombre = 'botiquin_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            if (move_uploaded_file($arch['tmp_name'], $dir . '/archivos/' . $nombre)) $d['evidencia_foto'] = 'archivos/' . $nombre;
            else $err[] = 'no se pudo guardar la foto';
        }
    }
    return [$d, $err];
}

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id = (int)($_POST['id_botiquin'] ?? 0);
    $destino = $PAGINA;
    $msg = ['tipo' => 'danger', 'texto' => 'No se pudo completar la acción.'];

    if (!hash_equals($TOKEN, $_POST['token'] ?? '')) {
        $msg['texto'] = 'La sesión expiró, intenta de nuevo.';

    } elseif ($accion === 'agregar') {
        [$d, $err] = leerFormulario($cn, $idsAreas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
        } else {
            $cols = array_keys($d);
            $ok = pg_query_params($cn,
                'INSERT INTO tb_botiquines (' . implode(', ', $cols) . ') VALUES (' .
                implode(', ', array_map(fn($n) => '$' . $n, range(1, count($cols)))) . ') RETURNING id_botiquin', array_values($d));
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Botiquín ' . folioBot(pg_fetch_result($ok, 0, 0)) . ' registrado correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al guardar: ' . pg_last_error($cn)];
        }

    } elseif ($accion === 'actualizar' && obtenerBotiquin($cn, $id, $NIVEL, $SQL_ESTADO)) {
        [$d, $err] = leerFormulario($cn, $idsAreas, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
            $destino = "$PAGINA?editar=$id";
        } else {
            $sets = []; $vals = [];
            foreach ($d as $col => $val) { $vals[] = $val; $sets[] = "$col = $" . count($vals); }
            $vals[] = $id;
            $ok = pg_query_params($cn,
                'UPDATE tb_botiquines SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id_botiquin = $' . count($vals),
                $vals);
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Botiquín actualizado correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al actualizar: ' . pg_last_error($cn)];
            $destino = $ok ? "$PAGINA?ver=$id" : "$PAGINA?editar=$id";
        }

    } elseif ($accion === 'eliminar') {
        // Solo borra botiquines de este piso. Primero sus insumos y luego el botiquín,
        // todo junto (si algo falla no se borra nada).
        if (obtenerBotiquin($cn, $id, $NIVEL, $SQL_ESTADO)) {
            pg_query($cn, 'BEGIN');
            $ok = pg_query_params($cn, 'DELETE FROM tb_botiquin_insumos WHERE id_botiquin = $1', [$id])
               && pg_query_params($cn, 'DELETE FROM tb_botiquines WHERE id_botiquin = $1', [$id]);
            pg_query($cn, $ok ? 'COMMIT' : 'ROLLBACK');
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Botiquín ' . folioBot($id) . ' eliminado.']
                       : ['tipo' => 'danger',  'texto' => 'No se pudo eliminar el botiquín: ' . pg_last_error($cn)];
        }
    }

    $_SESSION['msg_botiquines'] = $msg;
    header('Location: ' . $destino);   // evita reenviar el formulario al recargar
    exit;
}
$msg = $_SESSION['msg_botiquines'] ?? null;
unset($_SESSION['msg_botiquines']);

// ---------- ¿Qué vista se muestra? ----------
$vista = 'lista';
if (isset($_GET['ver']) || isset($_GET['editar'])) {
    $vista = isset($_GET['ver']) ? 'ver' : 'editar';
    $x = obtenerBotiquin($cn, $_GET['ver'] ?? $_GET['editar'], $NIVEL, $SQL_ESTADO);
}

if ($vista === 'lista') {
    $res = pg_query_params($cn, "
        SELECT x.id_botiquin, x.tipo_botiquin, x.fecha_proxima_revision, a.nombre_area,
               $SQL_ESTADO AS estado_revision,
               (SELECT COUNT(*) FROM tb_botiquin_insumos i WHERE i.id_botiquin = x.id_botiquin) AS num_insumos
        FROM tb_botiquines x JOIN tb_areas a ON a.id_area = x.id_area
        WHERE a.nivel = $1
        ORDER BY x.fecha_proxima_revision ASC NULLS LAST, x.id_botiquin", [$NIVEL]);
    $botiquines = $res ? (pg_fetch_all($res) ?: []) : [];
    $cuenta = ['Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0, 'Sin fecha' => 0];
    foreach ($botiquines as $a) $cuenta[$a['estado_revision']]++;
    $cumplimiento = $botiquines ? round($cuenta['Al corriente'] * 100 / count($botiquines)) : 0;
}

// Campos del formulario (se usan en Agregar y en Editar)
function camposFormulario($x, $areas, $e) {
    $v = fn($k) => $e($x[$k] ?? '');
    $sel = fn($k, $val) => (string)($x[$k] ?? '') === (string)$val ? 'selected' : '';
    ob_start(); ?>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Tipo de botiquín *</label>
        <input type="text" name="tipo_botiquin" class="form-control" list="tiposBotiquin" maxlength="50" required value="<?= $v('tipo_botiquin') ?>">
        <datalist id="tiposBotiquin"><option value="Básico"><option value="Intermedio"><option value="Avanzado"></datalist>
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
      <div class="col-md-6">
        <label class="form-label">Capacidad</label>
        <input type="text" name="capacidad" class="form-control" maxlength="50" placeholder="Ej. 10 personas" value="<?= $v('capacidad') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Estado físico</label>
        <select name="estado_fisico" class="form-select">
          <?php foreach (['Bueno', 'Regular', 'Malo'] as $op): ?>
            <option <?= $sel('estado_fisico', $op) ?>><?= $op ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label">Fecha de instalación</label>
        <input type="date" name="fecha_instalacion" class="form-control" value="<?= $v('fecha_instalacion') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Última revisión</label>
        <input type="date" name="fecha_ultima_revision" class="form-control" value="<?= $v('fecha_ultima_revision') ?>">
      </div>
      <div class="col-md-4">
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
  <title>SIPV | Botiquines · <?= $e($NIVEL) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <style>
    :root { --rojo-audi: #bb0a21; }
    body { background: #fff; color: #111; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
    body.fondo-gris { background: #f6f7f9; }

    /* Barra superior */
    .sipv-nav { background: #0b0b0d; min-height: 80px; border-bottom: 3px solid var(--rojo-audi); }
    .btn-menu { background: #1f1f23; color: #fff; border: 1px solid #555; border-radius: 10px; font-size: 1.4rem; padding: .35rem .7rem; }
    .btn-menu:hover { background: var(--rojo-audi); color: #fff; }
    .nav-titulo { color: #fff; font-weight: 900; font-size: 1.6rem; letter-spacing: 1px; text-transform: uppercase; line-height: 1.1; }
    .nav-subtitulo { color: #ddd; font-size: .95rem; }

    /* Tarjetas de resumen */
    .tarjeta { border: 1.5px solid #111; border-top: 6px solid #111; border-radius: 12px; padding: 1rem 1.3rem; height: 100%; background: #fff; }
    .tarjeta span { font-weight: 600; font-size: .9rem; text-transform: uppercase; }
    .tarjeta strong { display: block; font-size: 1.9rem; font-weight: 900; line-height: 1.2; }

    /* Título y botón Agregar */
    .titulo-pagina { font-size: 1.6rem; font-weight: 900; letter-spacing: 2px; border-left: 5px solid var(--rojo-audi); padding-left: 14px; margin: 0; }
    .btn-agregar { background: var(--rojo-audi); color: #fff; font-weight: 700; border-radius: 10px; padding: .55rem 1.2rem; font-size: 1.05rem; }
    .btn-agregar:hover { background: #d40f28; color: #fff; }

    /* Caja de la tabla */
    .caja { border: 1.5px solid #111; border-radius: 12px; overflow: hidden; background: #fff; }
    .caja-cabecera { padding: 1rem 1.3rem; border-bottom: 3px solid var(--rojo-audi); }
    .caja-cabecera h5 { font-weight: 900; margin: 0; }
    .caja-cabecera i { color: var(--rojo-audi); margin-right: .6rem; }
    .tabla thead th { background: #f2f3f5; font-weight: 900; font-size: .85rem; text-transform: uppercase; letter-spacing: .5px; border-bottom: 2px solid var(--rojo-audi); padding: 1rem; }
    .tabla thead th:first-child { border-top-left-radius: 10px; } .tabla thead th:last-child { border-top-right-radius: 10px; }
    .tabla td { padding: .9rem 1rem; vertical-align: middle; }
    .tabla .folio { font-weight: 800; }
    .sin-registros { color: #666; font-weight: 600; }

    .estado { font-weight: 700; padding: .3rem .8rem; border-radius: 6px; font-size: .85rem; white-space: nowrap; }
    .estado.corriente { color: #146c43; background: #e8f5ee; }
    .estado.porvencer { color: #8a6100; background: #fff3cd; }
    .estado.vencido   { color: #b02a37; background: #fdeaec; }
    .estado.sinfecha  { color: #555;    background: #f0f0f0; }

    .btn-accion { color: #111; border: 1.5px solid #111; font-weight: 700; padding: .3rem .8rem; border-radius: 8px; background: #fff; }
    .btn-accion:hover { background: #111; color: #fff; }
    .btn-accion.gris { color: #6c757d; border-color: #c8c8c8; }
    .btn-accion.gris:hover { background: #6c757d; border-color: #6c757d; color: #fff; }
    .btn-accion.rojo { color: var(--rojo-audi); border-color: var(--rojo-audi); }
    .btn-accion.rojo:hover { background: var(--rojo-audi); color: #fff; }

    /* Ficha (vista Ver) */
    .ficha { max-width: 1050px; margin: 0 auto; }
    .ficha .bloque { background: #fff; border: 1.5px solid #111; border-top: 4px solid #111; border-radius: 8px; margin-bottom: 1.5rem; }
    .ficha .encabezado { text-align: center; padding: 1.5rem; }
    .ficha .encabezado h1 { font-weight: 600; margin: 0; }
    .ficha .encabezado .num { color: var(--rojo-audi); font-size: 2rem; font-weight: 800; line-height: 1.2; }
    .ficha .bloque-titulo { background: #f4f4f4; padding: .9rem 1.1rem; border-bottom: 1px solid #111; font-weight: 700; font-size: 1.1rem; }
    .ficha .dato { margin-bottom: 1.1rem; }
    .ficha .dato b { display: block; font-size: 1.05rem; }
    .ficha .dato span { color: #333; }
    .ficha .foto { max-width: 100%; max-height: 320px; border-radius: 8px; border: 1px solid #ccc; }

    .modal-header { background: #0b0b0d; color: #fff; border-bottom: 3px solid var(--rojo-audi); }
    .modal-header .modal-title { font-weight: 800; }
    .form-label { font-weight: 700; }
    #codigoQR { display: inline-block; padding: 12px; background: #fff; border: 1px solid #ddd; border-radius: 10px; }
    #codigoQR img, #codigoQR canvas { display: block; }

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

    /* Al imprimir no salen la barra ni los botones */
    @media print {
      .no-imprimir { display: none !important; }
    }
  </style>
</head>
<body class="<?= $vista === 'lista' ? '' : 'fondo-gris' ?>">

  <!-- ===== Barra superior ===== -->
  <nav class="sipv-nav d-flex align-items-center px-3 no-imprimir">
    <button class="btn btn-menu me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral">
      <i class="fas fa-bars"></i>
    </button>
    <div class="border-start border-secondary ps-3">
      <div class="nav-titulo"><?= $e($NIVEL) ?></div>
      <div class="nav-subtitulo">Botiquines</div>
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
        <a class="nav-link activo" href="<?= $e($PAGINA) ?>"><i class="fas fa-kit-medical"></i>Botiquines</a>
      </nav>
      <div class="menu-seccion mt-3">Módulos</div>
      <nav class="nav flex-column">
        <a class="nav-link" href="<?= $RAIZ ?>alertas/alertas.php"><i class="fas fa-bell"></i>Centro de alertas</a>
        <a class="nav-link" href="<?= $RAIZ ?>calendario/index.html"><i class="fas fa-calendar-days"></i>Calendario</a>
        <a class="nav-link" href="documentos.php"><i class="fas fa-file-lines"></i>Documentos</a>
      </nav>
    </div>
  </div>

  <main class="container-fluid px-3 py-3">

    <?php if ($msg): ?>
      <div class="alert alert-<?= $e($msg['tipo']) ?> alert-dismissible fade show <?= $vista !== 'lista' ? 'ficha' : '' ?>">
        <?= $e($msg['texto']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

<?php if ($vista !== 'lista' && !$x): ?>
    <!-- ================= Botiquín no encontrado ================= -->
    <div class="ficha">
      <div class="alert alert-warning">No se encontró el botiquín en <?= $e($NIVEL) ?>.</div>
      <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
    </div>

<?php elseif ($vista === 'ver'):
    $f = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '—';
    $datos = [
        'ID' => folioBot($x['id_botiquin']), 'Tipo' => $x['tipo_botiquin'],
        'Capacidad' => $x['capacidad'], 'Estado físico' => $x['estado_fisico'],
        'Piso' => $x['nivel'], 'Área' => $x['nombre_area'],
        'Fecha de instalación' => $f($x['fecha_instalacion']), 'Última revisión' => $f($x['fecha_ultima_revision']),
        'Próxima revisión' => $f($x['fecha_proxima_revision']), 'Observaciones' => $x['observaciones'],
    ];
    $resI = pg_query_params($cn, "SELECT folio, nombre, tipo, presentacion, cantidad, cantidad_minima, unidad,
                                         fecha_caducidad, estado, lote
                                  FROM tb_botiquin_insumos WHERE id_botiquin = $1
                                  ORDER BY fecha_caducidad ASC NULLS LAST, nombre", [(int)$x['id_botiquin']]);
    $insumos = $resI ? (pg_fetch_all($resI) ?: []) : [];
    $num = fn($n) => $n === null ? '—' : (str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n);   // 10.50 -> 10.5, 10 -> 10
    $resH = @pg_query_params($cn, "SELECT fecha_revision, tipo_revision, resultado FROM tb_revisiones
                                    WHERE tipo_activo = 'botiquines' AND id_activo = $1 ORDER BY fecha_revision DESC", [(int)$x['id_botiquin']]);
    $historial = $resH ? (pg_fetch_all($resH) ?: []) : [];
?>
    <!-- ================= Ficha del botiquín ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Botiquín</h1>
        <div class="num"><?= $e(folioBot($x['id_botiquin'])) ?></div>
        <span class="estado <?= $claseEstado[$x['estado_revision']] ?>"><?= $e($x['estado_revision']) ?></span>
      </div>

      <div class="bloque">
        <div class="bloque-titulo">Información del botiquín</div>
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
        <div class="bloque-titulo">Insumos del botiquín (<?= count($insumos) ?>)</div>
        <div class="table-responsive p-3">
          <?php if (!$insumos): ?>
            <p class="text-muted mb-0">Este botiquín no tiene insumos registrados.</p>
          <?php else: ?>
            <table class="table table-sm mb-0 align-middle">
              <tr><th>Folio</th><th>Insumo</th><th>Tipo</th><th>Cantidad</th><th>Caducidad</th><th>Estado</th></tr>
              <?php foreach ($insumos as $in):
                  $bajo = $in['cantidad'] !== null && $in['cantidad_minima'] !== null && (float)$in['cantidad'] < (float)$in['cantidad_minima'];
                  $caduco = $in['fecha_caducidad'] && $in['fecha_caducidad'] < date('Y-m-d'); ?>
                <tr>
                  <td><?= $e($in['folio']) ?></td>
                  <td><?= $e($in['nombre']) ?><?= $in['presentacion'] ? '<small class="d-block text-muted">' . $e($in['presentacion']) . '</small>' : '' ?></td>
                  <td><?= $e($in['tipo']) ?></td>
                  <td class="<?= $bajo ? 'text-danger fw-bold' : '' ?>"><?= $e($num($in['cantidad'])) ?> <?= $e($in['unidad']) ?>
                    <?php if ($bajo): ?><small class="d-block">Mínimo: <?= $e($num($in['cantidad_minima'])) ?></small><?php endif; ?></td>
                  <td class="<?= $caduco ? 'text-danger fw-bold' : '' ?>"><?= $f($in['fecha_caducidad']) ?><?= $caduco ? '<small class="d-block">Caducado</small>' : '' ?></td>
                  <td><?= $e($in['estado'] ?: '—') ?></td>
                </tr>
              <?php endforeach; ?>
            </table>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($historial): ?>
      <div class="bloque">
        <div class="bloque-titulo">Historial de revisiones</div>
        <div class="table-responsive p-3">
          <table class="table table-sm mb-0">
            <tr><th>Fecha</th><th>Tipo</th><th>Resultado</th></tr>
            <?php foreach ($historial as $r): ?>
              <tr><td><?= $f($r['fecha_revision']) ?></td><td><?= $e(ucfirst($r['tipo_revision'])) ?></td><td><?= $e(ucfirst(str_replace('_', ' ', $r['resultado']))) ?></td></tr>
            <?php endforeach; ?>
          </table>
        </div>
      </div>
      <?php endif; ?>

      <div class="bloque p-3 text-center no-imprimir">
        <a href="<?= $e($PAGINA) ?>?editar=<?= (int)$x['id_botiquin'] ?>" class="btn btn-accion rojo me-2">Editar botiquín</a>
        <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
      </div>
    </div>

<?php elseif ($vista === 'editar'): ?>
    <!-- ================= Editar botiquín ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Editar botiquín</h1>
        <div class="num"><?= $e(folioBot($x['id_botiquin'])) ?></div>
      </div>
      <form class="bloque" method="post" enctype="multipart/form-data">
        <div class="bloque-titulo">Datos del botiquín</div>
        <div class="p-3">
          <input type="hidden" name="token" value="<?= $TOKEN ?>">
          <input type="hidden" name="accion" value="actualizar">
          <input type="hidden" name="id_botiquin" value="<?= (int)$x['id_botiquin'] ?>">
          <?= camposFormulario($x, $areas, $e) ?>
        </div>
        <div class="p-3 text-center border-top">
          <button type="submit" class="btn btn-accion rojo me-2"><i class="fas fa-save me-1"></i> Guardar cambios</button>
          <a href="<?= $e($PAGINA) ?>?ver=<?= (int)$x['id_botiquin'] ?>" class="btn btn-accion">Cancelar</a>
        </div>
      </form>
    </div>

<?php else: ?>
    <!-- ================= Lista ================= -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Cumplimiento</span><strong><?= $cumplimiento ?>%</strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Al corriente</span><strong><?= $cuenta['Al corriente'] ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Por vencer</span><strong><?= $cuenta['Por vencer'] ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Vencidos</span><strong><?= $cuenta['Vencido'] ?></strong></div></div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="titulo-pagina">ACTIVOS</h2>
      <button class="btn btn-agregar" data-bs-toggle="modal" data-bs-target="#modalAgregar">
        <i class="fas fa-plus"></i> Agregar
      </button>
    </div>

    <div class="caja">
      <div class="caja-cabecera">
        <h5><i class="fas fa-list-ul"></i>Botiquines del <?= $e($NIVEL) ?></h5>
      </div>
      <div class="p-3">
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <input type="text" class="form-control form-control-lg" id="buscador" placeholder="Buscar por folio...">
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
              <tr><th>ID</th><th>Tipo</th><th>Área</th><th>Próx. revisión</th><th>Estado</th><th>Acciones</th></tr>
            </thead>
            <tbody id="cuerpoTabla">
              <?php foreach ($botiquines as $a): $folio = folioBot($a['id_botiquin']); ?>
                <tr data-estado="<?= $e($a['estado_revision']) ?>" data-texto="<?= $e(mb_strtolower($folio . ' ' . $a['id_botiquin'])) ?>">
                  <td class="folio"><?= $e($folio) ?></td>
                  <td><?= $e($a['tipo_botiquin']) ?></td>
                  <td><?= $e($a['nombre_area']) ?></td>
                  <td><?= $a['fecha_proxima_revision'] ? date('d M Y', strtotime($a['fecha_proxima_revision'])) : '—' ?></td>
                  <td><span class="estado <?= $claseEstado[$a['estado_revision']] ?>"><?= $e($a['estado_revision']) ?></span></td>
                  <td class="text-nowrap">
                    <a class="btn btn-accion" href="<?= $e($PAGINA) ?>?ver=<?= (int)$a['id_botiquin'] ?>"><i class="fas fa-eye me-1"></i> Ver</a>
                    <a class="btn btn-accion gris" href="<?= $e($PAGINA) ?>?editar=<?= (int)$a['id_botiquin'] ?>"><i class="fas fa-pen me-1"></i> Editar</a>
                    <button class="btn btn-accion" onclick="verQR(<?= (int)$a['id_botiquin'] ?>, '<?= $e($folio) ?>')"><i class="fas fa-qrcode me-1"></i> QR</button>
                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar el botiquín <?= $e($folio) ?><?= $a['num_insumos'] > 0 ? ' y sus ' . (int)$a['num_insumos'] . ' insumos' : '' ?>? Esta acción no se puede deshacer.');">
                      <input type="hidden" name="token" value="<?= $TOKEN ?>">
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id_botiquin" value="<?= (int)$a['id_botiquin'] ?>">
                      <button class="btn btn-accion rojo"><i class="fas fa-trash me-1"></i> Eliminar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="text-center my-3 sin-registros <?= $botiquines ? 'd-none' : '' ?>" id="sinResultados">
            No hay botiquines registrados en el <?= $e($NIVEL) ?>.
          </p>
        </div>
      </div>
    </div>

    <!-- ===== Modal: Agregar botiquín ===== -->
    <div class="modal fade" id="modalAgregar" tabindex="-1">
      <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" method="post" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-kit-medical me-2"></i>Agregar botiquín · <?= $e($NIVEL) ?></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="token" value="<?= $TOKEN ?>">
            <input type="hidden" name="accion" value="agregar">
            <?= camposFormulario([], $areas, $e) ?>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-dark" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-agregar"><i class="fas fa-save"></i> Guardar</button>
          </div>
        </form>
      </div>
    </div>

    <!-- ===== Modal: Código QR ===== -->
    <div class="modal fade" id="modalQR" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-qrcode me-2"></i>Código QR del botiquín</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body text-center">
            <div class="fw-bold mb-2" id="qrTitulo"></div>
            <div id="codigoQR"></div>
            <p class="text-muted mt-3 mb-0">Escanea este código para consultar la información del botiquín.</p>
          </div>
          <div class="modal-footer">
            <button class="btn btn-secondary fw-bold px-3" data-bs-dismiss="modal">Cerrar</button>
          </div>
        </div>
      </div>
    </div>
<?php endif; ?>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($vista === 'lista'): ?>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <script>
    const $ = (id) => document.getElementById(id);

    // ---------- Buscador y filtro ----------
    const HAY_REGISTROS = <?= $botiquines ? 'true' : 'false' ?>;
    function filtrar() {
      const texto = $('buscador').value.toLowerCase().trim(), estado = $('filtroEstado').value;
      let visibles = 0;
      document.querySelectorAll('#cuerpoTabla tr').forEach(tr => {
        const ok = (!texto || tr.dataset.texto.includes(texto)) && (!estado || tr.dataset.estado === estado);
        tr.classList.toggle('d-none', !ok);
        if (ok) visibles++;
      });
      $('sinResultados').classList.toggle('d-none', visibles > 0);
      $('sinResultados').textContent = HAY_REGISTROS ? 'No hay botiquines que coincidan con la búsqueda.'
                                                     : 'No hay botiquines registrados en el <?= $e($NIVEL) ?>.';
    }
    $('buscador').addEventListener('input', filtrar);
    $('filtroEstado').addEventListener('change', filtrar);

    // ---------- QR: abre la ficha del botiquín (?ver=ID) ----------
    const modalQR = new bootstrap.Modal($('modalQR'));
    function verQR(id, folio) {
      const url = location.origin + location.pathname + '?ver=' + id;
      $('qrTitulo').textContent = 'Botiquín: ' + folio;
      $('codigoQR').innerHTML = '';
      new QRCode($('codigoQR'), { text: url, width: 210, height: 210, correctLevel: QRCode.CorrectLevel.M });
      modalQR.show();
    }
  </script>
<?php endif; ?>
</body>
</html>