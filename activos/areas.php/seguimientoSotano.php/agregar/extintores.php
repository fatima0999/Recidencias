<?php
/* ==========================================================
   CONEXIÓN A LA BASE DE DATOS
   Ruta: recidencias/activos/areas.php/seguimientoSotano.php/agregar/extintores.php
   ========================================================== */

require_once __DIR__ . '/../../../../clases/conexion.php';

$conexionClase = new Conexion();
$conexion = $conexionClase->conectar();


/* ==========================================================
   CONSULTAR ÁREAS DEL SÓTANO
   ========================================================== */

$sqlAreas = "
    SELECT id_area, nombre_area
    FROM public.tb_areas
    WHERE activo = TRUE
      AND nivel = $1
    ORDER BY nombre_area ASC
";

$resultadoAreas = pg_query_params(
    $conexion,
    $sqlAreas,
    ['Sótano']
);

if ($resultadoAreas === false) {
    die('Error al consultar las áreas: ' . pg_last_error($conexion));
}


/* ==========================================================
   CONSULTAR PROVEEDORES ACTIVOS
   ========================================================== */

$sqlProveedores = "
    SELECT id_proveedor, nombre_proveedor
    FROM public.tb_proveedores
    WHERE activo = TRUE
    ORDER BY nombre_proveedor ASC
";

$resultadoProveedores = pg_query($conexion, $sqlProveedores);

