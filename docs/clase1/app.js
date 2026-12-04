/* ==========================================================================
   POS Facturalatam · Taller API DIAN 2027 · Clase 1
   Pantalla de venta inspirada en "Restaurant POS System" (Dribbble)
   y conectada al API DIAN Enterprise: /api/ubl2.1/invoice

   IMPORTANTE (solo demo): este archivo llama al API directo desde el
   navegador con el token de la empresa. Para que funcione, el servidor
   del API debe tener CORS abierto. En producción, mueve la llamada a tu
   backend (ver README.md) y vuelve a cerrar CORS.
   ========================================================================== */

// ---------------------------------------------------------------------------
// 1. Configuración (se guarda en este navegador)
// ---------------------------------------------------------------------------
const CONFIG_DEFAULT = {
  apiUrl: 'https://tu-api.com',          // sin "/" al final
  token: '',                              // api_token de la empresa
  nit: '',                                // NIT del emisor (para armar URLs de descarga)
  testSetId: '',                          // vacío = POST /invoice (síncrono)
  prefix: 'SETP',                         // prefijo de la resolución de pruebas
  resolution: '18760000001',              // número de resolución de habilitación
  nextNumber: 990000001,                  // siguiente consecutivo
  sendmail: 'false'
};

function leerConfig() {
  try { return { ...CONFIG_DEFAULT, ...JSON.parse(localStorage.getItem('pos-config') || '{}') }; }
  catch { return { ...CONFIG_DEFAULT }; }
}
function guardarConfig(cfg) {
  try { localStorage.setItem('pos-config', JSON.stringify(cfg)); } catch { /* modo privado */ }
}
let config = leerConfig();

// ---------------------------------------------------------------------------
// 2. Catálogo de productos (precios SIN IVA, en pesos colombianos)
// ---------------------------------------------------------------------------
const CATEGORIAS = ['Todos', 'Bebidas', 'Panadería', 'Platos', 'Postres'];

const PRODUCTOS = [
  { codigo: 'BEB-001', nombre: 'Café americano',  precio: 4500,  cat: 'Bebidas',   icono: '☕', color: '#F6EBDD' },
  { codigo: 'BEB-002', nombre: 'Capuchino',       precio: 6800,  cat: 'Bebidas',   icono: '☕', color: '#F3E4D3' },
  { codigo: 'BEB-003', nombre: 'Jugo de lulo',    precio: 7500,  cat: 'Bebidas',   icono: '🥤', color: '#EEF6DF' },
  { codigo: 'BEB-004', nombre: 'Agua sin gas',    precio: 3200,  cat: 'Bebidas',   icono: '💧', color: '#E3EFFA' },
  { codigo: 'PAN-001', nombre: 'Pandebono',       precio: 2800,  cat: 'Panadería', icono: '🥯', color: '#FBF1D9' },
  { codigo: 'PAN-002', nombre: 'Croissant',       precio: 5200,  cat: 'Panadería', icono: '🥐', color: '#FBEBD3' },
  { codigo: 'PAN-003', nombre: 'Empanada',        precio: 3500,  cat: 'Panadería', icono: '🥟', color: '#F9E6CC' },
  { codigo: 'PLA-001', nombre: 'Arepa con queso', precio: 9800,  cat: 'Platos',    icono: '🫓', color: '#FCF3D8' },
  { codigo: 'PLA-002', nombre: 'Hamburguesa',     precio: 24000, cat: 'Platos',    icono: '🍔', color: '#F8E5D6' },
  { codigo: 'PLA-003', nombre: 'Ensalada César',  precio: 21500, cat: 'Platos',    icono: '🥗', color: '#E7F3E1' },
  { codigo: 'PLA-004', nombre: 'Pizza personal',  precio: 19900, cat: 'Platos',    icono: '🍕', color: '#FBE3DA' },
  { codigo: 'POS-001', nombre: 'Torta de chocolate', precio: 8900, cat: 'Postres', icono: '🍰', color: '#F5E1E6' },
  { codigo: 'POS-002', nombre: 'Helado',          precio: 6500,  cat: 'Postres',   icono: '🍨', color: '#EAE6F7' }
];

