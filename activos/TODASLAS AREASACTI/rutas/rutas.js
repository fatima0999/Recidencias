// ===== SIPV - Rutas de Evacuación (solo consulta) =====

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
const API = 'apirutas.php';
const SVG_NS = 'http://www.w3.org/2000/svg';

let rutas = [];         // todas las rutas (de todos los niveles)
let indiceCroquis = 0;  // croquis (piso) que se está viendo
let nivelPintado = null; // piso cuya imagen ya está cargada

const $ = (id) => document.getElementById(id);
const modalFicha = new bootstrap.Modal($('modalFicha'));

// Evita que texto capturado se interprete como HTML
const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) =>
  ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const claseEstado = (e) => ({
  'Al corriente': 'corriente', 'Por vencer': 'porvencer', 'Vencido': 'vencido'
}[e] || 'sinfecha');

const formatoFecha = (f) => f ? f.split('-').reverse().join('/') : '—';
const nombreRuta = (r) => `${r.area_origen || 'Sin origen'} → ${r.area_destino || 'Sin destino'}`;

// "12,80 12,40 55,40" -> [[12,80],[12,40],[55,40]]
const leerTrazo = (t) => (t || '').trim().split(/\s+/)
  .map(par => par.split(',').map(Number))
  .filter(p => p.length === 2 && !isNaN(p[0]) && !isNaN(p[1]));

// ---------- Carga de datos ----------
async function cargarRutas() {
  const r = await fetch(`${API}?accion=listar`);
  const datos = await r.json();
  rutas = datos.ok ? datos.rutas : [];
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
    b.onclick = () => { indiceCroquis = i; $('buscador').value = ''; pintarTodo(); };
    cont.appendChild(b);
  });
}

// ---------- Tarjetas de resumen ----------
function pintarResumen(lista) {
  $('cTotal').textContent     = lista.length;
  $('cCorriente').textContent = lista.filter(r => r.estado_revision === 'Al corriente').length;
  $('cPorVencer').textContent = lista.filter(r => r.estado_revision === 'Por vencer').length;
  $('cVencidos').textContent  = lista.filter(r => r.estado_revision === 'Vencido').length;
}

// ---------- Croquis ----------
function pintarCroquis() {
  const nivel = NIVELES[indiceCroquis];
  $('nombreNivel').textContent = nivel.toUpperCase();
  $('contadorCroquis').textContent = `Croquis ${indiceCroquis + 1} de ${NIVELES.length}`;
  if (nivelPintado !== nivel) {         // solo cambia la imagen si cambió de piso
    nivelPintado = nivel;
    $('imgCroquis').src = CROQUIS[nivel]; // al cargar, dibuja las rutas (evento load)
  }
  dibujarRutas();
}

// Dibuja las flechas de las rutas del piso actual sobre el croquis
function dibujarRutas() {
  const svg = $('capaRutas');
  const img = $('imgCroquis');
  const w = img.clientWidth, h = img.clientHeight;
  svg.innerHTML = '';
  if (!w || !h) return;                 // la imagen todavía no carga
  svg.setAttribute('viewBox', `0 0 ${w} ${h}`);

  // Punta de flecha, una por color de estado
  const defs = document.createElementNS(SVG_NS, 'defs');
  ['corriente', 'porvencer', 'vencido', 'sinfecha'].forEach(e => {
    defs.insertAdjacentHTML('beforeend',
      `<marker id="flecha-${e}" viewBox="0 0 10 10" refX="6" refY="5"
               markerWidth="4" markerHeight="4" orient="auto-start-reverse">
         <path d="M0,0 L10,5 L0,10 z" class="fl-${e}"/>
       </marker>`);
  });
  svg.appendChild(defs);

  listaFiltrada().forEach(r => {
    const puntos = leerTrazo(r.trazo);
    if (puntos.length < 2) return;      // sin trazo: solo sale en la lista
    const e = claseEstado(r.estado_revision);
    const pts = puntos.map(([x, y]) => `${x * w / 100},${y * h / 100}`).join(' ');
    const [x0, y0] = puntos[0];

    const g = document.createElementNS(SVG_NS, 'g');
    g.setAttribute('class', 'ruta');
    g.dataset.id = r.id_ruta;
    g.innerHTML = `
      <title>${esc(nombreRuta(r))}</title>
      <polyline class="zona-clic" points="${pts}"/>
      <polyline class="linea st-${e}" points="${pts}" marker-end="url(#flecha-${e})"/>
      <circle class="inicio fl-${e}" cx="${x0 * w / 100}" cy="${y0 * h / 100}" r="7"/>`;
    g.onclick = () => abrirFicha(r);
    svg.appendChild(g);
  });
}

