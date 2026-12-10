<?php
/* ==========================================================
   UBICACIÓN: activos/areas.php/seguimientoplantabaja/sensores/Sen.humo.php
   FORMULARIO DE ALTA - DETECTORES DE HUMO
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$conexion = new Conexion();
$bd = $conexion->conectar();

$sqlAreas = "SELECT id_area, nombre_area
             FROM tb_areas
             WHERE activo = true
               AND nivel = 'Planta Baja'
             ORDER BY nombre_area ASC";

$resultadoAreas = pg_query($bd, $sqlAreas);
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
    </style>
    <title>Agregar Detector de Humo</title>
</head>

<body>

    <!-- Página de fondo: el listado, oscurecido -->
    <iframe class="fondo-listado" src="../sensoresdehumo.php" tabindex="-1" aria-hidden="true"></iframe>

    <div class="overlay">
        <div class="popup scroll-popup">

            <div class="modal-encabezado">
                <h2>
                    <i class="fas fa-smog"></i>Agregar detector de humo
                    <small>Planta Baja</small>
                </h2>
                <a href="../sensoresdehumo.php" id="close-btn" title="Cerrar">&times;</a>
            </div>

            <div class="form">

                <form action="aguardar_detector.php" method="POST">

                    <div class="form-element">
                        <label for="id_area">Área</label>
                        <select id="id_area" name="id_area" required>
                            <option value="">Selecciona un área</option>
                            <?php
                            if ($resultadoAreas) {
                                while ($area = pg_fetch_assoc($resultadoAreas)) {
                                    echo '<option value="' . (int) $area['id_area'] . '">'
                                        . htmlspecialchars($area['nombre_area'], ENT_QUOTES, 'UTF-8')
                                        . '</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>

                    <div class="form-element">
                        <label for="tipo_detector">Tipo de Detector</label>
                        <select id="tipo_detector" name="tipo_detector" required>
                            <option value="">Selecciona un tipo</option>
                            <option value="Fotoeléctrico">Fotoeléctrico</option>
                            <option value="Ionización">Ionización</option>
                            <option value="Térmico">Térmico</option>
                            <option value="Combinado">Combinado</option>
                        </select>
                    </div>

                    <div class="form-element">
                        <label for="marca">Marca</label>
                        <input type="text" id="marca" name="marca" placeholder="Ingrese la marca" maxlength="50" required>
                    </div>

                    <div class="form-element">
                        <label for="modelo">Modelo</label>
                        <input type="text" id="modelo" name="modelo" placeholder="Ingrese el modelo" maxlength="50" required>
                    </div>

                    <div class="form-element">
                        <label for="numero_serie">Número de Serie</label>
                        <input type="text" id="numero_serie" name="numero_serie" placeholder="Ingrese el número de serie" maxlength="50" required>
                    </div>

                    <div class="form-element">
                        <label for="estado_fisico">Estado Físico</label>
                        <select id="estado_fisico" name="estado_fisico" required>
                            <option value="">Selecciona un estado</option>
                            <option value="Bueno">Bueno</option>
                            <option value="Regular">Regular</option>
                            <option value="Malo">Malo</option>
                            <option value="Dañado">Dañado</option>
                        </select>
                    </div>

                    <div class="form-element">
                        <label for="fecha_instalacion">Fecha de Instalación</label>
                        <input type="date" id="fecha_instalacion" name="fecha_instalacion" max="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="form-element">
                        <label for="fecha_ultima_revision">Fecha de Última Revisión</label>
                        <input type="date" id="fecha_ultima_revision" name="fecha_ultima_revision" max="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="form-element">
                        <label for="fecha_proxima_revision">Fecha de Próxima Revisión</label>
                        <input type="date" id="fecha_proxima_revision" name="fecha_proxima_revision" required>
                    </div>

                    <div class="form-element ancho">
                        <label for="observaciones">Observaciones (opcional)</label>
                        <textarea id="observaciones" name="observaciones" rows="3" maxlength="500"></textarea>
                    </div>

                    <div class="form-element ancho acciones-form">
                        <button type="submit">Guardar Detector de Humo</button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <script>
        /* La próxima revisión debe ser posterior a la última */
        const ultima  = document.getElementById('fecha_ultima_revision');
        const proxima = document.getElementById('fecha_proxima_revision');

        ultima.addEventListener('change', function () {
            if (!ultima.value) return;
            const d = new Date(ultima.value + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            proxima.min = d.toLocaleDateString('en-CA'); // YYYY-MM-DD
        });
    </script>

</body>

</html>