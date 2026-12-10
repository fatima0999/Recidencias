<?php
session_start();
include "clases/Conexion.php";

$token = $_GET['token'] ?? '';
$valido = false;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $bd = (new Conexion())->conectar();
    $r = pg_query_params(
        $bd,
        "SELECT 1 FROM tb_recuperacion_password
         WHERE token_hash = $1 AND usado = FALSE AND expira > NOW()",
        [hash('sha256', $token)]
    );
    $valido = $r && pg_num_rows($r) > 0;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <title>Nueva contraseña | SIPV</title>

    <style>
        :root { --negro:#111111; --acento:#bb0a21; --suave:#6c757d; }

        html, body { min-height: 100%; }
        body {
            margin: 0; color: var(--negro);
            font-family: "Segoe UI", system-ui, sans-serif;
            background:
                radial-gradient(circle at 50% 0%, rgba(187,10,33,.45) 0%, rgba(187,10,33,0) 50%),
                radial-gradient(circle at 50% 100%, rgba(187,10,33,.25) 0%, rgba(187,10,33,0) 45%),
                #0b0b0d;
            background-attachment: fixed;
        }

        /* Línea roja superior */
        body::before {
            content: ""; position: fixed; top: 0; left: 0; right: 0; height: 5px;
            background: var(--acento); z-index: 10;
        }

        .centro {
            min-height: 100vh; display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            padding: 70px 16px 40px;
        }

        .tarjeta-login {
            position: relative; width: 100%; max-width: 440px;
            background: #ffffff; border-radius: 20px;
            border-top: 6px solid var(--acento);
            box-shadow: 0 30px 70px rgba(0,0,0,.6), 0 0 0 1px rgba(255,255,255,.08);
            padding: 110px 34px 30px;
            margin-top: 90px;
            animation: subir .8s ease-out both;
        }

        /* Logo que sobresale de la tarjeta */
        .logo-sipv {
            position: absolute; top: -95px; left: 50%;
            width: 190px; height: 190px; margin-left: -95px;
            border-radius: 50%; object-fit: cover;
            border: 5px solid #ffffff;
            box-shadow: 0 0 0 5px var(--acento), 0 0 50px rgba(187,10,33,.6), 0 14px 30px rgba(0,0,0,.5);
            animation: aparecer .9s ease-out both;
        }

        .encabezado { text-align: center; margin-bottom: 26px; }
        .encabezado .sistema {
            font-size: .8rem; font-weight: 700; letter-spacing: 2px;
            text-transform: uppercase; color: var(--suave); margin: 0 0 4px;
        }
        .encabezado h1 {
            font-size: 1.7rem; font-weight: 800; letter-spacing: 1px;
            text-transform: uppercase; margin: 0;
        }
        .encabezado .raya { width: 60px; height: 4px; background: var(--acento); border-radius: 4px; margin: 12px auto 0; }

        .form-control { border: 1.5px solid #cfd3da; border-radius: 10px; color: var(--negro); }
        .form-control:focus { border-color: var(--acento); box-shadow: 0 0 0 .2rem rgba(187,10,33,.2); }
        .form-floating > label { color: var(--suave); }

        .btn-ingresar {
            background: var(--negro); color: #ffffff;
            border: 1.5px solid var(--negro); border-radius: 50rem;
            font-weight: 700; padding: 11px 20px; letter-spacing: .5px;
            border-bottom: 4px solid var(--acento);
            transition: background-color .15s ease, transform .15s ease;
        }
        .btn-ingresar:hover, .btn-ingresar:focus { background: var(--acento); color: #fff; border-color: var(--acento); transform: translateY(-2px); }

        .tarjeta-login hr { border-color: #d9dce2; opacity: 1; margin: 24px 0 18px; }
        .tarjeta-login a.enlace { color: var(--acento); font-weight: 700; text-decoration: none; }
        .tarjeta-login a.enlace:hover { text-decoration: underline; }

        .alert-danger { background: #fbe0e3; color: #8f0719; border: 1px solid #f1b8bf; border-radius: 10px; }

        .alert-success { background: #dff3e8; color: #0f5132; border: 1px solid #f1b8bf; border-color:#b7e1c8; border-radius: 10px; }
        .alert-warning { background: #fff3cd; color: #664d03; border: 1px solid #f1dc9a; border-radius: 10px; word-break: break-all; }
        .aviso-coincide { font-size: .85rem; margin: -10px 0 16px 4px; display: none; color: #8f0719; font-weight: 600; }
        a.btn-ingresar { display: block; text-align: center; text-decoration: none; }
        .pie { margin-top: 26px; color: #9a9da6; font-size: .85rem; text-align: center; }
        .pie strong { color: #ffffff; letter-spacing: 1.5px; }

        @keyframes aparecer { from { opacity: 0; transform: scale(.8); } to { opacity: 1; transform: scale(1); } }
        @keyframes subir    { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: translateY(0); } }

        @media (max-width: 480px) {
            .tarjeta-login { padding: 100px 22px 24px; }
            .logo-sipv { width: 170px; height: 170px; margin-left: -85px; top: -85px; }
        }
        @media (prefers-reduced-motion: reduce) { .logo-sipv, .tarjeta-login { animation: none; } }
        </style>
</head>
<body>

<main class="centro">

    <div class="tarjeta-login">

        <img src="logo.png" alt="SIPV" class="logo-sipv">

        <?php if (isset($_GET['error'])) { ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($_GET['error']); ?></div>
        <?php } ?>

        <div class="encabezado">
            <p class="sistema">Audi Center Insurgentes</p>
            <h1 style="font-size:1.45rem">Nueva contraseña</h1>
            <div class="raya"></div>
        </div>

        <?php if (!$valido) { ?>

            <div class="alert alert-danger">
                Este enlace no es válido o ya venció. Pide uno nuevo.
            </div>
            <a href="olvide.php" class="btn btn-ingresar btn-lg w-100">Pedir otro enlace</a>

        <?php } else { ?>

            <form action="servidor/guardar_reset.php" method="POST" id="formReset" autocomplete="off">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                <div class="form-floating mb-3">
                    <input type="password" class="form-control" id="password" name="password"
                           placeholder="Nueva contraseña" minlength="8" autocomplete="new-password" required>
                    <label for="password">Nueva contraseña (mínimo 8 caracteres)</label>
                </div>

                <div class="form-floating mb-3">
                    <input type="password" class="form-control" id="confirmar_password" name="confirmar_password"
                           placeholder="Confirmar contraseña" minlength="8" autocomplete="new-password" required>
                    <label for="confirmar_password">Confirmar contraseña</label>
                </div>
                <div class="aviso-coincide" id="avisoCoincide">Las contraseñas no coinciden.</div>

                <button class="btn btn-ingresar btn-lg w-100" type="submit">Guardar contraseña</button>
            </form>

        <?php } ?>

        <hr>

        <p class="mb-0 text-center">
            <a href="index.php" class="enlace">Volver a iniciar sesión</a>
        </p>

    </div>

    <div class="pie">
        <strong>SIPV</strong><br>
        Sistema Inteligente de Prevención y Verificación
    </div>

</main>

<script>
    (function () {
        const pass = document.getElementById('password');
        const conf = document.getElementById('confirmar_password');
        const aviso = document.getElementById('avisoCoincide');
        const form = document.getElementById('formReset');
        if (!form) { return; }
        function revisar() {
            const mal = conf.value !== '' && pass.value !== conf.value;
            aviso.style.display = mal ? 'block' : 'none';
            return !mal;
        }
        pass.addEventListener('input', revisar);
        conf.addEventListener('input', revisar);
        form.addEventListener('submit', function (e) {
            if (pass.value !== conf.value) { e.preventDefault(); aviso.style.display = 'block'; }
        });
    })();
</script>

</body>
</html>