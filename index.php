<?php
session_start();

/* Foto de fondo: busca aaaudi.png en esta misma carpeta
   (o en imagenes/). Si no la encuentra, queda el fondo oscuro. */
$fotoFondo = '';
foreach (['audi.png', 'audi.png', 'img/audi.png'] as $ruta) {
    if (file_exists(__DIR__ . '/' . $ruta)) {
        $fotoFondo = $ruta;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <title>Iniciar sesión | SIPV</title>

    <style>
        :root {
            --negro: #0b0b0d;
            --texto: #111111;
            --rojo: #bb0a21;
            --rojo-osc: #8f0719;
            --suave: #6c757d;
        }

        * { box-sizing: border-box; }

        html, body { height: 100%; }

        body {
            margin: 0;
            font-family: "Segoe UI", system-ui, sans-serif;
            color: var(--texto);
            background: var(--negro);
            overflow-x: hidden;
        }

        /* =====================================================
           FONDO
           ===================================================== */
        .fondo {
            position: fixed;
            inset: 0;
            z-index: 0;
            background:
                radial-gradient(circle at 70% 40%, #2a2a31 0%, rgba(42,42,49,0) 55%),
                linear-gradient(135deg, #1b1b20 0%, #0b0b0d 65%);
        }

        /* Foto del edificio, en blanco y negro, del lado izquierdo */
        .fondo-foto {
            position: absolute;
            top: 0; bottom: 0; left: 0;
            width: 62%;
            background-size: cover;
            background-position: center;
            filter: grayscale(1) contrast(1.05) brightness(.8);
            -webkit-mask-image: linear-gradient(to right, #000 55%, transparent 100%);
                    mask-image: linear-gradient(to right, #000 55%, transparent 100%);
        }

        /* Escudo con palomita (derecha) */
        .fondo-escudo {
            position: absolute;
            right: 5%;
            top: 50%;
            width: min(30vw, 420px);
            transform: translateY(-50%);
            opacity: .16;
        }

        /* Franjas rojas diagonales */
        .franja {
            position: absolute;
            pointer-events: none;
        }

        .franja-sup {
            top: 0; left: 0;
            width: 34vw; height: 34vh;
            background: var(--rojo);
            clip-path: polygon(0 0, 100% 0, 0 100%);
        }
        .franja-sup::after {
            content: "";
            position: absolute;
            inset: 0;
            background: #15151a;
            clip-path: polygon(0 0, 84% 0, 0 84%);
        }

        .franja-inf {
            bottom: 0; right: 0;
            width: 36vw; height: 40vh;
            background: var(--rojo);
            clip-path: polygon(100% 0, 100% 100%, 0 100%);
        }
        .franja-inf::after {
            content: "";
            position: absolute;
            inset: 0;
            background: #15151a;
            clip-path: polygon(100% 20%, 100% 100%, 20% 100%);
        }

        .linea-roja {
            position: fixed;
            left: 0; right: 0; bottom: 0;
            height: 5px;
            background: var(--rojo);
            z-index: 3;
        }

        /* =====================================================
           CONTENIDO
           ===================================================== */
        .pantalla {
            position: relative;
            z-index: 2;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 120px 16px 70px;
        }

        .tarjeta-login {
            position: relative;
            width: 100%;
            max-width: 400px;
            background: #fff;
            border-radius: 14px;
            border-top: 7px solid var(--rojo);
            box-shadow: 0 24px 60px rgba(0,0,0,.55);
            padding: 78px 34px 28px;
            animation: subir .7s ease-out both;
        }

        /* Logo circular que sobresale arriba de la tarjeta */
        .logo-sipv {
            position: absolute;
            top: -98px;
            left: 50%;
            transform: translateX(-50%);
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            background: #fff;
            border: 5px solid #fff;
            box-shadow: 0 0 0 5px var(--rojo), 0 10px 26px rgba(0,0,0,.5);
        }

        .marca {
            text-align: center;
            font-weight: 700;
            font-size: .8rem;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: #3a3a40;
            margin: 0 0 2px;
        }

        .titulo-login {
            text-align: center;
            font-size: 1.9rem;
            font-weight: 800;
            letter-spacing: .5px;
            text-transform: uppercase;
            margin: 0;
        }

        .subrayado {
            width: 54px;
            height: 3px;
            background: var(--rojo);
            border-radius: 3px;
            margin: 10px auto 24px;
        }

        /* Campos con icono */
        .campo {
            position: relative;
            margin-bottom: 14px;
        }
        .campo > i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 1.1rem;
            color: #5f6369;
            pointer-events: none;
        }
        .campo .form-control {
            height: 48px;
            padding-left: 44px;
            border: 1.5px solid #cfd3da;
            border-radius: 10px;
            background: #f7f8fa;
            color: var(--texto);
        }
        .campo .form-control:focus {
            background: #fff;
            border-color: var(--rojo);
            box-shadow: 0 0 0 .2rem rgba(187,10,33,.18);
        }
        .campo .ver-pass {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #5f6369;
            width: 36px; height: 36px;
            border-radius: 8px;
        }
        .campo .ver-pass:hover { color: var(--rojo); }

        .btn-ingresar {
            width: 100%;
            height: 48px;
            margin-top: 6px;
            border: 0;
            border-radius: 50rem;
            color: #fff;
            font-weight: 700;
            letter-spacing: .4px;
            background: linear-gradient(180deg, #d3122b 0%, var(--rojo-osc) 100%);
            box-shadow: 0 8px 18px rgba(187,10,33,.4);
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .btn-ingresar:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 22px rgba(187,10,33,.5);
            color: #fff;
        }

        .olvido {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 20px 0 14px;
            color: var(--rojo);
            font-size: .9rem;
        }
        .olvido::before, .olvido::after {
            content: "";
            flex: 1;
            height: 1px;
            background: #d9dce2;
        }
        .olvido a { color: var(--rojo); text-decoration: none; font-weight: 600; }
        .olvido a:hover { text-decoration: underline; }

        .registro {
            text-align: center;
            font-size: .92rem;
            margin: 0;
        }
        .registro a { color: var(--rojo); font-weight: 700; text-decoration: none; }
        .registro a:hover { text-decoration: underline; }

        .alert-danger {
            background: #fbe0e3;
            color: var(--rojo-osc);
            border: 1px solid #f1b8bf;
            border-radius: 10px;
            font-size: .9rem;
            padding: 10px 14px;
        }

        .alert-success {
            background: #dff3e8;
            color: #0f5132;
            border: 1px solid #b7e1c8;
            border-radius: 10px;
            font-size: .9rem;
            padding: 10px 14px;
        }

        /* Pie de página */
        .pie {
            margin-top: 26px;
            text-align: center;
            color: #e6e7ea;
            line-height: 1.4;
        }
        .pie strong { display: block; letter-spacing: 1px; }
        .pie small { color: #b9bbc2; }

        @keyframes subir {
            from { opacity: 0; transform: translateY(18px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 767px) {
            .fondo-foto { width: 100%; opacity: .45; }
            .fondo-escudo { display: none; }
            .franja-sup { width: 50vw; height: 22vh; }
            .franja-inf { width: 55vw; height: 26vh; }
            .tarjeta-login { padding: 74px 22px 24px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .tarjeta-login { animation: none; }
        }
    </style>
</head>
<body>

<!-- ===== FONDO ===== -->
<div class="fondo" aria-hidden="true">

    <?php if ($fotoFondo): ?>
        <div class="fondo-foto" style="background-image:url('<?php echo htmlspecialchars($fotoFondo); ?>');"></div>
    <?php endif; ?>

    <svg class="fondo-escudo" viewBox="0 0 100 115" fill="none" stroke="#9a9ca3" stroke-width="5" stroke-linejoin="round" stroke-linecap="round">
        <path d="M50 4 L92 20 V55 C92 82 74 100 50 111 C26 100 8 82 8 55 V20 Z"/>
        <path d="M29 57 L44 72 L72 40"/>
    </svg>

    <div class="franja franja-sup"></div>
    <div class="franja franja-inf"></div>
</div>

<div class="linea-roja"></div>

<!-- ===== LOGIN ===== -->
<main class="pantalla">

    <div class="tarjeta-login">

        <img src="logo.png"
             alt="SIPV - Sistema Inteligente de Prevención y Verificación"
             class="logo-sipv">

        <p class="marca">Audi Center Insurgentes</p>
        <h1 class="titulo-login">Iniciar sesión</h1>
        <div class="subrayado"></div>

        <?php if (isset($_GET['error'])):
            $esExito = strpos($_GET['error'], 'Cuenta creada') === 0
                    || strpos($_GET['error'], 'Contraseña actualizada') === 0; ?>
            <div class="alert <?php echo $esExito ? 'alert-success' : 'alert-danger'; ?>">
                <?php echo htmlspecialchars($_GET['error']); ?>
            </div>
        <?php endif; ?>

        <form action="servidor/validar.php" method="POST" autocomplete="on">

            <div class="campo">
                <i class="bi bi-envelope-fill"></i>
                <input type="email" class="form-control" id="correo" name="correo"
                       placeholder="Correo electrónico" autocomplete="email" required>
            </div>

            <div class="campo">
                <i class="bi bi-lock-fill"></i>
                <input type="password" class="form-control" id="password" name="password"
                       placeholder="Contraseña" autocomplete="current-password" required>
                <button type="button" class="ver-pass" id="verPass" aria-label="Mostrar contraseña">
                    <i class="bi bi-eye" style="position:static;transform:none;color:inherit;"></i>
                </button>
            </div>

            <button class="btn btn-ingresar" type="submit">
                <i class="bi bi-box-arrow-in-right me-2"></i>Iniciar sesión
            </button>

        </form>

        <div class="olvido">
            <a href="olvide.php">¿Olvidaste tu contraseña?</a>
        </div>

        <p class="registro">
            ¿No tienes cuenta?
            <a href="registro.php">Regístrate</a>
        </p>

    </div>

    <div class="pie">
        <strong>SIPV</strong>
        <small>Sistema Inteligente de Prevención y Verificación</small>
    </div>

</main>

<script>
    // Mostrar / ocultar contraseña
    (function () {
        var boton = document.getElementById('verPass');
        var campo = document.getElementById('password');
        if (!boton || !campo) return;

        boton.addEventListener('click', function () {
            var visible = campo.type === 'text';
            campo.type = visible ? 'password' : 'text';
            boton.querySelector('i').className = visible ? 'bi bi-eye' : 'bi bi-eye-slash';
        });
    })();
</script>

</body>
</html>