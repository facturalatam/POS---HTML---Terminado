# POS Facturalatam · Taller API DIAN 2027

Punto de venta (POS) web que emite la factura electrónica con el API DIAN Enterprise. Empezó en la Clase 1 como un HTML con Tailwind por CDN que llamaba al API desde el navegador. Ahora es una app **Laravel** con base de datos, usuarios y backend propio, lista para instalar en un servidor.

- **Diseño de referencia:** "Restaurant POS System · Reservation Management SaaS Platform" en Dribbble (dribbble.com/shots/26298092). Lo usamos solo como inspiración; el crédito del diseño es de su autor.
- **Código:** lo generamos con Claude y lo ajustamos en clase.

## Qué hace

- **Inicio de sesión** con roles `admin` y `cajero`.
- **Punto de venta:** categorías, buscador (Ctrl+K), carrito, IVA 19 %, medios de pago (efectivo, tarjeta débito, tarjeta crédito y transferencia), teclado para el efectivo con cambio, y resultado con CUFE, QR y enlaces al PDF y al XML.
- **Caja:** cada usuario abre su caja con la base inicial antes de vender (una caja abierta a la vez). La pantalla muestra la caja abierta y las anteriores; el `admin` ve las de todos. El resumen de cada caja tiene los totales por medio de pago, el efectivo esperado y los documentos del turno con su estado en la DIAN, y se puede imprimir. Al cerrarla (el cajero dueño o un `admin`) queda la hora de cierre y ya no admite ventas. Con la caja abierta se hace el **arqueo**: se escribe el efectivo contado sin ver el esperado (arqueo ciego) y, al guardar, el sistema muestra el esperado (base inicial + ventas en efectivo de la caja), la diferencia y si hay faltante, sobrante o está cuadrada. Cada arqueo queda guardado con quién lo hizo y cuándo.
- **Ventas:** cada venta queda guardada con su detalle, la caja, el cajero, el medio de pago, los totales y la respuesta del API. Si el API falla o la DIAN rechaza, la venta se reenvía desde su detalle con el mismo número.
- **Consecutivo en la base de datos:** no se repite aunque dos cajeros vendan al mismo tiempo.
- **Configuración** (solo `admin`): NIT del emisor, prefijo, resolución, siguiente número, TestSetId y envío de correo.
- **Facturas de proveedores** (solo `admin`): consulta en la DIAN las facturas recibidas en un rango de fechas, con proveedor (NIT y nombre), número, fecha, CUFE, total y total del rango. Usa el enlace con token que la DIAN envía al correo de la empresa; se pega en Configuración y hay que renovarlo cuando vence.
- **El token del API está solo en el servidor** (`.env`). El navegador habla con el backend, y el backend con el API: ya no hace falta abrir CORS.

## Requisitos

- PHP 8.3 con las extensiones `pdo_mysql`, `mbstring`, `bcmath`, `curl` y `zip`
- MySQL 8
- Composer 2
- Node.js 20.19 o más reciente (Vite 7 no funciona con Node 18)

Laragon trae PHP, MySQL, Composer y Node. Si su Node es 18, descargue Node 22 LTS en **Menú › Tools › Quick add** o en `laragon/bin/nodejs`.

## Instalación local (Laragon)

