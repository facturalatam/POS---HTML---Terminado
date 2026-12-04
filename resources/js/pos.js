// ---------------------------------------------------------------------------
// 1. Datos del servidor
// ---------------------------------------------------------------------------
const DATOS = window.datosPos;
const CATEGORIAS = ['Todos', ...DATOS.categorias];
const PRODUCTOS = DATOS.productos;
const CLIENTES = DATOS.clientes;
const MEDIOS_PAGO = DATOS.mediosPago;
const IVA = DATOS.iva;
const EFECTIVO = 10;
const CSRF = document.querySelector('meta[name="csrf-token"]').content;

// ---------------------------------------------------------------------------
// 2. Estado de la venta
// ---------------------------------------------------------------------------
let carrito = [];             // [{ id, codigo, nombre, precio, cantidad }]
let categoriaActiva = 'Todos';
let medioPago = MEDIOS_PAGO[0];
let montoTexto = '';
let siguiente = DATOS.siguiente;
let enviando = false;
let cajaAbierta = Boolean(DATOS.caja);

// ---------------------------------------------------------------------------
// 3. Utilidades
// ---------------------------------------------------------------------------
const $ = (id) => document.getElementById(id);
const pesos = (n) => '$ ' + Math.round(n).toLocaleString('es-CO');
const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const esEfectivo = () => medioPago && medioPago.codigo === EFECTIVO;

function toast(msg) {
  const t = $('toast');
  t.textContent = msg;
  t.classList.remove('hidden');
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => t.classList.add('hidden'), 3500);
}

function abrir(id) { $(id).classList.remove('hidden'); $(id).classList.add('flex'); }
function cerrar(id) { $(id).classList.add('hidden'); $(id).classList.remove('flex'); }

// ---------------------------------------------------------------------------
// 4. Totales en centavos enteros, igual que el servidor (IVA por línea)
// ---------------------------------------------------------------------------
const centavos = (n) => Math.round(Number(n || 0) * 100);

function calcularTotales() {
  const lineas = carrito.map((item) => {
    const baseC = centavos(item.precio) * item.cantidad;
    const ivaC = Math.round(baseC * IVA / 100);
    return { ...item, baseC, ivaC, base: baseC / 100, impuesto: ivaC / 100 };
  });
  const subtotalC = lineas.reduce((a, l) => a + l.baseC, 0);
  const ivaC = lineas.reduce((a, l) => a + l.ivaC, 0);
  const totalC = subtotalC + ivaC;
  return { lineas, subtotal: subtotalC / 100, iva: ivaC / 100, total: totalC / 100, totalC };
}

// ---------------------------------------------------------------------------
// 5. Pantalla: categorías, productos y carrito
// ---------------------------------------------------------------------------
function pintarCategorias() {
  $('categorias').innerHTML = CATEGORIAS.map((c) => `
    <button data-cat="${escapar(c)}" class="px-4 py-1.5 rounded-full text-sm font-semibold border
      ${c === categoriaActiva ? 'bg-brand text-white border-brand' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50'}">
      ${escapar(c)}
    </button>`).join('');
}

function pintarProductos() {
  const texto = ($('buscar').value || $('buscarGlobal').value).trim().toLowerCase();
  const lista = PRODUCTOS.filter((p) =>
    (categoriaActiva === 'Todos' || p.cat === categoriaActiva) &&
    (!texto || p.nombre.toLowerCase().includes(texto) || p.codigo.toLowerCase().includes(texto)));

  $('productos').innerHTML = lista.map((p) => `
    <button data-codigo="${escapar(p.codigo)}" class="group text-left bg-white rounded-xl border border-gray-200 p-3 hover:shadow-md hover:border-brand/40 transition">
      <div class="h-24 rounded-lg grid place-items-center text-5xl mb-3" style="background:${escapar(p.color || '#F3F4F6')}">${escapar(p.icono || '')}</div>
      <p class="font-semibold text-sm leading-tight">${escapar(p.nombre)}</p>
      <div class="flex items-center justify-between mt-1">
        <span class="text-brand font-bold text-sm">${pesos(p.precio)}</span>
        <span class="w-7 h-7 rounded-full bg-brand text-white grid place-items-center text-lg leading-none group-hover:scale-110 transition">+</span>
      </div>
    </button>`).join('') || '<p class="text-sm text-gray-500 col-span-full">No hay productos con ese filtro.</p>';
}

