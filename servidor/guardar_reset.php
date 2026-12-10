<?php

session_start();

include "../clases/Conexion.php";

if (!isset($_POST['token'], $_POST['password'], $_POST['confirmar_password'])) {
    header("Location: ../olvide.php?error=" . urlencode("No llegaron datos"));
    exit();
}

$token     = $_POST['token'];
$password  = $_POST['password'];
$confirmar = $_POST['confirmar_password'];

$volver = "../restablecer.php?token=" . urlencode($token) . "&error=";

if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    header("Location: ../olvide.php?error=" . urlencode("Enlace no válido"));
    exit();
}

if (strlen($password) < 8) {
    header("Location: " . $volver . urlencode("La contraseña debe tener al menos 8 caracteres"));
    exit();
}

if ($password !== $confirmar) {
    header("Location: " . $volver . urlencode("Las contraseñas no coinciden"));
    exit();
}

$bd = (new Conexion())->conectar();

$r = pg_query_params(
    $bd,
    "SELECT id_recuperacion, id_usuario
     FROM tb_recuperacion_password
     WHERE token_hash = $1 AND usado = FALSE AND expira > NOW()",
    [hash('sha256', $token)]
);

if (!$r || pg_num_rows($r) === 0) {
    header("Location: ../olvide.php?error=" . urlencode("El enlace venció o ya se usó. Pide uno nuevo."));
    exit();
}

$fila = pg_fetch_assoc($r);

pg_query($bd, "BEGIN");

$ok1 = pg_query_params(
    $bd,
    "UPDATE tb_usuarios SET contrasena_hash = $1 WHERE id_usuario = $2",
    [password_hash($password, PASSWORD_DEFAULT), $fila['id_usuario']]
);

$ok2 = pg_query_params(
    $bd,
    "UPDATE tb_recuperacion_password SET usado = TRUE WHERE id_recuperacion = $1",
    [$fila['id_recuperacion']]
);

if ($ok1 && $ok2) {
    pg_query($bd, "COMMIT");
    header("Location: ../index.php?error=" . urlencode("Contraseña actualizada, ya puedes iniciar sesión"));
    exit();
}

pg_query($bd, "ROLLBACK");
error_log(pg_last_error($bd));
header("Location: " . $volver . urlencode("No se pudo actualizar la contraseña"));
exit();

?>