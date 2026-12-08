# FEEDBACK FRAMEWORK LOMBOKCLARION

> **Untuk:** Tim pengembang LombokClarion (github.com/codinglombok/LombokClarion)
> **Dari:** Proyek project ERP — pola aplikasi contoh resmi
> **Versi diuji:** awal: `LombokClarion-dxfixes-2026-12-02` → **kini: `LombokClarion-fixed-r4.6-2026-12-07`** (semua temuan LK-B01…B05 & LK-D01…D14 sudah DIPERBAIKI maintainer dan terverifikasi di ERP; r4.5 = LK-D13 docs-only; **r4.6 = LK-D14 diadopsi Fase 8** — Kernel guard kontrak controller + Request shim + HOW-TO §3c)
> **Lingkungan uji:** Debian 13, PHP 8.4.14 (custom build), SQLite (dev) / target PostgreSQL 16 (prod), sandbox tanpa akses root, tanpa akses Packagist
> **Ketentuan:** File ini diperbarui di **setiap fase implementasi** project ERP. Setiap temuan punya ID tetap (LK-Bxx bug / LK-Dxx desain / LK-Exx ide) sehingga bisa dilacak antar-versi.
> **Tanggal terakhir diperbarui:** 2026-12-08 (Fase 8 Hardening & Go-live + adopsi **r4.6** — **LK-D14 TERTUTUP**: guard Kernel memanggil controller `($request)` SAJA dengan pesan yang menunjuk `$request->attribute('template')` + route match + HOW-TO §3c, dan `Request::__get('ip')` shim kompatibel tanpa deprecation sementara properti tak-dikenal lain → `LogicException` gagal keras — tidak pernah lagi 200 body-rusak; 7 test pengunci `LkFeedbackD14Test` hijau di ERP; parity probe **122 ids / 0 mismatch**; LK-D10 terverifikasi ulang +1 handler F8; **TANPA bug framework baru di Fase 8** — seluruh fitur hardening memakai API framework yang sudah terbukti F1–F7: `RateLimitStore` DB-backed, QueryBuilder r4.3 immutable, migrasi pure-DDL LK-D12, LazyMiddleware LK-D03)

---

## 0. Ringkasan eksekusi

Framework ini **layak dan menyenangkan dipakai** untuk aplikasi vertikal seperti project ERP. Prinsip *explicit over magic* terbukti fungsional: seluruh wiring aplikasi (7 file bootstrap kecil) bisa dibaca dan diaudit dalam belasan menit, autoloader tanpa jaringan menyelamatkan lingkungan terbatas, dan tiga perintah CLI (`doctor`, `audit:security`, `optimize`) membuktikan bahwa keamanan adalah first-class concern, bukan plugin. Pesan-pesan error DB di `EnvConnection` adalah yang terbaik yang pernah kami temui di framework PHP.

Temuan berikut adalah **kekurangan nyata yang kami temui langsung saat implementasi Fase 0–1** (skeleton, identitas, RBAC, audit hash-chain) — bukan spekulasi. Semuanya sudah kami kerjakan solusinya di sisi aplikasi agar tidak memblokir proyek; beberapa masuk tech-debt menunggu perbaikan di framework.

| ID | Judul | Jenis | Status di lkfixes | Verifikasi ERP |
|---|---|---|---|---|
| LK-B01 | `ContainerCompiler` menolak instance middleware di `extraRootIds`, pesan menyesatkan | Bug/DX | ✅ FIXED — instance middleware di-skip otomatis dengan pesan tepat | `optimize` sukses; compiler kini menjelaskan "remove from extraRootIds" dengan alasan benar |
| LK-B02 | Store in-memory tidak efektif di boot per-request | Bug/Desain | ✅ FIXED — `DatabaseRateLimitStore` baru + auto-pick runtime + migrasi `rate_limit_buckets` + `doctor --deep` | Test: 6 hit lintas instance = blok 429 di hit ke-6; lockout login 429 terverifikasi end-to-end |
| LK-B03 | Runner migrasi/seeder tanpa DI | Keterbatasan | ✅ FIXED — parameter `factories` map (array-callable) di `MigrationRunner`/`SeederRunner` | API tersedia; ERP masih pakai `new $class()` (seeder tak butuh DI setelah fix) — pola siap dipakai test |
| LK-B04 | `SchemaBuilder` tanpa akses PDO | Keterbatasan | ✅ FIXED — `SchemaBuilder::execTrustedDdl()` | REVOKE UPDATE/DELETE audit_log kini DIJALANKAN di migrasi (pgsql); `db:harden` jadi verifikasi |
| LK-B05 | doctor tidak cek Argon2id | DX | ✅ FIXED — cek `PASSWORD_ARGON2ID` di doctor | `doctor: all checks passed` menampilkan baris Argon2id |
| LK-D01 | Namespace aplikasi harus edit shim framework | Desain | ✅ FIXED — `autoload.app.php` opsional | ERP pakai `autoload.app.php`; `autoload.php` framework kini file asli (tanpa edit) |
| LK-D02 | `make:*` satu target dir | DX | ✅ FIXED — `--dir=` + `--namespace=` | Terverifikasi Fase 2: `make:migration <Nama> --dir=src/Master/Infrastructure/Migrations --namespace=App\\Master\\Infrastructure\\Migrations` menghasilkan stub valid (catatan: flag aslinya `--dir`, bukan `--target`) |
| LK-D03 | Instance middleware footgun | DX | ✅ FIXED — `LazyMiddleware` + `ContainerLocator` | `Authorize` di-refactor (service type-hint + scalar izin); 3 test baru hijau (401/deny 403/rbac.denied) |
| LK-D04 | Suffix template hardcoded | DX minor | ✅ FIXED — `templateSuffix` parameter | ERP beralih ke `.view.php` (sesuai structure.md), 7 template di-rename |
| LK-D05 | `QueryBuilder` tanpa `insertOrIgnore`/`returning` | Fitur | ✅ FIXED — `insertOrIgnore()` + `insert($data, ?string $returning)` | **Dipakai Fase 2**: semua seeder master idempoten via `insertOrIgnore()` (15 supplier + alias, COA, 13 WORKER_ROLE); dedup alias ACME PRIMA/ACME di use case |
| LK-D06 | `audit:security` advisory flag CLI | DX | ✅ FIXED — `Route::public(true)` inline | 3 route publik dideklarasikan inline; warning auth hilang dari audit:security |
| LK-D07 | Tanpa helper dialek DDL | Fitur | ✅ FIXED — `SchemaTypes` (`pk/timestampTz/blob/bool/json/text`) | Migrasi F1 ditulis ulang pakai SchemaTypes — cabang driver manual tinggal 1 (SMALLSERIAL) |
| LK-D08 | `lastInsertId` vs smallserial pgsql | DX minor | ✅ FIXED — `insert($data, returning: 'id')` di pgsql | Tercover API; dipakai Fase 2 |
| LK-D09 | `audit:security` belum punya deklarasi exempt CSRF utk route token-API (bearer) | DX minor | ✅ FIXED (r3) | Terverifikasi Fase 2: 20+ route mutasi API (`->csrfExempt(true)` inline + `->public(true)` di login) → `audit:security` **no issues** |
| LK-D10 | Compiled container TIDAK autowire kelas concrete yang di-resolve runtime (CommandBus handler); dev boot autowire, optimized boot tidak — parity boot berbeda diam-diam | DX | ✅ FIXED (r4) | 14 entri handler manual dihapus dari `extraRootIds`; `optimize` kini otomatis menambahkan handler dari `CommandBus::handlers()` (baris `[root]`) + **parity probe** resolve semua id dari KEDUA container — lulus 0 mismatch, 76 test ERP tetap hijau |
| LK-D12 | Migrasi data (DML) tanpa jalur resmi — `execTrustedDdl` menolak DML (benar) tapi tidak ada pintu kedua; `MigrateCommand` tidak membawa map `factories` | Desain | ✅ FIXED (r4.4) | **Diadopsi di ERP Fase 6**: `SchemaBuilder::statement($sql,$bindings)` + `MigrateCommand`/`SeedCommand` factories di-wire eksplisit di `bootstrap/console.php`; 6 test pengunci `LkFeedbackD12Test` hijau; migrasi ERP tetap pure-DDL sampai backfill pertama benar-benar dibutuhkan |
| LK-D13 | Grammar template tidak terdokumentasi: daftar direktif @-prefixed hanya di docblock `ViewCompiler`; `@php` TIDAK didukung (butuh bangun data di controller) dan concat string di `{{ }}` memakai `.` (bukan `~`) — dua jebakan yang baru ketahuan saat eksekusi | DX docs | ✅ FIXED (r4.5) — docs-only | **Diadopsi di ERP Fase 7**: `docs/framework/HOW-TO.md` (§3b "Template syntax — grammar view": 13 skenario dieksekusi dulu oleh maintainer, pola FQCN `\LombokClarion\View\Safe::mark`, scanner XSS `audit:sql` jalan default) + FRAMEWORK-CHANGELOG + CHANGELOG — tanpa kode; suite ERP 189/807 tetap hijau |
| LK-D14 | Kontrak invokasi controller + member access `Request` tidak terdokumentasi: Kernel memanggil controller `($request)` SAJA — param route diambil via `$request->attribute('id')` (error "Too few arguments to function …" tidak menunjuk arah benar), dan `Request::ip()` adalah METHOD (akses `$request->ip` = Warning diam-diam, response terkontaminasi HTML warning) | DX docs | ✅ FIXED (r4.6) | **Diadopsi di ERP Fase 8**: `packages/routing/src/Kernel.php` (guard refleksi per-dispatch — RuntimeException menyebut method, param, per-param call `$template → $request->attribute('template')`, route match, pointer HOW-TO §3c), `packages/http/src/Request.php` (shim `__get('ip')` = `ip()` tanpa deprecation; properti tak-dikenal → `LogicException` gagal keras via ErrorHandler — tak pernah 200 terkontaminasi), `docs/framework/HOW-TO.md` §3c + FRAMEWORK-CHANGELOG + CHANGELOG, `tests/LkFeedbackD14Test.php` (7 test) hijau |

