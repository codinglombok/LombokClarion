# LombokClarion — Panduan Deployment

> 🌐 Terjemahan Bahasa Indonesia dari [../DEPLOYMENT.md](../DEPLOYMENT.md).
> Dokumen kanonik adalah versi Inggris; bila keduanya berbeda, versi Inggris yang berlaku.
> Mengikuti versi EN per: seksi "Unreleased — DX feedback response (2026-12-02)".
> Kebijakan bahasa dokumen: [docs/i18n/README.md](i18n/README.md).

Berkas pendukung yang sudah ada di repo:
`Dockerfile` (multi-stage: `base` FPM + `worker` + `cloudrun`) ·
`docker-compose.yml` (app + nginx + worker + Postgres) · `deploy/nginx.conf` ·
`deploy/lombokclarion-worker.service` · `.github/workflows/ci.yml` ·
`.github/workflows/pages.yml` ·
`.dockerignore` · `.env.example`.

**Prinsip lintas-target (dari spesifikasi §5–§8):**
1. `php bin/lombokclarion optimize` berjalan SAAT BUILD/deploy — menghasilkan
   `storage/services.compiled.php`, `storage/config.compiled.php`, aset
   ber-hash `public/assets/*` + manifest. Jangan pernah commit artefak ini;
   regenerasi setiap deploy.
2. Jalankan `migrate` dengan **role DB ber-privilege lebih tinggi** (DDL);
   runtime aplikasi hanya butuh SELECT/INSERT/UPDATE/DELETE (least privilege, §7).
3. `/assets/*` dilayani web server/CDN langsung dengan
   `Cache-Control: immutable` (nginx.conf sudah begitu) —
   `StaticAssetsMiddleware` hanya fallback dev.
4. Secret (`APP_KEY`, kredensial DB) via env/secret manager, tidak pernah di repo.
   `APP_KEY` WAJIB di environment non-local: sejak #44 aplikasi menolak boot
   dengan key yang hilang/default/pendek (buat: `openssl rand -hex 32` atau
   `php bin/lombokclarion key:generate`).
5. User admin pertama (sengaja tidak ada route register):
   `LOMBOKCLARION_PASSWORD='...' php bin/lombokclarion user:create admin@example.com`
   — password via env, bukan argv (argv terlihat di `ps` dan shell history).

## Dev server lokal (U-S1-6)
Guard #44 memperlakukan `APP_ENV` yang HILANG sebagai production dan menolak
boot — fail-safe, agar berkas env yang terlupa tidak bisa diam-diam berjalan
dengan dev key publik. Invokasi dev yang dimaksud adalah satu command, di semua
OS (bash, CMD, PowerShell):

```sh
php bin/lombokclarion serve                 # http://127.0.0.1:8080
php bin/lombokclarion serve --port=8081     # port dipakai? pilih yang lain
```

`serve` menjalankan `php -S` dengan docroot dan router script yang benar —
bentuk lama yang diketik tangan (`APP_ENV=local APP_KEY=$(openssl rand -hex 32)
php -S localhost:8000 -t public`) adalah sintaks bash yang GAGAL di CMD dan
PowerShell, itulah kenapa command ini ada (temuan D4). `key:generate` + `.env`
menutup bagian env. `serve` HANYA UNTUK DEV: `php -S` single-threaded dan tanpa
pengamanan — produksi tetap nginx+FPM, Docker, atau serverless di bawah.

(atau salin `.env.example` ke `.env` lebih dulu — efek sama, persisten antar run).

## Laragon (Windows)

Laragon adalah stack lokal paling umum di Indonesia dan bawaannya **Apache +
MySQL**. Tiga hal yang perlu diketahui:

**1. URL — pakai vhost, jangan sub-direktori.**

- Auto-vhost: Laragon otomatis membuat `http://<folder>.test/` (docroot =
  root proyek). `.htaccess` ROOT (ditambahkan pada temuan D1) memetakan semua
  request ke `public/` dan `public/.htaccess` milik framework melanjutkan
  rewrite front-controller — tanpa konfigurasi apa pun.
