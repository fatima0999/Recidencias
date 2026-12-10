// ===== SIPV - Señalizaciones (solo consulta) =====

// Imágenes de los croquis (se usan las mismas de la carpeta de puntos)
const CROQUIS = {
  'Sótano':        '../puntos/uno.jpeg',
  'Planta Baja':   '../puntos/dos.jpeg',
  'Primer Nivel':  '../puntos/tres.jpeg',
  'Segundo Nivel': '../puntos/cuatro.jpeg',
  'Tercer Nivel':  '../puntos/cienco.jpeg',
  'Azotea':        '../puntos/seis.jpeg'
};
const NIVELES = Object.keys(CROQUIS);
const API = 'apisenalizaciones.php';

let senales = [];       // todas las señalizaciones (de todos los niveles)
let indiceCroquis = 0;  // croquis (piso) que se está viendo

const $ = (id) => document.getElementById(id);
const modalFicha = new bootstrap.Modal($('modalFicha'));

// Evita que texto capturado se interprete como HTML
const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) =>
  ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const claseEstado = (e) => ({
  'Al corriente': 'corriente', 'Por vencer': 'porvencer', 'Vencido': 'vencido'
}[e] || 'sinfecha');

const titulo = (p) => p.tipo_senalizacion || 'Señalización';
const formatoFecha = (f) => f ? f.split('-').reverse().join('/') : '—';

// ---------- Carga de datos ----------
async function cargarSenales() {
  const r = await fetch(`${API}?accion=listar`);
  const datos = await r.json();
  senales = datos.ok ? datos.senales : [];
  pintarTodo();
}

// ---------- Botones de nivel ----------
function pintarFiltros() {
  const cont = $('filtroNiveles');
  cont.innerHTML = '';
  NIVELES.forEach((nivel, i) => {
    const b = document.createElement('button');
    b.className = 'pildora' + (i === indiceCroquis ? ' activa' : '');
    b.textContent = nivel;
    b.onclick = () => { indiceCroquis = i; pintarTodo(); };
    cont.appendChild(b);
  });
}

// ---------- Tarjetas de resumen ----------
function pintarResumen(lista) {
  $('cTotal').textContent     = lista.length;
  $('cCorriente').textContent = lista.filter(p => p.estado_revision === 'Al corriente').length;
  $('cPorVencer').textContent = lista.filter(p => p.estado_revision === 'Por vencer').length;
  $('cVencidos').textContent  = lista.filter(p => p.estado_revision === 'Vencido').length;
}

// ---------- Croquis con marcadores ----------
function pintarCroquis() {
  const nivel = NIVELES[indiceCroquis];
  $('nombreNivel').textContent = nivel.toUpperCase();
  $('contadorCroquis').textContent = `Croquis ${indiceCroquis + 1} de ${NIVELES.length}`;
  $('imgCroquis').src = CROQUIS[nivel];

  const lienzo = $('lienzo');
  lienzo.querySelectorAll('.marcador').forEach(m => m.remove());

  senales.filter(p => p.nivel === nivel && p.coord_x !== null && p.coord_y !== null).forEach((p) => {
    const m = document.createElement('div');
    m.className = 'marcador';
    m.dataset.id = p.id_senalizacion;
    m.style.left = p.coord_x + '%';
    m.style.top  = p.coord_y + '%';
    m.innerHTML = `
      <div class="pin bg-${claseEstado(p.estado_revision)}"><i class="bi bi-signpost-2-fill"></i></div>
      <div class="etiqueta">${esc(titulo(p))}</div>`;
    m.onclick = () => abrirFicha(p);
    lienzo.appendChild(m);
  });

}

$('btnAnterior').onclick = () => {
  indiceCroquis = (indiceCroquis - 1 + NIVELES.length) % NIVELES.length;
  $('buscador').value = '';
  pintarTodo();
};
$('btnSiguiente').onclick = () => {
  indiceCroquis = (indiceCroquis + 1) % NIVELES.length;
  $('buscador').value = '';
  pintarTodo();
};

// ---------- Lista lateral ----------
function pintarLista(lista) {
  const texto = $('buscador').value.toLowerCase().trim();
  const filtrada = lista.filter(p =>
    !texto || [p.tipo_senalizacion, p.descripcion, p.nombre_area].join(' ').toLowerCase().includes(texto));

  const cont = $('listaSenales');
  if (!filtrada.length) {
    cont.innerHTML = `<p class="text-muted text-center my-4">No hay señalizaciones en ${esc(NIVELES[indiceCroquis])}.</p>`;
    return;
  }
  cont.innerHTML = filtrada.map(p => `
    <div class="item-senal ${claseEstado(p.estado_revision)}" data-id="${p.id_senalizacion}">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <span class="nombre">${esc(titulo(p))}</span>
        <span class="chip bg-${claseEstado(p.estado_revision)}">${esc(p.estado_revision)}</span>
      </div>
      <small>${esc(p.nombre_area || 'Sin área')}${p.descripcion ? ' · ' + esc(p.descripcion) : ''}${p.coord_x === null || p.coord_y === null ? ' · Sin ubicación en croquis' : ''}</small><br>
      <small>Próx. revisión: ${formatoFecha(p.fecha_proxima_revision)}</small>
    </div>`).join('');

  cont.querySelectorAll('.item-senal').forEach((el) => {
    const p = senales.find(x => x.id_senalizacion == el.dataset.id);
    el.onclick = () => {
      // Resalta el marcador de la señal en el croquis
      const m = $('lienzo').querySelector(`.marcador[data-id="${p.id_senalizacion}"]`);
      if (m) {
        m.classList.add('resaltado');
        setTimeout(() => m.classList.remove('resaltado'), 2500);
      }
      abrirFicha(p);
    };
  });
}

$('buscador').addEventListener('input', () => pintarLista(listaFiltrada()));

function listaFiltrada() {
  return senales.filter(p => p.nivel === NIVELES[indiceCroquis]);
}

function pintarTodo() {
  const lista = listaFiltrada();
  pintarFiltros();
  pintarResumen(lista);
  pintarCroquis();
  pintarLista(lista);
}

// ---------- Ficha (solo lectura) ----------
function abrirFicha(p) {
  $('fichaTitulo').textContent = titulo(p);
  $('fichaCuerpo').innerHTML = `
    <p><span class="chip bg-${claseEstado(p.estado_revision)}">${esc(p.estado_revision)}</span></p>
    <table class="table table-sm">
      <tr><th>Tipo</th><td>${esc(p.tipo_senalizacion || '—')}</td></tr>
      <tr><th>Descripción</th><td>${esc(p.descripcion || '—')}</td></tr>
      <tr><th>Área</th><td>${esc(p.nombre_area || '—')}</td></tr>
      <tr><th>Nivel</th><td>${esc(p.nivel || '—')}</td></tr>
      <tr><th>Estado físico</th><td>${esc(p.estado || '—')}</td></tr>
      <tr><th>Instalación</th><td>${formatoFecha(p.fecha_instalacion)}</td></tr>
      <tr><th>Última revisión</th><td>${formatoFecha(p.fecha_ultima_revision)}</td></tr>
      <tr><th>Próxima revisión</th><td>${formatoFecha(p.fecha_proxima_revision)}</td></tr>
      <tr><th>Observaciones</th><td>${esc(p.observaciones || '—')}</td></tr>
    </table>`;
  modalFicha.show();
}

// ---------- PDF (usa la impresión del navegador: "Guardar como PDF") ----------
$('btnPdf').onclick = () => window.print();

// ---------- Inicio ----------
cargarSenales();