---

## 1. Kesalahan & kelemahan yang terverifikasi (dengan bukti)

> **STATUS 2026-12-04:** SELURUH item LK-B01…B05 dan LK-D01…D07 di bawah ini sudah diperbaiki pada build `LombokClarion-lkfixes-2026-12-02` dan **terverifikasi bekerja di ERP** (rincian di tabel ringkasan & §6). Narasi di bawah dipertahankan apa adanya sebagai dokumentasi masalah asli — berguna sebagai konteks perbaikan.

### LK-B01 — `ContainerCompiler` menolak instance middleware di `extraRootIds`, pesan error menyesatkan

**Kejadian (Fase 0):** Kami mendaftarkan middleware `Authorize` (dibangun sebagai *instance* di `routes.php` membawa izin eksplisit `audit.read`) ke `extraRootIds` milik `OptimizeCommand`. `php bin/lombokclarion optimize` langsung fatal:

```
ContainerException: Cannot compile "App\Shared\Http\Middleware\Authorize":
constructor parameter "$permission" has no class type and no default value.
Bind it explicitly or give it a default.
```

**Masalah:**
1. Petunjuk "Bind it explicitly or give it a default" **tidak benar** untuk kasus ini — izin middleware memang scalar oleh desain (pola `RateLimit::perMinute(5)`), dan solusi yang benar adalah *mengeluarkannya dari extraRootIds karena instance middleware tidak boleh dikompilasi*. Pemula yang ikuti pesan akan mem-bind string ke container — arah yang salah.
2. Tidak ada peringatan sebelumnya bahwa mendaftarkan kelas yang dipakai sebagai *instance middleware* ke `extraRootIds` adalah kesalahan kategori.

**Saran perbaikan:**
- Saat compiler menemui parameter scalar pada kelas yang juga dipakai sebagai middleware di rute, pesan error tambahkan: *"Jika kelas ini adalah instance middleware yang dibangun di bootstrap/routes.php, jangan daftarkan di extraRootIds — instance middleware tidak dikompilasi (RouteCompiler §'NOT COMPILED')."*
- Idealnya: `OptimizeCommand` mendeteksi kelas yang muncul di `Route::$middleware` sebagai instance dan melewatkannya otomatis dengan peringatan informatif.

### LK-B02 — Store in-memory (`InMemoryRateLimitStore`, dsb.) tidak pernah berfungsi antar-request pada runtime per-request

**Kejadian (Fase 1):** Lockout login (5 gagal → kunci 5 menit) awalnya kami implementasikan in-memory mengikuti pola `InMemoryRateLimitStore` bawaan. Hasil uji riil: **5 percobaan gagal beruntun tidak pernah mengunci** — attempt ke-6 dengan password benar tetap diizinkan (harusnya 429).

**Akar masalah:** Baik boot dev (`bootstrap/services.php`) maupun boot compiled (`storage/services.compiled.php`) membangun ulang container **per request**. Singleton framework hanya hidup dalam satu request. Artinya `InMemoryRateLimitStore` — dan semua state in-memory bawaan — **direset setiap request** pada runtime php -S/FPM; ia hanya bekerja pada runtime long-running (Swoole). Dokumentasi tidak memperingatkan ini, dan `RateLimit::perMinute(5)` di routes terlihat berfungsi padahal diam-diam no-op.

**Yang kami lakukan di ERP:** lockout diubah **DB-backed** (tabel `login_lockouts`, migrasi Fase 1) — teruji: percobaan ke-6 → HTTP 429 `AUTH_LOCKED` + `retry_after_seconds`.

**Saran perbaikan (prioritas tertinggi di daftar ini):**
1. Berikan **DB-backed `RateLimitStore` bawaan** (satu tabel generik `rate_limit_buckets`) + pilih otomatis saat driver bukan long-running.
2. `doctor` menandai konfigurasi `RateLimit` in-memory pada runtime per-request sebagai **peringatan nyata** (bukan info).
3. Docblock/dokumen `InMemoryRateLimitStore` wajib menyatakan "hanya valid dalam satu request pada php -S/FPM" — sekarang bisa salah kaprah parah di keamanan.

