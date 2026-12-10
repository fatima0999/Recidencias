<?php
/* ==========================================================
   SIPV — EDITAR PUNTO DE REUNIÓN (SÓTANO)
   Ruta: .../seguimientoSotano.php/puntos/editar_punto.php?id=N
   Se muestra como ventana sobre el listado de puntos de reunión.
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Sótano';

/* Valores que se ofrecen  */
$IMAGEN_CROQUIS = is_file(__DIR__ . '/sotano_base.png') ? 'sotano_base.png' : 'sotano.png';
$ESTADOS = ['Activo', 'Inactivo'];
$SENALIZACIONES = ['Buena', 'Regular', 'Mala'];

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

if (empty($_SESSION['csrf_puntos'])) {
    $_SESSION['csrf_puntos'] = bin2hex(random_bytes(16));
}

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Áreas del Sótano */
$areas = [];
$ro = pg_query_params(
    $conexion,
    "SELECT id_area, nombre_area FROM public.tb_areas
     WHERE nivel = $1 AND COALESCE(activo, TRUE) = TRUE ORDER BY nombre_area",
    [$NIVEL]
);
if ($ro) {
    $areas = pg_fetch_all($ro) ?: [];
}

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;

/* Punto de reunión a editar (debe ser del Sótano) */
$punto = null;
if ($id > 0) {
    $rr = pg_query_params(
        $conexion,
        "SELECT r.* FROM public.tb_puntos_reunion r
         JOIN public.tb_areas a ON a.id_area = r.id_area
         WHERE r.id_punto = $1 AND a.nivel = $2",
        [$id, $NIVEL]
    );
    $punto = ($rr && pg_num_rows($rr) > 0) ? pg_fetch_assoc($rr) : null;
}
if (!$punto) {
    header('Location: Puntos.php?msg=error');
    exit;
}

$error = $_GET['err'] ?? '';
$prev  = $_SESSION['punto_previo_edit'] ?? $punto;   // si hubo un error al guardar, conserva lo escrito
unset($_SESSION['punto_previo_edit']);

