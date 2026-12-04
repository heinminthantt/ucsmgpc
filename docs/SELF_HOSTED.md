# Self-hosted deployment (deploy/self-hosted branch)

This branch runs on a real server you control. The Vercel demo on `main`
is a separate thing and stays untouched.

## Architecture

| Piece | What it does | Source of truth? |
|---|---|---|
| PostgreSQL | All application data: users, projects, spaces, submissions, reviews, logbook, comments | **Yes** |
| Server disk (`storage/app/public`) | Uploaded files (report PDFs, source ZIPs, images). The database stores paths only | Yes, for files |
| Redis | Cache (public catalog), sessions, queue backend | **No** — safe to flush; it rebuilds from PostgreSQL |
| Nginx + PHP-FPM | Serves the app | — |
| Queue worker | Sends mail, processes queued jobs (`QUEUE_CONNECTION=redis`) | — |
| Cron + Laravel scheduler | Daily deadline reminders (`reminders:send`) | — |

Nothing is stored in a browser. There is no S3 and no serverless anything.

## Requirements

- Ubuntu/Debian server (the commands below assume it), 2 GB RAM minimum
- PHP 8.4+ with extensions: `pgsql`, `redis`, `mbstring`, `xml`, `curl`,
  `zip`, `gd` or `imagick`, `bcmath`, `intl`
- Composer 2, Node 20+ (build-time only), PostgreSQL 15+, Redis 7+
- Nginx

## Install

```bash
sudo apt update
sudo apt install -y php8.4-fpm php8.4-pgsql php8.4-redis php8.4-mbstring \
  php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-bcmath php8.4-intl \
  postgresql redis-server nginx

sudo -u postgres psql -c "CREATE USER ucsmgpc WITH PASSWORD 'choose-a-strong-password';"
sudo -u postgres psql -c "CREATE DATABASE ucsmgpc OWNER ucsmgpc;"

git clone https://github.com/heinminthantt/ucsmgpc.git /var/www/ucsmgpc
cd /var/www/ucsmgpc
git checkout deploy/self-hosted

cp .env.example .env   # then edit: APP_URL, DB_PASSWORD, SMTP, APP_DEBUG=false
php artisan key:generate

composer install --no-dev --optimize-autoloader
npm ci && npm run build

php artisan migrate --force
php artisan db:seed --force        # reference data only in production
php artisan storage:link           # exposes storage/app/public at /storage

# First admin: set ADMIN_EMAIL + ADMIN_PASSWORD in .env BEFORE the seed
# above, log in once, then remove them from .env.

sudo chown -R www-data:www-data storage bootstrap/cache
```

## Performance switches (do these, they are the point of this branch)

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan icons:cache   # if available
```

PHP-FPM / OPcache (`/etc/php/8.4/fpm/php.ini`):

```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0   ; safe because deploys run cache clears below
```

Redis is already wired by `.env.example`: `CACHE_STORE=redis`,
`SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`. The public catalog
search/show responses are cached for 5 minutes with a self-invalidating
version key, so approvals and publishes appear immediately.

## Nginx

```nginx
server {
    listen 80;
    server_name catalog.example.edu.mm;
    root /var/www/ucsmgpc/public;

    index index.php;
    client_max_body_size 110M;   # final ZIP limit is 100 MB

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
```

Then `certbot --nginx -d catalog.example.edu.mm` for HTTPS.

## Queue worker (systemd)

`/etc/systemd/system/ucsmgpc-queue.service`:

```ini
[Unit]
Description=UCSMGY Catalog queue worker
After=network.target postgresql.service redis-server.service

[Service]
User=www-data
WorkingDirectory=/var/www/ucsmgpc
ExecStart=/usr/bin/php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl enable --now ucsmgpc-queue
```

(A Supervisor config with `command=php /var/www/ucsmgpc/artisan queue:work redis ...`
works equally well.)

## Scheduler (cron)

```cron
* * * * * www-data cd /var/www/ucsmgpc && php artisan schedule:run >> /dev/null 2>&1
```

This drives the daily deadline reminders defined in `routes/console.php`.

## Updating

```bash
cd /var/www/ucsmgpc
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo systemctl restart ucsmgpc-queue php8.4-fpm
```

## Local development with Docker

`docker-compose.yml` in the repo root starts PostgreSQL, Redis and
Mailpit (catches outgoing mail at http://localhost:8025):

```bash
docker compose up -d
cp .env.example .env   # set DB_HOST=127.0.0.1, MAIL_HOST=127.0.0.1, MAIL_PORT=1025, MAIL_SCHEME=null
php artisan key:generate && php artisan migrate --seed && php artisan storage:link
php artisan serve
```

For local dev you may switch `CACHE_STORE`/`SESSION_DRIVER` back to
`database` if you do not want Redis in the loop; production should keep
Redis.

## Backups (the part that actually matters)

- Nightly `pg_dump ucsmgpc` to off-server storage.
- Nightly tar of `storage/app/public` (the uploaded files) to the same
  place. Database and files must be backed up together; either alone is
  only half the system.
- Redis needs **no** backup.