### LK-B03 — Runner migrasi & seeder tidak mendukung dependensi (`new $class()`)

**Kejadian (Fase 1):** `SeederRunner::runOne()` memanggil `new $seederClass()`; `MigrationRunner` sama. `InitialUsersSeeder` membutuhkan `PasswordHasher` (Argon2id) — tidak bisa di-inject; solusi kami membangun hasher di dalam `seed()`.

**Masalah:** melanggar filosofi framework sendiri (semua binding eksplisit di container) khusus untuk dua alat yang paling sering butuh dependensi (hasher, logger, clock). Efek samping: seeder tidak bisa di-mock untuk test.

**Saran:** manifest boleh memetakan `KelasSeeder::class => [KelasSeeder::class, 'factory']` (array-callable, konsisten dengan pola `ServiceFactories`), atau Runner menerima ContainerInterface opsional dan `$container->get($class)` jika kelas punya constructor berparameter. Non-breaking: perilaku lama `new $class()` tetap default.

### LK-B04 — `SchemaBuilder` tidak mengekspos PDO → statement DDL driver-specific tidak bisa dijalankan di migrasi

**Kejadian (Fase 1):** ADR-004/database.md menuntut `REVOKE UPDATE, DELETE ON audit_log FROM PUBLIC` (append-only di level privilege). `Migration.up()` hanya menerima `SchemaBuilder` — tidak ada jalan untuk menjalankan REVOKE, `CREATE TRIGGER`, `CREATE VIEW`, atau `EXCLUDE USING gist` (yang semua dibutuhkan desain ERP di fase berikutnya).

**Yang kami lakukan:** REVOKE dipindah ke CLI terpisah `db:harden` yang dipanggil di deploy runbook (dan `--check` untuk verifikasi). Berfungsi, tapi **menyebarkan satu keputusan DDL ke dua tempat** — bertentangan dengan semangat eksplisit satu-sumber-kebenaran.

**Saran:** `SchemaBuilder::execTrustedDdl(string $sql)` — seperti `$constraints` yang sudah raw-by-design, dengan satu dokumen aturan (nilai dari user tidak pernah masuk sini). Ini menutup 90% kasus migrasi kelas enterprise (REVOKE, trigger, view, partial index) tanpa membuka lubang injeksi.

### LK-B05 — `doctor` tidak mendeteksi PHP tanpa Argon2id; kegagalan terjadi di tengah pipeline

**Kejadian (Fase 0):** Binary PHP statis yang kami pakai dulu **tanpa libargon2**. `migrate` sukses, `seed` baru gagal:

```
PASSWORD_ARGON2ID is not available: this PHP build was compiled without libargon2...
```

Pesan error-nya sendiri **sangat bagus** (framework menolak turun kelas hash — keputusan keamanan yang tepat). Tapi `doctor` lolos padahal env sudah pasti gagal di `seed`, dan `migrate` sudah berjalan → pipeline setengah jalan.

**Saran:** doctor menambahkan cek `defined('PASSWORD_ARGON2ID')` (dipetakan ke pesan unduhan build yang benar), dan `migrate`/`seed` melakukan preflight yang sama sebelum statement pertama. Argon2id seharusnya jadi cek default karena `Argon2idPasswordHasher` adalah default binding di aplikasi contoh.

### LK-D10 — (Fase 2, baru) Compiled container tidak autowire kelas concrete yang di-resolve runtime

**Kejadian (Fase 2):** Use-case handler baru (mis. `CreateSupplierHandler`) didaftarkan di `CommandBus::register()`. Di boot dev (`bootstrap/services.php` + autowiring) semua jalan; setelah `optimize`, setiap dispatch melempar 500 `No binding registered for "…Handler"` — padahal kelasnya concrete dan semua parameter constructor-nya class-typed.

**Masalah:** Parity antara dev boot (autowire concrete class) dan optimized boot (hanya tahu id yang eksplisit di-compile: `extraRootIds`, binding, singleton) — bukan bug, tapi perbedaan diam-diam yang hanya kelihatan di runtime produksi. Pesan error framework bagus (menyebut "add an explicit binding"), tapi solusi paling natural untuk handler CommandBus (`bind(Handler::class, Handler::class)`) tidak dibahas — petunjuknya mengarah ke interface, sedangkan kasusnya concrete class.

**Yang kami lakukan di ERP:** 14 handler use-case didaftarkan eksplisit di `extraRootIds` (bootstrap/console.php) bersama controller — konsisten dengan pola `LoginUserHandler` Fase 1.

**Saran perbaikan:**
1. `ContainerCompiler` mengenali kelas yang muncul di `CommandBus::register()` (via fingerprint container dev) dan menambahkan id handler ke compiled artifact otomatis, dengan peringatan informatif saat `optimize`.
2. Minimal: pesan error `NotFoundException` untuk kelas concrete menambahkan kalimat *"jika kelas ini CommandBus handler, daftarkan di extraRootIds agar compiled container mengenalnya"*.
3. Test parity: `optimize` lalu resolve SEMUA id yang dev-boot bisa autowire dan bandingkan hasilnya (setidaknya laporan, bukan diam-diam).

**RESOLUSI (lkfixes r4, 2026-12-04) — ketiga saran diimplementasi maintainer:**
1. `CommandBus::handlers()` / `QueryBus::handlers()` (read-only map) + `optimize` mengumpulkan id handler dari bus (resolve dari dev container, atau param eksplisit; bus tak terjangkau = `[skip]` dengan petunjuk manual, bukan gagal) dan menambahkannya ke compile roots dengan baris `[root]`.
2. `NotFoundException::forConcreteClass()` — compiled-boot miss atas kelas concrete yang ADA kini menyebut tiga jalan keluar nyata (bus / extraRootIds / bind eksplisit); pesan interface tetap identik.
3. Parity probe di `optimize`: resolve setiap kandidat id (bindings + roots + bus handlers) dari KEDUA container, lapor `[parity]` mismatch (report-only, exit 0); `--no-parity-probe` untuk opt-out. Externally-provided ids diinstal ke probe container persis seperti request boot — live-handle deps tidak jadi false positive.

**Verifikasi ERP (adopsi r4):** 14 entri handler manual dihapus dari `extraRootIds` bootstrap/console.php → `optimize` mencetak baris `[root] … handler — added to compiled roots` + parity probe lulus (63 id, 0 mismatch); seluruh suite ERP (76 test / 233 assertions) tetap hijau; `doctor`, `audit:security` no issues; smoke API Master (login/items/suppliers/item-groups/workers) 200/201/403 sesuai matriks.

**Verifikasi ERP Fase 3 (07-12-2026, adopsi r4.2):** 3 handler baru Fase 3 (`InputAbsensiHarianHandler`, `GeneratePayrollHandler`, `IssuePayrollHandler`) cukup didaftarkan di `ServiceFactories::commandBus()` — tanpa sentuhan `extraRootIds` → `optimize` mencetak ketiganya sebagai `[root]` + parity probe **75 ids / 0 mismatch**; 14 entri handler manual Fase 1–2 dihapus permanen dari `extraRootIds` (controller tetap). Alur LK-D10 kini pola baku.

