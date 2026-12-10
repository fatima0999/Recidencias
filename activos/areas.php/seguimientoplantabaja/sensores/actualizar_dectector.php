<?php
/* ==========================================================
   ACTUALIZAR DETECTOR DE HUMO (REGISTRAR REVISIÓN) - PLANTA BAJA
   Ruta: recidencias/activos/areas.php/seguimientoplantabaja/sensores/actualizar_detector.php
   Se abre con el botón "Actualizar" de la ficha (?id=)
   Guarda la revisión en tb_revisiones y actualiza las fechas del detector
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$bd = (new Conexion())->conectar();

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$LISTADO = '../sensoresdehumo.php';

$id = (int) ($_GET['id'] ?? $_POST['id_detector'] ?? 0);

/* ---------- Detector (debe ser de Planta Baja) ---------- */

$d = null;

if ($id > 0) {
    $r = pg_query_params(
        $bd,
        "SELECT d.*, a.nombre_area
         FROM public.tb_detectores_humo d
         INNER JOIN public.tb_areas a ON a.id_area = d.id_area
         WHERE d.id_detector = $1 AND a.nivel = 'Planta Baja'
         LIMIT 1",
        [$id]
    );
    $d = $r ? (pg_fetch_assoc($r) ?: null) : null;
}

if (!$d) {
    header('Location: ' . $LISTADO . '?err=1');
    exit;
}

$folio = !empty($d['numero_folio'])
    ? (string) $d['numero_folio']
    : 'DET-' . str_pad((string) $d['id_detector'], 3, '0', STR_PAD_LEFT);

$TIPOS = ['preventiva' => 'Preventiva', 'correctiva' => 'Correctiva', 'inspeccion' => 'Inspección'];
$RESULTADOS = ['aprobado' => 'Aprobado', 'con_observaciones' => 'Con observaciones', 'rechazado' => 'Rechazado'];

$error = '';
$hoy = date('Y-m-d');

/* ---------- Guardar ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fechaRev  = trim($_POST['fecha_revision'] ?? '');
    $fechaProx = trim($_POST['fecha_proxima_revision'] ?? '');
    $tipoRev   = $_POST['tipo_revision'] ?? '';
    $resultado = $_POST['resultado'] ?? '';
    $observ    = trim($_POST['observaciones'] ?? '');
    $observ    = $observ === '' ? null : $observ;

    $validaFecha = function ($f) {
        $o = DateTime::createFromFormat('!Y-m-d', $f);
        return $o && $o->format('Y-m-d') === $f;
    };

    if (!$validaFecha($fechaRev) || !$validaFecha($fechaProx)) {
        $error = 'Completa las dos fechas.';
    } elseif (!isset($TIPOS[$tipoRev]) || !isset($RESULTADOS[$resultado])) {
        $error = 'Elige el tipo de revisión y el resultado.';
    } elseif ($fechaRev > $hoy) {
        $error = 'La fecha de revisión no puede ser futura.';
    } elseif (!empty($d['fecha_instalacion']) && $fechaRev < $d['fecha_instalacion']) {
        $error = 'La revisión no puede ser anterior a la instalación.';
    } elseif ($fechaProx <= $fechaRev) {
        $error = 'La próxima revisión debe ser posterior a la fecha de revisión.';
    } elseif ($fechaProx > '2030-12-31') {
        $error = 'La próxima revisión no puede superar el 31 de diciembre de 2030.';
    } else {

        $idUsuario = !empty($_SESSION['id_usuario']) ? (int) $_SESSION['id_usuario'] : null;

        pg_query($bd, 'BEGIN');

        $ins = pg_query_params(
            $bd,
            "INSERT INTO public.tb_revisiones
                (tipo_activo, id_activo, fecha_revision, fecha_proxima_revision,
                 tipo_revision, resultado, id_usuario, observaciones)
             VALUES ('detectores_humo', $1, $2, $3, $4, $5, $6, $7)",
            [$id, $fechaRev, $fechaProx, $tipoRev, $resultado, $idUsuario, $observ]
        );

        $upd = $ins ? pg_query_params(
            $bd,
            "UPDATE public.tb_detectores_humo
             SET fecha_ultima_revision = $1,
                 fecha_proxima_revision = $2
             WHERE id_detector = $3",
            [$fechaRev, $fechaProx, $id]
        ) : false;

        if ($ins && $upd) {
            pg_query($bd, 'COMMIT');
            header('Location: ' . $LISTADO . '?ok=2');
            exit;
        }

        $detalle = pg_last_error($bd);
        pg_query($bd, 'ROLLBACK');
        error_log('actualizar_detector.php: ' . $detalle);
        $error = 'No se pudo registrar la revisión: ' . $detalle;
    }
}

$vFechaRev  = $_POST['fecha_revision'] ?? $hoy;
$vFechaProx = $_POST['fecha_proxima_revision'] ?? '';
$vTipo      = $_POST['tipo_revision'] ?? 'preventiva';
$vResultado = $_POST['resultado'] ?? '';
$vObserv    = $_POST['observaciones'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
/* ==========================================================
   AGREGAR DETECTOR DE HUMO - ESTILO UNIFICADO SIPV
   (ventana emergente sobre la página oscurecida)
   ========================================================== */
