<?php

require_once '../../clases/conexion.php';

// Crear conexión
$conexion = new Conexion();
$bd = $conexion->conectar();


function mostrarError($titulo, $detalle)
{
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">' .
         '<meta name="viewport" content="width=device-width, initial-scale=1.0">' .
         '<title>Error</title></head>' .
         '<body style="font-family:Segoe UI,Arial,sans-serif;padding:40px;color:#111">' .
         '<div style="max-width:640px;margin:auto;border:1.5px solid #111;border-top:5px solid #bb0a21;border-radius:10px;padding:26px">' .
         '<h2 style="margin-top:0">' . htmlspecialchars($titulo) . '</h2>' .
         '<pre style="white-space:pre-wrap;background:#f5f5f7;padding:12px;border-radius:8px">' .
         htmlspecialchars($detalle) . '</pre>' .
         '<a href="javascript:history.back()" style="display:inline-block;padding:10px 20px;border:2px solid #bb0a21;color:#bb0a21;border-radius:10px;text-decoration:none;font-weight:700">Regresar al formulario</a>' .
         '</div></body></html>';
    exit;
}


// ======================================
// RECIBIR LOS DATOS DEL BOTIQUÍN
// ======================================

$tipo_botiquin = $_POST['tipo_botiquin'] ?? '';
$estado_fisico = $_POST['estado_fisico'] ?? '';
$capacidad = $_POST['capacidad'] ?? '';
$id_area = $_POST['id_area'] ?? '';
$fecha_instalacion = $_POST['fecha_instalacion'] ?? '';
$fecha_ultima_revision = $_POST['fecha_ultima_revision'] ?? '';
$fecha_proxima_revision = $_POST['fecha_proxima_revision'] ?? '';
$observaciones = $_POST['observaciones'] ?? '';

// Lista de medicamentos (arreglo enviado por el formulario dinámico)
$medicamentos = $_POST['medicamentos'] ?? [];


// ======================================
// INICIAR TRANSACCIÓN
// ======================================
// Usamos una transacción porque necesitamos que el botiquín
// y TODOS sus medicamentos se guarden juntos. Si algo falla
// a la mitad, no queremos un botiquín guardado sin insumos.

pg_query($bd, "BEGIN");


// ======================================
// INSERTAR EN TB_BOTIQUINES
// ======================================

$sqlBotiquin = "INSERT INTO public.tb_botiquines (
                    tipo_botiquin,
                    estado_fisico,
                    capacidad,
                    id_area,
                    fecha_instalacion,
                    fecha_ultima_revision,
                    fecha_proxima_revision,
                    observaciones
                )
                VALUES (
                    $1,
                    $2,
                    $3,
                    $4,
                    $5,
                    $6,
                    $7,
                    $8
                )
                RETURNING id_botiquin";

$resultadoBotiquin = pg_query_params(
    $bd,
    $sqlBotiquin,
    [
        $tipo_botiquin,
        $estado_fisico,
        $capacidad,
        $id_area,
        $fecha_instalacion,
        $fecha_ultima_revision,
        $fecha_proxima_revision,
        $observaciones
    ]
);


// ======================================
// COMPROBAR QUE EL BOTIQUÍN SE GUARDÓ
// ======================================

if (!$resultadoBotiquin) {

    pg_query($bd, "ROLLBACK");

    mostrarError('No se pudo guardar el botiquín', pg_last_error($bd));
}

$registroBotiquin = pg_fetch_assoc($resultadoBotiquin);
$id_botiquin = $registroBotiquin['id_botiquin'];


// ======================================
// INSERTAR CADA MEDICAMENTO
// ======================================

$sqlMedicamento = "INSERT INTO public.tb_medicamentos (
                        id_botiquin,
                        nombre_medicamento,
                        presentacion,
                        cantidad,
                        cantidad_minima,
                        fecha_caducidad,
                        estado
                    )
                    VALUES (
                        $1,
                        $2,
                        $3,
                        $4,
                        $5,
                        $6,
                        $7
                    )";

$errorMedicamentos = false;

foreach ($medicamentos as $medicamento) {

    $nombre_medicamento = $medicamento['nombre_medicamento'] ?? '';
    $presentacion = $medicamento['presentacion'] ?? '';
    $cantidad = $medicamento['cantidad'] ?? 0;
    $cantidad_minima = $medicamento['cantidad_minima'] ?? 0;
    $fecha_caducidad = $medicamento['fecha_caducidad'] ?? '';
    $estado = $medicamento['estado'] ?? '';

    $resultadoMedicamento = pg_query_params(
        $bd,
        $sqlMedicamento,
        [
            $id_botiquin,
            $nombre_medicamento,
            $presentacion,
            $cantidad,
            $cantidad_minima,
            $fecha_caducidad,
            $estado
        ]
    );

    if (!$resultadoMedicamento) {

        $errorMedicamentos = true;
        break;
    }
}


// ======================================
// CONFIRMAR O REVERTIR LA TRANSACCIÓN
// ======================================

if ($errorMedicamentos) {

    pg_query($bd, "ROLLBACK");

    mostrarError('No se pudieron guardar los medicamentos', pg_last_error($bd));
}

pg_query($bd, "COMMIT");


// ======================================
// REGRESAR A LA LISTA DEL PISO
// ======================================

$nivel = '';
$rNivel = pg_query_params($bd, "SELECT nivel FROM public.tb_areas WHERE id_area = $1", [$id_area]);

if ($rNivel && ($fNivel = pg_fetch_assoc($rNivel))) {
    $nivel = $fNivel['nivel'];
}

$listas = [
    'Sótano'      => '../areas.php/seguimientoSotano.php/botiquines.php',
    'Planta Baja' => '../areas.php/seguimientoplantabaja/botiquines.php'
];

$destino = $listas[$nivel] ?? '../activos.php';

header('Location: ' . $destino . '?msg=botiquin_agregado');
exit;