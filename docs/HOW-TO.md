# HOW-TO — Menjalankan LombokClarion untuk Pengembangan Web

> Panduan operasional lengkap: setup fresh clone, Windows/Laragon, troubleshooting
> setiap error yang terdokumentasi, dan perintah harian. Versi dicetak dari
> audit 2026-11-28 terhadap incident nyata (500 di `localhost:8000`, Avast
> IDP.Generic, 1 test gagal di Windows).

---

## 0. Ringkasan cepat (fresh clone, semua OS)

```bash
git clone https://github.com/codinglombok/LombokClarion.git
cd LombokClarion

php bin/lombokclarion key:generate   # 1) buat .env (APP_ENV=local + APP_KEY acak 64-hex)
php bin/lombokclarion migrate        # 2) buat storage/database.sqlite + tabel
php bin/lombokclarion optimize       # 3) compile config/services/routes + publish assets
php bin/lombokclarion doctor         # 4) verifikasi: PHP, ekstensi, env, DB, izin folder
php -S localhost:8000 -t public      # 5) jalankan dev server
```

Buka `http://localhost:8000` — HARUS 200. Jika bukan, lompat ke §5 Troubleshooting.

Aturan penting: **tanpa `.env` (atau env `APP_ENV` + `APP_KEY`), server sengaja
memberi 500**. Itu guard keamanan (#44), bukan bug: `APP_ENV` yang tidak diset
dianggap production, dan `APP_KEY` bawaan yang publik tidak boleh jadi HMAC
secret token login & CSRF. `key:generate` menyelesaikannya satu perintah di
semua OS.

---

## 1. Windows + Laragon (path yang dipakai user)

### 1a. PERSIAPAN: antivirus SEBELUM extract (jangan dilewati)

Avast/Windows Defender kadang mengkarantina `tests\run-all.php` sebagai
`IDP.Generic`. Ini **false positive heuristik** — pola "PHP yang men-enumerate
folder lalu me-require file secara dinamis + mengikat closure" memicu deteksi
generik (runner test custom tidak punya reputasi whitelist seperti PHPUnit).
Tidak ada payload jahat: silakan baca isinya, hanya menjalankan file
`tests/*Test.php` milik repo sendiri.

**Langkah (Avast, dari screenshot incident 28 Nov):**

1. Buka Avast → **Protection → Quarantine**.
2. Centang baris `run-all.php` (`C:\laragon\www\LombokClarion\tests\run-all.php`,
   threat `IDP.Generic`) → **Restore** (jangan Delete).
3. Tambahkan exclusion permanen agar tidak terulang:
   **Menu → Settings → General → Exceptions → Add exception** → isi folder:
   - `C:\laragon\www\LombokClarion` (minimal), atau `C:\laragon\www` bila Anda
     memanggil banyak project lokal.
4. Kalau file di-quarantine ulang saat extract zip: lakukan exclusion dulu
   (langkah 3), baru extract, lalu restore dari Quarantine.
5. Windows Defender (jika aktif, bukan Avast): **Virus & threat protection →
   Manage settings → Exclusions → Folder** → tambahkan folder project.

> Kenapa file ini memicu AV padahal framework aman: antivirus heuristik
> menganggap "script yang mengumpulkan banyak file lalu mengeksekusi isinya"
> mirip malware. Kami memilih TIDAK menyamarkan pola runner hanya demi AV
> (obfuskasi justru menaikkan skor mencurigakan); exclusion folder development
> adalah praktik standar untuk semua PHP tooling lokal.

### 1b. Bersihkan warning `Unable to load dynamic library`

Log Anda menunjukkan 4 extension tidak ditemukan saat startup PHP
(`bcmath`, `redis`, `xml`, `imagick`). Ini konfigurasi `php.ini` Laragon —
bukan bug framework (framework TIDAK membutuhkan keempatnya). Dua pilihan:

**Pilihan ringan (hapus warning):** buka
`C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.ini`, temukan dan beri tanda
`;` (komentar) pada baris:

```ini
;extension=redis
;extension=imagick
;extension=xml
;extension=bcmath   ; cek dulu: jika php_bcmath.dll ADA di folder ext\, biarkan aktif
```

Catatan: `xml` memang TIDAK ada sebagai `php_xml.dll` di build Windows —
`libxml`, `simplexml`, `dom` sudah built-in; baris ini selalu warning dan aman
dihapus. `redis`/`imagick` hanya perlu jika Anda benar-benar memakai driver
tersebut (installer DLL terpisah).

**Pilihan lengkap (pakai extension-nya):** download `php_redis.dll` /
`php_imagick.dll` yang cocok (PHP 8.3, VS16, x64, TS/NTS sesuai build Laragon)
ke folder `ext\`, lalu biarkan baris `extension=` tetap ada.

Pastikan extension yang WAJIB aktif (doctor akan mengecek):
`pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `fileinfo`, `tokenizer`, `dom`.
Laragon umumnya sudah mengaktifkan semuanya secara default.

### 1c. Setup framework di Laragon

Buka **Terminal Laragon** (Menu → Terminal) agar `php` tersedia di PATH:

```bat
cd C:\laragon\www\LombokClarion

php bin\lombokclarion key:generate
php bin\lombokclarion migrate
php bin\lombokclarion optimize
php bin\lombokclarion doctor
php -S localhost:8000 -t public
```

`key:generate` menulis `.env` di root project (APP_ENV=local + APP_KEY acak).
Tidak perlu `openssl` — tidak ada di PATH Windows default.

Alternatif serving di Laragon (tanpa `php -S`): buat project sebagai
**Quick app → Project** atau set Virtual Host ke folder `public\`, lalu
**start Apache/Nginx**. Pastikan webserver hanya mengekspos folder `public\`
bukan root project (`.env` berada di root, di luar `public\` — memang dirancang
agar tidak bisa diakses URL).

### 1d. Verifikasi

```bat
curl http://localhost:8000        ; HTTP 200
php bin\lombokclarion doctor      ; semua [OK] kecuali WARN yang Anda pahami
```

---

## 2. Linux / macOS

Sama dengan §0. Opsi cepat tanpa file .env (sekali proses):

```bash
APP_ENV=local APP_KEY=$(php -r 'echo bin2hex(random_bytes(32));') \
  php -S localhost:8000 -t public
```

Tapi tetap disarankan `key:generate` sekali saja — `.env` dianggap oleh
semua entrypoint (server, console, test).

---

## 3. Perintah harian pengembangan web

| Perintah | Fungsi |
|---|---|
| `php bin/lombokclarion doctor` | cek kesehatan environment (jalankan SETIAP KALAU 500 misterius) |
| `php bin/lombokclarion migrate` | buat/perbarui skema DB |
| `php bin/lombokclarion migrate:status` | cek migration yang sudah/belum jalan |
| `php bin/lombokclarion optimize` | compile config/services/routes + publish assets (jalankan ulang setiap mengubah `config/`, `bootstrap/routes.php`, theme) |
| `php bin/lombokclarion seed` | isi data demo |
| `php bin/lombokclarion work` | queue worker |
| `php bin/lombokclarion key:generate` | rotasi APP_KEY (`--force` menimpa; token lama hangus) |
| `php tests/run-all.php` | seluruh test suite (677 tests) |
| `php tests/run-all.php --filter=NamaFile` | satu file test saja |

Perubahan view/template tidak perlu `optimize` — view dikompilasi on-demand.
Perubahan `config/*.php`, `bootstrap/routes.php`, atau theme → wajib
`optimize` ulang, kalau tidak Anda mengedit cache lama.

### 3a. Data migration (DML) di dalam migration — `SchemaBuilder::statement()` (LK-D12)

Migrasi bukan cuma DDL. Kebutuhan baku kelas enterprise — **backfill saat
menambah constraint NOT NULL** (SQLite tidak punya `ALTER COLUMN SET NOT
NULL`; jalurnya rebuild tabel: `CREATE new` → backfill → `DROP old` →
`RENAME`), **normalisasi data lama**, **tabel enum → lookup** — kini punya
pintu resmi berdampingan dengan `execTrustedDdl()`:

```php
public function up(SchemaBuilder $schema): void
{
    $schema->createTable('payments_new', [
        'id' => $schema->types()->pk(),
        'order_id' => 'INTEGER NOT NULL',   // constraint baru
        'amount' => 'INTEGER NOT NULL',
    ]);

    // Backfill = DML. execTrustedDdl() MENOLAK baris ini (hatch DDL-only),
    // statement() menerimanya — placeholder wajib untuk nilai dinamis:
    $moved = $schema->statement(
        'INSERT INTO payments_new (id, order_id, amount) SELECT id, order_id, amount FROM payments'
    );
    if ($moved !== 2) {
        throw new RuntimeException("backfill expected 2 rows, moved $moved");
    }

    $schema->dropTable('payments');
    $schema->execTrustedDdl('ALTER TABLE payments_new RENAME TO payments');
}
```

Aturan pintu ini (satu tingkat dengan `execTrustedDdl`):

1. **Setiap nilai dinamis wajib placeholder** (`?` atau `:name` + `$bindings`)
   — nol interpolasi string. Karena binding MEMANG jalur amannya, pemanggilan
   `statement()` lolos `audit:sql` tanpa marker apa pun.
2. **Tidak ada nilai dari user** yang masuk ke SQL/bindings — migration code
   trusted, sama seperti DDL migrasi.
3. **Literal statis di SQL migrasi sah** (`WHERE direction = 'IN'`) — itu
   bagian kode yang direview, bukan data runtime.
4. `statement()` mengembalikan **affected rows** — backfill bisa menegakkan
   ekspektasinya sendiri (`if ($n !== $expected) throw …`).

Migrasi yang butuh dependensi (PDO, hasher, clock) menerima lewat **peta
`factories`** (LK-B03) yang kini dibawa `MigrateCommand`/`SeedCommand` dari
bootstrap — bukan lagi hanya dari test:

```php
// bootstrap/console.php
new MigrateCommand($connections, require __DIR__ . '/migrations.php', factories: [
    BackfillOrderTotals::class => fn () => new BackfillOrderTotals($connections->write()),
]);
```

Manifest tetap daftar class-string berurutan biasa — tugasnya URUTAN, bukan
wiring; factory di wiring (bootstrap), bukan di manifest.

---

## 4. Yang terjadi saat error (desain error framework)

1. **Exception tertangkap**, ditulis ke `storage/logs/app-YYYY-MM-DD.log`
   (JSON, level `critical`, lengkap dengan message + stack trace).
2. Browser mendapat halaman 500 generik (tanpa detail — detail exception bisa
   berisi path/DSN; kebocoran itu sengaja dibuat tidak mungkin via HTTP).
3. Sejak fix ini, halaman 500 memuat **hint statis**: lihat `storage/logs/`,
   jalankan `php bin/lombokclarion doctor`, lihat `.env.example`.
4. Di environment local (`APP_ENV=local` + `APP_DEBUG=true` — default
   `.env` hasil `key:generate`), halaman 500 TAMBAH menampilkan blok Debug
   berisi exception, file, line, dan trace. Production tidak pernah menampilkan
   itu, berapa pun APP_DEBUG — asimetri ini disengaja.

---

## 5. Troubleshooting — error terdokumentasi → fix

| # | Gejala | Penyebab | Fix |
|---|---|---|---|
| 1 | `GET /` → **500** "Something broke on our end" | `.env` belum ada: `APP_ENV` unset dianggap production, guard #44 menolak `APP_KEY` kosong/default | `php bin/lombokclarion key:generate` → restart server. (Log persisnya: `storage/logs/app-*.log`, pesan *"APP_KEY is missing, still the repo default..."*) |
| 2 | `Tests: ..., Failures: 1 — StreamHandler ... Expected exception RuntimeException was never thrown` (Windows) | test lama memakai path `/proc/...` yang di Windows justru BISA dibuat → exception tidak terjadi | Sudah diperbaiki (test kini memakai parent-file deterministik). Sinkronkan `tests/LoggingTest.php` dari paket terbaru |
| 3 | Warning `unlink(...): Resource temporarily unavailable` saat test di Windows | file SQLite masih dikunci PDO saat teardown | Sudah diperbaiki (`tests/Support/TempDirCleanup.php` menutup koneksi sebelum hapus). Sinkronkan `tests/` |
| 4 | Avast: `run-all.php` → `IDP.Generic` di Quarantine | false positive heuristik | §1a: restore + exclusion folder project |
| 5 | `PHP Warning: PHP Startup: Unable to load dynamic library 'redis'/'imagick'/'xml'/'bcmath'` | php.ini Laragon merujek DLL yang tidak ada | §1b: beri komentar baris `extension=` tsb, atau install DLL |
| 6 | `Attempt to read property "id" on null` di output test | controller echo test mengakses property saat route tanpa tenant middleware | Sudah diperbaiki (null-safe). Sinkronkan `tests/MultiTenancyTest.php` |
| 7 | `Unknown command "key:generate"` | source belum disinkron ke versi yang memuat command baru | Ganti isi repo dengan paket terbaru (zip fixed) |
| 8 | 500 + log berisi *"The database ... no such table"* | server dijalankan sebelum `migrate` | `php bin/lombokclarion migrate` |
| 9 | 404 `/favicon.ico` di log server | file favicon tidak ada | Sudah diperbaiki — `public/favicon.ico` + `<link rel="icon">` di layout |
| 10 | Edit config/routes tidak berefek | cache compiled masih lama | `php bin/lombokclarion optimize` |

> Jujur soal batasan: hanya item #1 yang bisa direproduksi persis di sandbox
> Linux (500 terverifikasi → 200 setelah `key:generate`). Item #2, #3, #6
> diperbaiki berdasarkan log Windows Anda dengan analisis mekanisme OS-nya
> (path resolution Windows & file locking), lalu diverifikasi lintas-platform
> di Linux; verifikasi akhir di Laragon tetap satu `run-all.php` di sisi Anda.

---

## 6. Struktur error-halaman & konfigurasi (referensi)

| File | Peran |
|---|---|
| `bootstrap/env.php` | loader `.env` (dipanggil dari `autoload.php`, env proses selalu menang) |
| `.env.example` | templat variabel — didokumentasikan, di-commit; `.env` di-`.gitignore` |
| `packages/console/src/BuiltIn/KeyGenerateCommand.php` | `key:generate` |
| `packages/console/src/BuiltIn/DoctorCommand.php` | `doctor` — verdictnya SAMA dengan guard runtime |
| `app/Infrastructure/ServiceFactories.php` | `appKey()` (guard #44) & `debugEnabled()` |
| `packages/http/src/Errors/ErrorHandler.php` | logging crash + gate debug |
| `resources/views/errors/{500,generic,base}.lc.php` | halaman error + hint statis |
| `tests/Support/TempDirCleanup.php` | cleanup SQLite aman-Windows |

---

## 7. Checklist deploy (keluar dari local)

- [ ] `APP_ENV=production` di env/secret manager (bukan .env di server)
- [ ] `APP_KEY` 64-hex baru via `key:generate --show` atau secret manager — JANGAN placeholder
- [ ] `php bin/lombokclarion migrate` dijalankan oleh role DB terpisah
- [ ] `php bin/lombokclarion optimize` + verify artifact ada
- [ ] `php bin/lombokclarion doctor` exit 0
- [ ] `storage/` + `storage/logs/` writable oleh user webserver
- [ ] docroot = `public/` saja