* { box-sizing: border-box; }

body {
    margin: 0; min-height: 100vh;
    background: #ffffff; color: #111111;
    font-family: "Segoe UI", system-ui, Tahoma, Geneva, Verdana, sans-serif;
}

/* Página de fondo (el listado), oscurecida */
.fondo-listado {
    position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    border: 0; background: #ffffff; pointer-events: none;
}

.overlay {
    position: fixed; top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0, 0, 0, .60);
    display: flex; align-items: flex-start; justify-content: center;
    overflow-y: auto; padding: 28px 16px;
    animation: aparecer .25s ease;
}

.popup {
    position: relative;
    width: 100%; max-width: 760px; margin: auto;
    background: #ffffff;
    border: 1.5px solid #111111;
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, .55);
    overflow: hidden;
    animation: subir .3s ease;
}

.modal-encabezado {
    background: #0b0b0d;
    border-bottom: 4px solid #bb0a21;
    color: #ffffff;
    padding: 20px 28px;
    display: flex; align-items: center; justify-content: space-between;
}
.modal-encabezado h2 {
    margin: 0; font-size: 1.3rem; font-weight: 800;
    text-transform: uppercase; letter-spacing: .8px; color: #ffffff;
}
.modal-encabezado h2 i { color: #bb0a21; margin-right: 10px; }
.modal-encabezado small { display: block; font-weight: 400; font-size: .8rem; letter-spacing: 0; text-transform: none; color: #d5d7dd; margin-top: 2px; }

#close-btn { color: #ffffff; font-size: 28px; line-height: 1; text-decoration: none; padding: 0 8px; }
#close-btn:hover { color: #bb0a21; }

.form { padding: 26px 30px 28px; }

@keyframes aparecer { from { opacity: 0; } to { opacity: 1; } }
@keyframes subir { from { opacity: 0; transform: translateY(24px) scale(.97); } to { opacity: 1; transform: none; } }

/* Campos en 2 columnas */
.form form, .fila-medicamento {
    display: grid; grid-template-columns: 1fr 1fr; gap: 0 22px;
}
.fila-medicamento { grid-column: 1 / -1; }
.ancho, .form hr, .form h3, #contenedor-medicamentos, #btn-agregar-medicamento { grid-column: 1 / -1; }

.form-element { margin-bottom: 18px; }

.form-element label {
    display: block; margin-bottom: 6px;
    font-size: .8rem; font-weight: 800; text-transform: uppercase; letter-spacing: .5px;
    color: #111111;
}

.form-element input,
.form-element select,
.form-element textarea {
    width: 100%; padding: 0 14px;
    background: #ffffff;
    border: 1.5px solid #ced4da;
    border-radius: 10px;
    font-size: 1rem; font-family: inherit; color: #111111;
    transition: border-color .15s, box-shadow .15s;
}
.form-element input, .form-element select { height: 46px; }
.form-element textarea { padding: 12px 14px; }
.form-element input::placeholder,
.form-element textarea::placeholder { color: #8a9099; }
.form-element input:focus,
.form-element select:focus,
.form-element textarea:focus {
    outline: none; border-color: #bb0a21;
    box-shadow: 0 0 0 3px rgba(187, 10, 33, .15);
}

.form hr { border: 0; border-top: 1.5px solid #e3e6ec; margin: 4px 0 16px; width: 100%; }
.form h3 {
    margin: 0 0 14px; padding-left: 12px;
    border-left: 5px solid #bb0a21;
    font-size: 1rem; font-weight: 800; text-transform: uppercase; letter-spacing: .5px;
}

/* Botón agregar medicamento */
#btn-agregar-medicamento {
    justify-self: start; margin-bottom: 22px;
    background: #ffffff; color: #111111; border: 2px solid #111111;
    border-radius: 10px; padding: 10px 20px;
    font-size: .95rem; font-weight: 700; font-family: inherit; cursor: pointer;
    transition: background .15s, color .15s;
}
#btn-agregar-medicamento:hover { background: #111111; color: #ffffff; }

/* Botón guardar */
.form-element button[type="submit"] {
    background: #ffffff; color: #bb0a21; border: 2px solid #bb0a21;
    border-radius: 10px; padding: 11px 26px;
    font-size: 1rem; font-weight: 700; font-family: inherit; cursor: pointer;
    transition: background .15s, color .15s;
}
.form-element button[type="submit"]:hover { background: #bb0a21; color: #ffffff; }
.acciones-form { text-align: right; margin-bottom: 0; }

@media (max-width: 700px) {
    .form form, .fila-medicamento { grid-template-columns: 1fr; }
    .form { padding: 20px 18px 24px; }
}

.aviso-error { background:#fde4e7; color:#a3081c; border:1.5px solid #bb0a21; border-radius:10px; padding:12px 16px; margin-bottom:18px; font-weight:600; }
    </style>
    <title>Actualizar detector de humo</title>
</head>

<body>

    <!-- Página de fondo: el listado, oscurecido -->
    <iframe class="fondo-listado" src="ver_detectores.php?id=<?= (int) $id ?>" tabindex="-1" aria-hidden="true"></iframe>

    <div class="overlay">
        <div class="popup scroll-popup">

            <div class="modal-encabezado">
                <h2>
                    <i class="fas fa-sync-alt"></i>Actualizar detector
                    <small><?= h($folio) ?> · <?= h($d['nombre_area']) ?></small>
                </h2>
                <a href="ver_detectores.php?id=<?= (int) $id ?>" id="close-btn" title="Cerrar">&times;</a>
            </div>

            <div class="form">

                <?php if ($error): ?>
                    <div class="aviso-error"><?= h($error) ?></div>
                <?php endif; ?>

                <form method="POST">

                    <input type="hidden" name="id_detector" value="<?= (int) $id ?>">

                    <div class="form-element">
                        <label for="fecha_revision">Fecha de revisión</label>
                        <input type="date" id="fecha_revision" name="fecha_revision"
                               value="<?= h($vFechaRev) ?>" max="<?= h($hoy) ?>"
                               <?php if (!empty($d['fecha_instalacion'])): ?>min="<?= h($d['fecha_instalacion']) ?>"<?php endif; ?>
                               required>
                    </div>

                    <div class="form-element">
                        <label for="fecha_proxima_revision">Próxima revisión</label>
                        <input type="date" id="fecha_proxima_revision" name="fecha_proxima_revision"
                               value="<?= h($vFechaProx) ?>" max="2030-12-31" required>
                    </div>

                    <div class="form-element">
                        <label for="tipo_revision">Tipo de revisión</label>
                        <select id="tipo_revision" name="tipo_revision" required>
                            <?php foreach ($TIPOS as $v => $t): ?>
                                <option value="<?= h($v) ?>" <?= $vTipo === $v ? 'selected' : '' ?>><?= h($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-element">
                        <label for="resultado">Resultado</label>
                        <select id="resultado" name="resultado" required>
                            <option value="">Selecciona un resultado</option>
                            <?php foreach ($RESULTADOS as $v => $t): ?>
                                <option value="<?= h($v) ?>" <?= $vResultado === $v ? 'selected' : '' ?>><?= h($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-element ancho">
                        <label for="observaciones">Observaciones (opcional)</label>
                        <textarea id="observaciones" name="observaciones" rows="3" maxlength="500"
                                  style="resize: none; width: 100%; box-sizing: border-box;"><?= h($vObserv) ?></textarea>
                    </div>

                    <div class="form-element ancho acciones-form">
                        <button type="submit">Registrar revisión</button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <script>
        /* La próxima revisión debe ser posterior a la fecha de revisión */
        const rev  = document.getElementById('fecha_revision');
        const prox = document.getElementById('fecha_proxima_revision');

        function limite() {
            if (!rev.value) return;
            const f = new Date(rev.value + 'T00:00:00');
            f.setDate(f.getDate() + 1);
            prox.min = f.toLocaleDateString('en-CA');
            if (prox.value && prox.value < prox.min) prox.value = '';
        }

        rev.addEventListener('change', limite);
        limite();
    </script>

</body>

</html>