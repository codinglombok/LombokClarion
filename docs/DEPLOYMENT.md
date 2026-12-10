# LombokClarion — Deployment Guide

Supporting files already in the repo:
`Dockerfile` (multi-stage: `base` FPM + `worker` + `cloudrun` targets) ·
`docker-compose.yml` (app + nginx + worker + Postgres) · `deploy/nginx.conf` ·
`deploy/lombokclarion-worker.service` · `.github/workflows/ci.yml` ·
`.github/workflows/pages.yml` ·
`.dockerignore` · `.env.example`.

**Cross-target principles (from spec §5–§8):**
1. `php bin/lombokclarion optimize` runs AT BUILD/deploy time — producing
   `storage/services.compiled.php`, `storage/config.compiled.php`, hashed
   `public/assets/*` + manifest. Never commit these artifacts; regenerate each deploy.
2. Run `migrate` under a **higher-privileged DB role** (DDL); the app runtime only
   needs SELECT/INSERT/UPDATE/DELETE (least privilege, §7).
3. `/assets/*` is served by the web server/CDN directly with
   `Cache-Control: immutable` (nginx.conf already does this) —
   `StaticAssetsMiddleware` is a dev fallback only.
4. Secrets (`APP_KEY`, DB credentials) via env/secret manager, never in the repo.
   `APP_KEY` MUST be set in non-local environments: since #44 the app refuses to
   boot with a missing/default/short key (generate: `openssl rand -hex 32`).
5. First admin user (there is no register route by design):
   `LOMBOKCLARION_PASSWORD='...' php bin/lombokclarion user:create admin@example.com`
   — password via env, never argv (argv is visible in `ps` and shell history).
6. **Rate limiting is runtime-sensitive (finding LK-B02).** The in-memory
   store resets on EVERY request under FPM/php -S/cgi (the container is
   rebuilt per request), so limits and login lockouts would be a silent no-op.
   The framework now auto-picks the DB-backed store (`rate_limit_buckets`,
   created by `migrate`) on per-request runtimes; memory is used only on
   long-running runtimes (Swoole/Roadrunner). `doctor --deep` warns when the
   binding is memory-backed without justification. For horizontal scale across
   many machines, bind a Redis implementation of `RateLimitStore`.

## Local dev server (U-S1-6)
The #44 guard treats a MISSING `APP_ENV` as production and refuses to boot —
fail-safe, so a forgotten env file cannot silently run with the public dev key.
The intended dev invocation is one command, on every OS (bash, CMD, PowerShell):

```sh
php bin/lombokclarion serve                 # http://127.0.0.1:8080
php bin/lombokclarion serve --port=8081     # port busy? pick another
```

`serve` runs `php -S` with the right docroot and a router script for you —
the old hand-typed form (`APP_ENV=local APP_KEY=$(openssl rand -hex 32)
php -S localhost:8000 -t public`) is bash syntax that FAILS in CMD and
PowerShell, which is exactly why the command exists (finding D4).
`key:generate` + `.env` cover the env part. `serve` is DEV ONLY: `php -S` is
single-threaded and unhardened — production is nginx+FPM, Docker, or
serverless below.

(or copy `.env.example` to `.env` first — same effect, persists across runs).

## Laragon (Windows)

Laragon is the most common local stack in Indonesia and ships **Apache +
MySQL by default**. Three things to know:

**1. URLs — use a vhost, never a sub-directory.**

- Auto-vhost: Laragon creates `http://<folder>.test/` automatically (docroot =
  project root). The ROOT `.htaccess` (added in finding D1) maps everything
  into `public/` and the framework's own `public/.htaccess` finishes the
  front-controller rewrite — zero configuration.
- Custom vhost with docroot = `public/`: also works out of the box.
- `http://localhost/<folder>/` (sub-directory) is **NOT supported** — routes
  match the full request path and asset URLs are absolute. With
  `APP_ENV=local` the app now DETECTS this shape and fails with one
  actionable message naming the fix (`DevInstallGuard`, finding D3.1) instead
  of a stream of 404s.
- No vhost at all? `php bin/lombokclarion serve`.

**2. Which 404 is which.**

- A plain serif **"Not Found" Apache page** = the request never reached the
  app: docroot/rewrite is wrong → check that `.htaccess` files exist and
  `AllowOverride` permits them.
