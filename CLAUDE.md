# POS Facturalatam · contexto para agentes

Punto de venta (POS) web que factura electrónicamente con el API DIAN Enterprise (`/api/ubl2.1`). Es el proyecto del Taller API DIAN 2027: la Clase 1 era un HTML estático (está en `docs/clase1/` como historia). Ahora es una app Laravel con base de datos, usuarios y backend propio.

## Stack

- **Backend:** Laravel 13, PHP 8.3 (no usar sintaxis más nueva que 8.3).
- **Base de datos:** MySQL 8. Local (Laragon): `pos_facturalatam2`; pruebas: `pos_facturalatam2_test`.
- **Pantallas:** Blade + Tailwind CSS 4 compilado con Vite + JavaScript simple. **Sin Vue, React ni Alpine.**
- **Zona horaria:** `America/Bogota` (`config/app.php`). Las fechas de factura salen en hora de Colombia.
- **Despliegue:** `Dockerfile` + `docker-compose.yml` (app + MySQL) y `docs/DESPLIEGUE.md` (VPS con HTTPS).

## Estructura

| Ruta | Qué hay |
| --- | --- |
| `routes/web.php` | Todas las rutas (en español): `/ingresar`, `/salir`, `/pos`, `/ventas`, `/ventas/{venta}`, `/ventas/{venta}/reenviar`, `/ventas/{venta}/estado`, `/caja` (GET ver, POST abrir), `/caja/{caja}` (resumen imprimible), `/caja/{caja}/cerrar`, `/caja/{caja}/arqueos` (GET arqueo ciego e historial, POST guardar arqueo), y solo admin: `/configuracion`, `/configuracion/enlace-dian`, `/reportes`, `/reportes/{reporte}/csv` y `/facturas-proveedores` (GET ver, POST consultar) |
| `app/Http/Controllers` | `AutenticacionController`, `PosController`, `VentaController`, `CajaController`, `ConfiguracionController`, `ReporteController`, `FacturaProveedorController`. Delgados: validan con FormRequest y llaman al servicio |
| `app/Http/Requests` | Un `FormRequest` por formulario, con `messages()` y `attributes()` en español |
| `app/Http/Middleware/VerificarRol.php` | Alias `rol` (`->middleware('rol:admin')`) |
| `app/Http/Middleware/VerificarActivo.php` | Alias `activo`: cierra la sesión de un usuario desactivado en cada petición |
| `app/Services/VentaService.php` | **Único lugar donde se crean ventas** (`registrar()`), y también `reenviar()` y `consultarEstado()` |
| `app/Services/CajaService.php` | `abrir()`: abre la caja del usuario con la base inicial (una caja abierta por usuario). `cerrar()`: bloquea la fila y guarda `cerrada_en`; la caja cerrada no admite ventas. `resumen()`: totales por medio de pago (en centavos), efectivo esperado y documentos del turno. `arquear()`: bloquea la caja abierta, calcula el efectivo esperado en centavos y guarda el arqueo. Ver, arquear y cerrar: solo el dueño o un admin (`Caja::accesiblePara()`) |
| `app/Services/ReporteVentasService.php` | Reportes por día, producto y medio de pago (todas las ventas del rango, en cualquier estado; totales en centavos) y sus filas de CSV |
| `app/Services/ApiDianService.php` | Único cliente HTTP del API DIAN: `enviarFactura()`, `consultarZip()` e `interpretar()` de la respuesta; para las facturas de proveedores, `consultarRecibidas()` (`POST /api/scrape`), `consultarTrabajo()` (`GET /api/jobs/{id}`) e `interpretarTrabajo()`, con el header `X-Api-Key` |
| `app/Models` | Modelos en español con `$table` explícito |
| `app/Support/Formato.php` | `Formato::pesos()`; en Blade, `@pesos($valor)`. `Formato::numero()` para montos en CSV (`39270,00`) |
| `resources/views/layouts/app.blade.php` | Menú lateral, cabecera y pilas `modales` y `scripts` |
| `resources/views/{pos,ventas,caja,configuracion,reportes,facturas-proveedores,auth}` | Pantallas |
| `resources/js/pos.js` | Pantalla de venta (carrito, cobro, resultado). Recibe los datos en `window.datosPos` y llama a `POST /ventas` con `fetch` y el token CSRF |
| `resources/js/app.js` | Comportamiento común: `data-confirmar` en formularios y bloqueo del botón al enviar |
| `resources/css/app.css` | Tema: `brand` #0047AB, `brand-dark`, `brand-soft`, `ink`, `slate2` y la fuente Plus Jakarta Sans |
| `database/seeders/DatabaseSeeder.php` | Usuarios de prueba, catálogo, clientes, medios de pago y configuración inicial. Se puede volver a correr: no pisa usuarios ni la configuración |
| `tests/Feature`, `tests/Unit` | Pruebas con PHPUnit |

## Modelo de datos

