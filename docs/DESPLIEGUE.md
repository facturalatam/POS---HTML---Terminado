# Despliegue en un servidor

Esta guía instala el POS en un servidor Linux (VPS) con HTTPS. Hay dos caminos:

- **A. Con Docker** (`Dockerfile` + `docker-compose.yml`): la app y MySQL en contenedores, detrás de un proxy con HTTPS.
- **B. Sin Docker**: nginx, PHP-FPM 8.3 y MySQL 8 instalados en el servidor, con certbot.

En los dos casos el token del API DIAN vive **solo** en el `.env` del servidor. El navegador nunca lo ve y el API no necesita CORS.

## Requisitos del servidor

- Ubuntu 24.04 o Debian 12, con 1 GB de RAM como mínimo (2 GB si compila las pantallas en el mismo servidor).
- Un dominio o subdominio que apunte a la IP del servidor, por ejemplo `pos.midominio.com`.
- Puertos 80 y 443 abiertos.
- Acceso al API DIAN desde el servidor: la URL y el `api_token` de la empresa.

## El archivo `.env` de producción

Parta de `.env.example` y cambie como mínimo:

```dotenv
APP_NAME="POS Facturalatam"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://pos.midominio.com
APP_KEY=            # se genera con php artisan key:generate

LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1   # con Docker no importa: docker-compose usa el servicio mysql
DB_PORT=3306
DB_DATABASE=pos_facturalatam2
DB_USERNAME=pos     # con Docker no puede ser root
DB_PASSWORD=una-clave-larga
DB_ROOT_PASSWORD=otra-clave-larga   # solo Docker: clave de root del contenedor MySQL

SESSION_DRIVER=database
CACHE_STORE=database

APIDIAN_URL=https://api.midominio.com
APIDIAN_TOKEN=el-api-token-de-la-empresa
APIDIAN_TIMEOUT=90
APIDIAN_API_KEY=la-xml-query-api-key-del-api
```

- `APP_DEBUG=false` siempre en producción: con `true`, un error muestra la configuración en pantalla.
- Si `APP_URL` empieza por `https://`, la app arma todos sus enlaces con HTTPS.
- El `.env` no se sube al repositorio (`.gitignore` lo excluye). Guarde una copia segura fuera del servidor.

## A. Con Docker

### 1. Instalar Docker

```bash
curl -fsSL https://get.docker.com | sh
```

### 2. Descargar el proyecto y crear el `.env`

```bash
git clone <url-del-repositorio> /opt/pos-facturalatam2
cd /opt/pos-facturalatam2
cp .env.example .env
nano .env                      # valores de la sección anterior
```

Genere la clave de la app sin instalar PHP en el servidor:

```bash
docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

Copie el resultado en `APP_KEY=`.

### 3. Levantar la app y MySQL

```bash
docker compose up -d --build
```

Al arrancar, el contenedor `app` espera a MySQL, aplica las migraciones (`migrate --force`) y guarda en caché la configuración, las rutas y las vistas. La app queda publicada solo en el servidor, en `http://127.0.0.1:8080` (cambie el puerto con `APP_PORT`): desde afuera se entra por el proxy con HTTPS del paso 4.

**Solo la primera vez**, cargue los usuarios, el catálogo, los clientes, los medios de pago y la configuración inicial:

```bash
docker compose exec app php artisan db:seed --force
```

### 4. HTTPS con Caddy

Caddy pide y renueva solo el certificado de Let's Encrypt. Instálelo en el servidor (https://caddyserver.com/docs/install) y deje `/etc/caddy/Caddyfile` así:

```caddyfile
pos.midominio.com {
    reverse_proxy 127.0.0.1:8080
}
```

```bash
sudo systemctl reload caddy
```

Si prefiere nginx como proxy, use `proxy_pass http://127.0.0.1:8080;` con `proxy_set_header Host $host;` y `proxy_set_header X-Forwarded-Proto $scheme;`, y saque el certificado con certbot (ver la opción B).

La app confía en los encabezados `X-Forwarded-*` del proxy (`trustProxies` en `bootstrap/app.php`), así que sabe que la petición original llegó por HTTPS. Por eso nadie debe llegar a la app sin pasar por el proxy: si alguien entra directo al puerto 8080 puede mandar una IP falsa en `X-Forwarded-For` y saltarse el límite de intentos de `/ingresar`. `docker-compose.yml` publica el puerto solo en `127.0.0.1`; no lo cambie a `0.0.0.0`. Ojo: Docker escribe sus propias reglas de iptables y se salta UFW, así que cerrar el puerto en el firewall (`ufw deny 8080`) **no** bloquea un puerto publicado por Docker.

### 5. Actualizar