**Verifikasi ERP Fase 4 (07-12-2026):** pola baku LK-D10 bertahan dengan **9 handler baru Fase 4** (`SimpanRabHarianHandler`…`PostingOpnameHandler` — semuanya concrete, constructor class-typed + PDO) — cukup `ServiceFactories::commandBus()`, `optimize` mencetak sembilannya sebagai `[root]` + parity probe **95 ids / 0 mismatch**. Satu-satunya pendaftaran manual yang masih ada di `extraRootIds` adalah CONTROLLER (memang desain). Suite ERP 119 test hijau.

### LK-D11 — (Fase 3, baru) `QueryBuilder` belum mendukung alias FROM dan `AS` kolom untuk proyeksi join

**Kejadian (Fase 3):** Query baca proyeksi (absensi harian join workers+worker_roles+schools dengan label tampilan, baris payroll join 4 tabel) butuh `SELECT wa.id AS id, w.full_name … FROM worker_attendance wa JOIN workers w …`. Dua keterbatasan muncul:
1. `new QueryBuilder($pdo, 'worker_attendance wa')` → `QueryException: Invalid identifier "worker_attendance wa"` (validator identifier menolak spasi — memang benar untuk nama tabel, tapi alias FROM tidak punya pintu masuk).
2. Kolom `select('wa.id AS id')` juga tidak aman: `qualifyColumn()` membelah pada titik pertama dan mengutip `id AS id` sebagai SATU identifier → SQL rusak; kolom join tanpa alias bermunculan duplikat (`worker_attendance.id` vs `workers.id` sama-sama "id") dan `PDO::FETCH_ASSOC` menyisakan kolom terakhir saja.

**Masalah:** QueryBuilder saat ini menutup spektrum "read join dengan proyeksi kolom tertentu" — kebutuhan baku setiap modul laporan. ERP memindahkan query tersebut ke PDO prepared langsung (murni placeholder, aman), tapi itu artinya sebagian query lolos dari API builder dan kehilangan `toSql()` untuk audit:sql/testing.

**Yang kami lakukan di ERP:** tiga method proyeksi di repository memakai PDO prepared langsung (`PdoWorkerAttendanceRepository::forDateWithWorker/forDateWithoutPayroll`, `PdoWorkerPayrollRepository::lines`); dicatat tech-debt TD-30.

**Verifikasi ERP Fase 4 (07-12-2026):** keterbatasan yang sama dijumpai lagi — kini **6 method proyeksi** memakai PDO prepared (tambah: `PdoPurchaseOrderRepository::itemsOf/list`, `PdoGoodsReceiptRepository::itemsOf/list`, `PdoStockMovementRepository::kartuStok`, `PdoStockOpnameRepository::linesOf`, `PdoBudgetPlanRepository::linesByDate`) — semuanya murni placeholder. CRUD sederhana tetap QueryBuilder (insert/insertOrIgnore/update/delete + toSql). Prioritas saran (1) alias FROM kian menguntungkan: tiap modul laporan menambah 1–3 method di luar builder.

**Saran perbaikan (v1.1):**
1. Alias FROM: `QueryBuilder::from('worker_attendance', alias: 'wa')` (atau parameter alias di konstruktor) — validator identifier tetap menutup spasi bebas.
2. Alias kolom: `select('wa.id', alias: 'id')` varargs terstruktur, atau `selectRaw(array<string,string> $expr => alias)` untuk ekspresi tertentu.
3. `join()` menerima nama ber-alias dan `onLeft/onRight` memakai pasangan `[table, column]` agar qualify jadi presisi.

### LK-D12 — (Fase 5, baru) Migrasi data (DML) tidak punya jalur resmi

**Kejadian (Fase 5):** TD-27 menuntut migrasi yang menambahkan `period_id NOT NULL + FK` pada `cash_transactions` & `worker_payrolls`. Di SQLite `ALTER COLUMN SET NOT NULL` tidak ada — jalur idiomatiknya **rebuild tabel** (`CREATE new` → `INSERT INTO new SELECT …` backfill → `DROP old` → `RENAME`). Dua hal pertama adalah DDL (aman via `SchemaBuilder::execTrustedDdl`, LK-B04), tetapi **backfill INSERT…SELECT ditolak `TrustedDdl::mark()`** ("accepts DDL only") — dan memang harus ditolak: hatch itu untuk DDL statis tanpa nilai. Masalahnya, **tidak ada pintu kedua**:

1. `Migration.up(SchemaBuilder)` hanya menerima `SchemaBuilder`, dan `SchemaBuilder` tidak mengekspos PDO-nya (`private readonly PDO` tanpa accessor) — migrasi tidak bisa menjalankan DML yang lolos statis-analisis.
2. `MigrationRunner` memang mendukung map `factories` (fix LK-B03 — array-callable, bisa menyuntikkan PDO ke konstruktor migrasi), tetapi **`MigrateCommand` membangun runner tanpa `factories`** (`new MigrationRunner($pdo, new SchemaBuilder(...), $driver)`) dan manifest hanyalah list class-string — fitur LK-B03 tidak terjangkau dari CLI `migrate`.

**Masalah:** kebutuhan baku migrasi enterprise ("data backfill saat menambah constraint NOT NULL", "normalisasi data lama", "tabel enum → lookup") tidak bisa diekspresikan di framework sendiri. ERP meng-cover dengan mengubah strategi migrasi menjadi **pure-DDL**: penegakan NOT NULL/FK di sqlite dilakukan **trigger** (`PERIOD_REQUIRED`: INSERT/UPDATE dgn period_id NULL/tidak dikenal ditolak — setara NOT NULL + FK eksistensial), di atas trigger lock `PERIOD_LOCKED` (deploy.md §7). Works, tapi itu karena kebetulan kebutuhannya bisa ditulis sebagai trigger — untuk backfill nilai (mis. mengisi kolom baru dari data lama) tidak ada jalan.

**Saran perbaikan (v1.1):**
1. `SchemaBuilder::statement(string $sql, array $bindings = []): int` — DML yang WAJIB placeholder (nol interpolasi), pemakaian nilai user tetap terlarang; atau minimal accessor `SchemaBuilder->pdo()` yang didokumentasikan "migrations trusted, use placeholders".
2. `MigrateCommand` membawa map `factories` (dari container atau manifest berbentuk `['migrations' => […], 'factories' => […]]`) sehingga LK-B03 bisa dipakai untuk migrasi berdependensi (PDO, hasher, clock).
3. Dokumen migrasi: bagian "data migrations" resmi (pola + larangan), supaya tidak setiap aplikasi menemukan hatch-nya sendiri.