- Vhost kustom dengan docroot = `public/`: juga langsung jalan.
- `http://localhost/<folder>/` (sub-direktori) **TIDAK didukung** — route
  mencocokkan path request penuh dan URL aset absolut. Dengan `APP_ENV=local`
  aplikasi kini MENGDETEKSI bentuk ini dan gagal dengan satu pesan yang
  menyinggung perbaikannya (`DevInstallGuard`, temuan D3.1) alih-alih deretan 404.
- Tidak ada vhost sama sekali? `php bin/lombokclarion serve`.

**2. 404 yang mana, punya siapa.**

- Halaman **"Not Found" Apache** yang polos serif = request tidak pernah
  sampai ke aplikasi: docroot/rewrite salah → periksa bahwa berkas
  `.htaccess` ada dan `AllowOverride` mengizinkannya.
- Halaman **404 ber-tema/framework** = aplikasi MENERIMA request dan memang
  tidak punya route itu (putusan framework, bukan web server).

**3. MySQL / MariaDB (DB bawaan Laragon).**

```
CREATE DATABASE my_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

lalu alihkan `.env` dari blok SQLite ke blok MySQL siap-copy (`DB_DRIVER=mysql`,
`DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=my_app`, `DB_USERNAME=root`,
`DB_PASSWORD=` kosong — root Laragon memang tanpa password, dan password
kosong DIPERTAHANKAN, bukan dianggap tidak di-set). `DB_DRIVER` dihormati oleh
boot DAN `doctor` (temuan D7): `doctor` memeriksa `pdo_mysql` untuk driver ini
dan menjalankan DUA probe langsung dengan timeout 3 detik — (a) server
menjawab (gagal = server mati / host salah → Start All), (b) database ada dan
kredensial cocok (gagal = CREATE DATABASE / password salah). Dua gejala
berbeda, dua perbaikan berbeda, dinamakan oleh command yang sama.
`DB_DRIVER=mariadb` berperilaku identik (grammar DDL sama, ekstensi
`pdo_mysql` sama).

Rantai bootstrap sisanya identik di Windows (tidak ada sintaks khusus bash di
mana pun): `key:generate` → `migrate` → `seed` (demo) atau
`LOMBOKCLARION_PASSWORD=... user:create` (akun asli) → `optimize` → `serve`
atau vhost. Satu catatan build PHP (temuan D5): `user:create` butuh Argon2id —
bila build PHP ini tidak memilikinya, command mengatakannya SEBELUM
menyentuh database, dengan perbaikan Laragon persisnya (Menu > PHP > Version >
build dengan sodium, atau hapus `;` pada `extension=sodium` di php.ini),
alih-alih melempar exception mentah.

## 1. GitHub
```bash
cd lombokclarion
git init && git add -A && git commit -m "LombokClarion v1"
gh repo create youruser/lombokclarion --private --source=. --push
```
CI (`.github/workflows/ci.yml`) otomatis menjalankan test suite penuh, cek
domain-boundary, `optimize`, `audit:security`, dan `audit:sql --explain` —
tepat seperti quality gate lokal. ColdStartTest bagian dari suite, jadi
regresi cold-start gagalkan CI (§5). Ada juga job CI Windows (temuan D12).
**Rilis (PHP)**: tidak perlu secret registry di sini. Push tag `v*` menjalankan
`.github/workflows/split.yml`, yang me-mirror setiap package (dan tag-nya) ke
repo read-only `codinglombok/<pkg>`; Packagist mengambil versi dari sana
(langkah setup: `docs/RELEASE-PLAYBOOK.md` §3). Publikasi npm dihapus pada
2026-12-10 — ini framework PHP, bukan paket npm.
**GitHub Pages**: Settings → Pages → Source = "GitHub Actions"; setiap push
yang menyentuh `docs/**` atau `README.md` membangun ulang dan men-deploy situs
dokumen statis.

## 2. VPS (Ubuntu 24.04 — nginx + PHP-FPM + worker systemd)
```bash
sudo apt install -y nginx php8.3-fpm php8.3-sqlite3 php8.3-pgsql git
sudo git clone https://github.com/youruser/lombokclarion /var/www/lombokclarion
cd /var/www/lombokclarion
sudo cp .env.example .env && sudo nano .env        # APP_ENV=production, APP_DEBUG=false, APP_KEY=...
sudo -u www-data php bin/lombokclarion migrate     # idealnya dengan role DB migration terpisah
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

## 3. Docker (lokal / registry apa pun)
```bash
export APP_KEY=$(openssl rand -hex 32) DB_PASSWORD=$(openssl rand -hex 16)
docker compose up -d --build        # web :80, app (fpm), worker, postgres
docker compose exec app php bin/lombokclarion migrate
```
Image `base` menjalankan `optimize` saat build (opcache `validate_timestamps=0` —
kode immutable, per §5). Target `worker` menjalankan `work --loop`. Push:
`docker build -t registry/you/lombokclarion:1.0 . && docker push ...`.

## 4. Google Cloud (Cloud Run — paling sejalan "serverless-first")
Cloud Run butuh satu kontainer yang listen HTTP; pakai stage `cloudrun`:
```bash
gcloud artifacts repositories create app --repository-format=docker --location=asia-southeast2
gcloud builds submit --tag asia-southeast2-docker.pkg.dev/PROJECT/app/lombokclarion
gcloud run deploy lombokclarion \
  --image asia-southeast2-docker.pkg.dev/PROJECT/app/lombokclarion \
  --region asia-southeast2 --allow-unauthenticated \
  --set-secrets APP_KEY=app-key:latest \
  --set-env-vars APP_ENV=production,DB_DRIVER=pgsql
```
DB: Cloud SQL Postgres + connection pooling **wajib** (PgBouncer/Cloud SQL
connector) — §5 menyebut ini pasangan nyaris-wajib untuk FaaS. Worker: deploy
image `worker` sebagai Cloud Run **Job** terjadwal (Cloud Scheduler → drain
`work` sekali-jalan) atau service min-instances=1 untuk `--loop`.
Migration: satu Cloud Run Job yang menjalankan `php bin/lombokclarion migrate`.

## 5. AWS
**Opsi A — ECS Fargate (paling langsung):** push image ke ECR; task definition
dengan dua kontainer (nginx + FPM app berbagi volume `public/`) atau
kontainer tunggal stage `cloudrun` di belakang ALB; service terpisah untuk worker.
RDS Postgres + RDS Proxy (pooling, §5).
```bash
aws ecr create-repository --repository-name lombokclarion
docker build -t ACCT.dkr.ecr.REGION.amazonaws.com/lombokclarion:1.0 . && docker push ...
```
**Opsi B — Lambda (edge/serverless sejati):** pakai runtime Bref
(`bref/php-83-fpm`) dengan `public/index.php` sebagai handler; `FunctionAdapter`
yang ada dirancang tepat untuk ini — shim tipis per-provider menerjemahkan event
API Gateway → `Request`. Jalankan `optimize` di CI sebelum `serverless deploy`;
ColdStartTest menjaga anggaran ~5ms tetap jujur. Queue: ganti
`DatabaseQueueStore` dengan implementasi `QueueStore` berbasis SQS (interface
menyediakan seam-nya) + worker Lambda terpicu SQS.
**Opsi C — EC2:** identik dengan seksi VPS.

## 6. DigitalOcean
**Droplet:** identik dengan seksi VPS (Ubuntu). **App Platform (berbasis Dockerfile):**
```yaml
# .do/app.yaml
name: lombokclarion
services:
  - name: web
    dockerfile_path: Dockerfile        # pakai stage cloudrun (kontainer HTTP tunggal)
    http_port: 8080
    envs: [{ key: APP_KEY, type: SECRET }, { key: APP_ENV, value: production }]
workers:
  - name: queue
    dockerfile_path: Dockerfile        # target worker
databases: [{ name: db, engine: PG }]
```
`doctl apps create --spec .do/app.yaml`. DO Managed Postgres membawa pooling
PgBouncer bawaan — aktifkan (§5). Migration via job/console App Platform.

---

## Checklist pasca-deploy (semua target)
```bash
curl -I https://host/                    # 200 + SecurityHeaders (CSP/XFO/HSTS)
curl -I https://host/assets/<hash>.css   # 200 + Cache-Control: immutable
curl -X POST https://host/widgets        # 419 (CSRF aktif)
php bin/lombokclarion audit:security     # bersih (memastikan APP_DEBUG=false)
```
