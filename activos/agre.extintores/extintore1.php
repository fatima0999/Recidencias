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
    'Sótano',
    'Planta Baja',
    'Primer Nivel',
    'Segundo Nivel',
    'Tercer Nivel',
    'Azotea'
];


// ==============================
// OBTENER PROVEEDORES
// ==============================

$sqlProveedores = "
    SELECT id_proveedor, nombre_proveedor
    FROM tb_proveedores
    WHERE activo = true
    ORDER BY nombre_proveedor ASC
";

$resultadoProveedores = pg_query($bd, $sqlProveedores);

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
   AGREGAR EXTINTOR - ESTILO UNIFICADO SIPV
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

.form-element select:disabled { background: #f1f3f6; color: #8a9099; cursor: not-allowed; }
    </style>

    <title>Agregar Extintor</title>

</head>

<body>

    <!-- Página de fondo: el listado, oscurecido -->
    <iframe class="fondo-listado" src="/recidencias/activos/areas.php/seguimientoSotano.php/extintores.php" tabindex="-1" aria-hidden="true"></iframe>

    <div class="overlay">

        <div class="popup scroll-popup">

            <div class="modal-encabezado">
                <h2>
                    <i class="fas fa-fire-extinguisher"></i>Agregar extintor
                </h2>
                <a href="/recidencias/activos/areas.php/seguimientoSotano.php/extintores.php" id="close-btn" title="Cerrar">&times;</a>
            </div>

            <div class="form">


                <form
                    action="guardar_extintor.php"
                    method="POST">


                    <!-- ============================== -->
                    <!-- 1. FOLIO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="numero_folio">
                            Folio
                        </label>

                        <input
                            type="text"
                            id="numero_folio"
                            name="numero_folio"
                            placeholder="Ingrese el folio"
                            maxlength="30"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 2. TIPO DE AGENTE -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="tipo_agente">
                            Tipo de agente
                        </label>

                        <select
                            id="tipo_agente"
                            name="tipo_agente"
                            required>

                            <option value="">
                                Selecciona un tipo
                            </option>

                            <option value="Polvo Químico Seco">
                                Polvo Químico Seco
                            </option>

                            <option value="Agua">
                                Agua
                            </option>

                            <option value="Dióxido de Carbono">
                                Dióxido de Carbono
                            </option>

                            <option value="Espuma">
                                Espuma
                            </option>

                            <option value="Agente Limpio">
                                Agente Limpio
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
                            type="number"
                            id="capacidad"
                            name="capacidad"
                            placeholder="Ej. 4.50"
                            step="0.01"
                            min="0"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 4. MARCA -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="marca">
                            Marca
                        </label>

                        <input
                            type="text"
                            id="marca"
                            name="marca"
                            placeholder="Ingrese la marca"
                            maxlength="50"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 5. MODELO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="modelo">
                            Modelo
                        </label>

                        <input
                            type="text"
                            id="modelo"
                            name="modelo"
                            placeholder="Ingrese el modelo"
                            maxlength="50"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 6. PISO -->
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
                                        '">' .
                                        htmlspecialchars($nivel) .
                                        '</option>';
                                }
                            }

                            ?>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 7. ÁREA -->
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
                    <!-- 8. PROVEEDOR -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="id_proveedor">
                            Proveedor
                        </label>

                        <select
                            id="id_proveedor"
                            name="id_proveedor"
                            required>

                            <option value="">
                                Selecciona un proveedor
                            </option>

                            <?php

                            if ($resultadoProveedores) {

                                while ($proveedor = pg_fetch_assoc($resultadoProveedores)) {

                                    echo '<option value="' .
                                        htmlspecialchars($proveedor['id_proveedor']) .
                                        '">' .
                                        htmlspecialchars($proveedor['nombre_proveedor']) .
                                        '</option>';
                                }

                            }

                            ?>

                        </select>

                    </div>


                    <!-- ============================== -->
                    <!-- 9. FECHA DE ÚLTIMO MANTENIMIENTO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_ultimo_mantenimiento">
                            Fecha de último mantenimiento
                        </label>

                        <input
                            type="date"
                            id="fecha_ultimo_mantenimiento"
                            name="fecha_ultimo_mantenimiento"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- 10. FECHA DE PRÓXIMO MANTENIMIENTO -->
                    <!-- ============================== -->

                    <div class="form-element">

                        <label for="fecha_proximo_mantenimiento">
                            Fecha de próximo mantenimiento
                        </label>

                        <input
                            type="date"
                            id="fecha_proximo_mantenimiento"
                            name="fecha_proximo_mantenimiento"
                            required>

                    </div>


                    <!-- ============================== -->
                    <!-- BOTÓN GUARDAR -->
                    <!-- ============================== -->

                    <div class="form-element ancho acciones-form">

                        <button type="submit">
                            Guardar extintor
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

    </script>

</body>

</html>