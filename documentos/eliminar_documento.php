
<?php
// =====================================================================
// eliminar_documento.php
// Elimina un documento y sus relaciones con las áreas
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

$bd = null;
$transaccionActiva = false;

try {

    $bd = (new Conexion())->conectar();

    // ==========================================
    // INICIAR TRANSACCIÓN
    // ==========================================
    $inicio = pg_query($bd, "BEGIN");

    if (!$inicio) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $transaccionActiva = true;

    // ==========================================
    // OBTENER ARCHIVO DEL DOCUMENTO
    // ==========================================
    $res = pg_query_params(
        $bd,
        "SELECT ruta_archivo
         FROM tb_documentos
         WHERE id_documento = $1
         FOR UPDATE",
        [$idDocumento]
    );

    if (!$res) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $fila = pg_fetch_assoc($res);

    if (!$fila) {
        throw new InvalidArgumentException(
            'El documento no existe.'
        );
    }

    // ==========================================
    // ELIMINAR RELACIONES CON LAS ÁREAS
    // ==========================================
    $relaciones = pg_query_params(
        $bd,
        "DELETE FROM tb_areas_documentos
         WHERE id_documento = $1",
        [$idDocumento]
    );

    if (!$relaciones) {
        throw new RuntimeException(pg_last_error($bd));
    }

    // ==========================================
    // ELIMINAR DOCUMENTO
    // ==========================================
    $del = pg_query_params(
        $bd,
        "DELETE FROM tb_documentos
         WHERE id_documento = $1",
        [$idDocumento]
    );

    if (!$del) {
        throw new RuntimeException(pg_last_error($bd));
    }

    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================
    $confirmacion = pg_query($bd, "COMMIT");

    if (!$confirmacion) {
        throw new RuntimeException(pg_last_error($bd));
    }

    $transaccionActiva = false;

    // ==========================================
    // ELIMINAR ARCHIVO FÍSICO
    // ==========================================
    borrarArchivo($fila['ruta_archivo'] ?: null);

    redirigir(
        'mensaje',
        'Documento eliminado correctamente.'
    );

} catch (InvalidArgumentException $e) {

    if ($transaccionActiva && $bd) {
        pg_query($bd, "ROLLBACK");
    }

    redirigir('error', $e->getMessage());

} catch (Throwable $e) {

    if ($transaccionActiva && $bd) {
        pg_query($bd, "ROLLBACK");
    }

    error_log('eliminar_documento.php: ' . $e->getMessage());

    redirigir(
        'error',
        'No se pudo eliminar el documento.'
    );
}
