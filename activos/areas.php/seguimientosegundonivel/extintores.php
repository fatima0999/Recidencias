<?php
// =========================================================
// SIPV - Extintores de Segundo Nivel
// Un solo archivo con tres vistas:
//   extintores.php              -> lista (agregar, QR, eliminar)
//   extintores.php?ver=ID       -> ficha del extintor (también la abre el QR)
//   extintores.php?editar=ID    -> formulario para actualizar el extintor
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
if (empty($_SESSION['token_extintores'])) $_SESSION['token_extintores'] = bin2hex(random_bytes(16));
$TOKEN = $_SESSION['token_extintores'];

$e = fn($t) => htmlspecialchars($t ?? '', ENT_QUOTES, 'UTF-8');
$claseEstado = ['Al corriente' => 'corriente', 'Por vencer' => 'porvencer', 'Vencido' => 'vencido', 'Sin fecha' => 'sinfecha'];

// Estado calculado con la fecha que venza primero (mantenimiento o recarga)
$SQL_ESTADO = "
    CASE
        WHEN LEAST(x.fecha_proximo_mantenimiento, x.fecha_proxima_recarga) IS NULL THEN 'Sin fecha'
        WHEN LEAST(x.fecha_proximo_mantenimiento, x.fecha_proxima_recarga) < CURRENT_DATE THEN 'Vencido'
        WHEN LEAST(x.fecha_proximo_mantenimiento, x.fecha_proxima_recarga) <= CURRENT_DATE + $DIAS_POR_VENCER THEN 'Por vencer'
        ELSE 'Al corriente'
    END";

// Áreas de este piso (para el formulario y para validar)
$resAreas = pg_query_params($cn,
    "SELECT id_area, nombre_area FROM tb_areas WHERE nivel = $1 AND activo IS NOT FALSE ORDER BY nombre_area",
    [$NIVEL]);
$areas = $resAreas ? (pg_fetch_all($resAreas) ?: []) : [];
$idsAreas = array_column($areas, 'id_area');

