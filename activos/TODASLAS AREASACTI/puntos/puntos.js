// ===== SIPV - Puntos de Reunión (solo consulta) =====

// AJUSTA estas rutas a las imágenes de tus croquis.
// Lo ideal es usar una versión del croquis SIN íconos, para que solo se vean los puntos.
const CROQUIS = {
  'Sótano':        'uno.jpeg',
  'Planta Baja':   'dos.jpeg',
  'Primer Nivel':  'tres.jpeg',
  'Segundo Nivel': 'cuatro.jpeg',
  'Tercer Nivel':  'cienco.jpeg',
  'Azotea':        'seis.jpeg'
};
const NIVELES = Object.keys(CROQUIS);
const API = 'apipuntos.php';

let puntos = [];        // todos los puntos (de todos los niveles)
let indiceCroquis = 0;  // croquis (piso) que se está viendo
let puntoActual = null; // punto abierto en la ficha

const $ = (id) => document.getElementById(id);
const modalFicha = new bootstrap.Modal($('modalFicha'));

// Evita que texto capturado se interprete como HTML
const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) =>
  ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const claseEstado = (e) => ({
  'Al corriente': 'corriente', 'Por vencer': 'porvencer', 'Vencido': 'vencido'
}[e] || 'sinfecha');

const formatoFecha = (f) => f ? f.split('-').reverse().join('/') : '—';

// ---------- Carga de datos ----------
async function cargarPuntos() {
  const r = await fetch(`${API}?accion=listar`);
  const datos = await r.json();
  puntos = datos.ok ? datos.puntos : [];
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

  puntos.filter(p => p.nivel === nivel && p.pos_x !== null).forEach((p) => {
    const m = document.createElement('div');
    m.className = 'marcador';
    m.dataset.id = p.id_punto;
    m.style.left = p.pos_x + '%';
    m.style.top  = p.pos_y + '%';
    m.innerHTML = `
      <div class="pin bg-${claseEstado(p.estado_revision)}"><i class="bi bi-people-fill"></i></div>
      <div class="etiqueta">${esc(p.nombre_punto)}</div>`;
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
    !texto || [p.nombre_punto, p.areas, p.ubicacion, p.nivel].join(' ').toLowerCase().includes(texto));

  const cont = $('listaPuntos');
  if (!filtrada.length) {
    cont.innerHTML = `<p class="text-muted text-center my-4">No hay puntos de reunión en ${esc(NIVELES[indiceCroquis])}.</p>`;
    return;
  }
  cont.innerHTML = filtrada.map(p => `
    <div class="item-punto ${claseEstado(p.estado_revision)}" data-id="${p.id_punto}">
      <div class="d-flex justify-content-between align-items-start">
        <span class="nombre">${esc(p.nombre_punto)}</span>
        <span class="chip bg-${claseEstado(p.estado_revision)}">${esc(p.estado_revision)}</span>
      </div>
      <small>${esc(p.nivel || 'Sin nivel')}${p.areas ? ' · ' + esc(p.areas) : ''}</small><br>
      <small>Próx. revisión: ${formatoFecha(p.fecha_proxima_revision)}</small>
    </div>`).join('');

  cont.querySelectorAll('.item-punto').forEach((el) => {
    const p = puntos.find(x => x.id_punto == el.dataset.id);
    el.onclick = () => {
      // Resalta el marcador del punto en el croquis
      const m = $('lienzo').querySelector(`.marcador[data-id="${p.id_punto}"]`);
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
  return puntos.filter(p => p.nivel === NIVELES[indiceCroquis]);
}

function pintarTodo() {
  const lista = listaFiltrada();
  pintarFiltros();
  pintarResumen(lista);
  pintarCroquis();
  pintarLista(lista);
}

// ---------- Ficha ----------
function abrirFicha(p) {
  puntoActual = p;
  $('fichaTitulo').textContent = p.nombre_punto;
  $('fichaCuerpo').innerHTML = `
    <p><span class="chip bg-${claseEstado(p.estado_revision)}">${esc(p.estado_revision)}</span></p>
    <table class="table table-sm">
      <tr><th>Nivel</th><td>${esc(p.nivel || '—')}</td></tr>
      <tr><th>Áreas</th><td>${esc(p.areas || '—')}</td></tr>
      <tr><th>Ubicación</th><td>${esc(p.ubicacion || '—')}</td></tr>
      <tr><th>Capacidad</th><td>${esc(p.capacidad_personas || '—')} personas</td></tr>
      <tr><th>Estado físico</th><td>${esc(p.estado || '—')}</td></tr>
      <tr><th>Señalización</th><td>${esc(p.senalizacion || '—')}</td></tr>
      <tr><th>Última revisión</th><td>${formatoFecha(p.fecha_ultima_revision)}</td></tr>
      <tr><th>Próxima revisión</th><td>${formatoFecha(p.fecha_proxima_revision)}</td></tr>
      <tr><th>Observaciones</th><td>${esc(p.observaciones || '—')}</td></tr>
    </table>`;
  modalFicha.show();
}

// ---------- Inicio ----------
cargarPuntos();