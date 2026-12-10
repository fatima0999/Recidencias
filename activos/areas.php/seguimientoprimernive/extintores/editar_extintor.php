<?php
/* ==========================================================
   SIPV — EDITAR EXTINTOR (PRIMER NIVEL)
   Ruta: .../seguimientoprimernive/extintores/editar_extintor.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$NIVEL = 'Primer Nivel';
$ESTADOS = ['Bueno', 'Regular', 'Malo'];

$conexion = (new Conexion())->conectar();
if (!$conexion) {
    die('Error: No se pudo conectar con PostgreSQL.');
}

if (empty($_SESSION['csrf_extintores'])) {
    $_SESSION['csrf_extintores'] = bin2hex(random_bytes(16));
}

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Áreas del Primer nivel */
$areas = [];
$ra = pg_query_params(
    $conexion,
    "SELECT id_area, nombre_area FROM public.tb_areas
     WHERE nivel = $1 AND COALESCE(activo, TRUE) = TRUE ORDER BY nombre_area",
    [$NIVEL]
);
if ($ra) { $areas = pg_fetch_all($ra) ?: []; }

/* Tipos ya registrados (sugerencias) */
$tipos = [];
$rt = pg_query($conexion, "SELECT DISTINCT tipo_agente FROM public.tb_extintores WHERE tipo_agente IS NOT NULL ORDER BY 1");
if ($rt) { while ($x = pg_fetch_row($rt)) { $tipos[] = $x[0]; } }

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$hid = null;
if ($id > 0) {
    $rr = pg_query_params(
        $conexion,
        "SELECT h.* FROM public.tb_extintores h
         JOIN public.tb_areas a ON a.id_area = h.id_area
         WHERE h.id_extintor = $1 AND a.nivel = $2",
        [$id, $NIVEL]
    );
    $hid = ($rr && pg_num_rows($rr) > 0) ? pg_fetch_assoc($rr) : null;
}
if (!$hid) {
    header('Location: extintores.php?msg=error');
    exit;
}
$prev = $_SESSION['extintor_previo_edit'] ?? $hid;
unset($_SESSION['extintor_previo_edit']);
if (!empty($prev['estado_fisico']) && !in_array($prev['estado_fisico'], $ESTADOS, true)) {
    $ESTADOS[] = $prev['estado_fisico'];
}
$error = $_GET['err'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar extintor - Primer nivel | SIPV</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
/* ==========================================================
   EXTINTORES - ESTILO UNIFICADO SIPV
   Fondo blanco · barra negra con línea roja · contornos negros
   ========================================================== */
* { box-sizing: border-box; }

body {
    margin: 0;
    min-height: 100vh;
    background: #ffffff;
    color: #111111;
    font-family: "Segoe UI", system-ui, Tahoma, Geneva, Verdana, sans-serif;
}

/* ----- Página de fondo (el listado de extintores) ----- */
.fondo-listado {
    position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    border: 0; background: #ffffff; pointer-events: none;
}

/* ----- Capa oscura ----- */
.capa-oscura {
    position: fixed; top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0, 0, 0, .60);
    display: flex; align-items: flex-start; justify-content: center;
    overflow-y: auto; padding: 28px 16px;
    animation: aparecer .25s ease;
}