/* Si el valor guardado no está en la lista, se agrega para no perderlo */
if (!in_array($prev['estado'] ?? '', $ESTADOS, true) && !empty($prev['estado'])) {
    $ESTADOS[] = $prev['estado'];
}
if (!in_array($prev['senalizacion'] ?? '', $SENALIZACIONES, true) && !empty($prev['senalizacion'])) {
    $SENALIZACIONES[] = $prev['senalizacion'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar punto de reunión - Sótano | SIPV</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --negro: #0b0b0d; --rojo: #bb0a21; }

        html, body { height: 100%; margin: 0; }
        body { font-family: "Segoe UI", system-ui, sans-serif; color: #111; overflow: hidden; }

        .fondo-listado { position: fixed; inset: 0; width: 100%; height: 100%; border: 0; background: #fff; pointer-events: none; }
        .overlay { position: fixed; inset: 0; background: rgba(0,0,0,.60); }

        .popup {
            position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);
            width: min(860px, 94vw); max-height: 94vh; display: flex; flex-direction: column;
            background: #fff; border-radius: 10px; overflow: hidden; box-shadow: 0 20px 60px rgba(0,0,0,.5);
        }
        .modal-encabezado {
            background: var(--negro); color: #fff; border-bottom: 3px solid var(--rojo);
            padding: 14px 22px; display: flex; align-items: center; justify-content: space-between;
        }
        .modal-encabezado small { display: block; color: #cfd1d6; font-weight: 400; }
        .modal-encabezado a { color: #fff; font-size: 1.8rem; line-height: 1; text-decoration: none; }
        .modal-encabezado a:hover { color: var(--rojo); }

        form { display: flex; flex-direction: column; min-height: 0; }
        .form { padding: 18px 24px; overflow-y: auto; display: grid; grid-template-columns: 1fr 1fr; gap: 12px 18px; }
        .ancho { grid-column: 1 / -1; }
        .form label.t { font-weight: 700; font-size: .85rem; margin-bottom: 3px; display: block; }
        .form .form-control, .form .form-select { border: 1.5px solid #cfd3da; border-radius: 8px; }
        .form .form-control:focus, .form .form-select:focus { border-color: var(--rojo); box-shadow: 0 0 0 .2rem rgba(187,10,33,.18); }

        .acciones-form { padding: 14px 24px; border-top: 1px solid #ddd; background: #fff; display: flex; justify-content: flex-end; gap: 10px; }
        .btn-o, .btn-k { border-width: 2px; font-weight: 700; border-radius: 8px; background: #fff; padding: 8px 20px; }
        .btn-o { color: var(--rojo); border-color: var(--rojo); }
        .btn-o:hover { background: var(--rojo); color: #fff; border-color: var(--rojo); }
        .btn-k { color: #111; border-color: #111; }
        .btn-k:hover { background: #111; color: #fff; }

        .error { background: #fde4e7; color: #a3081c; border: 1px solid #f1b8bf; border-radius: 8px; padding: 10px 14px; font-weight: 600; }

        .plano { position: relative; width: 100%; max-width: 640px; margin: 0 auto; line-height: 0; cursor: crosshair; user-select: none; }
        .plano img { width: 100%; height: auto; display: block; border: 1.5px solid #111; border-radius: 6px; }
        .plano.listo img { border-color: #0f6b3a; }
        .marca { position: absolute; transform: translate(-50%, -50%); width: 30px; height: 30px; border-radius: 50%;
                 background: var(--rojo); border: 3px solid #fff; box-shadow: 0 0 0 2px var(--rojo); display: none; pointer-events: none; }
        .ayuda-croquis { font-size: .85rem; color: #555; margin-top: 6px; }
        .ayuda-croquis.ok { color: #0f6b3a; font-weight: 700; }

        @media (max-width: 700px) { .form { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<iframe class="fondo-listado" src="Puntos.php" tabindex="-1" aria-hidden="true"></iframe>
<div class="overlay"></div>

<div class="popup">

    <div class="modal-encabezado">
        <div>Editar punto de reunión<small>PUN-<?= str_pad((string) $id, 3, '0', STR_PAD_LEFT) ?> · Sótano</small></div>
        <a href="Puntos.php" title="Cerrar">&times;</a>
    </div>

    <form action="actualizar_punto.php" method="post" enctype="multipart/form-data">

        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf_puntos']) ?>">
        <input type="hidden" name="id_punto" value="<?= (int) $id ?>">

        <div class="form">

            <?php if ($error): ?>
                <div class="error ancho"><?= h($error) ?></div>
            <?php endif; ?>

            <div>
                <label class="t" for="id_area">Área *</label>
                <select class="form-select" id="id_area" name="id_area" required>
                    <option value="">Selecciona un área</option>
                    <?php foreach ($areas as $a): ?>
                        <option value="<?= (int) $a['id_area'] ?>" <?= (string) ($prev['id_area'] ?? '') === $a['id_area'] ? 'selected' : '' ?>>
                            <?= h($a['nombre_area']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="t" for="nombre_punto">Nombre del punto *</label>
                <input class="form-control" id="nombre_punto" name="nombre_punto" maxlength="100" required
                       placeholder="Ej. Punto de reunión Sótano" value="<?= h($prev['nombre_punto'] ?? '') ?>">
            </div>

            <div>
                <label class="t" for="capacidad_personas">Capacidad (personas)</label>
                <input class="form-control" type="number" min="1" max="100000" id="capacidad_personas" name="capacidad_personas"
                       value="<?= h($prev['capacidad_personas'] ?? '') ?>">
            </div>

            <div class="ancho">
                <label class="t" for="ubicacion">Ubicación (referencia)</label>
                <input class="form-control" id="ubicacion" name="ubicacion" maxlength="200"
                       placeholder="Ej. Junto a la rampa de salida" value="<?= h($prev['ubicacion'] ?? '') ?>">
            </div>

            <div>
                <label class="t" for="estado">Estado *</label>
                <select class="form-select" id="estado" name="estado" required>
                    <?php foreach ($ESTADOS as $e): ?>
                        <option value="<?= h($e) ?>" <?= ($prev['estado'] ?? 'Activo') === $e ? 'selected' : '' ?>><?= h($e) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="t" for="senalizacion">Señalización *</label>
                <select class="form-select" id="senalizacion" name="senalizacion" required>
                    <?php foreach ($SENALIZACIONES as $e): ?>
                        <option value="<?= h($e) ?>" <?= ($prev['senalizacion'] ?? 'Buena') === $e ? 'selected' : '' ?>><?= h($e) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="t" for="fecha_ultima_revision">Última revisión</label>
                <input class="form-control" type="date" id="fecha_ultima_revision" name="fecha_ultima_revision"
                       value="<?= h($prev['fecha_ultima_revision'] ?? '') ?>">
            </div>

            <div>
                <label class="t" for="fecha_proxima_revision">Próxima revisión</label>
                <input class="form-control" type="date" id="fecha_proxima_revision" name="fecha_proxima_revision"
                       value="<?= h($prev['fecha_proxima_revision'] ?? '') ?>">
            </div>

            <div class="ancho">
                <label class="t" for="evidencia_foto">Foto (JPG o PNG, máx. 5 MB)<?= !empty($punto['evidencia_foto']) ? ' · ya tiene una; si subes otra, se reemplaza' : '' ?></label>
                <input class="form-control" type="file" id="evidencia_foto" name="evidencia_foto" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
            </div>

            <div class="ancho">
                <label class="t">Ubicación del punto de reunión en el croquis *</label>
                <div class="plano" id="plano">
                    <img src="<?= h($IMAGEN_CROQUIS) ?>" alt="Croquis del Sótano" draggable="false">
                    <div class="marca" id="marca"></div>
                </div>
                <div class="ayuda-croquis" id="ayudaCroquis">Haz clic en el croquis donde está este punto de reunión.</div>
                <input type="hidden" name="coord_x" id="coord_x" value="<?= h($prev['coord_x'] ?? '') ?>">
                <input type="hidden" name="coord_y" id="coord_y" value="<?= h($prev['coord_y'] ?? '') ?>">
            </div>

            <div class="ancho">
                <label class="t" for="observaciones">Observaciones</label>
                <textarea class="form-control" id="observaciones" name="observaciones" rows="2"><?= h($prev['observaciones'] ?? '') ?></textarea>
            </div>

        </div>

        <div class="acciones-form">
            <a class="btn btn-k" href="Puntos.php">Cancelar</a>
            <button class="btn btn-o" type="submit">Guardar cambios</button>
        </div>

    </form>
</div>

<script>
    (function () {
        const plano = document.getElementById('plano');
        const marca = document.getElementById('marca');
        const ayuda = document.getElementById('ayudaCroquis');
        const cx = document.getElementById('coord_x');
        const cy = document.getElementById('coord_y');

        function mostrar() {
            if (cx.value === '' || cy.value === '') return;
            marca.style.left = cx.value + '%';
            marca.style.top = cy.value + '%';
            marca.style.display = 'block';
            plano.classList.add('listo');
            ayuda.textContent = 'Ubicación marcada. Haz clic de nuevo si quieres cambiarla.';
            ayuda.classList.add('ok');
        }
        mostrar();

        plano.addEventListener('click', function (e) {
            const c = plano.getBoundingClientRect();
            cx.value = Math.min(100, Math.max(0, (e.clientX - c.left) / c.width * 100)).toFixed(3);
            cy.value = Math.min(100, Math.max(0, (e.clientY - c.top) / c.height * 100)).toFixed(3);
            mostrar();
        });

        document.querySelector('form').addEventListener('submit', function (e) {
            if (cx.value === '' || cy.value === '') {
                e.preventDefault();
                ayuda.textContent = 'Falta marcar la ubicación: haz clic en el croquis.';
                ayuda.style.color = '#a3081c';
                plano.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    })();
</script>
</body>
</html>