if ($resultadoProveedores === false) {
    die('Error al consultar los proveedores: ' . pg_last_error($conexion));
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Agregar extintor - Sótano | SIPV</title>

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <!-- Estilos del popup (incluidos aquí para evitar problemas de ruta o caché) -->
    <style>
/* ==========================================================
   AGREGAR EXTINTOR - ESTILO UNIFICADO SIPV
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

#close-btn { color: #ffffff; font-size: 22px; text-decoration: none; padding: 4px 8px; }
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
.campo select {
    width: 100%; height: 46px; padding: 0 14px;
    background: #ffffff;
    border: 1.5px solid #ced4da;
    border-radius: 10px;
    font-size: 1rem; font-family: inherit; color: #111111;
    transition: border-color .15s, box-shadow .15s;
}
.campo input::placeholder { color: #8a9099; }
.campo input:focus,
.campo select:focus {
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
    </style>
</head>

<body>

    <!-- Página de fondo: el listado de extintores, oscurecido -->
    <iframe class="fondo-listado" src="../extintores.php" tabindex="-1" aria-hidden="true"></iframe>

    <div class="capa-oscura">

    <div class="modal-box">

        <div class="modal-encabezado">
            <h2>
                <i class="fas fa-fire-extinguisher"></i>Agregar extintor
                <small>Sótano</small>
            </h2>
            <!-- Regresar al listado de extintores -->
            <a href="../extintores.php" id="close-btn" title="Cerrar"><i class="fas fa-times"></i></a>
        </div>

        <div class="modal-cuerpo">

        <form action="agurdar_extintores.php" method="POST" id="formExtintor">

            <!-- Identificar el nivel de origen -->
            <input type="hidden" name="nivel_origen" value="Sótano">

            <div class="rejilla">

            <div class="campo">
                <label for="numero_folio">Número de folio *</label>
                <input
                    type="text"
                    id="numero_folio"
                    name="numero_folio"
                    maxlength="30"
                    placeholder="Ej. 105"
                    required
                >
            </div>

            <div class="campo">
                <label for="tipo_agente">Tipo de agente *</label>
                <select id="tipo_agente" name="tipo_agente" required>
                    <option value="">Selecciona una opción</option>
                    <option value="POLVO QUIMICO SECO (ABC)">Polvo químico seco (ABC)</option>
                    <option value="POLVO QUIMICO SECO (PQS)">Polvo químico seco (PQS)</option>
                    <option value="CO2">Dióxido de carbono (CO₂)</option>
                    <option value="AGUA">Agua</option>
                    <option value="ESPUMA">Espuma</option>
                    <option value="OTRO">Otro</option>
                </select>
            </div>

            <div class="campo">
                <label for="capacidad">Capacidad (kg o L)</label>
                <input
                    type="number"
                    id="capacidad"
                    name="capacidad"
                    min="0"
                    step="0.01"
                    placeholder="Ej. 6"
                >
            </div>

            <div class="campo">
                <label for="marca">Marca</label>
                <input type="text" id="marca" name="marca">
            </div>

            <div class="campo">
                <label for="modelo">Modelo</label>
                <input type="text" id="modelo" name="modelo">
            </div>

            <div class="campo">
                <label for="id_area">Área del Sótano *</label>
                <select id="id_area" name="id_area" required>
                    <option value="">Selecciona un área del Sótano</option>

                    <?php while ($area = pg_fetch_assoc($resultadoAreas)): ?>
                        <option value="<?= (int) $area['id_area'] ?>">
                            <?= htmlspecialchars($area['nombre_area'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="campo">
                <label for="id_proveedor">Proveedor</label>
                <select id="id_proveedor" name="id_proveedor">
                    <option value="">Selecciona un proveedor</option>

                    <?php while ($proveedor = pg_fetch_assoc($resultadoProveedores)): ?>
                        <option value="<?= (int) $proveedor['id_proveedor'] ?>">
                            <?= htmlspecialchars($proveedor['nombre_proveedor'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="campo">
                <label for="fecha_ultimo_mantenimiento">Fecha del último mantenimiento</label>
                <input
                    type="date"
                    id="fecha_ultimo_mantenimiento"
                    name="fecha_ultimo_mantenimiento"
                >
            </div>

            <div class="campo">
                <label for="fecha_proximo_mantenimiento">Fecha del próximo mantenimiento</label>
                <input
                    type="date"
                    id="fecha_proximo_mantenimiento"
                    name="fecha_proximo_mantenimiento"
                >
            </div>

            </div>

            <p class="nota">Los campos marcados con * son obligatorios.</p>

            <div class="acciones">
                <a href="../extintores.php" class="btn-popup btn-cancelar">Cancelar</a>
                <button type="submit" class="btn-popup btn-guardar">Guardar extintor</button>
            </div>

        </form>

        </div>
    </div>
    </div>

    <script>
        /* ======================================================
           VALIDACIÓN DE FECHAS
           ====================================================== */

        document.getElementById('formExtintor').addEventListener('submit', function (evento) {

            const fechaUltimo = document.getElementById(
                'fecha_ultimo_mantenimiento'
            ).value;

            const fechaProximo = document.getElementById(
                'fecha_proximo_mantenimiento'
            ).value;

            /* Fecha de hoy en hora local (toISOString usa UTC y puede adelantar el día) */
            const hoy = new Date();
            const fechaActual =
                hoy.getFullYear() + '-' +
                String(hoy.getMonth() + 1).padStart(2, '0') + '-' +
                String(hoy.getDate()).padStart(2, '0');

            const fechaMinima = '2000-01-01';
            const fechaMaxima = '2030-12-31';

            /* Validar que las fechas estén dentro del rango permitido */
            if (fechaUltimo) {
                if (fechaUltimo < fechaMinima || fechaUltimo > fechaMaxima) {
                    evento.preventDefault();
                    alert('La fecha del último mantenimiento debe estar entre 2000 y 2030.');
                    return;
                }

                if (fechaUltimo > fechaActual) {
                    evento.preventDefault();
                    alert('La fecha del último mantenimiento no puede ser futura.');
                    return;
                }
            }

            if (fechaProximo) {
                if (fechaProximo < fechaMinima || fechaProximo > fechaMaxima) {
                    evento.preventDefault();
                    alert('La fecha del próximo mantenimiento debe estar entre 2000 y 2030.');
                    return;
                }
            }

            /* El próximo mantenimiento debe ser posterior al último */
            if (fechaUltimo && fechaProximo && fechaProximo <= fechaUltimo) {
                evento.preventDefault();
                alert('La fecha del próximo mantenimiento debe ser posterior a la del último mantenimiento.');
                return;
            }
        });
    </script>

</body>
</html>