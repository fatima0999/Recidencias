
<?php
// =====================================================================
// actualizar_documento.php
// Actualiza un documento y sus áreas relacionadas
// =====================================================================

require_once __DIR__ . '/documentos_comun.php';

// ==========================================
// VERIFICAR MÉTODO POST
// ==========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('error', 'Acceso no permitido.');
}

// ==========================================
// VALIDAR IDENTIFICADOR
// ==========================================
if (
    !isset($_POST['id_documento']) ||
    !ctype_digit((string)$_POST['id_documento']) ||
    (int)$_POST['id_documento'] <= 0
) {
    redirigir('error', 'Documento no válido.');
}

$idDocumento = (int)$_POST['id_documento'];

$paginaForm = 'editar_documento.php?id=' . $idDocumento;

$rutaNueva = null;
$bd = null;
$transaccionIniciada = false;

try {

    // ==========================================
    // VALIDAR DATOS DEL DOCUMENTO
    // ==========================================
    $datos = leerDatosDocumento($_POST);

    // ==========================================
    // CONEXIÓN
    // ==========================================
    $bd = (new Conexion())->conectar();

    // ==========================================
    // CONSULTAR DOCUMENTO ACTUAL
    // ==========================================
    $actual = obtenerDocumentoPorId($bd, $idDocumento);

    if (!$actual) {
        throw new InvalidArgumentException('El documento no existe.');
    }

    // ==========================================
    // VALIDAR TIPO DE DOCUMENTO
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
        throw new InvalidArgumentException('La selección de áreas no es válida.');
    }

    $areasSeleccionadas = array_unique($areasSeleccionadas);

    $idsAreas = [];

    foreach ($areasSeleccionadas as $idArea) {

        if (
            !ctype_digit((string)$idArea) ||
            (int)$idArea <= 0
        ) {
            throw new InvalidArgumentException('Se seleccionó un área no válida.');
        }

        $idsAreas[] = (int)$idArea;
    }

    // Verificar que las áreas existan y estén activas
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
    // ARCHIVO ADJUNTO
    // ==========================================
    $rutaAnterior = $actual['ruta_archivo'] ?: null;

    $rutaNueva = subirArchivo($_FILES['archivo'] ?? null);

    $quitar = isset($_POST['quitar_archivo'])
        && $_POST['quitar_archivo'] === '1';

    if ($rutaNueva !== null) {
        $rutaFinal = $rutaNueva;
    } elseif ($quitar) {
        $rutaFinal = null;
    } else {
        $rutaFinal = $rutaAnterior;
    }

    // ==========================================
    // INICIAR TRANSACCIÓN
    // ==========================================
    $inicio = pg_query($bd, 'BEGIN');

    if (!$inicio) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $transaccionIniciada = true;

    // ==========================================
    // ACTUALIZAR DOCUMENTO
    // ==========================================
    $resultado = pg_query_params(
        $bd,
        "UPDATE tb_documentos
         SET id_tipo_documento = $1,
             nombre_documento = $2,
             autoridad_emisora = $3,
             numero_folio = $4,
             fecha_emision = $5,
             fecha_vencimiento = $6,
             ruta_archivo = $7,
             observaciones = $8,
             updated_at = NOW()
         WHERE id_documento = $9",
        [
            $datos['id_tipo_documento'],
            $datos['nombre_documento'],
            $datos['autoridad_emisora'],
            $datos['numero_folio'],
            $datos['fecha_emision'],
            $datos['fecha_vencimiento'],
            $rutaFinal,
            $datos['observaciones'],
            $idDocumento
        ]
    );

    if (!$resultado) {
        throw new RuntimeException(pg_last_error($bd));
    }

    // ==========================================
    // ACTUALIZAR RELACIONES DE ÁREAS
    // ==========================================

    // Eliminar las relaciones anteriores
    $eliminarAreas = pg_query_params(
        $bd,
        "DELETE FROM tb_areas_documentos
         WHERE id_documento = $1",
        [$idDocumento]
    );

    if (!$eliminarAreas) {
        throw new RuntimeException(pg_last_error($bd));
    }

    // Registrar las áreas que quedaron seleccionadas
    foreach ($idsAreas as $idArea) {

        $insertarArea = pg_query_params(
            $bd,
            "INSERT INTO tb_areas_documentos
                (id_area, id_documento)
             VALUES ($1, $2)",
            [$idArea, $idDocumento]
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
    // ELIMINAR ARCHIVO ANTERIOR SI FUE REEMPLAZADO
    // ==========================================
    if (
        $rutaAnterior !== null &&
        $rutaAnterior !== $rutaFinal
    ) {
        borrarArchivo($rutaAnterior);
    }

    // ==========================================
    // REDIRECCIONAR
    // ==========================================
    redirigir(
        'mensaje',
        'Documento actualizado correctamente.'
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
        $paginaForm
    );

} catch (Throwable $e) {

    if ($transaccionIniciada && $bd) {
        pg_query($bd, 'ROLLBACK');
    }

    error_log('actualizar_documento.php: ' . $e->getMessage());

    borrarArchivo($rutaNueva);

    recordarDatos($_POST);

    redirigir(
        'error',
        'No se pudo actualizar el documento.',
        $paginaForm
    );
}
