<?php
session_start();

/* Foto de fondo: busca audi.png (o aaaudi.png) en esta misma carpeta
   (o en imagenes/). Si no la encuentra, queda el fondo oscuro. */
$fotoFondo = '';
foreach (['audi.png', 'aaaudi.png', 'imagenes/audi.png', 'imagenes/aaaudi.png', 'img/audi.png', 'img/aaaudi.png'] as $ruta) {
    if (file_exists(__DIR__ . '/' . $ruta)) {
        $fotoFondo = $ruta;
        break;
    }
}

/* Aros de Audi (arriba del texto de la izquierda): busca aross.png
   (o aros.png) en esta carpeta, en imagenes/ o en img/. */
$logoAudi = '';
foreach (['aros.png', 'aros.png', 'imagenes/aross.png', 'imagenes/aros.png', 'img/aross.png', 'img/aros.png', 'audi_logo.png'] as $ruta) {
    if (file_exists(__DIR__ . '/' . $ruta)) {
        $logoAudi = $ruta;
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
    <title>Crear cuenta | SIPV</title>

    <style>
        :root {
            --negro: #0b0b0d;
            --texto: #111111;
            --rojo: #bb0a21;
            --rojo-osc: #8f0719;
        }

        * { box-sizing: border-box; }
        html, body { min-height: 100%; }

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
                radial-gradient(circle at 78% 35%, #2a2a31 0%, rgba(42,42,49,0) 55%),
                linear-gradient(135deg, #1b1b20 0%, #0b0b0d 65%);
        }

        /* Foto del edificio a la derecha */
        .fondo-foto {
            position: absolute;
            top: 0; bottom: 0; right: 0;
            width: 56%;
            background-size: cover;
            background-position: center;
            filter: brightness(.9) contrast(1.05);
            -webkit-mask-image: linear-gradient(to left, #000 60%, transparent 100%);
                    mask-image: linear-gradient(to left, #000 60%, transparent 100%);
        }

        /* Franjas rojas diagonales */
        .franja { position: absolute; pointer-events: none; }

        .franja-sup {
            top: 0; left: 0;
            width: 32vw; height: 34vh;
            background: var(--rojo);
            clip-path: polygon(0 0, 100% 0, 0 100%);
        }
        .franja-sup::after {
            content: "";
            position: absolute; inset: 0;
            background: #15151a;
            clip-path: polygon(0 0, 82% 0, 0 82%);
        }

        .franja-inf {
            bottom: 0; left: 0;
            width: 42vw; height: 36vh;
            background: var(--rojo);
            clip-path: polygon(0 0, 0 100%, 100% 100%);
        }
        .franja-inf::after {
            content: "";
            position: absolute; inset: 0;
            background: #15151a;
            clip-path: polygon(0 24%, 0 100%, 76% 100%);
        }

        .franja-der {
            bottom: 0; right: 0;
            width: 26vw; height: 20vh;
            background: var(--rojo);
            clip-path: polygon(100% 0, 100% 100%, 0 100%);
        }

        /* =====================================================
           TEXTO IZQUIERDO
           ===================================================== */
        .lado-izq {
            position: fixed;
            left: 6vw;
            top: 50%;
            transform: translateY(-62%);
            z-index: 1;
            color: #fff;
            max-width: 25vw;
        }
        .lado-izq .logo-audi { width: 240px; max-width: 100%; display: block; margin-bottom: 14px; }
        .lado-izq .nombre { font-size: 1.7rem; line-height: 1.15; margin: 0; font-weight: 500; }
        .lado-izq .nombre b { display: block; color: var(--rojo); font-weight: 800; letter-spacing: 1px; }
        .lado-izq .lema { font-style: italic; font-size: 1.3rem; line-height: 1.25; margin: 38px 0 12px; }
        .lado-izq .curva {
            width: 180px; height: 4px; border-radius: 50%;
            background: linear-gradient(90deg, var(--rojo), transparent);
        }

        /* =====================================================
           TARJETA
           ===================================================== */
        .pantalla {
            position: relative;
            z-index: 2;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 120px 16px 60px;
        }

        /* Marco rojo con interior blanco de bordes curvos */
        .tarjeta {
            position: relative;
            width: 100%;
            max-width: 430px;
            background: linear-gradient(180deg, #d3122b 0%, var(--rojo-osc) 100%);
            border-radius: 22px;
            padding: 12px 0 14px;
            box-shadow: 0 24px 60px rgba(0,0,0,.6);
            animation: subir .7s ease-out both;
        }
        .tarjeta .interior {
            background: #fff;
            border-radius: 50% / 30px;
            padding: 78px 30px 26px;
        }

        .logo-sipv {
            position: absolute;
            top: -100px;
            left: 50%;
            transform: translateX(-50%);
            width: 156px; height: 156px;
            border-radius: 50%;
            object-fit: cover;
            background: #fff;
            border: 5px solid #fff;
            box-shadow: 0 0 0 5px var(--rojo), 0 10px 26px rgba(0,0,0,.5);
            z-index: 2;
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
        .titulo {
            text-align: center;
            font-size: 1.9rem;
            font-weight: 800;
            letter-spacing: .5px;
            text-transform: uppercase;
            margin: 0;
        }
        .subrayado {
            width: 54px; height: 3px;
            background: var(--rojo);
            border-radius: 3px;
            margin: 10px auto 22px;
        }

        .campo { position: relative; margin-bottom: 12px; }
        .campo > i {
            position: absolute;
            left: 14px; top: 50%;
            transform: translateY(-50%);
            font-size: 1.15rem;
            color: var(--rojo);
            pointer-events: none;
        }
        .campo .form-control {
            height: 48px;
            padding-left: 46px;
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

        .aviso-coincide {
            display: none;
            color: var(--rojo-osc);
            font-size: .85rem;
            margin: -4px 0 10px 4px;
        }

        /* Botón negro con contorno rojo */
        .btn-registrar {
            width: 100%;
            height: 50px;
            margin-top: 6px;
            border-radius: 50rem;
            border: 2px solid var(--rojo);
            color: #fff;
            font-weight: 800;
            letter-spacing: .6px;
            text-transform: uppercase;
            background: linear-gradient(180deg, #1c1c21 0%, #000 100%);
            box-shadow: 0 8px 18px rgba(0,0,0,.35);
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .btn-registrar:hover {
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 12px 22px rgba(187,10,33,.4);
        }

        .separador {
            width: 54px; height: 3px;
            background: var(--rojo);
            border-radius: 3px;
            margin: 20px auto 0;
        }
        .regresar {
            border-top: 1px solid #d9dce2;
            margin-top: -1px;
            padding-top: 14px;
            text-align: center;
            font-size: .95rem;
        }
        .regresar a { color: var(--texto); text-decoration: none; }
        .regresar a b { color: var(--rojo); }
        .regresar a:hover b { text-decoration: underline; }

        .alert-danger {
            background: #fbe0e3;
            color: var(--rojo-osc);
            border: 1px solid #f1b8bf;
            border-radius: 10px;
            font-size: .9rem;
            padding: 10px 14px;
        }

        /* Pie */
        .pie {
            margin-top: 26px;
            text-align: center;
            color: #e6e7ea;
            line-height: 1.35;
        }
        .pie strong { display: block; letter-spacing: 1px; }
        .pie small { color: #c3c5cb; }

        @keyframes subir {
            from { opacity: 0; transform: translateY(18px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 991px) {
            .lado-izq { display: none; }
            .fondo-foto { width: 100%; opacity: .4; }
        }
        @media (max-width: 480px) {
            .tarjeta .interior { padding: 74px 20px 24px; }
            .franja-sup { width: 50vw; height: 22vh; }
            .franja-inf { width: 55vw; height: 24vh; }
        }
        @media (prefers-reduced-motion: reduce) {
            .tarjeta { animation: none; }
        }
    </style>
</head>
<body>

<!-- ===== FONDO ===== -->
<div class="fondo" aria-hidden="true">
    <?php if ($fotoFondo): ?>
        <div class="fondo-foto" style="background-image:url('<?php echo htmlspecialchars($fotoFondo); ?>');"></div>
    <?php endif; ?>
    <div class="franja franja-sup"></div>
    <div class="franja franja-inf"></div>
    <div class="franja franja-der"></div>
</div>

<!-- ===== TEXTO IZQUIERDO ===== -->
<aside class="lado-izq" aria-hidden="true">
    <?php if ($logoAudi): ?>
        <img src="<?php echo htmlspecialchars($logoAudi); ?>" alt="" class="logo-audi">
    <?php endif; ?>
    <p class="nombre"><b>Audi</b>Center Insurgentes</p>
    <p class="lema">Seguridad y prevención,<br>nuestro compromiso</p>
    <div class="curva"></div>
</aside>

<!-- ===== REGISTRO ===== -->
<main class="pantalla">

    <div class="tarjeta">

        <img src="logo.png" alt="SIPV" class="logo-sipv">

        <div class="interior">

            <p class="marca">Audi Center Insurgentes</p>
            <h1 class="titulo">Crear cuenta</h1>
            <div class="subrayado"></div>

            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger">
                    <?php echo htmlspecialchars($_GET['error']); ?>
                </div>
            <?php endif; ?>

            <form action="servidor/registrar.php" method="POST" id="formRegistro" autocomplete="off">

                <div class="campo">
                    <i class="bi bi-person-fill"></i>
                    <input type="text" class="form-control" id="nombre_completo" name="nombre_completo"
                           placeholder="Nombre completo" autocomplete="off"
                           readonly onfocus="this.removeAttribute('readonly');" required>
                </div>

                <div class="campo">
                    <i class="bi bi-envelope"></i>
                    <input type="email" class="form-control" id="correo" name="correo"
                           placeholder="Correo electrónico" autocomplete="off"
                           readonly onfocus="this.removeAttribute('readonly');" required>
                </div>

                <div class="campo">
                    <i class="bi bi-lock"></i>
                    <input type="password" class="form-control" id="password" name="password"
                           placeholder="Contraseña (mínimo 8 caracteres)" minlength="8" autocomplete="new-password"
                           readonly onfocus="this.removeAttribute('readonly');" required>
                </div>

                <div class="campo">
                    <i class="bi bi-lock"></i>
                    <input type="password" class="form-control" id="confirmar_password" name="confirmar_password"
                           placeholder="Confirmar contraseña" minlength="8" autocomplete="new-password"
                           readonly onfocus="this.removeAttribute('readonly');" required>
                </div>
                <div class="aviso-coincide" id="avisoCoincide">Las contraseñas no coinciden.</div>

                <button class="btn btn-registrar" type="submit">
                    <i class="bi bi-person-plus-fill me-2"></i>Registrarse
                </button>

            </form>

            <div class="separador"></div>
            <div class="regresar">
                <a href="index.php"><i class="bi bi-arrow-left me-2"></i>Regresar al <b>inicio de sesión</b></a>
            </div>

        </div>
    </div>

    <div class="pie">
        <strong>SIPV</strong>
        <small>Sistema Inteligente de Prevención y Verificación</small>
    </div>

</main>

<script>
    // Avisa en el momento si las contraseñas no coinciden (el servidor sigue validando igual)
    (function () {
        var pass = document.getElementById('password');
        var conf = document.getElementById('confirmar_password');
        var aviso = document.getElementById('avisoCoincide');
        var form = document.getElementById('formRegistro');

        function revisar() {
            var mal = conf.value !== '' && pass.value !== conf.value;
            aviso.style.display = mal ? 'block' : 'none';
            return !mal;
        }
        pass.addEventListener('input', revisar);
        conf.addEventListener('input', revisar);
        form.addEventListener('submit', function (e) {
            if (!revisar() || pass.value !== conf.value) {
                e.preventDefault();
                aviso.style.display = 'block';
            }
        });
    })();
</script>

</body>
</html>