<?php
/* ==========================================================
   AGREGAR LUZ DE EMERGENCIA (PLANTA BAJA)
   Ruta: recidencias/activos/areas.php/seguimientoplantabaja/luces/lucesemergencia.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$conexion = new Conexion();
$bd = $conexion->conectar();


/* ==========================================================
   OBTENER ÁREAS DE PLANTA BAJA
   ========================================================== */

$sqlAreas = "
    SELECT id_area, nombre_area
    FROM public.tb_areas
    WHERE activo = TRUE
      AND nivel = 'Planta Baja'
    ORDER BY nombre_area ASC
";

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
   AGREGAR LUZ DE EMERGENCIA - ESTILO UNIFICADO SIPV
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

    <title>Agregar luz de emergencia</title>

</head>

<body>

    <!-- Página de fondo: el listado, oscurecido -->
    <iframe class="fondo-listado" src="../lucesdeemergencia.php" tabindex="-1" aria-hidden="true"></iframe>

    <div class="overlay">

        <div class="popup scroll-popup">

            <div class="modal-encabezado">
                <h2>
                    <i class="fas fa-lightbulb"></i>Agregar luz de emergencia
                    <small>Planta Baja</small>
                </h2>
                <a href="../lucesdeemergencia.php" id="close-btn" title="Cerrar">&times;</a>
            </div>

            <div class="form">


                <form action="guardar_luz.php" method="POST" id="formLuz">


                    <!-- ============================== -->
                    <!-- 1. ÁREA DE PLANTA BAJA -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="id_area">Área de Planta Baja</label>

                        <select id="id_area" name="id_area" required>

                            <option value="">Selecciona un área de Planta Baja</option>

                            <?php if ($resultadoAreas): ?>
                                <?php while ($area = pg_fetch_assoc($resultadoAreas)): ?>
                                    <option value="<?= (int) $area['id_area'] ?>">
                                        <?= htmlspecialchars($area['nombre_area'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 1.1 UBICACIÓN DETALLADA -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="ubicacion_detalle">Ubicación detallada</label>

                        <input
                            type="text"
                            id="ubicacion_detalle"
                            name="ubicacion_detalle"
                            maxlength="255"
                            placeholder="Ej. Junto a la puerta de salida (opcional)">

                    </div>


                    <!-- ============================== -->
                    <!-- 2. TIPO DE ILUMINACIÓN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="tipo_iluminacion">Tipo de iluminación</label>

                        <select id="tipo_iluminacion" name="tipo_iluminacion" required>

                            <option value="">Selecciona un tipo</option>
                            <option value="LED">LED</option>
                            <option value="Fluorescente">Fluorescente</option>
                            <option value="Halógena">Halógena</option>
                            <option value="Otro">Otro</option>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 3. MARCA -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="marca">Marca</label>

                        <input
                            type="text"
                            id="marca"
                            name="marca"
                            maxlength="100"
                            placeholder="Ej. Philips">

                    </div>


                    <!-- ============================== -->
                    <!-- 4. MODELO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="modelo">Modelo</label>

                        <input
                            type="text"
                            id="modelo"
                            name="modelo"
                            maxlength="100"
                            placeholder="Ej. LE-200">

                    </div>


                    <!-- ============================== -->
                    <!-- 5. DURACIÓN DE BATERÍA -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="duracion_bateria">Duración de batería</label>

                        <input
                            type="text"
                            id="duracion_bateria"
                            name="duracion_bateria"
                            maxlength="50"
                            placeholder="Ej. 2 horas"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 6. ESTADO FÍSICO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="estado_fisico">Estado físico</label>

                        <select id="estado_fisico" name="estado_fisico" required>

                            <option value="">Selecciona un estado</option>
                            <option value="Bueno">Bueno</option>
                            <option value="Regular">Regular</option>
                            <option value="Malo">Malo</option>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 7. FECHA DE INSTALACIÓN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_instalacion">Fecha de instalación</label>

                        <input
                            type="date"
                            id="fecha_instalacion"
                            name="fecha_instalacion"
                            min="2000-01-01"
                            max="2030-12-31"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 8. FECHA DE ÚLTIMA REVISIÓN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_ultima_revision">Fecha de última revisión</label>

                        <input
                            type="date"
                            id="fecha_ultima_revision"
                            name="fecha_ultima_revision"
                            min="2000-01-01"
                            max="2030-12-31"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 9. FECHA DE PRÓXIMA REVISIÓN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_proxima_revision">Fecha de próxima revisión</label>

                        <input
                            type="date"
                            id="fecha_proxima_revision"
                            name="fecha_proxima_revision"
                            min="2000-01-01"
                            max="2030-12-31"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 10. OBSERVACIONES -->
                    <!-- ============================== -->

                    <div class="form-element ancho">

                        <label for="observaciones">Observaciones</label>

                        <textarea
                            id="observaciones"
                            name="observaciones"
                            placeholder="Observaciones (opcional)"
                            rows="3"
                            style="resize: none; width: 100%; box-sizing: border-box;"></textarea>

                    </div>


                    <!-- ============================== -->
                    <!-- BOTÓN GUARDAR -->
                    <!-- ============================== -->

                    <div class="form-element ancho acciones-form">

                        <button type="submit">Guardar luz de emergencia</button>

                    </div>


                </form>

            </div>

        </div>

    </div>


    <script>

        // ======================================
        // VALIDACIÓN DE FECHAS
        // ======================================

        const fechaInstalacion = document.getElementById('fecha_instalacion');
        const fechaUltima = document.getElementById('fecha_ultima_revision');
        const fechaProxima = document.getElementById('fecha_proxima_revision');
        const formulario = document.getElementById('formLuz');

        const fechaMinima = '2000-01-01';
        const fechaMaxima = '2030-12-31';

        function obtenerFechaHoy() {
            const hoy = new Date();
            const anio = hoy.getFullYear();
            const mes = String(hoy.getMonth() + 1).padStart(2, '0');
            const dia = String(hoy.getDate()).padStart(2, '0');
            return `${anio}-${mes}-${dia}`;
        }

        function sumarUnDia(fecha) {
            const [anio, mes, dia] = fecha.split('-').map(Number);
            const nueva = new Date(anio, mes - 1, dia);
            nueva.setDate(nueva.getDate() + 1);

            return nueva.getFullYear() + '-' +
                String(nueva.getMonth() + 1).padStart(2, '0') + '-' +
                String(nueva.getDate()).padStart(2, '0');
        }

        function actualizarLimitesFechas() {
            const hoy = obtenerFechaHoy();
            const maximoHistorico = hoy < fechaMaxima ? hoy : fechaMaxima;

            // Instalación y última revisión no pueden ser futuras.
            fechaInstalacion.min = fechaMinima;
            fechaInstalacion.max = maximoHistorico;
            fechaUltima.min = fechaInstalacion.value || fechaMinima;
            fechaUltima.max = maximoHistorico;

            // Próxima revisión posterior a la última, sin superar 2030.
            fechaProxima.min = fechaUltima.value
                ? sumarUnDia(fechaUltima.value)
                : fechaMinima;
            fechaProxima.max = fechaMaxima;
        }

        fechaInstalacion.addEventListener('change', function () {

            if (fechaInstalacion.value > obtenerFechaHoy()) {
                alert('La fecha de instalación no puede ser futura.');
                fechaInstalacion.value = '';
            }

            if (fechaUltima.value && fechaUltima.value < fechaInstalacion.value) {
                fechaUltima.value = '';
                fechaProxima.value = '';
            }

            actualizarLimitesFechas();
        });

        fechaUltima.addEventListener('change', function () {

            if (fechaUltima.value > obtenerFechaHoy()) {
                alert('La fecha de última revisión no puede ser futura.');
                fechaUltima.value = '';
                fechaProxima.value = '';

            } else if (
                fechaInstalacion.value &&
                fechaUltima.value &&
                fechaUltima.value < fechaInstalacion.value
            ) {
                alert('La última revisión no puede ser anterior a la instalación.');
                fechaUltima.value = '';
                fechaProxima.value = '';

            } else if (
                fechaUltima.value &&
                fechaProxima.value &&
                fechaProxima.value <= fechaUltima.value
            ) {
                fechaProxima.value = '';
            }

            actualizarLimitesFechas();
        });

        fechaProxima.addEventListener('change', function () {

            if (fechaProxima.value > fechaMaxima) {
                alert('La próxima revisión no puede superar el 31 de diciembre de 2030.');
                fechaProxima.value = '';

            } else if (
                fechaUltima.value &&
                fechaProxima.value &&
                fechaProxima.value <= fechaUltima.value
            ) {
                alert('La próxima revisión debe ser posterior a la última revisión.');
                fechaProxima.value = '';
            }
        });

        formulario.addEventListener('submit', function (evento) {

            actualizarLimitesFechas();

            if (!fechaInstalacion.value || !fechaUltima.value || !fechaProxima.value) {
                alert('Completa las tres fechas de la luz de emergencia.');
                evento.preventDefault();
                return;
            }

            const hoy = obtenerFechaHoy();

            if (
                fechaInstalacion.value < fechaMinima || fechaInstalacion.value > hoy ||
                fechaUltima.value < fechaInstalacion.value || fechaUltima.value > hoy ||
                fechaProxima.value <= fechaUltima.value || fechaProxima.value > fechaMaxima
            ) {
                alert('Revisa las fechas: deben respetar los límites establecidos.');
                evento.preventDefault();
            }
        });

        actualizarLimitesFechas();

    </script>

</body>

</html>