function pintarCarrito() {
  const { lineas, subtotal, iva, total } = calcularTotales();
  $('numPedido').textContent = `#${siguiente}`;

  $('carrito').innerHTML = lineas.length ? lineas.map((l) => `
    <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
      <div class="flex justify-between gap-2">
        <p class="font-semibold text-sm">${escapar(l.nombre)}</p>
        <button data-quitar="${escapar(l.codigo)}" class="text-gray-400 hover:text-red-600 text-sm">Quitar</button>
      </div>
      <div class="flex items-center justify-between mt-2">
        <div class="flex items-center gap-2">
          <button data-menos="${escapar(l.codigo)}" class="w-7 h-7 rounded-full border border-gray-300 bg-white">−</button>
          <span class="w-6 text-center text-sm font-semibold">${l.cantidad}</span>
          <button data-mas="${escapar(l.codigo)}" class="w-7 h-7 rounded-full bg-brand text-white">+</button>
        </div>
        <span class="text-sm"><span class="text-gray-500">${pesos(l.precio)} ×${l.cantidad} =</span> <b>${pesos(l.base)}</b></span>
      </div>
    </div>`).join('') : `
    <div class="h-full grid place-items-center text-center text-sm text-gray-400">
      <div><div class="text-4xl mb-2">🧾</div>Toca un producto para agregarlo</div>
    </div>`;

  $('subtotal').textContent = pesos(subtotal);
  $('iva').textContent = pesos(iva);
  $('total').textContent = pesos(total);
  $('btnCobrar').disabled = lineas.length === 0 || enviando || !cajaAbierta;
}

function agregar(codigo) {
  const p = PRODUCTOS.find((x) => x.codigo === codigo);
  if (!p) return;
  const item = carrito.find((x) => x.codigo === codigo);
  if (item) item.cantidad++;
  else carrito.push({ id: p.id, codigo: p.codigo, nombre: p.nombre, precio: p.precio, cantidad: 1 });
  pintarCarrito();
}

function cambiarCantidad(codigo, delta) {
  const item = carrito.find((x) => x.codigo === codigo);
  if (!item) return;
  item.cantidad += delta;
  if (item.cantidad <= 0) carrito = carrito.filter((x) => x.codigo !== codigo);
  pintarCarrito();
}

// ---------------------------------------------------------------------------
// 6. Modal de cobro (teclado numérico, montos rápidos, cambio)
// ---------------------------------------------------------------------------
function abrirCobro() {
  if (!MEDIOS_PAGO.length) { toast('No hay medios de pago activos'); return; }
  medioPago = MEDIOS_PAGO[0];
  montoTexto = '';
  pintarCobro();
  abrir('modalCobro');
}

function pintarCobro() {
  const { total, totalC } = calcularTotales();
  $('cobroTotal').textContent = pesos(total);

  $('mediosPago').innerHTML = MEDIOS_PAGO.map((m) => `
    <button data-medio="${m.id}" class="py-2 rounded-lg border text-xs font-semibold
      ${m.id === medioPago.id ? 'bg-brand text-white border-brand' : 'bg-white border-gray-200 text-gray-600'}">${escapar(m.nombre)}</button>`).join('');

  const efectivo = esEfectivo();
  const recibido = efectivo ? Number(montoTexto || 0) : total;
  $('montoRecibido').value = efectivo ? (montoTexto ? pesos(Number(montoTexto)) : '') : pesos(total);
  $('montoRecibido').placeholder = 'Monto recibido';
  $('cobroRecibido').textContent = pesos(recibido);
  const diferenciaC = centavos(recibido) - totalC;
  $('lblCambio').textContent = diferenciaC >= 0 ? 'Cambio' : 'Falta';
  $('cobroCambio').textContent = pesos(Math.abs(diferenciaC) / 100);
  $('cobroCambio').className = diferenciaC >= 0 ? 'text-green-700' : 'text-red-600';

  const redondeos = [total, Math.ceil(total / 10000) * 10000, Math.ceil(total / 50000) * 50000, Math.ceil(total / 100000) * 100000];
  $('montosRapidos').innerHTML = efectivo ? [...new Set(redondeos)].slice(0, 4).map((v) => `
    <button data-rapido="${Math.ceil(v)}" class="py-2 rounded-lg bg-gray-100 text-xs font-semibold">${pesos(v)}</button>`).join('') : '';

  $('teclado').innerHTML = efectivo ? ['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0', '⌫'].map((k) => `
    <button data-tecla="${k}" class="py-3 rounded-lg border border-gray-200 font-semibold hover:bg-gray-50">${k}</button>`).join('') : '';

  $('btnFacturar').disabled = enviando || (efectivo && diferenciaC < 0);
}

// ---------------------------------------------------------------------------
// 7. Cobrar: el servidor guarda la venta y la envía al API DIAN
// ---------------------------------------------------------------------------
async function pedir(url, cuerpo) {
  const res = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-CSRF-TOKEN': CSRF,
      'X-Requested-With': 'XMLHttpRequest'
    },
    body: JSON.stringify(cuerpo || {})
  });
  const texto = await res.text();
  let datos;
  try { datos = JSON.parse(texto); } catch { datos = { message: texto.slice(0, 300) }; }
  return { ok: res.ok, status: res.status, datos };
}

