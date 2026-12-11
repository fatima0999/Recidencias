<?php
// =========================================================
// SIPV - Documentos de Segundo Nivel
// Un solo archivo con dos vistas:
//   documentos.php           -> tarjetas, filtros y tabla (registrar, eliminar)
//   documentos.php?ver=ID    -> ficha del documento
// Un documento es de este piso si está relacionado (tb_areas_documentos)
// con al menos un área de este piso.
// =========================================================
session_start();

$NIVEL = 'Segundo Nivel';  // piso que muestra esta página

// ---------- Busca la carpeta "recidencias" (donde está clases/conexion.php) ----------
$dir = __DIR__; $RAIZ = '';
for ($i = 0; $i < 6 && !file_exists($dir . '/clases/conexion.php'); $i++) {
    $dir = dirname($dir); $RAIZ .= '../';
}
require_once $dir . '/clases/conexion.php';

// Página del catálogo de tipos de documentos (es el mismo para todos los pisos)
$PAGINA_TIPOS = $RAIZ . 'activos/areas.php/seguimientoSotano.php/documentos/tipos_documentos.php';

/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) { header('Location: ' . $RAIZ . 'index.php'); exit; }
*/
$cn = (new Conexion())->conectar();
$PAGINA = strtok($_SERVER['REQUEST_URI'], '?');

if (empty($_SESSION['token_documentos'])) $_SESSION['token_documentos'] = bin2hex(random_bytes(16));
$TOKEN = $_SESSION['token_documentos'];

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$fecha = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '—';
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];

// Áreas de este piso
$resAreas = pg_query_params($cn,
    "SELECT id_area, nombre_area FROM tb_areas WHERE nivel = $1 AND activo IS NOT FALSE ORDER BY nombre_area", [$NIVEL]);
$areas = $resAreas ? (pg_fetch_all($resAreas) ?: []) : [];
$idsAreas = array_column($areas, 'id_area');

// Tipos de documento activos (para registrar)
$resTipos = pg_query($cn, "SELECT id_tipo_documento, nombre_tipo, categoria FROM tb_tipo_documentos WHERE activo ORDER BY categoria, nombre_tipo");
$tipos = $resTipos ? (pg_fetch_all($resTipos) ?: []) : [];
$idsTipos = array_column($tipos, 'id_tipo_documento');