// ---------------------------------------------------------------------------
// 3. Clientes de ejemplo (los *_id son de las tablas del API, ver manual)
// ---------------------------------------------------------------------------
const CLIENTES = [
  {
    etiqueta: 'Consumidor final',
    datos: {
      identification_number: 222222222222,
      name: 'CONSUMIDOR FINAL',
      phone: '0000000',
      address: 'NO REGISTRA',
      email: 'consumidor@final.com',
      merchant_registration: '0000000-00',
      type_document_identification_id: 3,   // cédula de ciudadanía
      type_organization_id: 2,              // persona natural
      type_liability_id: 117,               // no aplica (R-99-PN)
      municipality_id: 820,
      type_regime_id: 2                     // no responsable de IVA
    }
  },
  {
    etiqueta: 'Cliente Demo SAS (NIT)',
    datos: {
      identification_number: 900123456,
      dv: calcularDV('900123456'),
      name: 'CLIENTE DEMO SAS',
      phone: '3001234567',
      address: 'CALLE 10 # 20-30',
      email: 'compras@clientedemo.co',
      merchant_registration: '0000000-00',
      type_document_identification_id: 6,   // NIT
      type_organization_id: 1,              // persona jurídica
      type_liability_id: 117,
      municipality_id: 820,
      type_regime_id: 1                     // responsable de IVA
    }
  }
];

// Medios de pago (códigos DIAN). Forma de pago 1 = contado.
const MEDIOS_PAGO = [
  { id: 10, nombre: 'Efectivo' },
  { id: 49, nombre: 'Tarjeta débito' },
  { id: 48, nombre: 'Tarjeta crédito' },
  { id: 47, nombre: 'Transferencia' }
];

const IVA = 19;

// ---------------------------------------------------------------------------
// 4. Estado de la venta
// ---------------------------------------------------------------------------
let carrito = [];             // [{ codigo, nombre, precio, cantidad }]
let categoriaActiva = 'Todos';
let medioPago = MEDIOS_PAGO[0];
let montoTexto = '';

// ---------------------------------------------------------------------------
// 5. Utilidades
// ---------------------------------------------------------------------------
const $ = (id) => document.getElementById(id);
const pesos = (n) => '$ ' + Math.round(n).toLocaleString('es-CO');
const dos = (n) => (Math.round(n * 100) / 100).toFixed(2);
const hoy = () => new Date().toISOString().slice(0, 10);
const hora = () => new Date().toTimeString().slice(0, 8);
const escapar = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function toast(msg) {
  const t = $('toast');
  t.textContent = msg;
  t.classList.remove('hidden');
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => t.classList.add('hidden'), 2500);
}

function abrir(id) { $(id).classList.remove('hidden'); $(id).classList.add('flex'); }
function cerrar(id) { $(id).classList.add('hidden'); $(id).classList.remove('flex'); }

// Dígito de verificación del NIT (algoritmo DIAN, módulo 11)
function calcularDV(nit) {
  const pesosDV = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];
  const digitos = String(nit).replace(/\D/g, '').split('').reverse();
  const suma = digitos.reduce((acc, d, i) => acc + Number(d) * pesosDV[i], 0);
  const r = suma % 11;
  return r > 1 ? 11 - r : r;
}

// Busca una clave en cualquier nivel de la respuesta del API
function buscarClave(obj, nombres) {
  if (!obj || typeof obj !== 'object') return undefined;
  for (const [k, v] of Object.entries(obj)) {
    if (nombres.includes(k.toLowerCase()) && v !== null && typeof v !== 'object') return v;
  }
  for (const v of Object.values(obj)) {
    const r = buscarClave(v, nombres);
    if (r !== undefined) return r;
  }
  return undefined;
}

// ---------------------------------------------------------------------------
// 6. Totales
// ---------------------------------------------------------------------------
function calcularTotales() {
  const lineas = carrito.map((item) => {
    const base = item.precio * item.cantidad;
    const impuesto = Math.round(base * IVA) / 100;
    return { ...item, base, impuesto };
  });
  const subtotal = lineas.reduce((a, l) => a + l.base, 0);
  const iva = lineas.reduce((a, l) => a + l.impuesto, 0);
  return { lineas, subtotal, iva, total: subtotal + iva };
}

// ---------------------------------------------------------------------------
// 7. Pantalla: categorías, productos y carrito
// ---------------------------------------------------------------------------
function pintarCategorias() {
  $('categorias').innerHTML = CATEGORIAS.map((c) => `
    <button data-cat="${c}" class="px-4 py-1.5 rounded-full text-sm font-semibold border
      ${c === categoriaActiva ? 'bg-brand text-white border-brand' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50'}">
      ${c}
    </button>`).join('');
}