/* ----- Ventana emergente ----- */
.modal-box {
    position: relative;
    width: 100%; max-width: 760px;
    margin: auto;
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

#close-btn { position: relative; z-index: 10; background: transparent; border: 0; color: #ffffff; font-size: 24px; line-height: 1; padding: 6px 12px; cursor: pointer; }
#close-btn:hover { color: #bb0a21; }

.modal-cuerpo { padding: 26px 30px 28px; }

@keyframes aparecer { from { opacity: 0; } to { opacity: 1; } }
@keyframes subir { from { opacity: 0; transform: translateY(24px) scale(.97); } to { opacity: 1; transform: none; } }

/* Campos en 2 columnas */
.rejilla { display: grid; grid-template-columns: 1fr 1fr; gap: 0 22px; }

.campo { margin-bottom: 18px; }

.campo label {
    display: block; margin-bottom: 6px;
    font-size: .8rem; font-weight: 800; text-transform: uppercase; letter-spacing: .5px;
    color: #111111;
}

.campo input,
.campo select,
.campo textarea {
    width: 100%; height: 46px; padding: 0 14px;
    background: #ffffff;
    border: 1.5px solid #ced4da;
    border-radius: 10px;
    font-size: 1rem; font-family: inherit; color: #111111;
    transition: border-color .15s, box-shadow .15s;
}
.campo input::placeholder { color: #8a9099; }
.campo input:focus,
.campo select:focus,
.campo textarea:focus {
    outline: none; border-color: #bb0a21;
    box-shadow: 0 0 0 3px rgba(187, 10, 33, .15);
}

.nota { margin: 4px 0 18px; font-size: .9rem; color: #495057; }

/* ----- Botones ----- */
.acciones { display: flex; justify-content: flex-end; gap: 10px; }

.btn-popup {
    padding: 11px 26px;
    border-radius: 10px;
    font-size: 1rem; font-weight: 700; font-family: inherit;
    text-decoration: none; cursor: pointer;
    transition: background .15s, color .15s;
}
.btn-guardar { background: #ffffff; color: #bb0a21; border: 2px solid #bb0a21; }
.btn-guardar:hover { background: #bb0a21; color: #ffffff; }
.btn-cancelar { background: #ffffff; color: #111111; border: 2px solid #111111; }
.btn-cancelar:hover { background: #111111; color: #ffffff; }

@media (max-width: 700px) {
    .rejilla { grid-template-columns: 1fr; }
    .modal-cuerpo { padding: 20px 18px 24px; }
}
    .campo textarea { height: auto; padding: 10px 14px; border:1.5px solid #ced4da; border-radius:10px; font-family:inherit; font-size:1rem; width:100%; }
.campo.ancho { grid-column: 1 / -1; }
.aviso-error { background:#fde4e7; color:#a3081c; border:1px solid #f1b8bf; border-radius:8px; padding:10px 14px; font-weight:600; margin-bottom:16px; }
    </style>
</head>

<body>

    <iframe class="fondo-listado" src="extintores.php" tabindex="-1" aria-hidden="true"></iframe>

    <div class="capa-oscura">
    <div class="modal-box">

        <div class="modal-encabezado">
            <h2>
                <i class="fas fa-tint"></i>Editar extintor
                <small>Primer nivel · <?= h($hid['numero_folio']) ?></small>
            </h2>
            <button type="button" id="close-btn" title="Cerrar" onclick="cerrarVentana()">&#10005;</button>
        </div>

        <div class="modal-cuerpo">

        <?php if ($error): ?><div class="aviso-error"><?= h($error) ?></div><?php endif; ?>

        <form action="actualizar_extintor.php" method="POST" enctype="multipart/form-data" id="formExtintor">

            <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf_extintores']) ?>">
            <input type="hidden" name="id_extintor" value="<?= (int) $id ?>">

            <div class="rejilla">

            <div class="campo">
                <label for="numero_folio">Número de folio *</label>
                <input type="text" id="numero_folio" name="numero_folio" maxlength="30" required
                       placeholder="Ej. HID-01" value="<?= h($prev['numero_folio'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="id_area">Área del Primer nivel *</label>
                <select id="id_area" name="id_area" required>
                    <option value="">Selecciona un área del Primer nivel</option>
                    <?php foreach ($areas as $a): ?>
                        <option value="<?= (int) $a['id_area'] ?>" <?= (string) ($prev['id_area'] ?? '') === $a['id_area'] ? 'selected' : '' ?>>
                            <?= h($a['nombre_area']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo">
                <label for="tipo_agente">Tipo de agente *</label>
                <input type="text" id="tipo_agente" name="tipo_agente" maxlength="50" required list="tiposAgente"
                       value="<?= h($prev['tipo_agente'] ?? '') ?>">
                <datalist id="tiposAgente">
                    <?php foreach ($tipos as $t): ?><option value="<?= h($t) ?>"><?php endforeach; ?>
                </datalist>
            </div>

            <div class="campo">
                <label for="estado_fisico">Estado físico</label>
                <select id="estado_fisico" name="estado_fisico">
                    <option value="">Sin registrar</option>
                    <?php foreach ($ESTADOS as $e): ?>
                        <option value="<?= h($e) ?>" <?= ($prev['estado_fisico'] ?? '') === $e ? 'selected' : '' ?>><?= h($e) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo">
                <label for="marca">Marca</label>
                <input type="text" id="marca" name="marca" maxlength="50" value="<?= h($prev['marca'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="modelo">Modelo</label>
                <input type="text" id="modelo" name="modelo" maxlength="50" value="<?= h($prev['modelo'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="capacidad">Capacidad (kg)</label>
                <input type="number" step="0.01" min="0" max="100000" id="capacidad" name="capacidad" value="<?= h($prev['capacidad'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="peso_actual">Peso actual (kg)</label>
                <input type="number" step="0.01" min="0" max="100000" id="peso_actual" name="peso_actual" value="<?= h($prev['peso_actual'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="evidencia_foto">Foto (JPG o PNG, máx. 5 MB)<?= !empty($hid['evidencia_foto']) ? ' · ya tiene una; si subes otra, se reemplaza' : '' ?></label>
                <input type="file" id="evidencia_foto" name="evidencia_foto" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
            </div>

            <div class="campo">
                <label for="fecha_ultimo_mantenimiento">Fecha del último mantenimiento</label>
                <input type="date" id="fecha_ultimo_mantenimiento" name="fecha_ultimo_mantenimiento" value="<?= h($prev['fecha_ultimo_mantenimiento'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="fecha_proximo_mantenimiento">Fecha del próximo mantenimiento</label>
                <input type="date" id="fecha_proximo_mantenimiento" name="fecha_proximo_mantenimiento" value="<?= h($prev['fecha_proximo_mantenimiento'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="fecha_recarga">Fecha de la última recarga</label>
                <input type="date" id="fecha_recarga" name="fecha_recarga" value="<?= h($prev['fecha_recarga'] ?? '') ?>">
            </div>

            <div class="campo">
                <label for="fecha_proxima_recarga">Fecha de la próxima recarga</label>
                <input type="date" id="fecha_proxima_recarga" name="fecha_proxima_recarga" value="<?= h($prev['fecha_proxima_recarga'] ?? '') ?>">
            </div>

            <div class="campo ancho">
                <label for="observaciones">Observaciones</label>
                <textarea id="observaciones" name="observaciones" rows="2"><?= h($prev['observaciones'] ?? '') ?></textarea>
            </div>

            </div>

            <p class="nota">Los campos marcados con * son obligatorios.</p>

            <div class="acciones">
                <a href="extintores.php" target="_top" class="btn-popup btn-cancelar">Cancelar</a>
                <button type="submit" class="btn-popup btn-guardar">Guardar cambios</button>
            </div>

        </form>
        </div>
    </div>
    </div>

    <script>
        document.getElementById('formExtintor').addEventListener('submit', function (e) {
            const um = document.getElementById('fecha_ultimo_mantenimiento').value;
            const pm = document.getElementById('fecha_proximo_mantenimiento').value;
            const ur = document.getElementById('fecha_recarga').value;
            const pr = document.getElementById('fecha_proxima_recarga').value;
            if (um && pm && pm <= um) {
                e.preventDefault();
                alert('El próximo mantenimiento debe ser posterior al último.');
            } else if (ur && pr && pr <= ur) {
                e.preventDefault();
                alert('La próxima recarga debe ser posterior a la última.');
            }
        });
    
        function cerrarVentana() {
            (window.top || window).location.href = 'extintores.php';
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { cerrarVentana(); }
        });
    </script>

</body>
</html>