- A **themed, branded 404 page** = the app received the request and genuinely
  has no route for it (a framework verdict, not a web-server one).

**3. MySQL / MariaDB (Laragon's default DB).**

```
CREATE DATABASE my_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

then switch `.env` from the SQLite block to the ready-made MySQL block
(`DB_DRIVER=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=my_app`,
`DB_USERNAME=root`, empty `DB_PASSWORD=` — Laragon's root has none, and an
empty password is preserved, not treated as unset). `DB_DRIVER` is honoured
by boot AND `doctor` (finding D7): `doctor` checks `pdo_mysql` for this
driver and runs TWO live probes with a 3-second timeout — (a) the server
answers (failure = server down / host wrong → Start All), (b) the database
exists and the credentials match (failure = CREATE DATABASE / wrong
password). Two different symptoms, two different fixes, named by the same
command. `DB_DRIVER=mariadb` behaves identically (same DDL grammar, same
`pdo_mysql` extension).

The rest of the bootstrap chain is identical on Windows (no bash-only
syntax anywhere): `key:generate` → `migrate` → `seed` (demo) or
`LOMBOKCLARION_PASSWORD=... user:create` (real account) → `optimize` →
`serve` or the vhost. One PHP-build note (finding D5): `user:create` needs
Argon2id — if this PHP build lacks it, the command says so BEFORE touching
the database, with the exact Laragon fix (Menu > PHP > Version > a build
with sodium, or remove `;` from `extension=sodium` in php.ini), instead of
throwing a raw exception.

## Rollback runbook
Order matters: **backup before migrate, every deploy**.
1. Before `migrate`: copy the database (`cp storage/database.sqlite storage/backup-$(date +%s).sqlite`
   for SQLite; `pg_dump`/`mysqldump` otherwise).
2. Schema rollback: `php bin/lombokclarion migrate:rollback` (last one) or
   `--steps=N` / `--connection=NAME`. This runs each migration's `down()`,
   newest first, and un-records it — SCHEMA only: a `down()` that drops a
   table drops its rows, which is what step 1 protects against.
3. Code rollback: redeploy the previous artifact, then re-run
   `php bin/lombokclarion optimize` — the compiled route index is
   fingerprinted against the route table and will refuse to serve stale
   (that refusal is a feature; the fix is re-running optimize, not deleting
   the check).
4. If a migration class was deleted between deploys, `migrate:rollback`
   refuses (it will not guess) — restore from the step-1 backup instead.
5. Sandbox note: this repo uses an `autoload.php` shim because the build environment
   had no Packagist access. In the real world: remove the shim, run
   `composer install --no-dev --optimize-autoloader`, change
   `require autoload.php` → `vendor/autoload.php` (every per-package composer.json
   is already correct).

---

## 1. GitHub
```bash
cd lombokclarion
git init && git add -A && git commit -m "LombokClarion v1"
gh repo create youruser/lombokclarion --private --source=. --push
```
CI (`.github/workflows/ci.yml`) automatically runs the full test suite, the
domain-boundary check, `optimize`, `audit:security`, and `audit:sql --explain` —
exactly the local quality gates. ColdStartTest is part of the suite, so a
cold-start regression fails CI (§5).
**Releasing (PHP)**: no registry secret is needed here. Pushing a `v*` tag runs
`.github/workflows/split.yml`, which mirrors every package (and the tag) to the
read-only `codinglombok/<pkg>` repos; Packagist picks the versions up from there
(setup steps: `docs/RELEASE-PLAYBOOK.md` §3). npm publishing was removed on
2026-12-10 — this is a PHP framework, not an npm package.
**GitHub Pages**: Settings → Pages → Source = "GitHub Actions"; every push touching
`docs/**` or `README.md` rebuilds and deploys the static docs site.

## 2. VPS (Ubuntu 24.04 — nginx + PHP-FPM + systemd worker)
```bash
sudo apt install -y nginx php8.3-fpm php8.3-sqlite3 php8.3-pgsql git
sudo git clone https://github.com/youruser/lombokclarion /var/www/lombokclarion
cd /var/www/lombokclarion
sudo cp .env.example .env && sudo nano .env        # APP_ENV=production, APP_DEBUG=false, APP_KEY=...
sudo -u www-data php bin/lombokclarion migrate     # ideally with a separate migration DB role
sudo -u www-data php bin/lombokclarion optimize
sudo cp deploy/nginx.conf /etc/nginx/sites-available/lombokclarion
# edit: fastcgi_pass unix:/run/php/php8.3-fpm.sock; root /var/www/lombokclarion/public;
sudo ln -s /etc/nginx/sites-available/lombokclarion /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo cp deploy/lombokclarion-worker.service /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now lombokclarion-worker
```
Redeploy = `git pull && php bin/lombokclarion migrate && php bin/lombokclarion
optimize && systemctl restart php8.3-fpm lombokclarion-worker`. TLS: `certbot --nginx`.

## 3. Docker (local / any registry)
```bash
export APP_KEY=$(openssl rand -hex 32) DB_PASSWORD=$(openssl rand -hex 16)
docker compose up -d --build        # web :80, app (fpm), worker, postgres
docker compose exec app php bin/lombokclarion migrate
```
The `base` image runs `optimize` at build time (opcache `validate_timestamps=0` —
immutable code, per §5). The `worker` target runs `work --loop`. Push:
`docker build -t registry/you/lombokclarion:1.0 . && docker push ...`.

## 4. Google Cloud (Cloud Run — the most "serverless-first" aligned path)
Cloud Run needs one HTTP-listening container; use the `cloudrun` stage:
```bash
gcloud artifacts repositories create app --repository-format=docker --location=asia-southeast2
gcloud builds submit --tag asia-southeast2-docker.pkg.dev/PROJECT/app/lombokclarion
gcloud run deploy lombokclarion \
  --image asia-southeast2-docker.pkg.dev/PROJECT/app/lombokclarion \
  --region asia-southeast2 --allow-unauthenticated \
  --set-secrets APP_KEY=app-key:latest \
  --set-env-vars APP_ENV=production,DB_DRIVER=pgsql
```
DB: Cloud SQL Postgres + connection pooling is **mandatory** (PgBouncer/Cloud SQL
connector) — spec §5 calls this a near-mandatory FaaS pairing. Worker: deploy the
`worker` image as a scheduled Cloud Run **Job** (Cloud Scheduler → one-shot `work`
drain) or a min-instances=1 service for `--loop`.
Migrations: a one-off Cloud Run Job running `php bin/lombokclarion migrate`.

## 5. AWS
**Option A — ECS Fargate (most direct):** push the image to ECR; a task definition
with two containers (nginx + FPM app sharing the `public/` volume) or the
single-container `cloudrun` stage behind an ALB; a separate service for `worker`.
RDS Postgres + RDS Proxy (pooling, §5).
```bash
aws ecr create-repository --repository-name lombokclarion
docker build -t ACCT.dkr.ecr.REGION.amazonaws.com/lombokclarion:1.0 . && docker push ...
```
**Option B — Lambda (true edge/serverless):** use the Bref runtime
(`bref/php-83-fpm`) with `public/index.php` as the handler; the existing
`FunctionAdapter` was designed for exactly this — a thin per-provider shim
translates the API Gateway event → `Request`. Run `optimize` in CI before
`serverless deploy`; ColdStartTest keeps the ~5ms budget honest. Queue: swap
`DatabaseQueueStore` for an SQS-backed `QueueStore` implementation (the interface
provides the seam) + an SQS-triggered Lambda worker.
**Option C — EC2:** identical to the VPS section.

## 6. DigitalOcean
**Droplet:** identical to the VPS section (Ubuntu). **App Platform (Dockerfile-based):**
```yaml
# .do/app.yaml
name: lombokclarion
services:
  - name: web
    dockerfile_path: Dockerfile        # use the cloudrun stage (single HTTP container)
    http_port: 8080
    envs: [{ key: APP_KEY, type: SECRET }, { key: APP_ENV, value: production }]
workers:
  - name: queue
    dockerfile_path: Dockerfile        # worker target
databases: [{ name: db, engine: PG }]
```
`doctl apps create --spec .do/app.yaml`. DO Managed Postgres ships built-in
PgBouncer pooling — enable it (§5). Migrations via an App Platform job/console.

---

## Post-deploy checklist (every target)
```bash
curl -I https://host/                    # 200 + SecurityHeaders (CSP/XFO/HSTS)
curl -I https://host/assets/<hash>.css   # 200 + Cache-Control: immutable
curl -X POST https://host/widgets        # 419 (CSRF active)
php bin/lombokclarion audit:security     # clean (verifies APP_DEBUG=false)
```
