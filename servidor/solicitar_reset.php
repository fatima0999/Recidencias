<?php

session_start();

include "../clases/conexion.php";

// true  = no hay correo configurado: el enlace se muestra en pantalla (para desarrollo/pruebas)
// false = se manda por correo con mail() (requiere configurar el servidor de correo)
$MODO_DESARROLLO = true;

if (!isset($_POST['correo'])) {
    header("Location: ../olvide.php?error=" . urlencode("No llegaron datos"));
    exit();
}

$correo = trim($_POST['correo']);

$bd = (new Conexion())->conectar();

$r = pg_query_params(
    $bd,
    "SELECT id_usuario, nombre_completo FROM tb_usuarios WHERE correo = $1",
    [$correo]
);

if ($r && pg_num_rows($r) > 0) {

    $usuario = pg_fetch_assoc($r);

    // Token aleatorio: se manda el token, en la BD solo se guarda su hash
    $token = bin2hex(random_bytes(32));

    // Invalida enlaces anteriores de ese usuario
    pg_query_params(
        $bd,
        "UPDATE tb_recuperacion_password SET usado = TRUE WHERE id_usuario = $1 AND usado = FALSE",
        [$usuario['id_usuario']]
    );

    pg_query_params(
        $bd,
        "INSERT INTO tb_recuperacion_password (id_usuario, token_hash, expira)
         VALUES ($1, $2, NOW() + INTERVAL '30 minutes')",
        [$usuario['id_usuario'], hash('sha256', $token)]
    );

    $protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $carpeta   = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
    $enlace    = $protocolo . '://' . $_SERVER['HTTP_HOST'] . $carpeta . '/restablecer.php?token=' . $token;

    if ($MODO_DESARROLLO) {

        $_SESSION['link_reset_dev'] = $enlace;

    } else {

        $asunto  = "Restablecer contraseña - SIPV";
        $mensaje = "Hola " . $usuario['nombre_completo'] . ",\n\n"
                 . "Para crear una nueva contraseña entra a este enlace (vence en 30 minutos):\n"
                 . $enlace . "\n\n"
                 . "Si tú no lo pediste, ignora este mensaje.";
        @mail($correo, $asunto, $mensaje, "Content-Type: text/plain; charset=UTF-8");
    }
}

// Mismo mensaje exista o no el correo (así no se revela quién tiene cuenta)
header("Location: ../olvide.php?ok=1");
exit();

?>