// Proveedores (solo si existe la tabla tb_proveedores; el nombre se busca en
// nombre_proveedor, nombre o razon_social, según cómo se llame la columna)
$proveedores = [];
$hayProv = pg_fetch_result(pg_query($cn, "SELECT to_regclass('tb_proveedores') IS NOT NULL"), 0, 0) === 't';
if ($hayProv) {
    $resP = pg_query($cn, "
        SELECT j->>'id_proveedor' AS id_proveedor,
               COALESCE(j->>'nombre_proveedor', j->>'nombre', j->>'razon_social', 'Proveedor ' || (j->>'id_proveedor')) AS nombre
        FROM tb_proveedores p CROSS JOIN LATERAL to_jsonb(p) AS j ORDER BY 2");
    $proveedores = $resP ? (pg_fetch_all($resP) ?: []) : [];
}
$idsProv = array_column($proveedores, 'id_proveedor');
$nombreProv = array_column($proveedores, 'nombre', 'id_proveedor');

// Trae un extintor de este piso (o null)
function obtenerExtintor($cn, $id, $NIVEL, $SQL_ESTADO) {
    $r = pg_query_params($cn, "
        SELECT x.*, a.nombre_area, a.nivel,
               LEAST(x.fecha_proximo_mantenimiento, x.fecha_proxima_recarga) AS fecha_critica,
               $SQL_ESTADO AS estado_revision
        FROM tb_extintores x JOIN tb_areas a ON a.id_area = x.id_area
        WHERE x.id_extintor = $1 AND a.nivel = $2", [(int)$id, $NIVEL]);
    return $r ? (pg_fetch_assoc($r) ?: null) : null;
}

// Lee y valida los datos del formulario (agregar y actualizar)
function leerFormulario($cn, $idsAreas, $idsProv, $dir, $idActual = null) {
    $f = fn($k) => trim($_POST[$k] ?? '') === '' ? null : trim($_POST[$k]);
    $d = [
        'id_area' => $f('id_area'), 'id_proveedor' => $f('id_proveedor'),
        'numero_folio' => $f('numero_folio'), 'tipo_agente' => $f('tipo_agente'),
        'capacidad' => $f('capacidad'), 'marca' => $f('marca'), 'modelo' => $f('modelo'),
        'estado_fisico' => $f('estado_fisico') ?? 'Bueno',
        'fecha_ultimo_mantenimiento' => $f('fecha_ultimo_mantenimiento'),
        'fecha_proximo_mantenimiento' => $f('fecha_proximo_mantenimiento'),
        'fecha_recarga' => $f('fecha_recarga'), 'fecha_proxima_recarga' => $f('fecha_proxima_recarga'),
        'peso_actual' => $f('peso_actual'), 'observaciones' => $f('observaciones'),
    ];
    $err = [];
    if (!in_array($d['id_area'], $idsAreas, true)) $err[] = 'elige un área de este piso';
    if ($d['id_proveedor'] !== null && !in_array($d['id_proveedor'], $idsProv, true)) $err[] = 'el proveedor no es válido';
    if (!$d['numero_folio']) $err[] = 'escribe el folio';
    if (!$d['tipo_agente'])  $err[] = 'escribe el tipo de agente';
    if (!in_array($d['estado_fisico'], ['Bueno', 'Regular', 'Malo'], true)) $err[] = 'el estado físico no es válido';
    foreach (['capacidad' => 'la capacidad', 'peso_actual' => 'el peso actual'] as $k => $txt)
        if ($d[$k] !== null && (!is_numeric($d[$k]) || $d[$k] <= 0)) $err[] = "$txt debe ser un número mayor a 0";
    if ($d['fecha_ultimo_mantenimiento'] && $d['fecha_proximo_mantenimiento'] && $d['fecha_proximo_mantenimiento'] <= $d['fecha_ultimo_mantenimiento'])
        $err[] = 'el próximo mantenimiento debe ser después del último';
    if ($d['fecha_recarga'] && $d['fecha_proxima_recarga'] && $d['fecha_proxima_recarga'] <= $d['fecha_recarga'])
        $err[] = 'la próxima recarga debe ser después de la última';
    if (!$err) {   // el folio no se puede repetir
        $rep = pg_query_params($cn, "SELECT 1 FROM tb_extintores WHERE numero_folio = $1 AND id_extintor <> $2",
                               [$d['numero_folio'], (int)$idActual]);
        if ($rep && pg_num_rows($rep) > 0) $err[] = "ya existe un extintor con el folio {$d['numero_folio']}";
    }
    // Foto de evidencia (opcional): solo imágenes de hasta 5 MB
    if (!$err && !empty($_FILES['evidencia_foto']['name'])) {
        $arch = $_FILES['evidencia_foto'];
        $ext = strtolower(pathinfo($arch['name'], PATHINFO_EXTENSION));
        $esImagen = $arch['error'] === UPLOAD_ERR_OK && @getimagesize($arch['tmp_name']) !== false;
        if (!$esImagen || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || $arch['size'] > 5 * 1024 * 1024) {
            $err[] = 'la evidencia debe ser una imagen JPG, PNG o WEBP de máximo 5 MB';
        } else {
            if (!is_dir($dir . '/archivos')) mkdir($dir . '/archivos', 0775, true);
            $nombre = 'extintor_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            if (move_uploaded_file($arch['tmp_name'], $dir . '/archivos/' . $nombre)) $d['evidencia_foto'] = 'archivos/' . $nombre;
            else $err[] = 'no se pudo guardar la foto';
        }
    }
    return [$d, $err];
}

// ---------- Acciones (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id = (int)($_POST['id_extintor'] ?? 0);
    $destino = $PAGINA;
    $msg = ['tipo' => 'danger', 'texto' => 'No se pudo completar la acción.'];

    if (!hash_equals($TOKEN, $_POST['token'] ?? '')) {
        $msg['texto'] = 'La sesión expiró, intenta de nuevo.';

    } elseif ($accion === 'agregar') {
        [$d, $err] = leerFormulario($cn, $idsAreas, $idsProv, $dir);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
        } else {
            $cols = array_keys($d);
            $ok = pg_query_params($cn,
                'INSERT INTO tb_extintores (' . implode(', ', $cols) . ') VALUES (' .
                implode(', ', array_map(fn($n) => '$' . $n, range(1, count($cols)))) . ')', array_values($d));
            $msg = $ok ? ['tipo' => 'success', 'texto' => "Extintor {$d['numero_folio']} registrado correctamente."]
                       : ['tipo' => 'danger',  'texto' => 'Error al guardar: ' . pg_last_error($cn)];
        }

    } elseif ($accion === 'actualizar' && obtenerExtintor($cn, $id, $NIVEL, $SQL_ESTADO)) {
        [$d, $err] = leerFormulario($cn, $idsAreas, $idsProv, $dir, $id);
        if ($err) {
            $msg['texto'] = 'Revisa: ' . implode(', ', $err) . '.';
            $destino = "$PAGINA?editar=$id";
        } else {
            $sets = []; $vals = [];
            foreach ($d as $col => $val) { $vals[] = $val; $sets[] = "$col = $" . count($vals); }
            $vals[] = $id;
            $ok = pg_query_params($cn,
                'UPDATE tb_extintores SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id_extintor = $' . count($vals),
                $vals);
            $msg = $ok ? ['tipo' => 'success', 'texto' => 'Extintor actualizado correctamente.']
                       : ['tipo' => 'danger',  'texto' => 'Error al actualizar: ' . pg_last_error($cn)];
            $destino = $ok ? "$PAGINA?ver=$id" : "$PAGINA?editar=$id";
        }

    } elseif ($accion === 'eliminar') {
        // Solo borra extintores que pertenecen a un área de este piso
        $ok = pg_query_params($cn,
            "DELETE FROM tb_extintores x USING tb_areas a
              WHERE x.id_area = a.id_area AND a.nivel = $2 AND x.id_extintor = $1", [$id, $NIVEL]);
        $msg = ($ok && pg_affected_rows($ok) === 1)
            ? ['tipo' => 'success', 'texto' => 'Extintor eliminado.']
            : ['tipo' => 'danger',  'texto' => 'No se pudo eliminar el extintor: ' . pg_last_error($cn)];
    }

    $_SESSION['msg_extintores'] = $msg;
    header('Location: ' . $destino);   // evita reenviar el formulario al recargar
    exit;
}
$msg = $_SESSION['msg_extintores'] ?? null;
unset($_SESSION['msg_extintores']);

// ---------- ¿Qué vista se muestra? ----------
$vista = 'lista';
if (isset($_GET['ver']) || isset($_GET['editar'])) {
    $vista = isset($_GET['ver']) ? 'ver' : 'editar';
    $x = obtenerExtintor($cn, $_GET['ver'] ?? $_GET['editar'], $NIVEL, $SQL_ESTADO);
}

if ($vista === 'lista') {
    $res = pg_query_params($cn, "
        SELECT x.id_extintor, x.numero_folio,
               LEAST(x.fecha_proximo_mantenimiento, x.fecha_proxima_recarga) AS fecha_critica,
               $SQL_ESTADO AS estado_revision
        FROM tb_extintores x JOIN tb_areas a ON a.id_area = x.id_area
        WHERE a.nivel = $1
        ORDER BY fecha_critica ASC NULLS LAST, x.numero_folio", [$NIVEL]);
    $extintores = $res ? (pg_fetch_all($res) ?: []) : [];
    $cuenta = ['Al corriente' => 0, 'Por vencer' => 0, 'Vencido' => 0, 'Sin fecha' => 0];
    foreach ($extintores as $a) $cuenta[$a['estado_revision']]++;
    $cumplimiento = $extintores ? round($cuenta['Al corriente'] * 100 / count($extintores)) : 0;
}

// Campos del formulario (se usan en Agregar y en Actualizar)
function camposFormulario($x, $areas, $proveedores, $e) {
    $v = fn($k) => $e($x[$k] ?? '');
    $sel = fn($k, $val) => (string)($x[$k] ?? '') === (string)$val ? 'selected' : '';
    ob_start(); ?>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Folio *</label>
        <input type="text" name="numero_folio" class="form-control" maxlength="30" required value="<?= $v('numero_folio') ?>">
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
        <label class="form-label">Tipo de agente *</label>
        <input type="text" name="tipo_agente" class="form-control" list="tiposAgente" maxlength="50" required value="<?= $v('tipo_agente') ?>">
        <datalist id="tiposAgente">
          <option value="POLVO QUIMICO SECO (PQS)"><option value="CO2"><option value="AGUA"><option value="ESPUMA AFFF"><option value="TIPO K">
        </datalist>
      </div>
      <div class="col-md-3">
        <label class="form-label">Capacidad (kg)</label>
        <input type="number" name="capacidad" class="form-control" step="0.01" min="0.01" value="<?= $v('capacidad') ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Peso actual (kg)</label>
        <input type="number" name="peso_actual" class="form-control" step="0.01" min="0.01" value="<?= $v('peso_actual') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Marca</label>
        <input type="text" name="marca" class="form-control" maxlength="50" value="<?= $v('marca') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Modelo</label>
        <input type="text" name="modelo" class="form-control" maxlength="50" value="<?= $v('modelo') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Estado físico</label>
        <select name="estado_fisico" class="form-select">
          <?php foreach (['Bueno', 'Regular', 'Malo'] as $op): ?>
            <option <?= $sel('estado_fisico', $op) ?>><?= $op ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if ($proveedores): ?>
      <div class="col-md-12">
        <label class="form-label">Proveedor</label>
        <select name="id_proveedor" class="form-select">
          <option value="">Sin proveedor</option>
          <?php foreach ($proveedores as $p): ?>
            <option value="<?= $e($p['id_proveedor']) ?>" <?= $sel('id_proveedor', $p['id_proveedor']) ?>><?= $e($p['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="col-md-6">
        <label class="form-label">Último mantenimiento</label>
        <input type="date" name="fecha_ultimo_mantenimiento" class="form-control" value="<?= $v('fecha_ultimo_mantenimiento') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Próximo mantenimiento</label>
        <input type="date" name="fecha_proximo_mantenimiento" class="form-control" value="<?= $v('fecha_proximo_mantenimiento') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Última recarga</label>
        <input type="date" name="fecha_recarga" class="form-control" value="<?= $v('fecha_recarga') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Próxima recarga</label>
        <input type="date" name="fecha_proxima_recarga" class="form-control" value="<?= $v('fecha_proxima_recarga') ?>">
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
  <title>SIPV | Extintores · <?= $e($NIVEL) ?></title>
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
    .tabla thead th { background: #f2f3f5; font-weight: 900; font-size: .85rem; text-transform: uppercase; letter-spacing: .5px; border-bottom: 2px solid #111; padding: 1rem; }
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
      <div class="nav-subtitulo">Extintores</div>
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
        <a class="nav-link activo" href="<?= $e($PAGINA) ?>"><i class="fas fa-fire-extinguisher"></i>Extintores</a>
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
    <!-- ================= Extintor no encontrado ================= -->
    <div class="ficha">
      <div class="alert alert-warning">No se encontró el extintor en <?= $e($NIVEL) ?>.</div>
      <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
    </div>

<?php elseif ($vista === 'ver'):
    $f = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '—';
    $datos = [
        'Folio' => $x['numero_folio'], 'Tipo de agente' => $x['tipo_agente'],
        'Capacidad' => $x['capacidad'], 'Marca' => $x['marca'],
        'Modelo' => $x['modelo'], 'Estado físico' => $x['estado_fisico'],
        'Piso' => $x['nivel'], 'Área' => $x['nombre_area'],
        'Proveedor' => $x['id_proveedor'] ? ($nombreProv[$x['id_proveedor']] ?? 'Proveedor ' . $x['id_proveedor']) : null,
        'Peso actual' => $x['peso_actual'],
        'Último mantenimiento' => $f($x['fecha_ultimo_mantenimiento']), 'Próximo mantenimiento' => $f($x['fecha_proximo_mantenimiento']),
        'Última recarga' => $f($x['fecha_recarga']), 'Próxima recarga' => $f($x['fecha_proxima_recarga']),
        'Observaciones' => $x['observaciones'],
    ];
    $resH = @pg_query_params($cn, "SELECT fecha_revision, tipo_revision, resultado FROM tb_revisiones
                                    WHERE tipo_activo = 'extintores' AND id_activo = $1 ORDER BY fecha_revision DESC", [(int)$x['id_extintor']]);
    $historial = $resH ? (pg_fetch_all($resH) ?: []) : [];
?>
    <!-- ================= Ficha del extintor ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Extintor</h1>
        <div class="num"><?= $e($x['numero_folio']) ?></div>
        <span class="estado <?= $claseEstado[$x['estado_revision']] ?>"><?= $e($x['estado_revision']) ?></span>
      </div>

      <div class="bloque">
        <div class="bloque-titulo">Información del extintor</div>
        <div class="row p-3 pb-0">
          <?php foreach ($datos as $etq => $val): ?>
            <div class="col-md-6 dato"><b><?= $e($etq) ?></b><span><?= $e($val !== null && $val !== '' ? $val : '—') ?></span></div>
          <?php endforeach; ?>
          <?php if ($x['evidencia_foto']): ?>
            <div class="col-12 dato"><b>Evidencia</b><img class="foto mt-1" src="<?= $e($RAIZ . $x['evidencia_foto']) ?>" alt="Evidencia"></div>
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
        <a href="<?= $e($PAGINA) ?>?editar=<?= (int)$x['id_extintor'] ?>" class="btn btn-accion rojo me-2">Actualizar extintor</a>
        <a href="<?= $e($PAGINA) ?>" class="btn btn-accion">Regresar</a>
      </div>
    </div>

<?php elseif ($vista === 'editar'): ?>
    <!-- ================= Actualizar extintor ================= -->
    <div class="ficha">
      <div class="bloque encabezado">
        <h1>Actualizar extintor</h1>
        <div class="num"><?= $e($x['numero_folio']) ?></div>
      </div>
      <form class="bloque" method="post" enctype="multipart/form-data">
        <div class="bloque-titulo">Datos del extintor</div>
        <div class="p-3">
          <input type="hidden" name="token" value="<?= $TOKEN ?>">
          <input type="hidden" name="accion" value="actualizar">
          <input type="hidden" name="id_extintor" value="<?= (int)$x['id_extintor'] ?>">
          <?= camposFormulario($x, $areas, $proveedores, $e) ?>
        </div>
        <div class="p-3 text-center border-top">
          <button type="submit" class="btn btn-accion rojo me-2"><i class="fas fa-save me-1"></i> Guardar cambios</button>
          <a href="<?= $e($PAGINA) ?>?ver=<?= (int)$x['id_extintor'] ?>" class="btn btn-accion">Cancelar</a>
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
        <h5><i class="fas fa-list-ul"></i>Extintores del <?= $e($NIVEL) ?></h5>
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
              <tr><th>Folio</th><th>Próx. mantenimiento/recarga</th><th>Estado</th><th>Acciones</th></tr>
            </thead>
            <tbody id="cuerpoTabla">
              <?php foreach ($extintores as $a): ?>
                <tr data-estado="<?= $e($a['estado_revision']) ?>" data-texto="<?= $e(mb_strtolower($a['numero_folio'])) ?>">
                  <td class="folio"><?= $e($a['numero_folio']) ?></td>
                  <td><?= $a['fecha_critica'] ? date('d M Y', strtotime($a['fecha_critica'])) : '—' ?></td>
                  <td><span class="estado <?= $claseEstado[$a['estado_revision']] ?>"><?= $e($a['estado_revision']) ?></span></td>
                  <td class="text-nowrap">
                    <a class="btn btn-accion" href="<?= $e($PAGINA) ?>?ver=<?= (int)$a['id_extintor'] ?>"><i class="fas fa-eye me-1"></i> Ver</a>
                    <button class="btn btn-accion" onclick="verQR(<?= (int)$a['id_extintor'] ?>, '<?= $e(addslashes($a['numero_folio'])) ?>')"><i class="fas fa-qrcode me-1"></i> QR</button>
                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar el extintor <?= $e(addslashes($a['numero_folio'])) ?>? Esta acción no se puede deshacer.');">
                      <input type="hidden" name="token" value="<?= $TOKEN ?>">
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id_extintor" value="<?= (int)$a['id_extintor'] ?>">
                      <button class="btn btn-accion rojo"><i class="fas fa-trash me-1"></i> Eliminar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="text-center my-3 sin-registros <?= $extintores ? 'd-none' : '' ?>" id="sinResultados">
            No hay extintores registrados en el <?= $e($NIVEL) ?>.
          </p>
        </div>
      </div>
    </div>

    <!-- ===== Modal: Agregar extintor ===== -->
    <div class="modal fade" id="modalAgregar" tabindex="-1">
      <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" method="post" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-fire-extinguisher me-2"></i>Agregar extintor · <?= $e($NIVEL) ?></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="token" value="<?= $TOKEN ?>">
            <input type="hidden" name="accion" value="agregar">
            <?= camposFormulario([], $areas, $proveedores, $e) ?>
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
            <h5 class="modal-title"><i class="fas fa-qrcode me-2"></i>Código QR del extintor</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body text-center">
            <div class="fw-bold mb-2" id="qrTitulo"></div>
            <div id="codigoQR"></div>
            <p class="text-muted mt-3 mb-0">Escanea este código para consultar la información del extintor.</p>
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
    const HAY_REGISTROS = <?= $extintores ? 'true' : 'false' ?>;
    function filtrar() {
      const texto = $('buscador').value.toLowerCase().trim(), estado = $('filtroEstado').value;
      let visibles = 0;
      document.querySelectorAll('#cuerpoTabla tr').forEach(tr => {
        const ok = (!texto || tr.dataset.texto.includes(texto)) && (!estado || tr.dataset.estado === estado);
        tr.classList.toggle('d-none', !ok);
        if (ok) visibles++;
      });
      $('sinResultados').classList.toggle('d-none', visibles > 0);
      $('sinResultados').textContent = HAY_REGISTROS ? 'No hay extintores que coincidan con la búsqueda.'
                                                     : 'No hay extintores registrados en el <?= $e($NIVEL) ?>.';
    }
    $('buscador').addEventListener('input', filtrar);
    $('filtroEstado').addEventListener('change', filtrar);

    // ---------- QR: abre la ficha del extintor (?ver=ID) ----------
    const modalQR = new bootstrap.Modal($('modalQR'));
    function verQR(id, folio) {
      const url = location.origin + location.pathname + '?ver=' + id;
      $('qrTitulo').textContent = 'Extintor: ' + folio;
      $('codigoQR').innerHTML = '';
      new QRCode($('codigoQR'), { text: url, width: 210, height: 210, correctLevel: QRCode.CorrectLevel.M });
      modalQR.show();
    }
  </script>
<?php endif; ?>
</body>
</html>