<?php
session_start();
/* TEMPORAL: revisión de sesión desactivada (actívala antes de entregar)
if (empty($_SESSION['id_usuario'])) {
    header('Location: ../../../index.php');
    exit;
}
*/
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SIPV | Rutas de Evacuación</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <!-- Font Awesome: mismos iconos que el menú de Activos -->
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
  <link href="rutas.css?v=1" rel="stylesheet">
</head>
<body>

  <!-- ===== Barra superior (igual que el resto del SIPV) ===== -->
  <nav class="sipv-nav d-flex align-items-center px-3">
    <button class="btn btn-menu me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral">
      <i class="bi bi-list"></i>
    </button>
    <span class="sipv-logo me-3">SIPV</span>
    <div class="border-start border-secondary ps-3">
      <div class="sipv-titulo">AUDI CENTER INSURGENTES</div>
      <div class="sipv-subtitulo">Sistema Inteligente de Prevención y Verificación</div>
    </div>

    <!-- Botones a la derecha -->
    <div class="ms-auto d-flex gap-2">
      <button type="button" class="btn btn-nav" id="btnPdf">
        <i class="bi bi-file-earmark-pdf"></i> PDF
      </button>
      <a href="../../activos.php" class="btn btn-nav">
        <i class="bi bi-arrow-left"></i> Volver
      </a>
    </div>
  </nav>

  <!-- ===== Menú lateral (igual que Activos) ===== -->
  <div class="offcanvas offcanvas-start menu-sipv" tabindex="-1" id="menuLateral">
    <div class="offcanvas-header menu-encabezado">
      <h4 class="mb-0"><i class="fas fa-shield-alt me-2"></i>SIPV Menu</h4>
      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
      <nav class="nav flex-column">
        <a class="nav-link" href="../../../dashboard/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a class="nav-link" href="../../../calendario/index.html"><i class="fas fa-calendar-alt"></i> Calendario</a>
        <a class="nav-link activo" href="../../activos.php"><i class="fas fa-boxes"></i> Activos</a>
        <a class="nav-link" href="../../../planos/planos.php"><i class="fas fa-map"></i> Planos</a>
        <a class="nav-link" href="../../../alertas/alertas.php"><i class="fas fa-exclamation-triangle"></i> Alertas</a>
        <a class="nav-link" href="../../../mantenimientos/mantenimientos.php"><i class="fas fa-tools"></i> Mantenimientos</a>
        <a class="nav-link" href="../../../reportes/reportes.php"><i class="fas fa-chart-bar"></i> Reportes</a>
      </nav>
    </div>
  </div>

  <main class="container-fluid px-4 py-4">

    <!-- Título -->
    <h2 class="titulo-seccion mb-3">RUTAS DE EVACUACIÓN</h2>

    <!-- Filtro por nivel -->
    <div class="d-flex flex-wrap gap-2 mb-4" id="filtroNiveles"></div>

    <!-- Tarjetas de resumen -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3"><div class="tarjeta-resumen"><span>Total</span><strong id="cTotal">0</strong></div></div>
      <div class="col-6 col-md-3"><div class="tarjeta-resumen"><span>Al corriente</span><strong id="cCorriente">0</strong></div></div>
      <div class="col-6 col-md-3"><div class="tarjeta-resumen"><span>Por vencer</span><strong id="cPorVencer">0</strong></div></div>
      <div class="col-6 col-md-3"><div class="tarjeta-resumen"><span>Vencidos</span><strong id="cVencidos">0</strong></div></div>
    </div>

    <div class="row g-4">
      <!-- Croquis con marcadores -->
      <div class="col-lg-8">
        <div class="croquis-caja">
          <button class="btn-flecha izq" id="btnAnterior"><i class="bi bi-chevron-left"></i></button>
          <div class="croquis-encabezado">
            <div id="nombreNivel">SÓTANO</div>
            <small id="contadorCroquis">Croquis 1 de 6</small>
          </div>
          <div class="croquis-lienzo" id="lienzo">
            <img id="imgCroquis" src="" alt="Croquis del nivel">
            <!-- las rutas (flechas) se dibujan aquí con JS -->
            <svg id="capaRutas" class="capa-rutas"></svg>
          </div>
          <button class="btn-flecha der" id="btnSiguiente"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div class="leyenda mt-2">
          <span><i class="bi bi-circle-fill txt-corriente"></i> Al corriente</span>
          <span><i class="bi bi-circle-fill txt-porvencer"></i> Por vencer</span>
          <span><i class="bi bi-circle-fill txt-vencido"></i> Vencido</span>
          <span><i class="bi bi-circle-fill txt-sinfecha"></i> Sin fecha</span>
        </div>
      </div>

      <!-- Lista de rutas -->
      <div class="col-lg-4">
        <div class="tarjeta-lista">
          <input type="text" class="form-control mb-3" id="buscador" placeholder="Buscar por área de origen, destino o descripción...">
          <div id="listaRutas"></div>
        </div>
      </div>
    </div>
  </main>

  <!-- ===== Modal: ficha de la ruta ===== -->
  <div class="modal fade" id="modalFicha" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="fichaTitulo"></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="fichaCuerpo"></div>
        <div class="modal-footer">
          <button class="btn btn-outline-dark" data-bs-dismiss="modal">Cerrar</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="rutas.js?v=1"></script>
</body>
</html>