function primerError(datos) {
  const errores = datos && datos.errors ? Object.values(datos.errors).flat() : [];
  return errores[0] || (datos && datos.message) || 'Revisa los datos de la venta';
}

function mensajeFallo(r) {
  if (r.status === 401 || r.status === 419) return 'Tu sesión expiró. Recarga la página e ingresa de nuevo.';
  if (r.status === 403) return 'No tienes permiso para registrar ventas.';
  return primerError(r.datos);
}

async function facturar() {
  if (enviando || !carrito.length) return;

  const { total } = calcularTotales();
  const cuerpo = {
    cliente_id: Number($('cliente').value),
    medio_pago_id: medioPago.id,
    recibido: esEfectivo() ? Number(montoTexto || 0) : total,
    items: carrito.map((i) => ({ producto_id: i.id, cantidad: i.cantidad }))
  };

  enviando = true;
  cerrar('modalCobro');
  $('resTitulo').textContent = 'Enviando a la DIAN…';
  $('resResumen').innerHTML = '<p class="text-gray-500">Guardando la venta y esperando respuesta del API…</p>';
  $('resRequest').textContent = '';
  $('resResponse').textContent = '';
  abrir('modalResultado');

  try {
    const r = await pedir(DATOS.rutas.registrar, cuerpo);
    if (r.status === 422 && r.datos && r.datos.errors && r.datos.errors.caja) {
      cajaAbierta = false;
      mostrarSinCaja(r.datos.errors.caja[0]);
      return;
    }
    if (r.status === 422) {
      enviando = false;
      cerrar('modalResultado');
      toast(primerError(r.datos));
      pintarCobro();
      abrir('modalCobro');
      return;
    }
    if (!r.ok) {
      mostrarFallo('No se pudo registrar la venta', mensajeFallo(r), r);
      return;
    }

    // La venta ya quedó guardada, aunque el API haya fallado
    carrito = [];
    siguiente = r.datos.siguiente || siguiente;
    pintarCarrito();
    mostrarResultado(r.datos);
  } catch (err) {
    mostrarFallo('No se pudo conectar con el servidor', err.message);
  } finally {
    enviando = false;
    pintarCarrito();
  }
}

function mostrarFallo(titulo, mensaje, r) {
  $('resTitulo').textContent = titulo;
  $('resResumen').innerHTML = `
    <div class="rounded-lg bg-red-50 text-red-700 p-3">
      <p class="font-semibold">${escapar(mensaje)}</p>
      <p class="mt-1">Revisa el listado de <a class="underline font-semibold" href="${escapar(DATOS.rutas.ventas)}">Ventas</a> antes de cobrar de nuevo.</p>
    </div>`;
  $('resResponse').textContent = r ? `HTTP ${r.status}\n\n` + JSON.stringify(r.datos, null, 2) : '';
}

function mostrarSinCaja(mensaje) {
  $('resTitulo').textContent = 'No se pudo registrar la venta';
  $('resResumen').innerHTML = `
    <div class="rounded-lg bg-amber-50 text-amber-800 p-3 space-y-3">
      <p class="font-semibold">${escapar(mensaje)}</p>
      <p>La venta no se guardó. Abre la caja y vuelve a cobrar.</p>
      <a href="${escapar(DATOS.rutas.caja)}" class="inline-block px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark">Abrir caja</a>
    </div>`;
}