1. Clone el repositorio en `C:\laragon\www\pos-facturalatam2`.
2. En MySQL (HeidiSQL o la terminal de Laragon) cree las dos bases vacías:

   ```sql
   CREATE DATABASE pos_facturalatam2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE pos_facturalatam2_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. En la terminal de Laragon, dentro de la carpeta del proyecto:

   ```bash
   composer install
   copy .env.example .env
   php artisan key:generate
   ```

4. Abra `.env` y ponga `APIDIAN_URL` y `APIDIAN_TOKEN` (ver la tabla de abajo).
5. Cree las tablas y cargue los datos de prueba:

   ```bash
   php artisan migrate --seed
   ```

6. Compile las pantallas:

   ```bash
   npm install
   npm run build
   ```

7. En Laragon, presione **Recargar** (o **Detener** y **Iniciar todo**). Laragon crea el sitio `pos-facturalatam2.test` apuntando a la carpeta `public`.
8. Abra **http://pos-facturalatam2.test** y entre con un usuario de prueba.

Mientras cambia las pantallas puede usar `npm run dev` en lugar de `npm run build`: los cambios se ven sin recompilar.

### Usuarios de prueba

Los crea `php artisan migrate --seed`:

| Rol | Correo | Contraseña |
| --- | --- | --- |
| admin | `admin@pos.test` | `admin123` |
| cajero | `cajero@pos.test` | `cajero123` |

El `admin` ve **Configuración**; el `cajero`, no. **Cambie estas contraseñas antes de usar el POS con datos reales** (ver `docs/DESPLIEGUE.md`).

El seeder también carga los 13 productos, las 4 categorías y los 2 clientes de la Clase 1, los medios de pago 10, 49, 48 y 47, y la configuración de la resolución de pruebas de habilitación (`SETP`, `18760000001`, `990000001`). Puede volver a correrlo sin perder ventas ni reiniciar el consecutivo.

## Variables del `.env`

| Variable | Para qué sirve | Ejemplo |
| --- | --- | --- |
| `APP_URL` | URL de la app | `http://pos-facturalatam2.test` |
| `APP_KEY` | Clave para cifrar la sesión. La crea `php artisan key:generate` | |
| `APP_ENV` / `APP_DEBUG` | `local` y `true` en su equipo; `production` y `false` en el servidor | |
| `DB_HOST`, `DB_PORT` | Servidor MySQL | `127.0.0.1`, `3306` |
| `DB_DATABASE` | Base de datos de la app | `pos_facturalatam2` |
| `DB_USERNAME`, `DB_PASSWORD` | Usuario de MySQL (en Laragon, `root` sin contraseña) | `root` |
| `SESSION_DRIVER`, `CACHE_STORE` | Dónde se guardan las sesiones y la caché | `database` |
| `APIDIAN_URL` | URL del API DIAN, sin `/` al final | `https://api.midominio.com` |
| `APIDIAN_TOKEN` | `api_token` de la empresa (el que devolvió `POST /api/ubl2.1/config/{nit}/{dv}`) | |
| `APIDIAN_TIMEOUT` | Segundos de espera de la respuesta del API | `90` |
| `APIDIAN_API_KEY` | Clave para consultar las facturas de proveedores (la `XML_QUERY_API_KEY` del API); va en el header `X-Api-Key` | |
| `APP_PORT`, `DB_ROOT_PASSWORD` | Solo para `docker compose` | `8080` |

El NIT del emisor, el prefijo, la resolución, el siguiente número, el TestSetId y el envío de correo **no** van en el `.env`: se cambian en la pantalla **Configuración**.

## Endpoints del API que usa el backend

| Acción | Endpoint |
| --- | --- |
| Factura directa (síncrono) | `POST /api/ubl2.1/invoice` |
| Factura al set de pruebas (asíncrono), si hay TestSetId | `POST /api/ubl2.1/invoice/{testSetId}` |
| Estado del set de pruebas | `POST /api/ubl2.1/status/zip/{zipKey}` |
| Iniciar la consulta de facturas recibidas (asíncrona) | `POST /api/scrape` |
| Estado y resultado de la consulta | `GET /api/jobs/{id}` |

`app/Services/ApiDianService.php` hace las peticiones de facturas con `Authorization: Bearer <APIDIAN_TOKEN>` y las consultas de facturas recibidas con `X-Api-Key: <APIDIAN_API_KEY>`, y `app/Services/VentaService.php` arma el JSON de la factura. El JSON enviado y la respuesta del API quedan guardados en cada venta, y se ven en su detalle.

## Pruebas

```bash
php artisan test
```

Corren sobre la base `pos_facturalatam2_test` y simulan el API con `Http::fake()`: nunca llaman a la DIAN.

## Despliegue

- **Docker:** con el `.env` listo (`APP_KEY`, `DB_USERNAME` distinto de `root`, `DB_PASSWORD`, `DB_ROOT_PASSWORD` y `APIDIAN_*`):

  ```bash
  docker compose up -d --build
  docker compose exec app php artisan db:seed --force   # solo la primera vez
  ```

  La app queda en `http://localhost:8080`.