- `usuarios` (`Usuario`): nombre, email, password, `rol` (`admin` | `cajero`), activo.
- `categorias` (`Categoria`) 1—N `productos` (`Producto`): código único, nombre, `precio` **sin IVA**, ícono, color, activo.
- `clientes` (`Cliente`): datos del adquiriente. Los `tipo_*_id` y `municipio_id` son ids de las tablas del API. `datosApi()` arma el bloque `customer`.
- `medios_pago` (`MedioPago`): `codigo_dian` 10 efectivo, 47 transferencia, 48 tarjeta crédito, 49 tarjeta débito.
- `configuraciones` (`Configuracion`): **una sola fila** (`Configuracion::actual()`): nit_emisor, prefijo, resolución, `siguiente_numero`, test_set_id, enviar_correo, `enlace_dian` (enlace con token de la DIAN para consultar las facturas de proveedores; está en `$hidden` y vence).
- `cajas` (`Caja`): turno de caja de un usuario (`usuario_id`), `base_inicial`, `abierta_en`, `cerrada_en` (nulo = abierta). La columna generada `abierta_usuario_id` tiene índice único: un usuario no puede tener dos cajas abiertas. `Usuario::cajaAbierta()` da la caja abierta del usuario. `Caja::accesiblePara($usuario)`: el cajero solo ve, arquea y cierra sus cajas; el admin, todas.
- `arqueos` (`Arqueo`): conteo del efectivo de una caja abierta (`caja_id`), quién lo hizo (`usuario_id`) y cuándo (`fecha`), con `ventas_efectivo`, `efectivo_esperado`, `efectivo_contado` y `diferencia` (contado − esperado: negativa = faltante, positiva = sobrante, cero = cuadrado). Esperado = base inicial + suma de `total` de las ventas de la caja con medio de pago efectivo (código 10), en cualquier estado DIAN. Se calcula y se guarda al momento del arqueo (no se recalcula) y el arqueo no cierra la caja. Es ciego: la pantalla del arqueo (`/caja/{caja}/arqueos`) no muestra el esperado antes de guardar; el resumen de cierre (`/caja/{caja}`) sí lo muestra.
- `ventas` (`Venta`): cajero (`usuario_id`), caja (`caja_id`, nulo en ventas anteriores a las cajas), cliente, medio de pago, prefijo + `numero` (único por prefijo), resolución, fecha, subtotal, iva, total, recibido, cambio, `estado`, cufe, zip_key, qr, url_pdf, url_xml, mensaje, `solicitud` (JSON enviado), `respuesta` (JSON del API), intentos.
- `venta_detalles` (`VentaDetalle`): código, descripción, cantidad, precio, porcentaje_iva, base, iva, total.

Estados de la venta: `pendiente` → `aceptada` | `enviada` (set de pruebas, falta consultar el ZipKey) | `rechazada` (la DIAN la rechazó) | `error` (el API falló o no devolvió el resultado de la DIAN). Se reenvían `rechazada`, `error` y `pendiente` cuando ya pasó el tiempo de espera del API (si no, hay un envío en curso), siempre con el mismo número y el mismo JSON. `reenviar()` bloquea la venta y la marca `pendiente` antes de llamar al API.

## Flujo de una venta

1. `pos.js` manda `cliente_id`, `medio_pago_id`, `recibido` e `items` (`producto_id` y `cantidad`). Nunca manda precios ni la caja.
2. `VentaService::registrar()` exige que el usuario tenga una caja abierta (si no, error `caja` sin gastar consecutivo) y recalcula todo con los precios de la base, en centavos enteros: base = precio × cantidad; IVA de la línea = round(base × 19 / 100); total = subtotal + IVA. En efectivo, recibido ≥ total; en los demás medios, recibido = total.
3. En una transacción bloquea la caja (debe seguir abierta) y la fila de `configuraciones` (`lockForUpdate`), toma `siguiente_numero`, lo incrementa, guarda la venta con su `caja_id`, el detalle y el JSON de la factura.
4. Después del commit llama al API (`invoice`, o `invoice/{testSetId}` si hay TestSetId) y guarda el estado, el CUFE y el mensaje. Si el API falla, la venta queda guardada con el estado `error`.

Las reglas nuevas de las ventas (como la de la caja abierta) van en `VentaService::registrar()`, no en el controlador ni en el JavaScript.

## Reglas

- **Dinero en `decimal(14,2)`** en la base y cast `decimal:2` en los modelos. Los cálculos se hacen en centavos enteros, nunca sumando floats.
- **Cada cambio de esquema va en una migración nueva.** Nunca edite una migración que ya se ejecutó.
- **Cada formulario se valida con un `FormRequest`** que tiene `messages()` (y `attributes()`) en español.
- Tablas, columnas, modelos, rutas, variables y mensajes en **español**. Solo conservan su nombre las tablas y columnas del framework (`sessions`, `cache`, `jobs`, `password`, `remember_token`, `created_at`, `updated_at`).
- **El token del API no llega al navegador.** `APIDIAN_URL`, `APIDIAN_TOKEN` y `APIDIAN_API_KEY` (la `XML_QUERY_API_KEY` del API, para las consultas) solo están en el `.env` y se leen con `config('services.apidian.*')`. Solo `ApiDianService` llama al API.
- Pantallas nuevas: extienden `layouts.app` y copian la estructura de las existentes (título `text-2xl font-extrabold`, migas `Inicio · …`, tarjetas `bg-white rounded-2xl border border-gray-200`, botón principal `bg-brand`).
- Permisos: `auth` y `activo` para todo; `rol:admin` para configuración y reportes.
- Comentarios: pocos y de una línea, solo donde el código no se entiende solo.

## Pruebas

```bash
php artisan test
```

- Usan la base `pos_facturalatam2_test` (definida en `phpunit.xml`; créela vacía en MySQL). `RefreshDatabase` la borra y la vuelve a crear con el seeder en cada prueba.
- **Nunca llaman a la DIAN:** `tests/TestCase.php` activa `Http::preventStrayRequests()`, y cada prueba simula el API con `Http::fake()`. `APIDIAN_URL` en pruebas es `https://apidian.test`.
- `withoutVite()` está activo: las pruebas no necesitan `npm run build`.
- Usuarios del seeder: `admin@pos.test` / `admin123` y `cajero@pos.test` / `cajero123`.