**RESOLUSI (r4.4, 2026-12-07) — ketiga saran dijawab, diadopsi ke ERP (Fase 6):**
1. `SchemaBuilder::statement(string $sql, array $bindings = []): int` — DML ber-placeholder wajib, saudara DML-nya `execTrustedDdl`; pesan penolakan `TrustedDdl::mark()` kini menunjuk pintu baru.
2. `MigrateCommand` + `SeedCommand` menerima peta `factories` (wiring di `bootstrap/console.php` — ERP mem-wire `$migrationFactories = []` eksplisit; seluruh migrasi ERP tetap pure-DDL sampai backfill pertama benar-benar dibutuhkan).
3. `docs/HOW-TO.md` §3a "Data migration (DML)" (pola rebuild + contoh wiring) ikut versi r4.4.
4. Adopsi ERP: 4 file paket (`SchemaBuilder`, `TrustedDdl`, `MigrateCommand`, `SeedCommand`) + 6 test pengunci `tests/LkFeedbackD12Test.php` — suite ERP **169 test / 689 assertions tetap hijau** tanpa penyesuaian lain.

### LK-D13 — (Fase 6, baru) Grammar template tidak terdokumentasi (DX docs)

**Kejadian (Fase 6):** membangun layar Dashboard dengan LombokCharts butuh menyusun data JSON untuk `<script>`. Di template ditulis blok `@php … @endphp` untuk `json_encode` — TIDAK ADA di compiler (tenang, gagal jelas, bukan diam-diam), dan kalau concat string di dalam `{{ }}` dihabarkan `~` (kebiasaan Blade lama) hasilnya juga bukan operator framework. Dua fakta itu hanya bisa ditemukan dengan membaca docblock `packages/view/src/ViewCompiler.php` ("Supported directives: if/elseif/else/endif, foreach…, section/yield/extends…") — **tidak ada dokumen template grammar** (HOW-TO.md membahas boot/migrasi/CLI, bukan syntax view).

**Masalah:** pola yang benar (bangun data di controller → oper ke view → `{!! Safe::mark($json) !!}` untuk raw) dan batasan (`@php` tidak ada; concat `.`; auto-escape `{{ }}`; raw `{!! !!}`) adalah kontrak harian penulis template, tapi hanya tersedia implicitly.

**Saran perbaikan (v1.1, docs-only):** bagian "Template syntax" di `docs/HOW-TO.md`: daftar direktif resmi, aturan auto-escape/raw, operator concat `.`, contoh pola "data berat di controller, template tipis", dan penjelasan eksplisit "tidak ada `@php` — by design (explicit over magic)".

**RESOLUSI (r4.5, 2026-12-07) — docs-only, diadopsi ke ERP (Fase 7):**
1. `docs/HOW-TO.md` §3b "Template syntax — grammar view" — dua bentuk echo + tabel escape, daftar direktif resmi dgn kewajiban kurung + pesan error persisnya, concat `.`, rasional no-`@php` by design, pola "data berat di controller", dua aturan raw-output (**pola FQCN** `\LombokClarion\View\Safe::mark(...)` — compiled view tanpa namespace; `Safe::mark` telanjang = `Error: Class "Safe" not found`) — persis skenario F6.
2. Metode maintainer mengkaya dokumen: **13 skenario demo dieksekusi dulu** sebelum ditulis; temuan tambahan: scanner XSS `audit:sql` jalan default (view scan selalu berjalan) — `{!! !!}` tanpa `Safe::mark(` selalu di-flag.
3. Adopsi ERP: 3 file docs (`docs/framework/HOW-TO.md`, `FRAMEWORK-CHANGELOG.md`, `CHANGELOG.md`) — tanpa perubahan kode; **189 test / 807 assertions ERP tetap hijau**; bagian §3b sekaligus materi latihan penulis template (dua jebakan F6 kini tertulis).

### LK-D14 — (Fase 7, baru) Kontrak invokasi controller & member access Request tidak terdokumentasi (DX docs)

**Kejadian (Fase 7):** modul Import punya rute ber-param (`POST /api/v1/imports/{template}`, `GET /imports/{id:int}/rows`). Menulis `public function store(Request $request, string $template)` — persis konvensi umum framework lain — menghasilkan **500 "Too few arguments to function …::store(), 1 passed … and exactly 2 expected"** di HTTP (test unit hijau, karena unit test memanggil handler langsung). Kontrak sebenarnya (ditemukan dengan membaca `Kernel::dispatch()`): controller SELALU dipanggil dengan `($request)` saja; param route dibaca via `$request->attribute('template')` / `attribute('id')`. Kedua, `Request::ip()` adalah **method** — satu akses `$request->ip` (kebiasaan Blade/F6 `print()`) hanya menghasilkan **Warning "Undefined property"** yang tercetak KE DALAM BODY sebelum JSON (response "200"-terlihat + body rusak) — gagal-terlihat, bukan gagal-jelas.

**Masalah:** dua kontrak harian penulis controller ini hanya hidup di kode Kernel/PoController — tidak ada di HOW-TO.md; pesan error "Too few arguments" (PHP native) tidak menunjuk arah perbaikan, dan Warning property tidak fail-loud.

**Yang kami lakukan di ERP:** refactor `ImportController` ke `attribute()` + `$request->ip()`; dipin pola controller F2–F6 (semuanya sudah benar — `PoController::show` memakai `attribute('id', 0)`).

**Saran perbaikan (v1.1, docs-only + pesan):**
1. Bagian "Controller & route params" di `docs/HOW-TO.md`: kontrak `($request)` tunggal, cara membaca param via `attribute()`, daftar tipe placeholder (`{id:int}` → key `id`), dan penekanan `ip()` adalah method.
2. (Opsional, kode) `Kernel::dispatch` memantulkan jumlah argumen method controller: bila >1, lempar exception yang MENYEBUT `$request->attribute('<param>')` — satu kalimat menyelamatkan satu jam debugging.
3. (Opsional, kode) `Request::__get` untuk `ip` sebagai deprecated-shim → memanggil `ip()` (menghilangkan Warning class silently-broken body).

---

## 2. Kelemahan desain & DX (non-fatal, tapi menghambat)