// Documentos de este piso (uno solo si se da $id).
// "Por vencer" usa los días de anticipación de su tipo (dias_alerta_previa).
function obtenerDocumentos($cn, $NIVEL, $id = null) {
    $r = pg_query_params($cn, "
        SELECT d.*, t.nombre_tipo, t.categoria, t.normativa_aplica, t.periodicidad_revision,
               (d.fecha_vencimiento - CURRENT_DATE) AS dias,
               CASE
                   WHEN d.fecha_vencimiento IS NULL THEN 'Sin fecha'
                   WHEN d.fecha_vencimiento < CURRENT_DATE THEN 'Vencido'
                   WHEN d.fecha_vencimiento <= CURRENT_DATE + COALESCE(t.dias_alerta_previa, 30) THEN 'Por vencer'
                   ELSE 'Al corriente'
               END AS estado_doc,
               string_agg(a.nombre_area, ', ' ORDER BY a.nombre_area) FILTER (WHERE a.nivel = $1) AS areas_piso,
               string_agg(a.nombre_area || ' (' || COALESCE(a.nivel, 'sin nivel') || ')', ', ' ORDER BY a.nivel, a.nombre_area) AS areas_todas,
               COUNT(a.id_area) AS total_areas,
               COUNT(a.id_area) FILTER (WHERE a.nivel = $1) AS areas_en_piso
        FROM tb_documentos d
        JOIN tb_tipo_documentos t ON t.id_tipo_documento = d.id_tipo_documento
        JOIN tb_areas_documentos ad ON ad.id_documento = d.id_documento
        JOIN tb_areas a ON a.id_area = ad.id_area
        WHERE ($2::int IS NULL OR d.id_documento = $2::int)
        GROUP BY d.id_documento, t.id_tipo_documento
        HAVING COUNT(a.id_area) FILTER (WHERE a.nivel = $1) > 0
        ORDER BY d.fecha_vencimiento ASC NULLS LAST, d.nombre_documento", [$NIVEL, $id]);
    return $r ? (pg_fetch_all($r) ?: []) : [];
}

// Ruta del archivo vista desde esta página
function rutaArchivo($r, $RAIZ) {
    if (!$r) return '';
    if (preg_match('#^(https?:)?/#', $r)) return $r;
    return $RAIZ . preg_replace('#^(\.\./)+#', '', str_replace('\\', '/', $r));
}

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $msg = ['tipo' => 'danger', 'texto' => 'No se pudo completar la acción.'];

    if (!hash_equals($TOKEN, $_POST['token'] ?? '')) {
        $msg['texto'] = 'La sesión expiró, intenta de nuevo.';

    } elseif ($accion === 'registrar') {
        $f = fn($k) => trim($_POST[$k] ?? '') === '' ? null : trim($_POST[$k]);
        $d = [
            'id_tipo_documento' => $f('id_tipo_documento'), 'nombre_documento' => $f('nombre_documento'),
            'autoridad_emisora' => $f('autoridad_emisora'), 'numero_folio' => $f('numero_folio'),
            'descripcion' => $f('descripcion'), 'fecha_emision' => $f('fecha_emision'),
            'fecha_vencimiento' => $f('fecha_vencimiento'), 'observaciones' => $f('observaciones'),
        ];
        $areasSel = array_values(array_unique(array_map('strval', (array)($_POST['areas'] ?? []))));
        $err = [];
        if (!in_array($d['id_tipo_documento'], $idsTipos, true)) $err[] = 'elige el tipo de documento';
        if (!$d['nombre_documento']) $err[] = 'escribe el nombre del documento';
        if (!$areasSel) $err[] = 'elige al menos un área';
        foreach ($areasSel as $a) if (!in_array($a, $idsAreas, true)) { $err[] = 'hay un área que no es de este piso'; break; }
        if ($d['fecha_emision'] && $d['fecha_vencimiento'] && $d['fecha_vencimiento'] <= $d['fecha_emision'])
            $err[] = 'el vencimiento debe ser después de la emisión';

        // Archivo (opcional): PDF o imagen de hasta 10 MB
        if (!$err && !empty($_FILES['archivo']['name'])) {
            $arch = $_FILES['archivo'];
            $ext = strtolower(pathinfo($arch['name'], PATHINFO_EXTENSION));
            $tipoReal = $arch['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($arch['tmp_name']) : '';
            $permitidos = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
            if (($permitidos[$ext] ?? '') !== $tipoReal || $arch['size'] > 10 * 1024 * 1024) {
                $err[] = 'el archivo debe ser PDF, JPG, PNG o WEBP de máximo 10 MB';
            } else {
                if (!is_dir($dir . '/archivos')) mkdir($dir . '/archivos', 0775, true);
                $nombre = 'doc_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (move_uploaded_file($arch['tmp_name'], $dir . '/archivos/' . $nombre)) $d['ruta_archivo'] = 'archivos/' . $nombre;
                else $err[] = 'no se pudo guardar el archivo';
            }
        }

        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
        } else {
            $cols = array_keys($d);
            pg_query($cn, 'BEGIN');
            $ok = pg_query_params($cn,
                'INSERT INTO tb_documentos (' . implode(', ', $cols) . ') VALUES (' .
                implode(', ', array_map(fn($n) => '$' . $n, range(1, count($cols)))) . ') RETURNING id_documento', array_values($d));
            $nuevo = $ok ? (int)pg_fetch_result($ok, 0, 0) : 0;
            foreach ($areasSel as $a)
                $ok = $ok && pg_query_params($cn, 'INSERT INTO tb_areas_documentos (id_area, id_documento) VALUES ($1, $2)', [$a, $nuevo]);
            pg_query($cn, $ok ? 'COMMIT' : 'ROLLBACK');
            $msg = $ok ? ['tipo' => 'success', 'texto' => "Documento {$d['nombre_documento']} registrado correctamente."]
                       : ['tipo' => 'danger',  'texto' => 'Error al guardar: ' . pg_last_error($cn)];
        }

    } elseif ($accion === 'eliminar' && ($doc = obtenerDocumentos($cn, $NIVEL, (int)($_POST['id_documento'] ?? 0))[0] ?? null)) {
        $id = (int)$doc['id_documento'];
        pg_query($cn, 'BEGIN');
        if ($doc['total_areas'] > $doc['areas_en_piso']) {
            // También es de otros pisos: solo se quita de las áreas de este piso
            $ok = pg_query_params($cn,
                'DELETE FROM tb_areas_documentos ad USING tb_areas a
                  WHERE ad.id_area = a.id_area AND a.nivel = $2 AND ad.id_documento = $1', [$id, $NIVEL]);
            $texto = "Documento {$doc['nombre_documento']} quitado de {$NIVEL} (sigue en los otros pisos).";
        } else {
            $ok = pg_query_params($cn, 'DELETE FROM tb_areas_documentos WHERE id_documento = $1', [$id])
               && pg_query_params($cn, 'DELETE FROM tb_documentos WHERE id_documento = $1', [$id]);
            $texto = "Documento {$doc['nombre_documento']} eliminado.";
        }
        pg_query($cn, $ok ? 'COMMIT' : 'ROLLBACK');
        $msg = $ok ? ['tipo' => 'success', 'texto' => $texto]
                   : ['tipo' => 'danger',  'texto' => 'No se pudo eliminar el documento: ' . pg_last_error($cn)];
    }

    $_SESSION['msg_documentos'] = $msg;
    header('Location: ' . $PAGINA);
    exit;
}
$msg = $_SESSION['msg_documentos'] ?? null;
unset($_SESSION['msg_documentos']);

$vista = isset($_GET['ver']) ? 'ver' : 'lista';
if ($vista === 'ver') {
    $x = obtenerDocumentos($cn, $NIVEL, (int)$_GET['ver'])[0] ?? null;
} else {
    $docs = obtenerDocumentos($cn, $NIVEL);
    $cuenta = ['Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0, 'Sin fecha' => 0];
    $categorias = [];
    foreach ($docs as $d) { $cuenta[$d['estado_doc']]++; $categorias[$d['categoria']] = true; }
    ksort($categorias);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Documentos · <?= $e($NIVEL) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <style>
    :root { --rojo-audi: #bb0a21; }
    body { background: #fff; color: #111; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
    body.fondo-gris { background: #f6f7f9; }

    /* Barra superior */
    .sipv-nav { background: #0b0b0d; min-height: 60px; border-bottom: 3px solid var(--rojo-audi); }
    .btn-menu { background: var(--rojo-audi); color: #fff; border: none; border-radius: 8px; font-size: 1.3rem; padding: .3rem .7rem; }
    .btn-menu:hover { background: #8f0819; color: #fff; }
    .sipv-logo { color: var(--rojo-audi); font-weight: 900; font-size: 1.7rem; letter-spacing: 3px; }
    .nav-titulo { color: #fff; font-weight: 800; text-transform: uppercase; line-height: 1.1; }
    .nav-subtitulo { color: #ddd; font-size: .9rem; }

    /* Tarjetas */
    .tarjeta { border: 1px solid #111; border-top: 4px solid #111; border-radius: 6px; padding: 1.2rem 1rem; height: 100%; background: #fff; }
    .tarjeta span { color: #444; }
    .tarjeta strong { display: block; font-size: 2rem; font-weight: 900; }

    /* Cajas */
    .caja { border: 1px solid #111; border-top: 4px solid #111; border-radius: 6px; background: #fff; }
    .form-label { font-weight: 700; margin-bottom: .2rem; }
    .caja-cabecera { background: #f4f4f4; padding: .8rem 1.1rem; border-bottom: 1px solid #111; display: flex; justify-content: space-between; align-items: center; gap: .5rem; flex-wrap: wrap; }
    .caja-cabecera h5 { font-weight: 800; margin: 0; }
    .btn-negro { color: #111; border: 1.5px solid #111; background: #fff; font-weight: 700; border-radius: 6px; padding: .35rem .8rem; }
    .btn-negro:hover { background: #111; color: #fff; }
    .btn-rojo { color: var(--rojo-audi); border: 1.5px solid var(--rojo-audi); background: #fff; font-weight: 700; border-radius: 6px; padding: .35rem .8rem; }
    .btn-rojo:hover { background: var(--rojo-audi); color: #fff; }
    .btn-filtrar { border: 2px solid #111; background: #fff; font-weight: 800; border-radius: 6px; width: 100%; padding: .45rem; }
    .btn-filtrar:hover { background: #111; color: #fff; }

    .tabla thead th { font-size: .85rem; font-weight: 800; text-transform: uppercase; letter-spacing: .5px; padding: 1rem .6rem; }
    .tabla td { padding: .9rem .6rem; vertical-align: middle; }
    .tabla .folio { font-weight: 800; }
    .tabla small { color: #666; display: block; }
    .chip-cat { background: #eee; border: 1px solid #ddd; border-radius: 6px; padding: .2rem .7rem; font-size: .85rem; display: inline-block; }
    .estado { font-weight: 700; padding: .3rem .7rem; border-radius: 6px; font-size: .85rem; white-space: nowrap; }
    .estado.corriente { color: #146c43; background: #e8f5ee; } .estado.porvencer { color: #8a6100; background: #fff3cd; }
    .estado.vencido { color: #b02a37; background: #fdeaec; } .estado.sinfecha { color: #555; background: #f0f0f0; }
    .dias.vencido { color: #b02a37; font-weight: 700; }
    .btn-accion { color: var(--rojo-audi); border: 1.5px solid var(--rojo-audi); font-weight: 700; padding: .25rem .7rem; border-radius: 6px; background: #fff; }
    .btn-accion:hover { background: var(--rojo-audi); color: #fff; }

    .areas-check { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: .3rem .8rem; border: 1px solid #dee2e6; border-radius: 6px; padding: .6rem .8rem; }
    .modal-header { background: #0b0b0d; color: #fff; border-bottom: 3px solid var(--rojo-audi); }
    .modal-header .modal-title { font-weight: 800; }

    /* Ficha */
    .ficha { max-width: 1050px; margin: 0 auto; }
    .ficha .bloque { background: #fff; border: 1.5px solid #111; border-top: 4px solid #111; border-radius: 8px; margin-bottom: 1.5rem; }
    .ficha .encabezado { text-align: center; padding: 1.5rem; }
    .ficha .encabezado h1 { font-weight: 600; margin: 0; }
    .ficha .encabezado .num { color: var(--rojo-audi); font-size: 1.8rem; font-weight: 800; line-height: 1.2; }
    .ficha .bloque-titulo { background: #f4f4f4; padding: .9rem 1.1rem; border-bottom: 1px solid #111; font-weight: 700; font-size: 1.1rem; }
    .ficha .dato { margin-bottom: 1.1rem; }
    .ficha .dato b { display: block; font-size: 1.05rem; }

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
<body class="<?= $vista === 'ver' ? 'fondo-gris' : '' ?>">

  <!-- ===== Barra superior ===== -->
  <nav class="sipv-nav d-flex align-items-center px-3 py-2">
    <button class="btn btn-menu me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral"><i class="fas fa-bars"></i></button>
    <span class="sipv-logo me-3">SIPV</span>
    <div class="border-start border-secondary ps-3">
      <div class="nav-titulo">Documentos · <?= $e($NIVEL) ?></div>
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
        <a class="nav-link activo" href="<?= $e($PAGINA) ?>"><i class="fas fa-file-lines"></i>Documentos</a>
      </nav>
      <div class="menu-seccion mt-3">Módulos</div>
      <nav class="nav flex-column">
        <a class="nav-link" href="<?= $RAIZ ?>alertas/alertas.php"><i class="fas fa-bell"></i>Centro de alertas</a>
        <a class="nav-link" href="<?= $RAIZ ?>calendario/index.html"><i class="fas fa-calendar-days"></i>Calendario</a>
      </nav>
    </div>
  </div>

  <main class="container-fluid px-4 py-4">

    <?php if ($msg): ?>
      <div class="alert alert-<?= $e($msg['tipo']) ?> alert-dismissible fade show <?= $vista === 'ver' ? 'ficha' : '' ?>">
        <?= $e($msg['texto']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

<?php if ($vista === 'ver' && !$x): ?>
    <div class="ficha">
      <div class="alert alert-warning">No se encontró el documento en <?= $e($NIVEL) ?>.</div>
      <a href="<?= $e($PAGINA) ?>" class="btn btn-negro">Regresar</a>
    </div>

<?php elseif ($vista === 'ver'):
    $datos = [
        'Folio' => $x['numero_folio'], 'Nombre' => $x['nombre_documento'],
        'Tipo' => $x['nombre_tipo'], 'Categoría' => $x['categoria'],
        'Autoridad emisora' => $x['autoridad_emisora'], 'Normativa' => $x['normativa_aplica'],
        'Emisión' => $fecha($x['fecha_emision']), 'Vencimiento' => $fecha($x['fecha_vencimiento']),
        'Días para vencer' => $x['dias'] !== null ? $x['dias'] : null, 'Periodicidad de revisión' => $x['periodicidad_revision'],
        'Áreas de ' . $NIVEL => $x['areas_piso'], 'Todas sus áreas' => $x['areas_todas'],
        'Descripción' => $x['descripcion'], 'Observaciones' => $x['observaciones'],
    ];
    $archivo = rutaArchivo($x['ruta_archivo'], $RAIZ);
?>
    <!-- ================= Ficha del documento ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Documento</h1>
        <div class="num"><?= $e($x['nombre_documento']) ?></div>
        <span class="estado <?= $claseEstado[$x['estado_doc']] ?>"><?= $e($x['estado_doc']) ?></span>
      </div>
      <div class="bloque">
        <div class="bloque-titulo">Información del documento</div>
        <div class="row p-3 pb-0">
          <?php foreach ($datos as $etq => $val): ?>
            <div class="col-md-6 dato"><b><?= $e($etq) ?></b><span><?= $e($val !== null && $val !== '' ? $val : '—') ?></span></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="bloque p-3 text-center">
        <?php if ($archivo): ?>
          <a href="<?= $e($archivo) ?>" target="_blank" class="btn btn-rojo me-2"><i class="fas fa-file-lines me-1"></i> Abrir archivo</a>
        <?php endif; ?>
        <a href="<?= $e($PAGINA) ?>" class="btn btn-negro">Regresar</a>
      </div>
    </div>

<?php else: ?>
    <!-- ================= Tarjetas ================= -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Total de documentos</span><strong><?= count($docs) ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Al corriente</span><strong><?= $cuenta['Al corriente'] ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Por vencer</span><strong><?= $cuenta['Por vencer'] ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="tarjeta"><span>Vencidos</span><strong><?= $cuenta['Vencido'] ?></strong></div></div>
    </div>

    <!-- ================= Filtros ================= -->
    <form class="caja p-3 mb-4" id="formFiltros">
      <div class="row g-2 align-items-end">
        <div class="col-lg-4">
          <label class="form-label" for="buscador">Buscar</label>
          <input type="text" class="form-control" id="buscador" placeholder="Nombre, folio o autoridad">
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
            <?php foreach (array_unique(array_column($docs, 'nombre_tipo')) as $t): ?><option><?= $e($t) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-lg-2">
          <label class="form-label" for="fEstado">Estado</label>
          <select class="form-select" id="fEstado">
            <option value="">Todos</option>
            <option>Al corriente</option><option>Por vencer</option><option>Vencido</option><option>Sin fecha</option>
          </select>
        </div>
        <div class="col-6 col-lg-2">
          <button type="submit" class="btn-filtrar"><i class="fas fa-magnifying-glass me-1"></i> Filtrar</button>
        </div>
      </div>
    </form>

    <!-- ================= Tabla ================= -->
    <div class="caja">
      <div class="caja-cabecera">
        <h5>Documentos del <?= $e($NIVEL) ?></h5>
        <div class="d-flex gap-2">
          <a href="<?= $e($PAGINA_TIPOS) ?>" class="btn btn-negro"><i class="fas fa-tags me-1"></i> Tipos de documentos</a>
          <button class="btn btn-rojo" data-bs-toggle="modal" data-bs-target="#modalRegistrar"><i class="fas fa-plus me-1"></i> Registrar documento</button>
        </div>
      </div>
      <div class="table-responsive px-3">
        <table class="table tabla mb-0">
          <thead>
            <tr><th>Folio</th><th>Documento</th><th>Tipo</th><th>Áreas del <?= $e($NIVEL) ?></th><th>Vencimiento</th><th>Días</th><th>Estado</th><th>Acciones</th></tr>
          </thead>
          <tbody id="cuerpoTabla">
            <?php foreach ($docs as $d): ?>
              <tr data-estado="<?= $e($d['estado_doc']) ?>" data-tipo="<?= $e($d['nombre_tipo']) ?>" data-categoria="<?= $e($d['categoria']) ?>"
                  data-texto="<?= $e(mb_strtolower($d['nombre_documento'] . ' ' . $d['numero_folio'] . ' ' . $d['autoridad_emisora'])) ?>">
                <td class="folio"><?= $e($d['numero_folio'] ?: '—') ?></td>
                <td><?= $e($d['nombre_documento']) ?><small><?= $e($d['autoridad_emisora']) ?></small></td>
                <td><span class="chip-cat"><?= $e($d['categoria']) ?></span><small><?= $e($d['nombre_tipo']) ?></small></td>
                <td><?= $e($d['areas_piso']) ?><?php if ($d['total_areas'] > 1): ?><small>Relacionado con <?= (int)$d['total_areas'] ?> áreas en total</small><?php endif; ?></td>
                <td><?= $fecha($d['fecha_vencimiento']) ?></td>
                <td class="dias <?= $d['estado_doc'] === 'Vencido' ? 'vencido' : '' ?>"><?= $d['dias'] !== null ? (int)$d['dias'] : '—' ?></td>
                <td><span class="estado <?= $claseEstado[$d['estado_doc']] ?>"><?= $e($d['estado_doc']) ?></span></td>
                <td class="text-nowrap">
                  <a class="btn btn-accion" href="<?= $e($PAGINA) ?>?ver=<?= (int)$d['id_documento'] ?>"><i class="fas fa-eye me-1"></i> Ver</a>
                  <?php $otros = $d['total_areas'] > $d['areas_en_piso']; ?>
                  <form method="post" class="d-inline" onsubmit="return confirm('<?= $otros
                        ? '¿Quitar este documento del ' . $e($NIVEL) . '? Seguirá en las áreas de los otros pisos.'
                        : '¿Eliminar el documento ' . $e(addslashes($d['nombre_documento'])) . '? Esta acción no se puede deshacer.' ?>');">
                    <input type="hidden" name="token" value="<?= $TOKEN ?>">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id_documento" value="<?= (int)$d['id_documento'] ?>">
                    <button class="btn btn-accion"><i class="fas fa-trash me-1"></i> Eliminar</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <p class="text-muted text-center my-4 <?= $docs ? 'd-none' : '' ?>" id="sinResultados">No hay documentos registrados en el <?= $e($NIVEL) ?>.</p>
      </div>
    </div>

    <!-- ===== Modal: Registrar documento ===== -->
    <div class="modal fade" id="modalRegistrar" tabindex="-1">
      <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="post" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-file-lines me-2"></i>Registrar documento · <?= $e($NIVEL) ?></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="token" value="<?= $TOKEN ?>">
            <input type="hidden" name="accion" value="registrar">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Tipo de documento *</label>
                <select name="id_tipo_documento" class="form-select" required>
                  <option value="">Selecciona un tipo</option>
                  <?php foreach ($tipos as $t): ?>
                    <option value="<?= (int)$t['id_tipo_documento'] ?>"><?= $e($t['nombre_tipo']) ?> (<?= $e($t['categoria']) ?>)</option>
                  <?php endforeach; ?>
                </select>
                <?php if (!$tipos): ?><small class="text-danger">No hay tipos activos. Agrégalos en "Tipos de documentos".</small><?php endif; ?>
              </div>
              <div class="col-md-6">
                <label class="form-label">Nombre del documento *</label>
                <input type="text" name="nombre_documento" class="form-control" maxlength="150" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Autoridad emisora</label>
                <input type="text" name="autoridad_emisora" class="form-control" maxlength="100">
              </div>
              <div class="col-md-6">
                <label class="form-label">Folio</label>
                <input type="text" name="numero_folio" class="form-control" maxlength="50">
              </div>
              <div class="col-md-6">
                <label class="form-label">Fecha de emisión</label>
                <input type="date" name="fecha_emision" class="form-control">
              </div>
              <div class="col-md-6">
                <label class="form-label">Fecha de vencimiento</label>
                <input type="date" name="fecha_vencimiento" class="form-control">
              </div>
              <div class="col-12">
                <label class="form-label">Áreas del <?= $e($NIVEL) ?> *</label>
                <div class="areas-check">
                  <?php foreach ($areas as $ar): ?>
                    <label class="form-check">
                      <input class="form-check-input" type="checkbox" name="areas[]" value="<?= (int)$ar['id_area'] ?>">
                      <span class="form-check-label"><?= $e($ar['nombre_area']) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Archivo (PDF o imagen)</label>
                <input type="file" name="archivo" class="form-control" accept="application/pdf,image/jpeg,image/png,image/webp">
              </div>
              <div class="col-md-6">
                <label class="form-label">Descripción</label>
                <input type="text" name="descripcion" class="form-control">
              </div>
              <div class="col-12">
                <label class="form-label">Observaciones</label>
                <textarea name="observaciones" class="form-control" rows="2"></textarea>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-dark" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-rojo"><i class="fas fa-save me-1"></i> Guardar</button>
          </div>
        </form>
      </div>
    </div>
<?php endif; ?>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const $ = (id) => document.getElementById(id);
    if ($('formFiltros')) {
      // ---------- Filtros (al escribir, al cambiar o con el botón Filtrar) ----------
      const HAY = <?= !empty($docs) ? 'true' : 'false' ?>;
      function filtrar() {
        const t = $('buscador').value.toLowerCase().trim(), c = $('fCategoria').value, ti = $('fTipo').value, es = $('fEstado').value;
        let visibles = 0;
        document.querySelectorAll('#cuerpoTabla tr').forEach(tr => {
          const d = tr.dataset;
          const ok = (!t || d.texto.includes(t)) && (!c || d.categoria === c) && (!ti || d.tipo === ti) && (!es || d.estado === es);
          tr.classList.toggle('d-none', !ok); if (ok) visibles++;
        });
        $('sinResultados').classList.toggle('d-none', visibles > 0);
        if (HAY) $('sinResultados').textContent = 'No hay documentos que coincidan con los filtros.';
      }
      $('formFiltros').addEventListener('submit', ev => { ev.preventDefault(); filtrar(); });
      $('buscador').addEventListener('input', filtrar);
      ['fCategoria', 'fTipo', 'fEstado'].forEach(id => $(id).addEventListener('change', filtrar));

      // Avisa si no se eligió ningún área al registrar
      document.querySelector('#modalRegistrar form, form.modal-content')?.addEventListener('submit', ev => {
        if (!ev.target.querySelector('input[name="areas[]"]:checked')) { ev.preventDefault(); alert('Elige al menos un área.'); }
      });
    }
  </script>
</body>
</html>