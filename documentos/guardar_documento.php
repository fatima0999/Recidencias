
<?php
// =====================================================================
// guardar_documento.php
// Registra un nuevo documento y sus áreas relacionadas
// =====================================================================

require_once __DIR__ . '/documentos_comun.php';

// ==========================================
// VERIFICAR MÉTODO POST
// ==========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('error', 'Acceso no permitido.');
}

$rutaNueva = null;
$bd = null;
$transaccionIniciada = false;

try {

    // ==========================================
    // VALIDAR DATOS DEL FORMULARIO
    // ==========================================
    $datos = leerDatosDocumento($_POST);

    $bd = (new Conexion())->conectar();

    // ==========================================
    // VERIFICAR TIPO DE DOCUMENTO
    // ==========================================
    if (!tipoExiste($bd, $datos['id_tipo_documento'])) {
        throw new InvalidArgumentException(
            'El tipo de documento seleccionado no existe.'
        );
    }

    // ==========================================
    // VALIDAR ÁREAS SELECCIONADAS
    // ==========================================
    $areasSeleccionadas = $_POST['areas'] ?? [];

    if (!is_array($areasSeleccionadas)) {
        throw new InvalidArgumentException(
            'La selección de áreas no es válida.'
        );
    }

    $areasSeleccionadas = array_unique($areasSeleccionadas);

    $idsAreas = [];

    foreach ($areasSeleccionadas as $idArea) {

        if (
            !ctype_digit((string)$idArea) ||
            (int)$idArea <= 0
        ) {
            throw new InvalidArgumentException(
                'Se seleccionó un área no válida.'
            );
        }

        $idsAreas[] = (int)$idArea;
    }

    // ==========================================
    // VERIFICAR QUE LAS ÁREAS EXISTAN Y ESTÉN ACTIVAS
    // ==========================================
    if (!empty($idsAreas)) {

        $consultaAreas = pg_query_params(
            $bd,
            "SELECT id_area
             FROM tb_areas
             WHERE activo = TRUE
               AND id_area = ANY($1::integer[])",
            ['{' . implode(',', $idsAreas) . '}']
        );

        if (!$consultaAreas) {
            throw new RuntimeException(pg_last_error($bd));
        }

        if (pg_num_rows($consultaAreas) !== count($idsAreas)) {
            throw new InvalidArgumentException(
                'Una o varias áreas seleccionadas no existen o están inactivas.'
            );
        }
    }

    // ==========================================
    // SUBIR ARCHIVO
    // ==========================================
    $rutaNueva = subirArchivo($_FILES['archivo'] ?? null);

    // ==========================================
    // INICIAR TRANSACCIÓN
    // ==========================================
    $inicio = pg_query($bd, 'BEGIN');

    if (!$inicio) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $transaccionIniciada = true;

    // ==========================================
    // INSERTAR DOCUMENTO
    // ==========================================
    $sql = "
        INSERT INTO tb_documentos (
            id_tipo_documento,
            nombre_documento,
            autoridad_emisora,
            numero_folio,
            fecha_emision,
            fecha_vencimiento,
            ruta_archivo,
            observaciones
        )
        VALUES ($1, $2, $3, $4, $5, $6, $7, $8)
        RETURNING id_documento
    ";

    $parametros = [
        $datos['id_tipo_documento'],
        $datos['nombre_documento'],
        $datos['autoridad_emisora'],
        $datos['numero_folio'],
        $datos['fecha_emision'],
        $datos['fecha_vencimiento'],
        $rutaNueva,
        $datos['observaciones']
    ];

    $resultado = pg_query_params(
        $bd,
        $sql,
        $parametros
    );

    if (!$resultado) {
        throw new RuntimeException(pg_last_error($bd));
    }

    // ==========================================
    // OBTENER ID DEL DOCUMENTO REGISTRADO
    // ==========================================
    $documentoInsertado = pg_fetch_assoc($resultado);

    if (!$documentoInsertado) {
        throw new RuntimeException(
            'No se pudo recuperar el identificador del documento.'
        );
    }

    $idDocumento = (int)$documentoInsertado['id_documento'];

    // ==========================================
    // REGISTRAR ÁREAS RELACIONADAS
    // ==========================================
    foreach ($idsAreas as $idArea) {

        $insertarArea = pg_query_params(
            $bd,
            "INSERT INTO tb_areas_documentos (
                id_area,
                id_documento
            )
            VALUES ($1, $2)",
            [
                $idArea,
                $idDocumento
            ]
        );

        if (!$insertarArea) {
            throw new RuntimeException(pg_last_error($bd));
        }
    }

    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================
    $confirmar = pg_query($bd, 'COMMIT');

    if (!$confirmar) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $transaccionIniciada = false;

    // ==========================================
    // REDIRECCIONAR
    // ==========================================
    redirigir(
        'mensaje',
        'Documento registrado correctamente.'
    );

} catch (InvalidArgumentException $e) {

    if ($transaccionIniciada && $bd) {
        pg_query($bd, 'ROLLBACK');
    }

    borrarArchivo($rutaNueva);

    recordarDatos($_POST);

    redirigir(
        'error',
        $e->getMessage(),
        'registrar_documento.php'
    );

} catch (Throwable $e) {

    if ($transaccionIniciada && $bd) {
        pg_query($bd, 'ROLLBACK');
    }

    error_log('guardar_documento.php: ' . $e->getMessage());

    borrarArchivo($rutaNueva);

    recordarDatos($_POST);

    redirigir(
        'error',
        'No se pudo guardar el documento.',
        'registrar_documento.php'
    );
}