```bash
cd /opt/pos-facturalatam2
git pull
docker compose up -d --build
```

El contenedor nuevo aplica las migraciones pendientes al arrancar. Los datos de MySQL quedan en el volumen `mysql` y no se pierden al reconstruir.

### Copias de seguridad

```bash
docker compose exec mysql sh -c 'mysqldump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' > respaldo-$(date +%F).sql
```

## B. Sin Docker: nginx + PHP-FPM + MySQL

### 1. Paquetes

```bash
sudo apt update
sudo apt install -y nginx mysql-server git unzip \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl
# Composer
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
# Node 22 para compilar las pantallas
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
```

En Debian, PHP 8.3 viene del repositorio de Ondřej Surý (`packages.sury.org`).

### 2. Base de datos

```bash
sudo mysql -e "CREATE DATABASE pos_facturalatam2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pos'@'localhost' IDENTIFIED BY 'una-clave-larga';
GRANT ALL PRIVILEGES ON pos_facturalatam2.* TO 'pos'@'localhost';"
```

### 3. Código, `.env`, migraciones y pantallas

```bash
sudo git clone <url-del-repositorio> /var/www/pos-facturalatam2
cd /var/www/pos-facturalatam2
sudo cp .env.example .env && sudo nano .env
sudo composer install --no-dev --optimize-autoloader
sudo php artisan key:generate
sudo php artisan migrate --force
sudo php artisan db:seed --force      # solo la primera vez
sudo npm ci || sudo npm install
sudo npm run build
sudo php artisan optimize
```

### 4. Permisos de `storage` y `bootstrap/cache`

PHP-FPM corre como `www-data` y necesita escribir en `storage` (logs, sesiones, vistas compiladas) y en `bootstrap/cache`:

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

El resto del código puede quedar de root, en solo lectura para `www-data`. El `.env` debe poder leerlo `www-data`, pero no cualquier usuario:

```bash
sudo chown root:www-data .env && sudo chmod 640 .env
```

### 5. nginx

`/etc/nginx/sites-available/pos`:

```nginx
server {
    listen 80;
    server_name pos.midominio.com;
    root /var/www/pos-facturalatam2/public;
    index index.php;

    client_max_body_size 10m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_read_timeout 120;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/pos /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

`fastcgi_read_timeout 120` da tiempo a que el API DIAN responda (`APIDIAN_TIMEOUT` es 90 segundos por defecto).

La raíz del sitio debe ser la carpeta `public`. Nunca la raíz del proyecto: ahí está el `.env`.

### 6. HTTPS con certbot

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d pos.midominio.com
```

Certbot agrega el certificado a nginx, redirige HTTP a HTTPS y deja programada la renovación automática.

### 7. Actualizar

```bash
cd /var/www/pos-facturalatam2
sudo php artisan down
sudo git pull
sudo composer install --no-dev --optimize-autoloader
sudo npm ci || sudo npm install
sudo npm run build
sudo php artisan migrate --force
sudo php artisan optimize
sudo chown -R www-data:www-data storage bootstrap/cache
sudo systemctl reload php8.3-fpm
sudo php artisan up
```

### Copias de seguridad

```bash
mysqldump -u pos -p pos_facturalatam2 > respaldo-$(date +%F).sql
```

Prográmelo con `cron` todos los días y guarde las copias fuera del servidor.

## Después de instalar

1. Entre con `admin@pos.test` y cambie las contraseñas de prueba. Mientras no haya una pantalla de usuarios, cámbielas con tinker:

   ```bash
   php artisan tinker
   >>> App\Models\Usuario::where('email', 'admin@pos.test')->first()->update(['password' => 'nueva-clave']);
   ```

   Con Docker, anteponga `docker compose exec app`.
2. En **Configuración**, ponga el NIT del emisor, el prefijo, la resolución y el siguiente número de su resolución de facturación. Deje el TestSetId vacío en producción.
3. Haga una venta de prueba y revise el CUFE y los enlaces al PDF y al XML en el detalle de la venta.
4. Si en la Clase 1 abrió CORS en el servidor del API, ciérrelo: este POS ya no lo necesita.

## Si algo falla

- **Error 500 sin detalle:** revise `storage/logs/laravel.log` (con Docker: `docker compose logs app`).
- **"Permission denied" en storage:** repita el paso de permisos.
- **Las pantallas salen sin estilos:** falta `npm run build`, o falta la carpeta `public/build`.
- **Las ventas quedan en estado Error:** el detalle de la venta muestra el motivo. Revise `APIDIAN_URL` y `APIDIAN_TOKEN` y, después de cambiar el `.env`, ejecute `php artisan config:cache` (con Docker, `docker compose up -d` para recrear el contenedor).
