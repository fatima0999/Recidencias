<?php
if (PHP_SAPI === 'cli') { return; }
$ruta = strtolower(rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'));
$ruta = preg_replace('#^/recidencias(?=/)#', '', $ruta);
$publicas = ['/', '/index.php', '/registro.php', '/olvide.php', '/restablecer.php',
  '/servidor/validar.php', '/servidor/registrar.php',
  '/servidor/solicitar_reset.php', '/servidor/guardar_reset.php'];
if (in_array($ruta, $publicas, true)) { return; }
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (empty($_SESSION['id_usuario'])) { header('Location: /index.php'); exit; }