function mostrarResultado(v) {
  const exito = v.estado === 'aceptada' || v.estado === 'enviada';
  const titulos = {
    aceptada: `Factura ${v.numero} aceptada`,
    enviada: `Factura ${v.numero} enviada`,
    rechazada: `La DIAN rechazó la factura ${v.numero}`,
    error: `La factura ${v.numero} no se pudo enviar`,
    pendiente: `Factura ${v.numero} pendiente de envío`
  };
  $('resTitulo').textContent = titulos[v.estado] || `Factura ${v.numero}`;
  $('resRequest').textContent = v.solicitud ? JSON.stringify(v.solicitud, null, 2) : '';
  $('resResponse').textContent = v.respuesta ? JSON.stringify(v.respuesta, null, 2) : '(sin respuesta del API)';

  $('resResumen').innerHTML = `
    <div class="rounded-lg p-3 ${exito ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-700'}">
      <p class="font-semibold">${escapar(v.mensaje || (exito ? 'Procesado' : 'Revisa la respuesta del API'))}</p>
      <p>Estado: <b>${escapar(v.estado_texto)}</b></p>
      ${exito ? '' : '<p class="mt-1">La venta quedó guardada. Puedes reenviarla desde su detalle con el mismo número.</p>'}
    </div>
    <div class="flex gap-4 items-start">
      <div id="qrBox" class="shrink-0"></div>
      <div class="space-y-2 min-w-0">
        ${v.cufe ? `<p><span class="text-gray-500">CUFE</span><br><code class="break-all text-xs">${escapar(v.cufe)}</code></p>` : ''}
        ${v.zip_key ? `<p><span class="text-gray-500">ZipKey (set de pruebas)</span><br><code class="break-all text-xs">${escapar(v.zip_key)}</code></p>
          <button id="btnEstado" class="px-3 py-2 rounded-lg bg-brand text-white text-xs font-semibold">Consultar estado en la DIAN</button>` : ''}
        <div class="flex gap-2 flex-wrap">
          ${v.url_pdf ? `<a target="_blank" rel="noopener" href="${escapar(v.url_pdf)}" class="px-3 py-2 rounded-lg border border-gray-200 text-xs font-semibold">Ver PDF</a>` : ''}
          ${v.url_xml ? `<a target="_blank" rel="noopener" href="${escapar(v.url_xml)}" class="px-3 py-2 rounded-lg border border-gray-200 text-xs font-semibold">Ver XML</a>` : ''}
          <a href="${escapar(v.url)}" class="px-3 py-2 rounded-lg border border-gray-200 text-xs font-semibold">Ver venta</a>
        </div>
      </div>
    </div>`;

  if (v.qr && window.QRCode) {
    new QRCode($('qrBox'), { text: String(v.qr), width: 128, height: 128 });
  }
  if (v.zip_key) $('btnEstado').onclick = () => consultarEstado(v);
}

// Consulta asíncrona del set de pruebas (el servidor llama a status/zip/{zipKey})
async function consultarEstado(v) {
  $('resTitulo').textContent = 'Consultando estado…';
  $('btnEstado').disabled = true;
  try {
    const r = await pedir(v.url_estado, {});
    if (!r.ok) {
      toast(mensajeFallo(r));
      mostrarResultado(v);
      return;
    }
    mostrarResultado(r.datos);
  } catch (err) {
    toast('Error consultando el estado: ' + err.message);
    mostrarResultado(v);
  }
}

// ---------------------------------------------------------------------------
// 8. Eventos
// ---------------------------------------------------------------------------
$('categorias').addEventListener('click', (e) => {
  const b = e.target.closest('[data-cat]');
  if (!b) return;
  categoriaActiva = b.dataset.cat;
  pintarCategorias();
  pintarProductos();
});
$('productos').addEventListener('click', (e) => {
  const b = e.target.closest('[data-codigo]');
  if (b) agregar(b.dataset.codigo);
});
$('carrito').addEventListener('click', (e) => {
  const t = e.target;
  if (t.dataset.mas) cambiarCantidad(t.dataset.mas, 1);
  if (t.dataset.menos) cambiarCantidad(t.dataset.menos, -1);
  if (t.dataset.quitar) cambiarCantidad(t.dataset.quitar, -Infinity);
});
$('buscar').addEventListener('input', pintarProductos);
$('buscarGlobal').addEventListener('input', pintarProductos);
document.addEventListener('keydown', (e) => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); $('buscar').focus(); }
});

$('btnVaciar').onclick = () => { carrito = []; pintarCarrito(); };
$('btnNuevo').onclick = () => { carrito = []; pintarCarrito(); toast('Nueva venta'); };
$('btnCobrar').onclick = abrirCobro;
$('btnCancelarCobro').onclick = () => cerrar('modalCobro');
$('btnFacturar').onclick = facturar;
$('btnCerrarRes').onclick = () => cerrar('modalResultado');

$('mediosPago').addEventListener('click', (e) => {
  const b = e.target.closest('[data-medio]');
  if (!b) return;
  medioPago = MEDIOS_PAGO.find((m) => m.id === Number(b.dataset.medio));
  pintarCobro();
});
$('montosRapidos').addEventListener('click', (e) => {
  const b = e.target.closest('[data-rapido]');
  if (!b) return;
  montoTexto = b.dataset.rapido;
  pintarCobro();
});
$('teclado').addEventListener('click', (e) => {
  const b = e.target.closest('[data-tecla]');
  if (!b) return;
  const k = b.dataset.tecla;
  montoTexto = k === '⌫' ? montoTexto.slice(0, -1) : (montoTexto + k).replace(/^0+/, '');
  pintarCobro();
});

// ---------------------------------------------------------------------------
// 9. Inicio
// ---------------------------------------------------------------------------
$('cliente').innerHTML = CLIENTES.map((c) => `<option value="${c.id}">${escapar(c.etiqueta)}</option>`).join('');
pintarCategorias();
pintarProductos();
pintarCarrito();