- **Servidor (VPS) con HTTPS:** siga [`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md). Explica el `.env` de producción, las migraciones, los permisos de `storage`, HTTPS con Caddy o certbot, y cómo actualizar.

## Qué revisar antes de usarlo con datos reales

- Los `*_id` de los clientes (tipo de documento, organización, régimen, responsabilidad y municipio) son de las tablas del API. Confírmelos con la colección Postman del manual: https://manual.facturalatam.com
- Los precios del catálogo están **sin IVA**, y el POS suma IVA del 19 % a todos los productos. Si tiene otras tarifas o productos exentos, hay que ajustar `VentaService`.
- En producción, deje el TestSetId vacío y ponga en **Configuración** el prefijo, la resolución y el siguiente número de su resolución de facturación.

---

## Historia: la Clase 1

En la Clase 1 el POS era un solo `index.html` con Tailwind por CDN y un `app.js` que llamaba al API **desde el navegador** con el token de la empresa. Los archivos están en [`docs/clase1/`](docs/clase1/). Esta sección queda como referencia del taller: **en la versión actual nada de esto hace falta**, porque el token vive en el servidor y el API ya no necesita CORS.

### CORS: solo para aquella demostración

Como el navegador llamaba directo al API, el servidor del API tenía que permitir CORS, y solo mientras se hacía la prueba.

Laravel, en `config/cors.php`:

```php
'paths' => ['api/*'],
'allowed_origins' => ['*'],
'allowed_methods' => ['*'],
'allowed_headers' => ['*'],
```

Después se ejecutaba `php artisan config:clear`.

O en Apache, en el `.htaccess` (necesita `mod_headers`):

```apache
Header always set Access-Control-Allow-Origin "*"
Header always set Access-Control-Allow-Methods "POST, OPTIONS"
Header always set Access-Control-Allow-Headers "Authorization, Content-Type, Accept"
```

En Apache, `Authorization` va escrito: el comodín `*` no lo cubre y el navegador bloquea la petición.

> Con CORS abierto y el token dentro del HTML, cualquiera que abra la página puede ver el token y facturar a nombre de su cliente. **Si lo abrió para la Clase 1, ciérrelo.**

### El primer paso al backend: `facturar.php`

La Clase 1 proponía un archivo pequeño en el servidor que guardara el token y reenviara la petición:

```php
<?php // facturar.php
$url = 'https://tu-api.com/api/ubl2.1/invoice';
$ch = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_POST => true,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_HTTPHEADER => [
    'Authorization: Bearer ' . getenv('API_TOKEN'),
    'Content-Type: application/json',
    'Accept: application/json'],
  CURLOPT_POSTFIELDS => file_get_contents('php://input')
]);
$respuesta = curl_exec($ch);
http_response_code(curl_getinfo($ch, CURLINFO_HTTP_CODE));
header('Content-Type: application/json');
echo $respuesta;
```

Esta versión hace eso mismo, y más, con Laravel: `ApiDianService` guarda el token, `VentaService` arma el JSON y numera, y cada venta queda en la base de datos.

### Los prompts que usamos con Claude en la Clase 1

Primer mensaje, junto con la captura del diseño:

> Usa este diseño como referencia y crea un punto de venta en un solo index.html con Tailwind por CDN. A la izquierda, categorías y una grilla de productos con buscador. A la derecha, el pedido con cantidades, subtotal, IVA 19 % y total, botones de medio de pago y un botón Facturar. JavaScript simple, sin frameworks.

Para iterar:

> Usa el azul #0047AB como color principal.

> Carga los productos desde un arreglo en JavaScript.

> Que el botón Facturar arme el JSON de factura del API DIAN (te pego el ejemplo del manual) y lo envíe con fetch a /api/ubl2.1/invoice/{testSetId} con el token Bearer. Muestra el CUFE, el QR y los enlaces al PDF y al XML.

---

Taller API DIAN 2027 · facturalatam.com
