// ===== SIPV - Hidrantes (solo consulta) =====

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
const API = 'apihidrantes.php';

let hidrantes = [];     // todos los hidrantes (de todos los niveles)
let indiceCroquis = 0;  // croquis (piso) que se está viendo

const $ = (id) => document.getElementById(id);
const modalFicha = new bootstrap.Modal($('modalFicha'));

// Evita que texto capturado se interprete como HTML
const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) =>
  ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const claseEstado = (e) => ({
  'Al corriente': 'corriente', 'Por vencer': 'porvencer', 'Vencido': 'vencido'
}[e] || 'sinfecha');

const titulo = (p) => p.numero_folio ? `Hidrante ${p.numero_folio}` : 'Hidrante';
const formatoFecha = (f) => f ? f.split('-').reverse().join('/') : '—';

// ---------- Carga de datos ----------
async function cargarHidrantes() {
  const r = await fetch(`${API}?accion=listar`);
  const datos = await r.json();
  hidrantes = datos.ok ? datos.hidrantes : [];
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

  hidrantes.filter(p => p.nivel === nivel && p.pos_x !== null && p.pos_y !== null).forEach((p) => {
    const m = document.createElement('div');
    m.className = 'marcador';
    m.dataset.id = p.id_hidrante;
    m.style.left = p.pos_x + '%';
    m.style.top  = p.pos_y + '%';
    m.innerHTML = `
      <div class="pin bg-${claseEstado(p.estado_revision)}"><i class="bi bi-droplet-fill"></i></div>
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
    !texto || [p.numero_folio, p.tipo_hidrante, p.marca, p.modelo, p.nombre_area].join(' ').toLowerCase().includes(texto));

  const cont = $('listaHidrantes');
  if (!filtrada.length) {
    cont.innerHTML = `<p class="text-muted text-center my-4">No hay hidrantes en ${esc(NIVELES[indiceCroquis])}.</p>`;
    return;
  }
  cont.innerHTML = filtrada.map(p => `
    <div class="item-hid ${claseEstado(p.estado_revision)}" data-id="${p.id_hidrante}">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <span class="nombre">${esc(titulo(p))}</span>
        <span class="chip bg-${claseEstado(p.estado_revision)}">${esc(p.estado_revision)}</span>
      </div>
      <small>${esc(p.nombre_area || 'Sin área')}${p.tipo_hidrante ? ' · ' + esc(p.tipo_hidrante) : ''}${p.pos_x === null || p.pos_y === null ? ' · Sin ubicación en croquis' : ''}</small><br>
      <small>Próx. revisión: ${formatoFecha(p.fecha_proxima_revision)}</small>
    </div>`).join('');

  cont.querySelectorAll('.item-hid').forEach((el) => {
    const p = hidrantes.find(x => x.id_hidrante == el.dataset.id);
    el.onclick = () => {
      // Resalta el marcador del hidrante en el croquis
      const m = $('lienzo').querySelector(`.marcador[data-id="${p.id_hidrante}"]`);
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
  return hidrantes.filter(p => p.nivel === NIVELES[indiceCroquis]);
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
      <tr><th>Folio</th><td>${esc(p.numero_folio || '—')}</td></tr>
      <tr><th>Tipo</th><td>${esc(p.tipo_hidrante || '—')}</td></tr>
      <tr><th>Marca</th><td>${esc(p.marca || '—')}</td></tr>
      <tr><th>Modelo</th><td>${esc(p.modelo || '—')}</td></tr>
      <tr><th>Área</th><td>${esc(p.nombre_area || '—')}</td></tr>
      <tr><th>Nivel</th><td>${esc(p.nivel || '—')}</td></tr>
      <tr><th>Estado físico</th><td>${esc(p.estado_fisico || '—')}</td></tr>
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
cargarHidrantes();