$('imgCroquis').addEventListener('load', dibujarRutas);
window.addEventListener('resize', dibujarRutas);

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
  const filtrada = lista.filter(r =>
    !texto || [r.area_origen, r.area_destino, r.descripcion_ruta].join(' ').toLowerCase().includes(texto));

  const cont = $('listaRutas');
  if (!filtrada.length) {
    cont.innerHTML = `<p class="text-muted text-center my-4">No hay rutas de evacuación en ${esc(NIVELES[indiceCroquis])}.</p>`;
    return;
  }
  cont.innerHTML = filtrada.map(r => `
    <div class="item-ruta ${claseEstado(r.estado_revision)}" data-id="${r.id_ruta}">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <span class="nombre">${esc(nombreRuta(r))}</span>
        <span class="chip bg-${claseEstado(r.estado_revision)}">${esc(r.estado_revision)}</span>
      </div>
      <small>${r.distancia_metros ? esc(r.distancia_metros) + ' m' : 'Distancia sin registrar'}${leerTrazo(r.trazo).length < 2 ? ' · Sin trazo en croquis' : ''}</small><br>
      <small>Próx. revisión: ${formatoFecha(r.fecha_proxima_revision)}</small>
    </div>`).join('');

  cont.querySelectorAll('.item-ruta').forEach((el) => {
    const r = rutas.find(x => x.id_ruta == el.dataset.id);
    el.onclick = () => {
      // Resalta la ruta en el croquis (flecha animada)
      const g = $('capaRutas').querySelector(`.ruta[data-id="${r.id_ruta}"]`);
      if (g) {
        g.classList.add('resaltada');
        setTimeout(() => g.classList.remove('resaltada'), 2500);
      }
      abrirFicha(r);
    };
  });
}

$('buscador').addEventListener('input', () => pintarLista(listaFiltrada()));

function listaFiltrada() {
  return rutas.filter(r => r.nivel === NIVELES[indiceCroquis]);
}

function pintarTodo() {
  const lista = listaFiltrada();
  pintarFiltros();
  pintarResumen(lista);
  pintarCroquis();
  pintarLista(lista);
}

// ---------- Ficha (solo lectura) ----------
function abrirFicha(r) {
  $('fichaTitulo').textContent = nombreRuta(r);
  $('fichaCuerpo').innerHTML = `
    <p><span class="chip bg-${claseEstado(r.estado_revision)}">${esc(r.estado_revision)}</span></p>
    <table class="table table-sm">
      <tr><th>Nivel</th><td>${esc(r.nivel || '—')}</td></tr>
      <tr><th>Área de origen</th><td>${esc(r.area_origen || '—')}</td></tr>
      <tr><th>Área de destino</th><td>${esc(r.area_destino || '—')}</td></tr>
      <tr><th>Descripción</th><td>${esc(r.descripcion_ruta || '—')}</td></tr>
      <tr><th>Distancia</th><td>${r.distancia_metros ? esc(r.distancia_metros) + ' m' : '—'}</td></tr>
      <tr><th>Estado físico</th><td>${esc(r.estado || '—')}</td></tr>
      <tr><th>Señalización</th><td>${esc(r.senalizacion || '—')}</td></tr>
      <tr><th>Última revisión</th><td>${formatoFecha(r.fecha_ultima_revision)}</td></tr>
      <tr><th>Próxima revisión</th><td>${formatoFecha(r.fecha_proxima_revision)}</td></tr>
      <tr><th>Observaciones</th><td>${esc(r.observaciones || '—')}</td></tr>
    </table>`;
  modalFicha.show();
}

// ---------- PDF (usa la impresión del navegador: "Guardar como PDF") ----------
$('btnPdf').onclick = () => window.print();

// ---------- Inicio ----------
cargarRutas();