function pintarProductos() {
  const texto = ($('buscar').value || $('buscarGlobal').value).trim().toLowerCase();
  const lista = PRODUCTOS.filter((p) =>
    (categoriaActiva === 'Todos' || p.cat === categoriaActiva) &&
    (!texto || p.nombre.toLowerCase().includes(texto) || p.codigo.toLowerCase().includes(texto)));

  $('productos').innerHTML = lista.map((p) => `
    <button data-codigo="${p.codigo}" class="group text-left bg-white rounded-xl border border-gray-200 p-3 hover:shadow-md hover:border-brand/40 transition">
      <div class="h-24 rounded-lg grid place-items-center text-5xl mb-3" style="background:${p.color}">${p.icono}</div>
      <p class="font-semibold text-sm leading-tight">${escapar(p.nombre)}</p>
      <div class="flex items-center justify-between mt-1">
        <span class="text-brand font-bold text-sm">${pesos(p.precio)}</span>
        <span class="w-7 h-7 rounded-full bg-brand text-white grid place-items-center text-lg leading-none group-hover:scale-110 transition">+</span>
      </div>
    </button>`).join('') || '<p class="text-sm text-gray-500 col-span-full">No hay productos con ese filtro.</p>';
}

function pintarCarrito() {
  const { lineas, subtotal, iva, total } = calcularTotales();
  $('numPedido').textContent = `#${config.prefix}${config.nextNumber}`;

  $('carrito').innerHTML = lineas.length ? lineas.map((l) => `
    <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
      <div class="flex justify-between gap-2">
        <p class="font-semibold text-sm">${escapar(l.nombre)}</p>
        <button data-quitar="${l.codigo}" class="text-gray-400 hover:text-red-600 text-sm">Quitar</button>
      </div>
      <div class="flex items-center justify-between mt-2">
        <div class="flex items-center gap-2">
          <button data-menos="${l.codigo}" class="w-7 h-7 rounded-full border border-gray-300 bg-white">−</button>
          <span class="w-6 text-center text-sm font-semibold">${l.cantidad}</span>
          <button data-mas="${l.codigo}" class="w-7 h-7 rounded-full bg-brand text-white">+</button>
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
  $('btnCobrar').disabled = lineas.length === 0;
}

function agregar(codigo) {
  const p = PRODUCTOS.find((x) => x.codigo === codigo);
  const item = carrito.find((x) => x.codigo === codigo);
  if (item) item.cantidad++;
  else carrito.push({ codigo: p.codigo, nombre: p.nombre, precio: p.precio, cantidad: 1 });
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
// 8. Modal de cobro (teclado numérico, montos rápidos, cambio)
// ---------------------------------------------------------------------------
function abrirCobro() {
  medioPago = MEDIOS_PAGO[0];
  montoTexto = '';
  pintarCobro();
  abrir('modalCobro');
}

function pintarCobro() {
  const { total } = calcularTotales();
  $('cobroTotal').textContent = pesos(total);

  $('mediosPago').innerHTML = MEDIOS_PAGO.map((m) => `
    <button data-medio="${m.id}" class="py-2 rounded-lg border text-xs font-semibold
      ${m.id === medioPago.id ? 'bg-brand text-white border-brand' : 'bg-white border-gray-200 text-gray-600'}">${m.nombre}</button>`).join('');

  const esEfectivo = medioPago.id === 10;
  const recibido = esEfectivo ? Number(montoTexto || 0) : total;
  $('montoRecibido').value = esEfectivo ? (montoTexto ? pesos(Number(montoTexto)) : '') : pesos(total);
  $('montoRecibido').placeholder = 'Monto recibido';
  $('cobroRecibido').textContent = pesos(recibido);
  const diferencia = recibido - total;
  $('lblCambio').textContent = diferencia >= 0 ? 'Cambio' : 'Falta';
  $('cobroCambio').textContent = pesos(Math.abs(diferencia));
  $('cobroCambio').className = diferencia >= 0 ? 'text-green-700' : 'text-red-600';

  const redondeos = [total, Math.ceil(total / 10000) * 10000, Math.ceil(total / 50000) * 50000, Math.ceil(total / 100000) * 100000];
  $('montosRapidos').innerHTML = esEfectivo ? [...new Set(redondeos)].slice(0, 4).map((v) => `
    <button data-rapido="${Math.round(v)}" class="py-2 rounded-lg bg-gray-100 text-xs font-semibold">${pesos(v)}</button>`).join('') : '';

  $('teclado').innerHTML = esEfectivo ? ['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0', '⌫'].map((k) => `
    <button data-tecla="${k}" class="py-3 rounded-lg border border-gray-200 font-semibold hover:bg-gray-50">${k}</button>`).join('') : '';

  $('btnFacturar').disabled = esEfectivo && recibido < total;
}

// ---------------------------------------------------------------------------
// 9. Armar el JSON de la factura (formato del API DIAN Enterprise)
// ---------------------------------------------------------------------------
function armarFactura() {
  const { lineas, subtotal, iva, total } = calcularTotales();
  const cliente = CLIENTES[Number($('cliente').value)].datos;

  return {
    number: Number(config.nextNumber),
    type_document_id: 1,                     // factura de venta nacional
    date: hoy(),
    time: hora(),
    resolution_number: config.resolution,
    prefix: config.prefix,
    notes: 'Venta POS · Taller API DIAN',
    sendmail: config.sendmail === 'true',
    customer: cliente,
    payment_form: {
      payment_form_id: 1,                    // contado
      payment_method_id: medioPago.id,
      payment_due_date: hoy(),
      duration_measure: '0'
    },
    legal_monetary_totals: {
      line_extension_amount: dos(subtotal),
      tax_exclusive_amount: dos(subtotal),
      tax_inclusive_amount: dos(total),
      allowance_total_amount: '0.00',
      charge_total_amount: '0.00',
      payable_amount: dos(total)
    },
    tax_totals: [{
      tax_id: 1,                             // IVA
      tax_amount: dos(iva),
      percent: dos(IVA),
      taxable_amount: dos(subtotal)
    }],
    invoice_lines: lineas.map((l) => ({
      unit_measure_id: 70,                   // unidad
      invoiced_quantity: String(l.cantidad),
      line_extension_amount: dos(l.base),
      free_of_charge_indicator: false,
      tax_totals: [{
        tax_id: 1,
        tax_amount: dos(l.impuesto),
        taxable_amount: dos(l.base),
        percent: dos(IVA)
      }],
      description: l.nombre,
      notes: '',
      code: l.codigo,
      type_item_identification_id: 4,
      price_amount: dos(l.precio),
      base_quantity: '1'
    }))
  };
}

// ---------------------------------------------------------------------------
// 10. Enviar al API  ← la petición desde el mismo HTML
// ---------------------------------------------------------------------------
async function llamarApi(ruta, cuerpo) {
  const url = config.apiUrl.replace(/\/+$/, '') + '/api/ubl2.1/' + ruta;
  const res = await fetch(url, {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${config.token}`,
      'Content-Type': 'application/json',
      'Accept': 'application/json'
    },
    body: JSON.stringify(cuerpo)
  });
  const texto = await res.text();
  let datos;
  try { datos = JSON.parse(texto); } catch { datos = { raw: texto }; }
  return { ok: res.ok, status: res.status, datos };
}

async function facturar() {
  if (!config.token || config.apiUrl.includes('tu-api.com')) {
    toast('Primero configura la URL del API y el token');
    abrir('modalConfig');
    return;
  }

  const factura = armarFactura();
  const ruta = config.testSetId ? `invoice/${config.testSetId}` : 'invoice';

  cerrar('modalCobro');
  $('resTitulo').textContent = 'Enviando a la DIAN…';
  $('resResumen').innerHTML = '<p class="text-gray-500">Esperando respuesta del API…</p>';
  $('resRequest').textContent = `POST /api/ubl2.1/${ruta}\n\n` + JSON.stringify(factura, null, 2);
  $('resResponse').textContent = '';
  abrir('modalResultado');

  try {
    const r = await llamarApi(ruta, factura);
    $('resResponse').textContent = `HTTP ${r.status}\n\n` + JSON.stringify(r.datos, null, 2);
    mostrarResultado(r, factura);
    if (r.ok) {
      config.nextNumber = Number(config.nextNumber) + 1;   // siguiente consecutivo
      guardarConfig(config);
      carrito = [];
      pintarCarrito();
    }
  } catch (err) {
    // Un error de red aquí casi siempre es CORS o una URL mal escrita
    $('resTitulo').textContent = 'No se pudo conectar con el API';
    $('resResumen').innerHTML = `
      <div class="rounded-lg bg-red-50 text-red-700 p-3">
        <p class="font-semibold">${escapar(err.message)}</p>
        <p class="mt-1">Revisa la URL del API y que el servidor tenga CORS abierto para esta demo.
        Abre la consola del navegador (F12) para ver el detalle.</p>
      </div>`;
    $('resResponse').textContent = String(err);
  }
}

function urlArchivo(nombre) {
  if (!nombre) return '';
  if (/^https?:\/\//.test(nombre)) return nombre;
  return `${config.apiUrl.replace(/\/+$/, '')}/api/download/${config.nit}/${nombre}`;
}

function mostrarResultado(r, factura) {
  const d = r.datos;
  const cufe = buscarClave(d, ['cufe']);
  const qr = buscarClave(d, ['qrstr', 'qr']);
  const pdf = buscarClave(d, ['urlinvoicepdf']);
  const xml = buscarClave(d, ['urlinvoicexml']);
  const zipKey = buscarClave(d, ['zipkey', 'zip_key']);
  const valida = buscarClave(d, ['isvalid']);
  const mensaje = buscarClave(d, ['message', 'statusdescription']);
  const estado = buscarClave(d, ['dian_status']);

  const exito = r.ok && d.success !== false;
  $('resTitulo').textContent = exito ? `Factura ${factura.prefix}${factura.number} enviada` : 'El API respondió con un error';

  $('resResumen').innerHTML = `
    <div class="rounded-lg p-3 ${exito ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-700'}">
      <p class="font-semibold">${escapar(mensaje || (exito ? 'Procesado' : 'Revisa la respuesta del API'))}</p>
      ${estado ? `<p>Estado DIAN: <b>${escapar(estado)}</b></p>` : ''}
      ${valida !== undefined ? `<p>Válida ante la DIAN: <b>${String(valida) === 'true' ? 'Sí' : 'No'}</b></p>` : ''}
    </div>
    <div class="flex gap-4 items-start">
      <div id="qrBox" class="shrink-0"></div>
      <div class="space-y-2 min-w-0">
        ${cufe ? `<p><span class="text-gray-500">CUFE</span><br><code class="break-all text-xs">${escapar(cufe)}</code></p>` : ''}
        ${zipKey ? `<p><span class="text-gray-500">ZipKey (set de pruebas)</span><br><code class="break-all text-xs">${escapar(zipKey)}</code></p>
          <button id="btnEstado" class="px-3 py-2 rounded-lg bg-brand text-white text-xs font-semibold">Consultar estado en la DIAN</button>` : ''}
        <div class="flex gap-2 flex-wrap">
          ${pdf ? `<a target="_blank" rel="noopener" href="${escapar(urlArchivo(pdf))}" class="px-3 py-2 rounded-lg border border-gray-200 text-xs font-semibold">Ver PDF</a>` : ''}
          ${xml ? `<a target="_blank" rel="noopener" href="${escapar(urlArchivo(xml))}" class="px-3 py-2 rounded-lg border border-gray-200 text-xs font-semibold">Ver XML</a>` : ''}
        </div>
      </div>
    </div>`;

  if (qr && window.QRCode) {
    new QRCode($('qrBox'), { text: String(qr), width: 128, height: 128 });
  }
  if (zipKey) $('btnEstado').onclick = () => consultarEstado(zipKey);
}

// Consulta asíncrona del set de pruebas: POST /api/ubl2.1/status/zip/{zipKey}
async function consultarEstado(zipKey) {
  $('resTitulo').textContent = 'Consultando estado…';
  try {
    const r = await llamarApi(`status/zip/${zipKey}`, {});
    $('resResponse').textContent = `HTTP ${r.status}\n\n` + JSON.stringify(r.datos, null, 2);
    mostrarResultado(r, { prefix: '', number: 'ZipKey' });
    $('resTitulo').textContent = 'Estado del documento en la DIAN';
  } catch (err) {
    toast('Error consultando el estado: ' + err.message);
  }
}

// ---------------------------------------------------------------------------
// 11. Configuración
// ---------------------------------------------------------------------------
function abrirConfig() {
  const f = $('formConfig');
  Object.keys(CONFIG_DEFAULT).forEach((k) => { if (f.elements[k]) f.elements[k].value = config[k]; });
  abrir('modalConfig');
}

$('formConfig').addEventListener('submit', (e) => {
  e.preventDefault();
  const f = e.target;
  Object.keys(CONFIG_DEFAULT).forEach((k) => { if (f.elements[k]) config[k] = f.elements[k].value.trim(); });
  guardarConfig(config);
  cerrar('modalConfig');
  pintarCarrito();
  toast('Configuración guardada');
});

// ---------------------------------------------------------------------------
// 12. Eventos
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
$('btnConfig').onclick = abrirConfig;
$('btnConfig2').onclick = abrirConfig;
$('btnCerrarConfig').onclick = () => cerrar('modalConfig');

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
// 13. Inicio
// ---------------------------------------------------------------------------
$('cliente').innerHTML = CLIENTES.map((c, i) => `<option value="${i}">${c.etiqueta}</option>`).join('');
pintarCategorias();
pintarProductos();
pintarCarrito();
