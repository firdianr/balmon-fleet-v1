# Pedoman Standar Rekayasa Aplikasi Laravel

Dokumen ini menjadi acuan baku untuk pengembangan, *code review*, refaktor, dan pemeliharaan aplikasi Laravel di lingkungan kerja (termasuk `balmon-fleet` dan proyek-proyek baru berikutnya).

---

## Daftar Isi

1. [Bab 1 — Konfigurasi, Environment & Dependensi (Fase 1)](#bab-1--konfigurasi-environment--dependensi-fase-1)
2. [Bab 2 — Basis Data, Migrasi & Model Eloquent (Fase 2)](#bab-2--basis-data-migrasi--model-eloquent-fase-2)
3. [Bab 3 — Konvensi Penamaan, Struktur Kode & Pembuatan Fungsi](#bab-3--konvensi-penamaan-struktur-kode--pembuatan-fungsi)
4. [Bab 4 — FormRequest, Services, Jobs & Mail (Fase 4)](#bab-4--formrequest-services-jobs--mail-fase-4)
5. [Bab 5 — Controllers Inti & Kontrak Backend → Frontend (Fase 5)](#bab-5--controllers-inti--kontrak-backend--frontend-fase-5)
6. [Bab 6 — Keamanan Berkas, Impor Data & Audit Trail](#bab-6--keamanan-berkas-impor-data--audit-trail)
7. [Bab 7 — Pengujian Otomatis, Kualitas Kode & Kesiapan Produksi](#bab-7--pengujian-otomatis-kualitas-kode--kesiapan-produksi)
8. [Lampiran — Checklist Code Review Cepat](#lampiran--checklist-code-review-cepat)

---

## Bab 1 — Konfigurasi, Environment & Dependensi (Fase 1)

### 1.1. Standar Stack & Paket (`composer.json`)
- **Versi Runtime:** PHP `^8.5` dan Laravel `^13` (selaraskan saat rilis LTS/mayor baru disepakati tim).
- **Kualitas Kode (Wajib di `require-dev`):**
  - `laravel/pint` untuk *formatting* otomatis.
  - `pestphp/pest` dan `pestphp/pest-plugin-laravel` untuk pengujian otomatis.
- **Skrip Standar di `composer.json`:**
  ```json
  "scripts": {
      "lint": ["@php vendor/bin/pint --test"],
      "format": ["@php vendor/bin/pint"],
      "test": ["@php artisan config:clear --ansi", "@php artisan test"]
  }
  ```
- **Instalasi Produksi:** Wajib menggunakan `composer install --no-dev --optimize-autoloader` agar paket pengembangan (seperti `laravel/boost`, `fakerphp/faker`, `pestphp/pest`) tidak masuk ke server produksi.

### 1.2. Aturan Konfigurasi (`config/` & `.env`)
- **Larangan `env()` di Luar `config/`:** File controller, service, model, job, dan Blade dilarang memanggil `env()` secara langsung. Semua nilai environment wajib melalui `config('...')` agar aman saat `php artisan config:cache` dijalankan.
- **Timezone & Lokalisasi (`config/app.php`):**
  ```php
  'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
  'locale' => env('APP_LOCALE', 'id'),
  'fallback_locale' => env('APP_FALLBACK_LOCALE', 'id'),
  'faker_locale' => env('APP_FAKER_LOCALE', 'id_ID'),
  ```
  Default `config/app.php` untuk `env` tetap `'production'` dan `debug` tetap `false`.
- **Konfigurasi Mail (`config/mail.php`):** Gunakan `MAIL_SCHEME` (hapus variabel usang `MAIL_ENCRYPTION` jika tidak dipakai mailer), tetapkan `timeout` numerik eksplisit (mis. `15`), dan gunakan fallback `env('MAIL_FROM_NAME') ?: env('APP_NAME', 'Laravel')`.
- **Pemisahan `config/permissions.php`:** Khusus menyimpan parameter izin/hak akses; data master organisasi (seperti daftar unit/departemen) ditempatkan di `config/organization.php` atau tabel database.
- **Aturan `.env.example`:**
  - Dilarang membiarkan variabel opsional bertanda `KEY=` (string kosong) jika `config/` berharap nilai *fallback*. Gunakan `KEY=nilai_contoh`, beri komentar (`# KEY=`), atau gunakan `env('KEY') ?: 'fallback'` di dalam file `config/`.
  - Sertakan semua variabel pihak ketiga beserta *timeout*-nya tanpa kredensial asli.
  - Pastikan tidak ada duplikasi variabel usang.

### 1.3. Penyimpanan Berkas (`config/filesystems.php`)
- **Default Disk:** Wajib `FILESYSTEM_DISK=local` (`storage/app/private`). Berkas sensitif (surat dinas, tanda tangan, dokumen BAST/PDF final, lampiran laporan/screenshot internal, foto profil) **harus** disimpan di disk `local`.
- **Disk `public`:** Hanya digunakan secara eksplisit (`->disk('public')`) untuk aset non-sensitif yang memang boleh diakses semua orang (mis. foto katalog unit/ilustrasi).
- **Akses Berkas Privat:** Apabila seluruh berkas privat disajikan melalui controller berotorisasi, set `'serve' => false` pada disk `local` untuk menghindari eksposur rute file otomatis yang tidak disengaja.
- **Penanganan Kegagalan I/O:** Aktifkan `'throw' => true` pada disk penyimpanan proyek baru—atau wajib memeriksa nilai balik boolean setiap operasi `Storage::put()` / `store()` dan mencatatnya ke log.

### 1.4. Integrasi Layanan Pihak Ketiga (`config/services.php`)
- Setiap integrasi API eksternal (mis. Gemini API, WhatsApp Gateway) wajib memiliki:
  - `timeout` eksplisit (mis. `'timeout' => (int) env('WA_GATEWAY_TIMEOUT', 10)`).
  - *Default* yang netral terhadap nama proyek (tanpa *hardcode* nama aplikasi lama).
  - Versi model AI yang dipin secara eksplisit di `.env` produksi agar perilaku ekstraksi stabil.
- Hapus blok layanan bawaan (`postmark`, `resend`, `ses`, `slack`) jika tidak digunakan proyek.

### 1.5. Standar `AppServiceProvider::boot()`
- Seluruh impor kelas wajib menggunakan `use` di bagian atas file (bukan *inline FQCN*).
- Setiap `in_array()` untuk pengecekan peran/izin wajib memakai mode strict (`true`).
- Nilai peran wajib mengacu ke Enum/konstanta terpusat.
- Pengaturan berbasis database di dalam `Gate::define()` wajib menggunakan *cache/memoization* agar tidak memicu kueri berulang pada satu siklus *request*.
- Pengaman dasar untuk **proyek baru** (untuk proyek eksisting diaktifkan bertahap setelah *smoke test*):
  ```php
  use Carbon\Carbon;
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Support\Facades\DB;

  Carbon::setLocale(config('app.locale'));
  DB::prohibitDestructiveCommands($this->app->isProduction());
  Model::shouldBeStrict(! $this->app->isProduction());
  ```

---

## Bab 2 — Basis Data, Migrasi & Model Eloquent (Fase 2)

### 2.1. Konvensi Migrasi
- **Penamaan File:** Proyek baru wajib memakai *timestamp* bawaan Laravel (`php artisan make:migration`) agar tidak bentrok antar *branch* Git (bukan awalan manual `001_`, `002_`).
- **Tipe Kolom Status / Role / Tipe:** Hindari SQL `enum()` pada kolom yang nilainya berpotensi bertambah; gunakan `string(50)` yang divalidasi lewat **PHP Backed Enum** di layer aplikasi.
- **Tipe Bilangan Non-Negatif:** Kolom hitungan, urutan, atau odometer (`start_km`, `end_km`, `distance_traveled`, `sort_order`, `file_size`) wajib menggunakan `unsignedInteger` / `unsignedBigInteger`.
- **Aturan Foreign Key:**
  - Seragamkan penggunaan helper Laravel (`restrictOnDelete()`, `nullOnDelete()`, `cascadeOnDelete()`), jangan mencampur dengan `->onDelete('...')`.
  - **Dilarang** memakai `cascadeOnDelete()` pada relasi menuju tabel riwayat transaksi/arsip resmi (`bookings`, `booking_documents`, log audit) dari entitas master (`users`, `vehicles`). Gunakan `restrictOnDelete()` atau `nullOnDelete()` disertai mekanisme nonaktif (`is_active`) / *soft delete*.
  - `cascadeOnDelete()` hanya diizinkan untuk tabel turunan murni yang tidak bermakna tanpa induknya.
- **Index & Constraint Unik:**
  - Beri index pada kolom filter status, kolom nomor dokumen unik parsial, serta rentang tanggal pengecekan bentrok (`index(['start_date', 'end_date'])`).
  - Setiap relasi `hasOne` per konteks (mis. 1 log per booking, 1 checklist per `(booking_id, type)`, 1 TTD per `(booking_id, document_type, signer_role)`) wajib dikunci dengan `unique` index di level database.
- **Panjang Kolom `slug`:** Minimal `string(120)`–`string(180)`, selalu `unique()`, dan wajib dipotong aman (`Str::limit`) sebelum disimpan.
- **Kolom Audit & Bukti Elektronik:** Tabel tanda tangan/persetujuan wajib mencatat `signed_at` (diisi eksplisit lewat `now()` di PHP), `ip_address` (`string(45)` agar mendukung IPv6), dan `user_agent` (`text`).

### 2.2. Standar Model Eloquent
- **Gaya Deklarasi Konsisten:** Pilih satu gaya per proyek (seragam memakai atribut `#[Fillable]` / `#[Hidden]` **atau** properti `protected $fillable` / `$hidden`).
- **Wajib `$fillable` Eksplisit:** Dilarang menggunakan `$guarded = ['id']` atau `$guarded = []` agar kolom sensitif (`status`, `reviewed_by`, `user_id`) tidak bisa tertimpa lewat *mass assignment*.
- **Satu Sumber Definisi `casts()`:** Dilarang mendefinisikan properti `protected $casts` dan method `protected function casts(): array` bersamaan. Gunakan `protected function casts(): array` untuk seluruh kolom angka, boolean, array/JSON, tanggal, dan Enum.
- **Nama Tabel Tak Beraturan:** Jika nama tabel tidak mengikuti pluralisasi Inggris otomatis Laravel (contoh: `Feedback` → `feedbacks`), deklarasikan `protected $table` secara eksplisit.
- **Return Type & Scope:**
  - Seluruh method relasi wajib memiliki *return type* eksplisit (`BelongsTo`, `HasMany`, `HasOne`).
  - Setiap `scopeXxx` wajib memiliki parameter dan *return type* `Illuminate\Database\Eloquent\Builder`.
- **Stabilitas & Keunikan `slug`:**
  - Sediakan helper pembuat slug unik (menambahkan akhiran `-1`, `-2`, dst. jika bentrok).
  - Slug yang dipakai sebagai URL publik, tautan notifikasi, atau QR verifikasi **tidak boleh berubah otomatis** saat `updating`.
- **Serialisasi Tanggal (`serializeDate`):** Model yang sering dioper ke JavaScript/Alpine.js wajib mem-override `serializeDate()` ke `Carbon::instance($date)->setTimezone(config('app.timezone'))->toIso8601String()`.
- **Bebas I/O & CSS di Model:**
  - Dilarang menaruh pemanggilan `Storage::exists()` atau kueri database di dalam accessor yang masuk ke `$appends`.
  - Dilarang menyimpan string class CSS/HTML (mis. `bg-rose-100 text-rose-800`) di dalam Model; letakkan pemetaan tampilan pada Blade, View Helper, atau PHP Enum.
- **Pengaturan Berbasis Cache (`AppSetting`):**
  - Bungkus hasil DB ke format `['found' => bool, 'value' => mixed]` sebelum masuk `Cache::rememberForever()` agar nilai *missing* dan `null` dapat dibedakan.
  - Sediakan *memoization* per-*request*, event `saved`/`deleted` untuk invalidasi cache, dan helper `flushMemo()` untuk pengujian.

---

## Bab 3 — Konvensi Penamaan, Struktur Kode & Pembuatan Fungsi

### 3.1. Konvensi Penamaan
| Elemen | Konvensi | Contoh |
| --- | --- | --- |
| **Nilai `role` & `status` DB (proyek baru)** | Bahasa Inggris `snake_case` | `app_admin`, `field_admin`, `employee`, `driver`, `approver`, `in_review` |
| **Istilah domain resmi lokal** | Boleh dipertahankan konsisten & dicatat di glosarium | `surat_tugas`, `nota_dinas`, `bast_peminjaman`, `pangkat`, `jabatan` |
| **Class / Model / Controller / Service / Enum** | `PascalCase` | `BookingController`, `DocumentArchiveService`, `BookingStatus` |
| **Method & Fungsi** | `camelCase` diawali kata kerja | `authorizeManager()`, `decodeChecklistItems()`, `normalizePhone()` |
| **Method Boolean / Guard** | Awalan `is`, `has`, `can`, `should` | `isSafePhotoPath()`, `hasActiveBooking()`, `canDelete()` |
| **Konstanta Class** | `UPPER_SNAKE_CASE` | `MAX_IMPORT_ROWS`, `ACTIVE_SCHEDULE_STATUSES` |
| **Variabel & Parameter** | `camelCase` deskriptif | `$lockedBooking`, `$oldSignaturePath`, `$shouldDeleteOldFile` |
| **Route Name** | `kebab-case` bertitik sesuai resource | `admin_app.vehicles.index`, `bookings.verify-return` |

### 3.2. Prinsip Pembuatan Fungsi & Method
- **Satu Fungsi Satu Tanggung Jawab (SRP):** Pecah method yang terlalu panjang menjadi helper `private` / *Action* / *Service* yang mudah dibaca dan diuji.
- **Type Hints & Return Type Eksplisit:** Selalu tulis tipe parameter dan *return type* (termasuk `?string`, `array`, `bool`, `void`). Gunakan *strict comparison* (`===`, `!==`, `in_array(..., true)`).
- **Gunakan `use` di Atas File:** Dilarang menulis *inline FQCN* (`\Illuminate\Support\Facades\Log::error(...)`) di dalam body fungsi kecuali untuk kelas global PHP dasar bila perlu.
- **Early Return (Guard Clause):** Hindari *nesting* `if/else` yang dalam; validasi kondisi gagal di awal fungsi lalu `return` / `abort` / `throw`.
  ```php
  private function isSafePhotoPath(?string $path): bool
  {
      return is_string($path)
          && $path !== ''
          && str_starts_with($path, self::VEHICLE_PHOTO_DIR . '/')
          && ! str_contains($path, '..')
          && ! str_contains($path, '\\')
          && ! str_contains($path, "\0");
  }
  ```
- **Helper Aman untuk Operasi Berulang:** Sentralisasi logika berisiko tinggi (seperti `normalizePhone()`, `isSafePath()`, `decodeChecklistItems()`, `sendWhatsAppSafe()`, `archiveDocumentSafe()`) agar tidak diduplikasi antar controller.
- **Larangan Menelan Exception:** Jangan pernah menulis `catch (Throwable $e) {}` kosong. Selalu catat log dengan konteks terstruktur (`id`, konteks aksi, pesan error) atau lempar ulang exception jika tidak dapat dipulihkan.

---

## Bab 4 — FormRequest, Services, Jobs & Mail (Fase 4)

### 4.1. FormRequest & Validasi
- Validasi kompleks atau yang dipakai berulang wajib ditempatkan di `FormRequest` (bukan diduplikasi *inline* di controller).
- Aturan reusable (seperti validasi tanda tangan PNG Base64, normalisasi array ID, aturan user) dipisahkan ke trait di `app/Http/Requests/Concerns/`.
- Setiap `FormRequest` wajib menulis `authorize()` secara eksplisit sesuai peran/kepemilikan, serta memanfaatkan `Rule::unique(...)->where(...)` atau `Rule::exists(...)->where('is_active', true)`.
- Pada `prepareForValidation()`, hanya `merge()` field opsional jika `$this->has('field')` agar request parsial tidak menimpa data lama menjadi `null`.

### 4.2. External Services & Gateway HTTP
- Seluruh URL, nama sesi, kredensial, dan `timeout` **wajib** dibaca dari `config/services.php`.
- Pasang `Http::connectTimeout()` dan `Http::timeout()` eksplisit; susun base URL agar kompatibel dengan host HTTPS tanpa nomor port.
- Deduplikasi dan bersihkan tujuan (nomor telepon setelah normalisasi `08...` → `628...`, email lowercase) sebelum mengirim pesan massal.
- Bedakan hasil **sukses**, **gagal sementara** (timeout/jaringan/`5xx` → retry), dan **gagal permanen** (`401`/`403`/format salah → hentikan retry dan log).
- Untuk proyek baru, utamakan *instance method* / *dependency injection* agar mudah di-*mock* dalam pengujian.

### 4.3. Background Jobs & Queue Reliability
- Setiap Job wajib menetapkan `$tries`, `$backoff`, `$timeout`, serta handler `failed(Throwable $exception)` dengan log konteks terstruktur.
- Untuk polling/retry panjang terhadap layanan eksternal yang mungkin *offline*, gunakan `$this->release($delay)` daripada melempar exception di tiap percobaan agar log produksi tidak dibanjiri *stack trace*.
- Jangan menyimpan biner besar (PDF/gambar) di dalam properti Job; kirim ID/path dan baca ulang saat eksekusi worker.
- Pastikan `--timeout` pada `php artisan queue:work` lebih besar dari `$timeout` Job terlama.

### 4.4. Mailable & Antrean Dokumen
- Pada `Mailable implements ShouldQueue` dengan trait `SerializesModels`, **jangan** mengandalkan `loadMissing()` di `__construct()` karena relasi terhapus saat serialisasi. Selalu panggil `loadMissing()` di `content()` / `attachments()`.
- Hindari kueri berulang di dalam loop lampiran; ambil koleksi arsip sekaligus lalu petakan dengan `keyBy()`.

### 4.5. Service Statistik & Perhitungan Tanggal (Carbon 3+)
- Normalisasi parameter filter di awal service (`startOfDay()` s.d. `endOfDay()`).
- Pada Carbon 3, **dilarang** memakai `startOfDay()->diffInDays(endOfDay())` karena menghasilkan float; hitung hari kalender dengan `startOfDay()` di kedua sisi lalu cast `(int)`.
- Gunakan pola overlap interval baku (`start_date <= $rangeEnd` AND `end_date >= $rangeStart`).
- Pertahankan pengguna nonaktif dalam peta referensi historis agar laporan lama tidak kehilangan atribusi departemen.

---

## Bab 5 — Controllers Inti & Kontrak Backend → Frontend (Fase 5)

### 5.1. Ukuran Controller & Otorisasi Berlapis
- **Cegah *God Controller*:** Ekstrak logika lintas controller ke *Service/Action* dan konstanta status ke PHP Backed Enum / konstanta model.
- **Otorisasi Berlapis (*Defense-in-Depth*):** Selain middleware rute, tambahkan pengecekan peran eksplisit (mis. `authorizeManager()`, `authorizeAdmin()`, atau Policy/Gate) di setiap method mutasi maupun halaman admin.

### 5.2. Transaksi, Locking & Anti-Race Condition (TOCTOU)
- Seluruh guard status/kepemilikan pra-aksi (`edit`, `update`, `review`, `destroy`, `cancel`) **wajib** divalidasi ulang di dalam `DB::transaction()` menggunakan `lockForUpdate()`, termasuk mengunci baris referensi yang dicek ketersediaannya.
- **Pola Manipulasi File Aman:**
  1. Simpan berkas baru ke lokasi tujuan terlebih dahulu.
  2. Simpan perubahan ke DB di dalam transaksi.
  3. Hapus berkas baru pada blok `catch` jika transaksi gagal.
  4. Hapus berkas lama **hanya setelah transaksi DB berhasil commit** (dengan guard `$oldPath !== $newPath`).
- **Layanan Pasca-Commit:** Pengiriman WA/email dan pembuatan arsip PDF terenkripsi wajib dijalankan **setelah** transaksi commit dan dibungkus `try/catch` dengan logging terstruktur agar kegagalan layanan eksternal tidak memicu HTTP 500 setelah data sudah berubah.
- **Penanganan `restrictOnDelete()`:** Pada method `destroy()`, tangkap `QueryException` pelanggaran *foreign key constraint* (SQLSTATE `23503`, MySQL `1451`, SQLite `19`) dan kembalikan pesan ramah pengguna. Lindungi juga agar akun sendiri atau `admin_app` aktif terakhir tidak dapat terhapus.

### 5.3. Konsistensi Cek Bentrok, Pencarian & Tanggal
- **Pencarian LIKE & Filter Allowlist:** Validasi nilai filter (`status`, `category`, `rating`) terhadap allowlist, batasi panjang input pencarian (mis. `100` karakter), dan escape wildcard LIKE (`addcslashes($search, '\\%_')`).
- **Cek `date-only` vs `datetime`:** Saat membandingkan kolom tanggal-saja (cuti/absensi) terhadap jadwal `datetime`, wajib menormalisasi kedua ujung dengan `startOfDay()` / `endOfDay()`.
- **Cek Bentrok Personel Menyeluruh:** Sertakan seluruh kolom peran terkait (`user_id`, `driver_id`, dan `participants`).
- **Kontrak Tanggal ke Frontend/Alpine.js:** Seluruh *timestamp* yang dioper ke JavaScript wajib memakai format **ISO-8601 dengan timezone aplikasi** (`toIso8601String()`).
- **Validasi Payload Waktu & Boolean:** Gunakan `after:now` untuk jadwal `datetime`, `Rule::requiredIf($request->boolean(...))` alih-alih `required_if:flag,true`, dan hindari menggabungkan aturan `accepted` dengan `boolean` untuk input checkbox HTML.

### 5.4. Validasi JSON Checklist & Integritas Audit
- Dekode setiap input string JSON (mis. `items` checklist) melalui helper terpusat yang memastikan hasil berupa array tidak kosong, struktur elemen valid, dan batas panjang terkendali.
- Saat mengembalikan status transaksi dari `rejected` ke `pending`, bersihkan seluruh kolom jejak tahap lama (`allocated_by/at`, `approved_by/at`, dll.) agar *timeline* tidak menampilkan status selesai palsu.
- Jangan mengubah `slug` yang sudah dipakai sebagai tautan publik/notifikasi/QR saat nomor dokumen diedit, kecuali disertai mekanisme *redirect*.

### 5.5. Privasi Data View, Agregasi & Notifikasi
- Data sensitif (daftar `phone` pengguna, `activeBookings`, `attendances`) hanya dikirim ke view bagi peran yang membutuhkannya dan dibatasi sesuai rentang tanggal data yang tampil.
- Ringkas beberapa query `COUNT(*)` per status menjadi satu query agregasi (`GROUP BY status` atau `SUM(CASE WHEN ... END)` yang kompatibel MySQL/SQLite/PostgreSQL).
- Pastikan seluruh relasi yang dipakai pasca-transaksi sudah di-*eager load* (`loadMissing()`/`load()`) agar kompatibel dengan `Model::shouldBeStrict()`.
- Gunakan sintaks format pesan yang benar untuk kanal terkait (WhatsApp memakai satu bintang `*bold*`, bukan `**bold**`), dan jangan mengirim password *plaintext* di dalam pesan notifikasi.

---

## Bab 6 — Keamanan Berkas, Impor Data & Audit Trail

### 6.1. Penyajian Berkas Privat
- Selalu validasi prefix direktori yang diizinkan, tolak `..`, `\`, dan null byte (`\0`).
- Validasi MIME type terhadap allowlist (mis. `image/jpeg`, `image/png`, `image/webp`).
- Sertakan header keamanan:
  ```php
  [
      'Content-Type'           => $mime,
      'Content-Disposition'    => 'inline',
      'Cache-Control'          => 'private, max-age=3600',
      'X-Content-Type-Options' => 'nosniff',
  ]
  ```

### 6.2. Pengarsipan, Enkripsi & Integritas Dokumen
- Gunakan `hash_equals()` untuk perbandingan *hash* (anti *timing attack*) dan baca cipher dari `config('app.cipher')`.
- Batasi panjang nama file agar aman di Windows maupun Linux (atau gunakan UUID).
- Dokumentasikan pencadangan `APP_KEY` dan prosedur rotasi `APP_PREVIOUS_KEYS` — kehilangan `APP_KEY` membuat seluruh arsip terenkripsi tidak dapat dipulihkan.
- Untuk proyek baru, gunakan `Crypt::encrypt($bytes, false)` / `Crypt::decrypt($bytes, false)` guna menghindari overhead dan permukaan serangan PHP `serialize()`.

### 6.3. Sanitasi URL Input
- Untuk kolom URL bebas (seperti `page_url` pada laporan bug/feedback):
  - Tolak skema berbahaya (`javascript:`, `data:`) serta URL protokol-relatif (`//`).
  - Izinkan hanya skema `http`/`https` yang valid atau path relatif internal yang diawali satu `/` tanpa karakter kontrol.

### 6.4. Hardening Impor Excel (`.xlsx`) & CSV
- **Batas Ukuran & Kuota:** Tetapkan batas ukuran XML uncompressed (`statName()` maks. 10 MB per entry untuk mencegah *Zip Bomb*), batas jumlah kolom (50), batas jumlah baris (500), dan batas payload `rows_json` (2 MB).
- **Proteksi XML (XXE):** Tolak konten yang mengandung `<!DOCTYPE` atau `<!ENTITY`, dan parse dengan flag `LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING`.
- **Manajemen Resource & Kompatibilitas PHP 8.4+:** Tutup `$zip->close()` dan `fclose()` di dalam blok `finally`; kirim parameter escape eksplisit pada `fgetcsv($handle, 0, $delimiter, '"', '\\')`.
- **Deteksi Duplikat & Konflik:** Tolak notasi ilmiah Excel (`E+`), deteksi duplikat internal (`email`/`nip`) baik di tahap *preview* maupun *import*, serta deteksi konflik bila `email` dan `nip` mengarah ke dua akun berbeda.

---

## Bab 7 — Pengujian Otomatis, Kualitas Kode & Kesiapan Produksi

### 7.1. Standar Pengujian (Pest / PHPUnit)
- Setiap perbaikan bug keamanan, transaksi, atau aturan bisnis wajib disertai pengujian otomatis yang mencakup:
  - *Happy path* dan *edge case* validasi.
  - Otorisasi lintas peran (`403 Forbidden`) termasuk akses file privat.
  - Skenario *lifecycle* (nonaktif akun/maintenance unit, FK `restrictOnDelete()`).
  - Konsistensi notifikasi (mis. format nomor HP `08...` vs `628...` tidak memicu *false-trigger* atau duplikat WA).
- Gunakan `Http::fake()`, `Storage::fake()`, `Mail::fake()`, dan `Queue::fake()` agar pengujian cepat dan terisolasi dari layanan eksternal.

### 7.2. Checklist Override Produksi (Saat Deploy)
- [ ] `APP_ENV=production` dan `APP_DEBUG=false`
- [ ] `APP_URL=https://...` (HTTPS wajib)
- [ ] `LOG_LEVEL=warning` atau `error`
- [ ] `SESSION_SECURE_COOKIE=true`
- [ ] Akun database khusus non-`root` dengan kata sandi kuat
- [ ] `BCRYPT_ROUNDS=12` (atau lebih tinggi sesuai kapasitas server)
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] Jalankan `php artisan config:cache`, `route:cache`, dan `view:cache`
- [ ] Pastikan `APP_KEY` tercadangkan aman dan worker queue memiliki `--timeout` di atas `$timeout` Job terlama

---

## Lampiran — Checklist Code Review Cepat

- [ ] Tidak ada `env()` di luar folder `config/`
- [ ] Tidak ada *inline FQCN* yang seharusnya memakai `use`
- [ ] Semua `in_array()` memakai strict mode (`true`)
- [ ] Semua model memakai `$fillable` eksplisit dan satu method `casts()`
- [ ] Semua method relasi, scope, dan helper memiliki *type hint* & *return type*
- [ ] Guard status/kepemilikan diulang di dalam `DB::transaction()` + `lockForUpdate()`
- [ ] Penghapusan file lama dan pengiriman WA/email dilakukan **setelah** transaksi commit
- [ ] Tidak ada password *plaintext* di log maupun pesan notifikasi
- [ ] Path file divalidasi anti *path traversal* (`..`, `\`, `\0`) dan memakai allowlist MIME
- [ ] `vendor/bin/pint --test` dan `php artisan test` lulus hijau