### LK-D01 — Namespace aplikasi harus mengedit shim framework
Menambahkan `App\` memaksa edit `autoload.php` monorepo (file milik framework). Saat framework beralih ke autoloader Composer bawaan, mapping ini harus ikut pindah. **Saran:** shim membaca `autoload.app.php` opsional di root aplikasi (override tanpa menyentuh file framework), atau composer.json-driven.

### LK-D02 — `make:migration` / `make:seeder` satu target dir
Struktur ERP memakai modul (`src/<Modul>/Infrastructure/Migrations`); generator hanya menerima satu pasangan path/namespace. **Saran:** flag `--module=` atau terima beberapa target (pilih via prompt).

### LK-D03 — Pola aman instance middleware belum "jalan termudah"
Framework sudah mendokumentasikan finding #41 dengan sangat baik (controller class-string per request). Tapi instance middleware yang **perlu** service (mis. `Authorize` memanggil `AuthManager`) menggoda pengembang men-capture container-nya sendiri saat boot → bug halus yang hanya terlihat di runtime. **Saran:** helper `LazyMiddleware` (membungkus class-string + parameter scalar, resolve per request), sehingga pola aman menjadi satu baris, bukan konvensi yang harus diingat. ERP memilih resolve-manual-di-handle() sebagai jalan teraman yang tersedia.

### LK-D04 — Suffix template `.lc.php` hardcoded
`ViewEngine` meng-hardcode `.lc.php`; konvensi ERP (structure.md) ingin `.view.php`. **Saran:** parameter konstruktor opsional `$templateSuffix = '.lc.php'` — non-breaking.

### LK-D05 — Tidak ada `insertOrIgnore` / `upsert` di `QueryBuilder`
Seeder idempoten harus `try/catch` UNIQUE violation per baris (kami tulis begitu). **Saran:** `insertOrIgnore(array $data): int` (sqlite `INSERT OR IGNORE`, pg/mysql `ON CONFLICT/ON DUPLICATE`) — kasus seeder + dedup supplier alias (ACME PRIMA/ACME, Fase 2) langsung tercover.

### LK-D06 — `audit:security` advisory via flag CLI, tidak terlacak di kode
Peringatan "declare it: --public=POST:/login" membuat keputusan keamanan hidup di **argumen command**, bukan di deklarasi route — bertentangan dengan "explicit over magic". **Saran:** API route inline `$router->post(...)->public(true)` (metadata di `Route`), yang `audit:security` baca dari router yang sama; flag CLI tetap dipertahankan untuk override sekali-jalan. ERP untuk sementara mendokumentasikan status advisory di `docs/DEPLOY-PERSEDIAAN.md` + runbook.

### LK-D07 — Tidak ada helper dialek DDL
Kami menulis setiap migrasi dual-dialek manual (`BIGSERIAL` vs `INTEGER PRIMARY KEY AUTOINCREMENT`, `TIMESTAMPTZ` vs `TEXT`, `BYTEA` vs `BLOB`, `BOOLEAN` vs `INTEGER`). Fase 2–5 akan menambah ±20 tabel — risiko inkonsistensi tinggi. **Saran:** `SchemaTypes` driver-aware (`$schema->types()->pk()`, `->timestampTz()`, `->blob()`, `->boolDefault(true)`) — SchemaBuilder sudah punya driver dan grammar; tinggal satu lapis tipis. Ini fitur dengan ROI terbesar untuk proyek dengan banyak tabel.

### LK-D08 (minor) — `lastInsertId()` vs `smallserial` pgsql
`PDO::lastInsertId()` di pgsql PDO butuh `RETURNING` atau sequence lookup; QueryBuilder.insert sudah menyediakan string. Untuk `roles` (SMALLSERIAL) kami selamat karena seeder melakukan `where(code=)` setelahnya. **Saran:** QueryBuilder.insert menerima opsi `returning: 'id'` di pgsql.

---

## 3. Yang sudah bagus (pertahankan & dokumentasikan lebih keras)

1. **Pesan error `EnvConnection`** (driver + PDO message + dua langkah perbaikan + perintah doctor) — contoh error message terbaik yang pernah kami pakai; jadikan pola error framework lain.
2. **Refuse-to-downgrade Argon2id** — framework menolak diam-diam memakai hash lebih lemah. Keputusan keamanan yang benar dan jarang di framework PHP lokal.
3. **`AuthManager::attempt()` dummy-hash** — anti user-enumeration termasuk penyejajaran timing; tidak ada framework PHP lokal yang melakukannya default.
4. **Explicit-over-magic yang benar-benar eksplisit** — 7 file bootstrap, nol auto-discovery; audit keamanan ERP bisa dibaca langsung dari `routes.php` + `config/rbac.php`.
5. **`doctor` + `audit:security` + `optimize`** — trio pengaman yang membuat DoD fase kami bisa diverifikasi mesin, bukan "kira-kira jalan".
6. **Autoloader tanpa jaringan** — monorepo + shim PSR-4 bekerja di sandbox tanpa Packagist; menyelamatkan lingkungan kami.
7. **Default cookie aman** (HttpOnly + SameSite=Lax) + CSRF server-rendered — dua lapis yang benar, tidak perlu kami tambahkan apa pun.
8. **Migrate/seed manifest eksplisit** — urutan data riil aplikasi (peran → user → COA) tidak pernah bisa "kebalik" secara diam-diam.

---

## 4. Ide & saran fitur untuk v1.1+ (dari kebutuhan nyata ERP)

> **Status 2026-12-04:** LK-E01…E-08 adalah **usulan fitur** (bukan bug — beda siklus dengan LK-B/D). Maintainer menindaklanjuti LK-B01…B05 & LK-D01…D09 di r2/r3; item E berikut **belum ada yang diimplementasikan framework** (dicek pada build `lkfixes-r3-2026-12-04`) kecuali **E-05 yang terrealisasi sebagian** lewat fix LK-B02 (implementasi DB). ERP memandang ini roadmap v1.1+ — semua kebutuhan di bawah tetap berjalan dengan implementasi aplikasi sendiri:

| ID | Usulan | Status di framework r3 | Cara ERP berjalan tanpanya |
|---|---|---|---|
| E-01 | `appendOnlyTable()` + guard QueryBuilder | ⬜ belum | guard + REVOKE via `execTrustedDdl` (LK-B04) — teruji tamper-detection |
| E-02 | `DocumentNumberService` | ⬜ belum | ERP tulis sendiri di Fase 2 (ADR-005) **+ Fase 4** (`nextNotaBarang` No.NN/DD/MM/YYYY sekuen lintas tanggal lintas PO+GR) **+ Fase 5** (`nextBkk` NNN/BKK + `nextListrik` LS-NNN — **kontrak kini 3+1 format**) |
| E-03 | utility `HashChain` | ⬜ belum | `AuditWriter` + `audit:verify` (Fase 1, teruji) |
| E-04 | integrasi `packages/session` ke `Authenticate` | ⬜ belum (package session ada, middleware Authenticate tetap token-HMAC) | TokenStore + TTL 8 jam sesuai security.md; revisi saat integrasi tersedia |
| E-05 | rate limiter pluggable (memory/DB/Redis) | **◐ sebagian** — r2: interface + in-memory (lama) + DB (`DatabaseRateLimitStore`, LK-B02) + auto-pick runtime; **Redis belum** | 2 dari 3 implementasi terpakai; Redis tak dibutuhkan skala aplikasi |
| E-06 | `serve --watch` | ⬜ belum | disiplin `optimize` setelah edit bootstrap (checklist DoD) |
| E-07 | `make:usecase` | ⬜ belum | scaffolding manual mengikuti pola Fase 1 (terbukti konsisten) |
| E-08 | katalog i18n `id-ID` | ⬜ belum | format tanggal/uang via `TanggalWita` + `Money` di aplikasi |

1. **`appendOnly` di level framework** — `$schema->appendOnlyTable('audit_log')` yang memaksa REVOKE UPDATE/DELETE + guard `QueryBuilder.update/delete()` melempar exception bila tabelnya append-only. ERP butuh ini untuk audit_log & account_balances (ADR-004, security.md §3) dan menulis guardnya sendiri di Fase 1.
2. **`DocumentNumberService` sebagai paket opsional** — sekuens per bulan per jenis dokumen (`NNN/<TYPE>/MM/YYYY`, `No.NN/DD/MM/YYYY`), transaksional, tanpa reuse. Kebutuhan semua aplikasi dana publik di Indonesia; ERP akan menulis sendiri di Fase 2 (ADR-005).
3. **`HashChain` utility** — append + verify + report (persis audit-trail.md ERP); sekarang kami implementasikan sendiri (teruji tamper-detection). Kandidat `lombokclarion/audit`.
4. **`Session` middleware yang mengintegrasikan `packages/session` ke `Authenticate`** — saat ini Authenticate berbasis token HMAC stateless; kebijakan ERP (rotasi ID saat login, TTL 8 jam, revoke semua sesi saat disable user) menuntut server-side session store; kami menunggu integrasi ini sebelum mengganti TokenStore bawaan.
5. **Rate limiter pluggable** — interface + implementasi in-memory (long-running), DB (per-request runtime), Redis. (Terminologi sama dengan LK-B02.)
6. **`serve --watch`** — re-kompilasi template/container saat file berubah untuk dev loop; sekarang `optimize` harus diingat manual setelah edit bootstrap.
7. **`make:usecase`** — scaffolding Command + Handler + registrasi bus sekali jalan; kebutuhan setiap fase ERP (InputAbsensiHarian, GeneratePayroll, dsb. di Fase 2–3).
8. **`i18n` Nusantara dijalankan** — LombokCharts sudah menjanjikan Core-20+Nusantara; view/i18n package belum menyediakan katalog id-ID (kami butuh format tanggal/uang Indonesia di semua laporan).

---

## 5. Verifikasi fix lkfixes (2026-12-04, adopsi ke project ERP)

Proses: salin `packages/` + `autoload.php` build lkfixes ke repo ERP → buat `autoload.app.php` (LK-D01) → refactor ERP memakai API baru → verifikasi penuh.

| Fix | Adopsi di ERP | Bukti verifikasi |
|---|---|---|
| LK-B01 (compiler skip instance middleware) | — (langsung benar) | `optimize` sukses, compiled container + routes OK |
| LK-B02 (DB rate-limit store) | migrasi `CreateRateLimitBucketsTable` + `ServiceFactories::rateLimitStore()` auto-pick | test "6 hit lintas instance → 429"; smoke: lockout ke-6 → 429 |
| LK-B03 (runner factories) | tersedia; seeder no-arg tetap valid | suite hijau |
| LK-B04 (execTrustedDdl) | REVOKE audit_log pindah ke migrasi `CreateAuditLog` | `db:harden --check` = lapis verifikasi deploy |
| LK-B05 (doctor argon2) | — (langsung) | `doctor: all checks passed` (termasuk Argon2id) |
| LK-D01 (autoload.app.php) | file `autoload.app.php` baru; `autoload.php` framework tak diedit lagi | boot OK, boundary OK |
| LK-D02 (make --target) | dipakai mulai Fase 2 | — |
| LK-D03 (LazyMiddleware) | `Authorize` refactor: `(AuthManager, Rbac, AuditWriter, string $permission)`; routes pakai `new LazyMiddleware(Authorize::class, ['permission' => …])` | 3 test baru: 401 anonim, 403 GUDANG + audit `rbac.denied`, resolve per request |
| LK-D04 (templateSuffix) | `ViewEngine(templateSuffix: '.view.php')`; 7 template di-rename | semua halaman render (home/login/audit/errors) |
| LK-D05 (insertOrIgnore/returning) | dipakai Fase 2 (dedup alias) | — |
| LK-D06 (Route::public) | 3 route login/logout `->public(true)` inline | `audit:security` tak lagi memperingatkan auth route publik |
| LK-D07 (SchemaTypes) | migrasi F1 + **10 migrasi Fase 2** ditulis pakai `types()` | migrasi SQLite fresh OK (10 tabel master); pgsql mengikuti grammar helper |
| LK-D08 (insert returning) | **dipakai Fase 2**: repo master branch pgsql `insert($data, 'id')` / sqlite `lastInsertId()` | smoke CRUD supplier OK |
| LK-D02 (make --dir) | generator terverifikasi (stub SmokeTestGenerator dibuat + dihapus) | flag asli `--dir`, bukan `--target` |
| LK-D09 (csrfExempt) | 20+ route mutasi Fase 2 dideklarasikan inline `->csrfExempt(true)` + alasan di komentar | `audit:security` no issues |

Hasil akhir verifikasi: **56 test / 160 assertions hijau** (6 test baru khusus fix), `composer validate --strict` valid, `doctor` lulus, smoke end-to-end (login/me/403/429/audit chain 11 baris) OK.

## 6. Log pembaruan

| Tanggal | Fase | Temuan baru |
|---|---|---|
| 2026-12-02 | Fase 0–1 | LK-B01…B05, LK-D01…D08, ide E-01…E-08, pujian §3 |
| 2026-12-04 | Adopsi lkfixes | Semua B01–B05 & D01–D08 terverifikasi FIXED (§6); tambah LK-D09 (exempt CSRF route token-API) |
| 2026-12-04 | Fase 2 Master Data | **LK-D09 tertutup** (no issues dgn 20+ route mutasi); **LK-D10 baru** (§1, parity dev-boot vs compiled-boot utk handler CommandBus); LK-D02/LK-D05/LK-D08 terverifikasi dipakai; kebutuhan E-02 (DocumentNumberService) & E-04 (session+Authenticate) tetap ditunda ke fase berikutnya |
| 2026-12-04 | Adopsi **lkfixes r4** | **LK-D10 tertutup** — ketiga saran (bus handler auto-root, pesan concrete-class, parity probe) diimplementasi maintainer (§1 RESOLUSI); ERP hapus 14 entri manual extraRootIds, `optimize` → `[root]` + parity lulus; suite ERP hijau. E-01…E-08 tetap roadmap v1.1+/v2.3 (bukan backlog ERP) |
| 2026-12-07 | Fase 4 Pengadaan & Persediaan | LK-D10 terverifikasi ulang dgn 9 handler F4 (parity 95 ids / 0 mismatch — tanpa entri manual); LK-D11 terverifikasi ulang (6 method proyeksi PDO prepared, TD-30); **E-02 diperkuat**: kontrak `BuktiNumberGeneratorInterface` kini 2 format (`NNN/<TYPE>/…` + `No.NN/DD/MM/YYYY` sekuen lintas tanggal lintas PO+GR) — makin kuat sebagai kandidat `DocumentNumberService` framework v1.1; TANPA bug framework baru (ViewCompiler/ViewEngine/schema GENERATED/insertOrIgnore/performance semua berperilaku sesuai dokumen) |
| 2026-12-07 | Fase 3 Payroll + adopsi **r4.2** | **LK-D11 baru** (§1: QueryBuilder alias FROM / AS kolom untuk proyeksi join — workaround PDO prepared, TD-30); LK-D10 terverifikasi ulang dari sisi aplikasi dengan 3 handler baru Fase 3 (cukup `commandBus()`, `[root]` + parity 75 ids/0 mismatch); r4.2 vendor sync (table-sheet PHP v1.0.2 → `CsvCodec::encode(bom:, escapeFormulas:)` dipakai ekspor daftar nominatif; LombokCSS v0.1.14; Charts v0.1.10); E-02 (bukti otomatis) diimplementasi sisi aplikasi `BuktiNumberGeneratorInterface` (rangkaian lintas payroll+kas) — tetap usulan framework |
| 2026-12-07 | Fase 5 Keuangan & Periode + adopsi **r4.3** | **LK-D12 baru** (§2: migrasi data/DML tanpa jalur resmi — `execTrustedDdl` menolak DML dengan benar, tapi `MigrateCommand` tidak membawa map `factories` ke `MigrationRunner`; solusi ERP: migrasi pure-DDL + penegakan sqlite via trigger); **LK-D11 TERTUTUP** — r4.3 diadopsi drop-in (`QueryBuilder.php` + `tests/LkFeedbackD11Test.php` 8 test hijau; verifikasi maintainer §10 dikonfirmasi di ERP v0.5.0: 119/455 tetap hijau setelah drop-in); LK-D10 terverifikasi ulang dgn 4 handler F5 (`InputTransaksi/PreparePeriod/ClosePeriod/TandatanganiSptj` cukup di `commandBus()` — `[root]` + parity **104 ids / 0 mismatch**); **E-02 diperkuat lagi**: kontrak `BuktiNumberGeneratorInterface` kini **3 format** (`nextTypeDoc`, `nextNotaBarang`, + baru `nextBkk` `NNN/BKK/<rom>/<tahun>` & `nextListrik` `LS-NNN/<rom>/<tahun>`); audit periode `period.prepared/period.closed/period.signed` + `*.printed` (bku/lpa/sptj/bapsd) bekerja persis pola `AuditWriter`; TIDAK ada bug framework lain (schema GENERATED/insertOrIgnore/seeders/rate limit/ViewEngine semua sesuai dokumen) |
| 2026-12-07 | Fase 7 Impor Excel & Cut-over + adopsi **r4.5** | **LK-D13 TERTUTUP** — r4.5 diadopsi (docs-only §3b "Template syntax" → `docs/framework/`; 189/807 tetap hijau); **LK-D10 terverifikasi ulang** dgn 2 handler F7 (`ImporTemplateHandler`/`ApproveImporHandler` cukup di `commandBus()` — parity **118 ids / 0 mismatch**); **LK-D14 baru** (DX docs: kontrak invokasi controller `($request)` + param via `attribute()`, `Request::ip()` method-vs-property — dua jebakan 500/Warning F7, rincian §1); API baru framework terverifikasi: **`RateLimit::perHour(10)`** dipakai rate limit impor 10 file/jam (429 di POST ke-11, terbukti flow DoD); `SchemaBuilder::statement()` r4.4 TIDAK dibutuhkan (migrasi F7 tetap pure-DDL); QueryBuilder r4.3 immutable + `first()`/`where()->update()` dipakai repo Import — tanpa kejutan; LK-D10 "controller tetap di extraRootIds" kembali benar (pesan error compiled-container menunjuk 3 jalan keluar persis); **TANPA bug framework lain** (insertOrIgnore, LazyMiddleware, csrfExempt, parity probe, ViewEngine `.view.php` semua berperilaku sesuai dokumen) |
| 2026-12-07 | Fase 6 Sekolah, Survey & BI + adopsi **r4.4** | **LK-D12 TERTUTUP** — r4.4 diadopsi (`SchemaBuilder::statement()` + `MigrateCommand`/`SeedCommand` factories; wiring eksplisit `$migrationFactories = []` di `bootstrap/console.php`; 6 test pengunci `LkFeedbackD12Test` hijau; suite ERP **169/689 tetap hijau**); **LK-D10 terverifikasi ulang** dgn 2 handler F6 (`SimpanInsentifBatch/SimpanSurveyBatch` cukup di `commandBus()` — `[root]` + parity **113 ids / 0 mismatch**); **LK-D13 baru** (DX docs: grammar template belum didokumentasikan — `@php` tak didukung, concat `.`; saran bagian "Template syntax" HOW-TO.md); **koreksi rekam**: LombokCharts dist di repo ERP ternyata masih v0.1.0 (sync r4.2 tak sampai) — disinkronkan ke **v0.1.10 pasca-audit** saat F6 butuh `config.format.intlCurrency('id-ID','IDR')` (banner + marker LC-D01/D02/D05 terverifikasi, `optimize` menerbitkan hash baru `ad1a8cbf92c6`); E-02 tetap 3+1 format (insentif memakai `nextTypeDoc` rangkaian lintas payroll+kas — bukti berlanjut tanpa reuse, dipin test); **TANPA bug framework lain** (migrasi pure-DDL, insertOrIgnore, parity probe, view compile, `Route::csrfExempt` semua berperilaku sesuai dokumen) |

*(File ini diperbarui lagi di akhir setiap fase berikutnya — Fase 8 Hardening & Go-live dan seterusnya.)*

---

## F. Status Fase 8 — Hardening & Go-live (2026-12-08, sesi develop 11)

- **r4.6 diadopsi** (LK-D14 tertutup — lihat tabel). Verifikasi: 7 test `LkFeedbackD14Test` hijau; guard Kernel kini membuat trap controller-param GAGAL KERAS dgn arah (test unit yang memanggil handler langsung tidak menangkap ini — kontrak hidup di Kernel, uji lewat HTTP/Kernel persis seperti catatan maintainer); `Request::ip` property-access di IncentiveController (sisa F7) ikut dibetulkan ke method saat F8.
- **LK-D10 terverifikasi ulang** (+1 handler F8 `TetapkanPicSekolahHandler` cukup di `ServiceFactories::commandBus()`) — parity probe `optimize` **122 ids / 0 mismatch**.
- **TANPA bug framework baru.** Fitur F8 (enkripsi TD-23, idempotensi TD-38 sisa, outbox TD-34, pemetaan TD-39, rate limit menyeluruh, checklist `audit:hardening`, backup/restore CLI) semuanya memakai API framework terbukti: `RateLimitStore` DB-backed (LK-B02), `QueryBuilder` r4.3 immutable, migrasi pure-DDL (LK-D12 — 3 migrasi F8 tanpa DML, `statement()` tidak dibutuhkan), `LazyMiddleware` (LK-D03), `Route::public(true)`/`csrfExempt(true)` inline (LK-D06/LK-D09), `RouteCompiler::fingerprint` untuk `audit:hardening`.
- **Catatan desain (bukan temuan bug)** — limiter menyeluruh "60 req/menit/user" (api.md non-fungsional) dibangun sebagai middleware aplikasi `ApiRateLimit` (satu bucket per peer-address utk seluruh `/api/v1`) karena `RateLimit` framework mengunci per `(peer|METHOD|path)` — bentuk yang tepat utk limiter endpoint (login/impor), bukan limiter menyeluruh. Jika maintainer menganggap ini permintaan fitur (scope param opsional pada `RateLimit::perMinute(n, store, scope: 'global')`), silakan — sementara ini berjalan di sisi aplikasi tanpa perubahan framework.
- **Test ERP: 210 test / 921 assertion hijau** (14 test Fase 8 di `tests/AppFase8Test.php`); gerbang: `doctor` lulus, `audit:security` + `audit:sql` no issues, `audit:verify` chain utuh, `audit:hardening` checklist §1–6 lulus (exit 0), `composer validate --strict` valid, parity probe 122 ids / 0 mismatch.
