<?php

require_once '../../clases/conexion.php';

// Crear conexión
$conexion = new Conexion();
$bd = $conexion->conectar();


// ==============================
// OBTENER ÁREAS
// ==============================

$sqlAreas = "
    SELECT id_area, nombre_area, nivel
    FROM tb_areas
    WHERE activo = true
    AND nivel IS NOT NULL
    AND nivel <> ''
    ORDER BY nombre_area ASC
";

$resultadoAreas = pg_query($bd, $sqlAreas);


// ==============================
// ORGANIZAR ÁREAS POR PISO
// ==============================

$areasPorNivel = [];

if ($resultadoAreas) {

    while ($area = pg_fetch_assoc($resultadoAreas)) {

        $nivel = $area['nivel'];

        $areasPorNivel[$nivel][] = $area;
    }
}


// ==============================
// ORDEN DE LOS PISOS
// ==============================

$ordenNiveles = [
    'Planta Baja'
];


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
   AGREGAR BOTIQUÍN - ESTILO UNIFICADO SIPV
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

.btn-quitar-medicamento{
    background:#fff;color:#111;border:1.5px solid #111;border-radius:10px;
    padding:8px 16px;font-weight:700;font-family:inherit;cursor:pointer;
    grid-column:1/-1;justify-self:start;margin-bottom:6px;
}
.btn-quitar-medicamento:hover{background:#111;color:#fff;}
.form-element select:disabled{background:#f1f2f5;color:#8a9099;cursor:not-allowed;}
    </style>

    <title>Agregar Botiquín</title>

</head>
<body>

    <!-- Página de fondo: el listado, oscurecido -->
    <iframe class="fondo-listado" src="../areas.php/seguimientoplantabaja/botiquines.php" tabindex="-1" aria-hidden="true"></iframe>

    <div class="overlay">

        <div class="popup scroll-popup">

            <div class="modal-encabezado">
                <h2>
                    <i class="fas fa-kit-medical"></i>Agregar botiquín
                    <small>Planta Baja</small>
                </h2>
                <a href="../areas.php/seguimientoplantabaja/botiquines.php" id="close-btn" title="Cerrar">&times;</a>
            </div>

            <div class="form">

                <form
                    action="aguardar_botiquines.php"
                    method="POST">


                    <!-- ============================== -->
                    <!-- 1. TIPO DE BOTIQUÍN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="tipo_botiquin">
                            Tipo de botiquín
                        </label>

                        <select
                            id="tipo_botiquin"
                            name="tipo_botiquin"
                            required>

                            <option value="">
                                Selecciona un tipo
                            </option>

                            <option value="Básico">
                                Básico
                            </option>

                            <option value="Intermedio">
                                Intermedio
                            </option>

                            <option value="Avanzado">
                                Avanzado
                            </option>

                            <option value="Portátil">
                                Portátil
                            </option>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 2. ESTADO FÍSICO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="estado_fisico">
                            Estado físico
                        </label>

                        <select
                            id="estado_fisico"
                            name="estado_fisico"
                            required>

                            <option value="">
                                Selecciona un estado
                            </option>

                            <option value="Bueno">
                                Bueno
                            </option>

                            <option value="Regular">
                                Regular
                            </option>

                            <option value="Malo">
                                Malo
                            </option>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 3. CAPACIDAD -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="capacidad">
                            Capacidad
                        </label>

                        <input
                            type="text"
                            id="capacidad"
                            name="capacidad"
                            placeholder="Ej. 20 personas"
                            maxlength="50"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 4. PISO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="nivel_origen">
                            Piso
                        </label>

                        <select
                            id="nivel_origen"
                            name="nivel_origen"
                            required
                            onchange="mostrarAreas()">

                            <option value="">
                                Selecciona un piso
                            </option>

                            <?php

                            foreach ($ordenNiveles as $nivel) {

                                if (isset($areasPorNivel[$nivel])) {

                                    echo '<option value="' .
                                        htmlspecialchars($nivel) .
                                        '" selected>' .
                                        htmlspecialchars($nivel) .
                                        '</option>';
                                }
                            }

                            ?>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 5. ÁREA -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="id_area">
                            Área
                        </label>

                        <select
                            id="id_area"
                            name="id_area"
                            required
                            disabled>

                            <option value="">
                                Primero selecciona un piso
                            </option>

                            <?php

                            foreach ($areasPorNivel as $nivel => $areas) {

                                foreach ($areas as $area) {

                                    echo '<option
                                            value="' . htmlspecialchars($area['id_area']) . '"
                                            data-nivel="' . htmlspecialchars($nivel) . '"
                                            style="display:none;">' .
                                            htmlspecialchars($area['nombre_area']) .
                                            '</option>';
                                }
                            }

                            ?>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 6. FECHA DE INSTALACIÓN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_instalacion">
                            Fecha de instalación
                        </label>

                        <input
                            type="date"
                            id="fecha_instalacion"
                            name="fecha_instalacion"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 7. FECHA DE ÚLTIMA REVISIÓN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_ultima_revision">
                            Fecha de última revisión
                        </label>

                        <input
                            type="date"
                            id="fecha_ultima_revision"
                            name="fecha_ultima_revision"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 8. FECHA DE PRÓXIMA REVISIÓN -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_proxima_revision">
                            Fecha de próxima revisión
                        </label>

                        <input
                            type="date"
                            id="fecha_proxima_revision"
                            name="fecha_proxima_revision"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 9. OBSERVACIONES -->
                    <!-- ============================== -->

                    <div class="form-element ancho">

                        <label for="observaciones">
                            Observaciones
                        </label>

                        <textarea
                            id="observaciones"
                            name="observaciones"
                            placeholder="Observaciones (opcional)"
                            rows="3"
                            style="resize: none; width: 100%; box-sizing: border-box;"></textarea>

                    </div>


                    <!-- ============================== -->
                    <!-- 10. MEDICAMENTOS / INSUMOS -->
                    <!-- ============================== -->

                    <hr>

                    <h3>Medicamentos / insumos</h3>

                    <div id="contenedor-medicamentos">

                        <!-- Aquí se van a agregar filas dinámicamente con JS -->

                    </div>

                    <button
                        type="button"
                        id="btn-agregar-medicamento"
                        onclick="agregarMedicamento()">
                        + Agregar medicamento
                    </button>


                    <!-- ============================== -->
                    <!-- BOTÓN GUARDAR -->
                    <!-- ============================== -->

                    <div class="form-element ancho acciones-form">

                        <button type="submit">
                            Guardar botiquín
                        </button>

                    </div>


                </form>

            </div>

        </div>

    </div>

    <!-- ============================== -->
    <!-- JAVASCRIPT -->
    <!-- ============================== -->

    <script>

        function mostrarAreas() {

            // Obtener el piso seleccionado
            const nivelSeleccionado =
                document.getElementById('nivel_origen').value;

            // Obtener el select de áreas
            const selectArea =
                document.getElementById('id_area');

            // Obtener todas las opciones
            const opciones =
                selectArea.querySelectorAll('option');


            // Reiniciar el área seleccionada
            selectArea.value = '';


            // Recorrer todas las áreas
            opciones.forEach(function(opcion) {

                // La primera opción no tiene data-nivel
                if (!opcion.dataset.nivel) {

                    opcion.style.display = 'block';

                    return;
                }


                // Mostrar solamente las áreas
                // correspondientes al piso seleccionado
                if (opcion.dataset.nivel === nivelSeleccionado) {

                    opcion.style.display = 'block';

                } else {

                    opcion.style.display = 'none';

                }

            });


            // Habilitar el campo Área
            if (nivelSeleccionado !== '') {

                selectArea.disabled = false;

                selectArea.options[0].text =
                    'Selecciona un área';

            } else {

                selectArea.disabled = true;

                selectArea.options[0].text =
                    'Primero selecciona un piso';

            }

        }


        // ======================================
        // MEDICAMENTOS DINÁMICOS
        // ======================================

        let contadorMedicamentos = 0;

        function agregarMedicamento() {

            const contenedor =
                document.getElementById('contenedor-medicamentos');

            const indice = contadorMedicamentos;

            const fila = document.createElement('div');

            fila.classList.add('fila-medicamento');
            fila.id = 'medicamento-' + indice;

            fila.innerHTML = `
                <div class="form-element">
                    <label>Nombre del medicamento</label>
                    <input
                        type="text"
                        name="medicamentos[${indice}][nombre_medicamento]"
                        placeholder="Ej. Paracetamol"
                        maxlength="100"
                        required>
                </div>

                <div class="form-element">
                    <label>Presentación</label>
                    <input
                        type="text"
                        name="medicamentos[${indice}][presentacion]"
                        placeholder="Ej. Tabletas 500mg"
                        maxlength="50"
                        required>
                </div>

                <div class="form-element">
                    <label>Cantidad</label>
                    <input
                        type="number"
                        name="medicamentos[${indice}][cantidad]"
                        min="0"
                        required>
                </div>

                <div class="form-element">
                    <label>Cantidad mínima</label>
                    <input
                        type="number"
                        name="medicamentos[${indice}][cantidad_minima]"
                        min="0"
                        required>
                </div>

                <div class="form-element">
                    <label>Fecha de caducidad</label>
                    <input
                        type="date"
                        name="medicamentos[${indice}][fecha_caducidad]"
                        required>
                </div>

                <div class="form-element">
                    <label>Estado</label>
                    <select name="medicamentos[${indice}][estado]" required>
                        <option value="">Selecciona un estado</option>
                        <option value="Vigente">Vigente</option>
                        <option value="Próximo a caducar">Próximo a caducar</option>
                        <option value="Caducado">Caducado</option>
                    </select>
                </div>

                <button
                    type="button"
                    class="btn-quitar-medicamento"
                    onclick="quitarMedicamento(${indice})">
                    Quitar
                </button>

                <hr>
            `;

            contenedor.appendChild(fila);

            contadorMedicamentos++;

        }

        function quitarMedicamento(indice) {

            const fila = document.getElementById('medicamento-' + indice);

            if (fila) {

                fila.remove();

            }

        }


        // Agregar automáticamente el primer medicamento al cargar la página
        window.onload = function() {

            // Piso fijo: Planta Baja (habilita y filtra las áreas)
            mostrarAreas();

            agregarMedicamento();

        };

    </script>

</body>

</html>