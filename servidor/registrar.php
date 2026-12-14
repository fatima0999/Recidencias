<?php

session_start();

include "../clases/conexion.php";


if (
    isset($_POST['nombre_completo']) &&
    isset($_POST['correo']) &&
    isset($_POST['password']) &&
    isset($_POST['confirmar_password'])
) {

    $nombre    = trim($_POST['nombre_completo']);
    $correo    = trim($_POST['correo']);
    $password  = $_POST['password'];
    $confirmar = $_POST['confirmar_password'];

    // Rol que se le asigna a las cuentas nuevas (cámbialo si tu tabla usa otro valor)
    $rol = 'usuario';


    // ---------- Validaciones ----------
    if ($nombre === '' || $correo === '') {
        header("Location: ../registro.php?error=" . urlencode("Llena todos los campos"));
        exit();
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        header("Location: ../registro.php?error=" . urlencode("Correo no válido"));
        exit();
    }

    if (strlen($password) < 8) {
        header("Location: ../registro.php?error=" . urlencode("La contraseña debe tener al menos 8 caracteres"));
        exit();
    }

    if ($password !== $confirmar) {
        header("Location: ../registro.php?error=" . urlencode("Las contraseñas no coinciden"));
        exit();
    }


    $conexion = new Conexion();
    $bd = $conexion->conectar();


    // ---------- ¿Ya existe ese correo? ----------
    $existe = pg_query_params(
        $bd,
        "SELECT 1 FROM tb_usuarios WHERE correo = $1",
        [$correo]
    );

    if ($existe && pg_num_rows($existe) > 0) {
        header("Location: ../registro.php?error=" . urlencode("Ese correo ya está registrado"));
        exit();
    }


    // ---------- Guardar ----------
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $insertado = pg_query_params(
        $bd,
        "INSERT INTO tb_usuarios (nombre_completo, correo, contrasena_hash, rol)
         VALUES ($1, $2, $3, $4)",
        [$nombre, $correo, $hash, $rol]
    );

    if ($insertado) {
        header("Location: ../index.php?error=" . urlencode("Cuenta creada, ya puedes iniciar sesión"));
        exit();
    }

    error_log(pg_last_error($bd));
    header("Location: ../registro.php?error=" . urlencode("No se pudo crear la cuenta"));
    exit();

} else {

    header("Location: ../registro.php?error=" . urlencode("No llegaron datos"));
    exit();

}

?>