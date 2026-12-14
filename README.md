# LawQik backend and admin panel

This repository contains the Laravel API, PostgreSQL migrations and Blade admin panel. The two Flutter apps connect to the hosted API.

## Deploy to a VPS

You need a Linux VPS with Docker Engine and the Docker Compose plugin, a hostname pointing to the VPS, and inbound TCP ports 80 and 443. Caddy uses the hostname to obtain and renew its HTTPS certificate.

### First deployment

Run these commands from the repository root on the VPS. Keep the environment file and generated credentials private.

```sh
cp .env.example .env
chmod 600 .env
```

Edit `.env` on the server and set the following values.

| Variable | Value |
| --- | --- |
| `SITE_DOMAIN` | Your staging hostname without a scheme, such as `staging.example.com` |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_KEY` | Generate the value with `printf 'base64:'; openssl rand -base64 32` and keep it stable across deployments |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Choose database and user names. Generate the password with `openssl rand -hex 24` |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Choose an app ID and generate independent random key and secret values |
| `LOG_LEVEL` | `info` |
| `MAIL_MAILER` and SMTP settings | Configure these for email verification when ready |
| `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` | Use staging test credentials for payment checks |

Compose supplies the internal database, Redis and Reverb addresses. Use the local file disk for uploads. Configure TURN for calls across mobile networks and push credentials for background notifications when testing those integrations.

```sh
docker compose build app
docker compose up -d --wait postgres redis
docker compose run --rm app php artisan migrate --seed --force
docker compose run --rm app php artisan user:create-admin you@example.com "LawQik Admin"
docker compose up -d
docker compose ps
```

The admin command prints a generated initial password in the server terminal. Open `/admin/login` on your hostname. Check `/api/v1/health` and then sign in on each mobile app. The production seed adds reference data, roles and prices. Create staging users and sample publications through the apps and admin portal.

### Use Deployzy or another hosted PostgreSQL database

Laravel accepts a private `DB_URL` or `DATABASE_URL` for both PostgreSQL connections. Deployzy injects `DATABASE_URL` when a database is attached to the project. Leave `DB_URL` unset if you want Laravel to use that injected value. Keep database URLs in the platform's private environment variables or the server's ignored `.env`. [Deployzy database documentation](https://deployzy.com/docs/api/databases)

For a public database endpoint, use a TLS-enabled URL with `sslmode=require`. Ask the host for a TLS endpoint or use an approved private connection if the endpoint does not support TLS. Verify the target database before running migrations.

If you run the VPS stack with external PostgreSQL, use Docker Compose 2.24.4 or later and include the managed database override on every Compose command. After configuring `DB_URL` or `DATABASE_URL` privately, run the following on the VPS.

```sh
export COMPOSE_FILE=compose.yaml:compose.managed-db.yaml
docker compose build app
docker compose up -d --wait redis
docker compose run --rm app php artisan migrate:status
docker compose run --rm app php artisan migrate --seed --force
docker compose run --rm app php artisan user:create-admin you@example.com "LawQik Admin"
docker compose up -d
```

Use `migrate --force` for updates to an initialized database. On an empty database, `migrate:status` can report that the migrations table does not exist. The seed sets up reference data and prices. Copying an existing database is a separate operation that requires reviewing which records and associated files should move.

### Connect the Flutter apps

Both apps default to `https://lawqik-production.up.railway.app/api/v1`. A build can target another host with `API_BASE_URL`. For realtime features, set `API_WS_URL` and `REVERB_APP_KEY` for your running Reverb service. Run the following from each Flutter app folder when overriding the host.

```sh
flutter run --dart-define=API_BASE_URL=https://YOUR_HOST/api/v1 --dart-define=API_WS_URL=wss://YOUR_HOST --dart-define=REVERB_APP_KEY=YOUR_PUBLIC_KEY
```

For local Android testing, use `--dart-define=API_BASE_URL=http://127.0.0.1:8000/api/v1` with USB port forwarding or substitute `10.0.2.2` for the Android emulator. Clear a saved client debug server override with **Use default** on its login screen.

### Run the HTTP container on Vercel

Use the root Dockerfile with Vercel's Container preset. Set `APP_URL` to your public HTTPS URL and leave `CADDY_SITE_ADDRESS` unset. The image listens on the HTTP port set by `PORT` or port 80 by default. Vercel handles public HTTPS. The VPS Compose stack sets the Caddy hostname separately so it can manage HTTPS itself.

Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` and your private PostgreSQL connection variables on the project. A Dockerfile-only deployment starts the HTTP service with broadcasting disabled and Laravel logs sent to the platform logs. If the platform has an explicit `BROADCAST_CONNECTION=reverb` setting, supply its credentials and endpoint or remove the setting while checking the HTTP API. The VPS Compose stack already sets the Reverb connection. Reverb, the queue worker and scheduled jobs require separate services for the full app.

### Apply updates

Back up PostgreSQL, the `app-storage` volume and the server environment file before upgrades. Keep these backups private. The Compose project uses named volumes for database records, uploads, Redis and certificates. Avoid removing volumes during a redeploy.

```sh
git pull --ff-only
docker compose build app
docker compose run --rm app php artisan migrate --force
docker compose up -d --force-recreate app queue scheduler reverb
```

Use `docker compose logs --tail=100 app queue scheduler reverb` to check service startup. See the [Laravel deployment guide](https://laravel.com/docs/13.x/deployment) and [Reverb deployment guide](https://laravel.com/docs/13.x/reverb#running-reverb-in-production).
