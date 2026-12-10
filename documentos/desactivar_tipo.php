
<?php
// ==========================================
// DESACTIVAR TIPO DE DOCUMENTO
// ==========================================

// CONEXIÓN A LA BASE DE DATOS
require_once __DIR__ . '/../clases/conexion.php';

$conexion = new Conexion();
$bd = $conexion->conectar();

// ==========================================
// VERIFICAR QUE SE RECIBA POR POST
// ==========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tipos_documentos.php');
    exit;
}

// ==========================================
// RECIBIR IDENTIFICADOR
// ==========================================
$id_tipo = $_POST['id_tipo_documento'] ?? '';

// ==========================================
// VALIDAR IDENTIFICADOR
// ==========================================
if (!ctype_digit((string)$id_tipo) || (int)$id_tipo <= 0) {
    header('Location: tipos_documentos.php?error=' .
        urlencode('El identificador del tipo de documento no es válido.'));
    exit;
}

$id_tipo = (int)$id_tipo;

// ==========================================
// DESACTIVAR TIPO DE DOCUMENTO
// ==========================================
$sql = "
    UPDATE tb_tipo_documentos
    SET activo = FALSE
    WHERE id_tipo_documento = $1
      AND activo = TRUE
";

$resultado = pg_query_params($bd, $sql, [$id_tipo]);

// ==========================================
// VERIFICAR RESULTADO
// ==========================================
if (!$resultado) {
    die('Error al desactivar el tipo de documento: ' .
        pg_last_error($bd));
}

if (pg_affected_rows($resultado) > 0) {

    header('Location: tipos_documentos.php?mensaje=' .
        urlencode('Tipo de documento desactivado correctamente.'));
    exit;
}

// ==========================================
// VERIFICAR SI EXISTE EL REGISTRO
// ==========================================
$sqlVerificar = "
    SELECT activo
    FROM tb_tipo_documentos
    WHERE id_tipo_documento = $1
";

$verificar = pg_query_params($bd, $sqlVerificar, [$id_tipo]);

if (!$verificar) {
    die('Error al verificar el tipo de documento: ' .
        pg_last_error($bd));
}

if (pg_num_rows($verificar) === 0) {

    header('Location: tipos_documentos.php?error=' .
        urlencode('No se encontró el tipo de documento.'));
    exit;
}

header('Location: tipos_documentos.php?mensaje=' .
    urlencode('Este tipo de documento ya estaba desactivado.'));
exit;
