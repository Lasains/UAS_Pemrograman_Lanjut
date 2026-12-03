# Modul 01: Fondasi Arsitektur Bersama, Database, Auth & RBAC

> **Cakupan Modul**: Fondasi teknis yang dipakai bersama oleh seluruh **3 role** (`barista`, `supervisor`, `owner`) di proyek **BeanFlow**.  
> **Prasyarat**: Sudah membaca [`README.md`](./README.md).

---

## 1. Analogi Kafe — "Denah Dapur, Kunci Pintu, & Buku Catatan"

Sebelum membaca baris kode, bayangkan aplikasi BeanFlow seperti bangunan fisik sebuah kedai kopi (*coffee shop*) yang sibuk:

* **Database MySQL (Gudang Arsip Utama)**: Seluruh fakta kafe—daftar bahan, tanggal kedaluwarsa tiap karton susu, catatan pemakaian harian, dan laporan bahan rusak—disimpan permanen di sini dalam 6 lemari arsip (*tabel*). Lemari ini dikunci agar arsip penting tidak bisa dirobek sembarangan (`restrictOnDelete`).
* **Middleware (Satpam Pintu & Penjaga Privasi)**: Sebelum seseorang boleh masuk ke ruang tertentu, satpam memeriksa tiga hal:
  1. Apakah dia sudah punya kartu identitas aktif (`auth`)?
  2. Apakah jabatannya sesuai dengan ruangan yang dituju (`RoleMiddleware`, alias `role:...`)? Contoh: Barista tidak boleh masuk ke ruang keuangan Owner.
  3. Saat dia keluar/logout, satpam memastikan kaca ruangannya langsung tertutup (`PreventBackHistory`, alias `nocache`) agar orang berikutnya di komputer kasir tidak bisa menekan tombol *Back* browser untuk mengintip layar sebelumnya.
* **Controller & Model (Kepala Operasional & Asisten Data)**: Controller menerima permintaan dari layar (misal: *"Simpan pemakaian 2 botol susu"*), memvalidasi datanya, lalu menyuruh Model Eloquent membaca atau menulis ke MySQL dengan aman.
* **Inertia.js + React (Layar Kasir / Tablet Bar)**: Alih-alih membuat dua aplikasi terpisah yang berkomunikasi lewat REST API JSON manual, Inertia.js bertindak sebagai kurir cepat yang langsung mengantarkan data dari Controller Laravel ke komponen React (`.tsx`) sebagai *props*, lengkap dengan tipe data aman dari `resources/js/types/inventory.d.ts`.

---

## 2. Arsitektur Request Lifecycle (Laravel + Inertia.js)

Saat pengguna mengklik menu atau mengirim form di browser, begini perjalanan satu *request* hingga halaman baru tampil:

```mermaid
flowchart LR
    A["Browser (React + Inertia Link / useForm)"] -->|"1. HTTP Request"| B["routes/web.php & routes/auth.php"]
    B -->|"2. Cek Login & Anti-Cache"| C["Middleware (auth, nocache)"]
    C -->|"3. Cek Hak Akses Role"| D["RoleMiddleware (role:...)"]
    D -->|"4a. Role Tidak Cocok"| E["HTTP 403 Forbidden"]
    D -->|"4b. Role Cocok"| F["Controller (app/Http/Controllers)"]
    F -->|"5. Query / Simpan Data"| G["Model Eloquent & MySQL"]
    G -->|"6. Kembalikan Data"| F
    F -->|"7. Inertia::render(Page, props) + shared auth/flash"| H["HandleInertiaRequests::share()"]
    H -->|"8. Props Diterima Komponen"| I["React Page (resources/js/Pages/...)"]
```

**Kenapa proyek ini memakai Inertia.js, bukan REST API JSON terpisah?**  
Karena dengan Inertia.js, Laravel tetap memegang kendali penuh atas *routing*, *session cookie* (lebih aman dari serangan pencurian token di `localStorage`), dan *middleware* RBAC, sementara antarmukanya tetap modern, cepat, dan interaktif menggunakan React + TypeScript tanpa perlu *reload* halaman penuh.

---

## 3. Bedah Skema Database (6 Tabel Utama & Relasi Eloquent)

Seluruh skema didefinisikan di `database/migrations/` dan dihubungkan lewat relasi Eloquent di `app/Models/`:

```mermaid
erDiagram
    USERS ||--o{ STOCK_USAGES : "mencatat (user_id)"
    USERS ||--o{ WASTE_LOGS : "melapor (reported_by)"
    USERS ||--o{ WASTE_LOGS : "menyetujui (approved_by)"
    CATEGORIES ||--o{ INGREDIENTS : "mengelompokkan (category_id)"
    INGREDIENTS ||--o{ INGREDIENT_BATCHES : "memiliki (ingredient_id)"
    INGREDIENT_BATCHES ||--o{ STOCK_USAGES : "dikurangi (ingredient_batch_id)"
    INGREDIENT_BATCHES ||--o{ WASTE_LOGS : "dilaporkan rusak (ingredient_batch_id)"
```

### Rincian 6 Tabel & Keputusan Tipe Data

1. **`users`** (`0001_01_01_000000_create_users_table.php` + `2026_01_01_000001_add_role_to_users_table.php`)
   * Menyimpan akun staf kafe (`name`, `email`, `password`).
   * Kolom `role` bertipe `enum('owner', 'supervisor', 'barista')` dengan nilai default `'barista'`.
2. **`categories`** (`2026_01_01_000002_create_categories_table.php`)
   * Mengelompokkan bahan baku (mis. *Dairy*, *Beans*, *Syrup*).
   * Kolom `slug` (`string(120)->unique()`) memastikan pengenal kategori unik di tingkat database.
3. **`ingredients`** (`2026_01_01_000003_create_ingredients_table.php`)
   * Master data bahan baku (`name`, `unit`, `minimum_stock`, `warning_days`).
   * `category_id` memakai `->restrictOnDelete()` agar kategori yang masih punya bahan tidak bisa dihapus sembarangan.
4. **`ingredient_batches`** (`2026_01_01_000004_create_ingredient_batches_table.php`)
   * Inti dari sistem **FEFO**. Setiap kiriman supplier disimpan sebagai 1 baris batch (`batch_code` unik, `initial_stock`, `current_stock`, `received_date`, `expiry_date`, `cost_per_unit`, `status`).
   * **Tipe data `decimal(10, 2)` untuk stok & `decimal(12, 2)` untuk harga (`cost_per_unit`)**: Dipilih alih-alih `float`/`double` agar perhitungan stok (mis. `0.25` liter) dan uang rupiah **bebas dari galat pembulatan biner** (*floating-point precision error*).
   * **Kolom `status` bertipe `enum('active', 'exhausted', 'expired', 'disposed')`**: Menggantikan penghapusan permanen.
   * **Indeks Performa**: `idx_fefo_query` pada `['ingredient_id', 'status', 'expiry_date']` dan `idx_expiry_date` pada `'expiry_date'` mempercepat query FEFO dan dasbor *early warning*.
5. **`stock_usages`** (`2026_01_01_000005_create_stock_usages_table.php`)
   * Mencatat riwayat pemakaian harian (`quantity_used`, `usage_date`, `is_fefo_compliant`, `deviation_reason`, `notes`).
   * `ingredient_batch_id` dan `user_id` keduanya memakai `->restrictOnDelete()`.
6. **`waste_logs`** (`2026_01_01_000006_create_waste_logs_table.php`)
   * Mencatat pengajuan bahan rusak (`waste_quantity`, `financial_loss`, `reason`, `status`: `pending` / `approved` / `rejected`).
   * `reported_by` memakai `->restrictOnDelete()`, sedangkan `approved_by` (nullable) memakai `->nullOnDelete()`.
   * Di `app/Models/WasteLog.php`, `approved_by` dan `financial_loss` **sengaja tidak dimasukkan** ke `$fillable` agar tidak bisa dimanipulasi lewat *mass assignment* dari form pengguna.

> **Kenapa banyak relasi memakai `restrictOnDelete()`?**  
> Dalam sistem inventaris & keuangan kafe, data transaksi adalah **jejak audit (*audit trail*)**. Jika seorang Barista *resign* atau satu batch susu sudah habis lalu datanya dihapus dengan `cascadeOnDelete()`, maka seluruh riwayat pemakaian dan laporan kerugian rupiah yang terkait akan ikut lenyap—membuat laporan keuangan Owner tidak cocok. Dengan `restrictOnDelete()`, database menolak penghapusan permanen data induk selama masih ada riwayat transaksi.

---

## 4. Bedah Kode Per Fungsi / Komponen

### Fungsi: `RoleMiddleware::handle(Request $request, Closure $next, string ...$roles)`
* **Lokasi**: `app/Http/Middleware/RoleMiddleware.php` (didaftarkan dengan alias `'role'` di `bootstrap/app.php`).
* **Tujuan**: Memastikan hanya pengguna yang memiliki salah satu peran yang diizinkan pada route tersebut yang boleh melanjutkan request.
* **Input / Parameter**:
  * `$request`: Objek HTTP request yang masuk.
  * `$next`: Fungsi penerus ke middleware/controller berikutnya.
  * `...$roles`: Daftar string role yang diizinkan (contoh: `'barista', 'supervisor'`).
* **Alur Logika Bisnis**:
  1. Mengambil user yang sedang login lewat `$request->user()`.
  2. Jika belum login (`! $user`), langsung mengarahkan ke halaman `login`.
  3. Mengecek secara ketat (`strict: true`) apakah `$user->role` ada di dalam array `$roles` via `in_array($user->role, $roles, true)`.
  4. Jika tidak cocok, menghentikan request dengan `abort(403, 'Akses ditolak...')`.
  5. Jika cocok, meneruskan request ke `$next($request)`.
* **Output / Return Value**: Objek `Response` dari proses berikutnya, redirect ke `login`, atau halaman error `403 Forbidden`.
* **Cuplikan Kode (`app/Http/Middleware/RoleMiddleware.php`)**:
  ```php
  public function handle(Request $request, Closure $next, string ...$roles): Response
  {
      $user = $request->user();
      if (! $user) {
          return redirect()->route('login');
      }
      if (! in_array($user->role, $roles, true)) {
          abort(403, 'Akses ditolak. Anda tidak memiliki izin untuk mengakses halaman ini.');
      }
      return $next($request);
  }
  ```
* **Kaitan dengan Bagian Lain**: Membungkus grup route di `routes/web.php` (seperti `role:barista,supervisor`, `role:supervisor`, dan `role:owner`).

---

### Fungsi: `PreventBackHistory::handle(Request $request, Closure $next)`
* **Lokasi**: `app/Http/Middleware/PreventBackHistory.php` (didaftarkan dengan alias `'nocache'` di `bootstrap/app.php`).
* **Tujuan**: Mencegah data sensitif pada halaman privat terlihat kembali saat pengguna menekan tombol *Back* browser setelah logout (*Back-Forward Cache / BFCache* dan riwayat SPA Inertia).
* **Input / Parameter**: `$request` (HTTP request) dan `$next` (Closure).
* **Alur Logika Bisnis**:
  1. Mengecek apakah request berjalan di *secure context* (`HTTPS`, `localhost`, `127.0.0.1`, atau `::1`) karena enkripsi history Inertia v2 (Web Crypto AES-GCM) hanya berjalan di *secure context*.
  2. Jika ya, memanggil `Inertia::encryptHistory()` sebelum request diproses.
  3. Menjalankan `$next($request)` di dalam blok `try ... finally` agar konfigurasi `Inertia::encryptHistory` dikembalikan ke default di blok `finally`.
  4. Menyisipkan 3 header HTTP anti-cache ke `$response`: `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache`, dan `Expires: Sat, 01 Jan 2000 00:00:00 GMT`.
* **Output / Return Value**: `Response` yang sudah dilengkapi header HTTP anti-cache.
* **Cuplikan Kode (`app/Http/Middleware/PreventBackHistory.php`)**:
  ```php
  $shouldEncrypt = $request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true);
  if ($shouldEncrypt) {
      Inertia::encryptHistory();
  }
  try {
      $response = $next($request);
  } finally {
      if ($shouldEncrypt) {
          Inertia::encryptHistory((bool) config('inertia.history.encrypt', false));
      }
  }
  $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
  ```
* **Kaitan dengan Bagian Lain**: Dipasang pada grup `Route::middleware(['auth', 'nocache'])` di `routes/web.php` dan `routes/auth.php`, serta berpasangan dengan `Inertia::clearHistory()` di `ProfileController::destroy()`.

---

### Fungsi: `HandleInertiaRequests::share(Request $request)`
* **Lokasi**: `app/Http/Middleware/HandleInertiaRequests.php` (otomatis terpasang di stack `web` pada `bootstrap/app.php`).
* **Tujuan**: Mengirimkan data global yang selalu dibutuhkan oleh setiap halaman React tanpa harus dikirim ulang secara manual di setiap Controller.
* **Input / Parameter**: `$request` (HTTP request saat ini).
* **Alur Logika Bisnis**:
  1. Menggabungkan *shared props* bawaan Inertia (`...parent::share($request)`).
  2. Menyisipkan objek `auth.user` berisi hanya 4 field aman (`id`, `name`, `email`, `role`) jika user login, atau `null` jika tamu. Password/token tidak ikut terkirim.
  3. Menyisipkan objek `flash` (`success`, `error`, `warning`, `info`) menggunakan *closure* (`fn () => ...`) agar baru dievaluasi saat dibutuhkan.
* **Output / Return Value**: Array asosiatif `auth` dan `flash` yang otomatis masuk ke `usePage().props` di React.
* **Cuplikan Kode (`app/Http/Middleware/HandleInertiaRequests.php`)**:
  ```php
  public function share(Request $request): array
  {
      return [
          ...parent::share($request),
          'auth' => [
              'user' => $request->user() ? [
                  'id' => $request->user()->id,
                  'name' => $request->user()->name,
                  'email' => $request->user()->email,
                  'role' => $request->user()->role,
              ] : null,
          ],
          'flash' => [
              'success' => fn () => $request->session()->get('success'),
              'error' => fn () => $request->session()->get('error'),
          ],
      ];
  }
  ```
* **Kaitan dengan Bagian Lain**: Dibaca langsung oleh `AuthenticatedLayout.tsx` untuk menampilkan nama/badge role di sidebar, memfilter menu, dan memunculkan banner notifikasi *flash*.

---

### Fungsi: `User::dashboardRoute()` (dan `isOwner()`, `isSupervisor()`, `isBarista()`)
* **Lokasi**: `app/Models/User.php`.
* **Tujuan**: Menentukan nama route tujuan pertama kali setelah user berhasil login atau mengakses `/dashboard`, serta menyediakan helper pengecekan role yang mudah dibaca.
* **Input / Parameter**: Menggunakan properti `$this->role` milik instance model `User` yang sedang aktif.
* **Alur Logika Bisnis**:
  1. `isOwner()`, `isSupervisor()`, dan `isBarista()` membandingkan `$this->role === '...'` secara ketat dan mengembalikan boolean.
  2. `dashboardRoute()` menggunakan ekspresi `match ($this->role)` untuk memetakan:
     * `'owner'` ➔ `'dashboard.owner'`
     * `'supervisor'` ➔ `'inventory.index'`
     * `'barista'` ➔ `'dashboard.barista'`
     * `default` ➔ `'inventory.index'`
* **Output / Return Value**: String nama route Laravel (misal `'dashboard.barista'`).
* **Cuplikan Kode (`app/Models/User.php`)**:
  ```php
  public function dashboardRoute(): string
  {
      return match ($this->role) {
          'owner' => 'dashboard.owner',
          'supervisor' => 'inventory.index',
          'barista' => 'dashboard.barista',
          default => 'inventory.index',
      };
  }
  ```
* **Kaitan dengan Bagian Lain**: Dipanggil oleh route `GET /dashboard` di `routes/web.php` (`return redirect()->route($request->user()->dashboardRoute());`).

---

### Fungsi: `ProfileController::destroy(Request $request)`
* **Lokasi**: `app/Http/Controllers/ProfileController.php`.
* **Tujuan**: Menghapus akun pengguna dari menu `/profile` secara aman tanpa memutus jejak audit transaksi atau melempar error `500` database.
* **Input / Parameter**: `$request` berisi `password` konfirmasi (`current_password`).
* **Alur Logika Bisnis**:
  1. Memvalidasi bahwa password yang dimasukkan cocok dengan password akun saat ini (`'password' => ['required', 'current_password']`).
  2. Mengecek apakah `$user` pernah mencatat pemakaian stok (`stockUsages()->exists()`), melaporkan waste (`reportedWasteLogs()->exists()`), atau menyetujui waste (`approvedWasteLogs()->exists()`).
  3. Jika salah satu `true`, langsung melempar `ValidationException` (`422`) dengan pesan ramah **sebelum** logout.
  4. Jika bersih dari riwayat transaksi, melakukan `Auth::logout()`, lalu mencoba `$user->delete()` di dalam `try ... catch (QueryException)` sebagai pengaman lapis kedua (jika gagal di DB, user di-login-kan ulang dan diberi error validasi).
  5. Mengosongkan sesi (`invalidate()`, `regenerateToken()`) serta membersihkan riwayat Inertia (`Inertia::encryptHistory(false); Inertia::clearHistory();`).
* **Output / Return Value**: `RedirectResponse` ke `/` (yang kemudian diarahkan ke `/login`).
* **Cuplikan Kode (`app/Http/Controllers/ProfileController.php`)**:
  ```php
  if (
      $user->stockUsages()->exists()
      || $user->reportedWasteLogs()->exists()
      || $user->approvedWasteLogs()->exists()
  ) {
      throw ValidationException::withMessages([
          'account' => 'Akun tidak dapat dihapus karena masih memiliki riwayat transaksi stok atau laporan bahan rusak untuk menjaga jejak audit.',
      ]);
  }
  Auth::logout();
  $user->delete();
  ```
* **Kaitan dengan Bagian Lain**: Menjaga konsistensi constraint `restrictOnDelete()` pada tabel `stock_usages` dan `waste_logs`.

---

### Komponen: `AuthenticatedLayout` (Filtering Sidebar RBAC)
* **Lokasi**: `resources/js/Layouts/AuthenticatedLayout.tsx`.
* **Tujuan**: Menyediakan kerangka tampilan (*app shell*) dengan sidebar navigasi yang hanya menampilkan menu sesuai hak akses role pengguna yang login.
* **Input / Parameter**: `header` (opsional `ReactNode`) dan `children` (konten halaman), serta membaca `page.props.auth.user` dari `usePage()`.
* **Alur Logika Bisnis**:
  1. Mendefinisikan konstanta `NAVIGATION_GROUPS` berisi 3 grup menu (`OPERASIONAL BAR`, `MANAJEMEN INVENTARIS`, `EKSEKUTIF & LAPORAN`), di mana setiap grup dan item memiliki array `roles: Role[]`.
  2. Memanggil `getRoleMeta(user?.role)` untuk menentukan label badge role (mis. `Barista Shift`, `Supervisor Gudang`, `Owner Eksekutif`).
  3. Saat merender sidebar, melakukan `.filter((group) => group.roles.includes(user?.role))` pada tingkat grup, lalu `.filter((item) => item.roles.includes(user?.role))` pada tingkat item menu.
* **Output / Return Value**: JSX layout lengkap dengan sidebar responsif, dropdown profil, dan area notifikasi `flash`.
* **Cuplikan Kode Tampilan (`AuthenticatedLayout.tsx`)**:
  ```tsx
  {NAVIGATION_GROUPS.filter((group) =>
      group.roles.includes(user?.role || 'barista'),
  ).map((group) => {
      const visibleItems = group.items.filter((item) =>
          item.roles.includes(user?.role || 'barista'),
      );
      if (visibleItems.length === 0) return null;

      return (
          <div key={group.title}>
              <div className="px-2.5 pb-2 text-[10px] font-bold uppercase tracking-wider text-content-subtle">
                  {group.title}
              </div>
              <nav className="space-y-1">
                  {visibleItems.map((item) => (
                      <Link key={item.label} href={resolveHref(item)}>
                          {item.label}
                      </Link>
                  ))}
              </nav>
          </div>
      );
  })}
  ```
* **Kaitan dengan Bagian Lain**: Membungkus hampir seluruh halaman terautentikasi di `resources/js/Pages/`. **Penting**: Filtering menu di React ini hanya untuk kenyamanan UI; keamanan sesungguhnya tetap dijaga oleh `RoleMiddleware` di backend.

---

## 5. Pelajaran dari Bug QA Terkait Fondasi & Auth

### `BUG-28`: Delete Account Memicu `500 Internal Server Error` saat User Punya Riwayat Transaksi
* **Masalah**: Sebelumnya `ProfileController::destroy()` langsung memanggil `$user->delete()` tanpa mengecek relasi. Karena `stock_usages` dan `waste_logs` memakai `restrictOnDelete()`, MySQL melempar exception `500`.
* **Before vs After**:
  ```php
  // BEFORE (bermasalah)
  Auth::logout();
  $user->delete(); // Crash 500 jika user pernah catat stock_usages / waste_logs

  // AFTER (solusi di ProfileController.php)
  if (
      $user->stockUsages()->exists()
      || $user->reportedWasteLogs()->exists()
      || $user->approvedWasteLogs()->exists()
  ) {
      throw ValidationException::withMessages([
          'account' => 'Akun tidak dapat dihapus karena masih memiliki riwayat transaksi stok atau laporan bahan rusak untuk menjaga jejak audit.',
      ]);
  }
  ```

### `BUG-29`: Halaman Registrasi Publik (`/register`) Terbuka untuk Tamu Luar
* **Masalah**: Rute `GET /register` dan `POST /register` bawaan Laravel Breeze sempat aktif di `routes/auth.php`, sehingga siapa pun dari internet bisa membuat akun `barista` sendiri.
* **Before vs After**:
  ```php
  // BEFORE di routes/auth.php
  Route::middleware('guest')->group(function () {
      Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
      Route::post('register', [RegisteredUserController::class, 'store']);
      // ...
  });

  // AFTER di routes/auth.php (rute /register dihapus dari grup guest)
  Route::middleware('guest')->group(function () {
      Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
      // Hanya login, forgot-password, dan reset-password yang aktif
  });
  ```

### `BUG-30`: Tombol Back Browser Setelah Logout Menampilkan Halaman Ter-Cache (`BFCache`)
* **Masalah**: Di komputer/tablet bar yang dipakai bergantian, menekan tombol *Back* setelah logout masih menampilkan sisa tampilan stok terakhir dari *Back-Forward Cache* browser.
* **Before vs After**:
  ```php
  // BEFORE di routes/web.php
  Route::middleware(['auth'])->group(function () { ... });

  // AFTER di routes/web.php & bootstrap/app.php
  // Middleware 'nocache' (PreventBackHistory) ditambahkan ke seluruh rute terautentikasi
  Route::middleware(['auth', 'nocache'])->group(function () { ... });
  ```

---

## 6. Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS

1. **Pertanyaan Penguji**: *"Kenapa di proyek ini kalian memakai Inertia.js, bukan membuat REST API JSON dengan `fetch()` atau `axios` seperti biasa?"*
   * **Kunci Jawaban**: Karena BeanFlow adalah aplikasi *monolith* di mana frontend dan backend berada dalam satu repositori. Inertia.js menjembatani Laravel dan React secara langsung lewat `Inertia::render()`, sehingga kami tetap mendapat kecepatan navigasi ala SPA (tanpa *full page reload*) namun tetap bisa memakai *session authentication* dan *middleware* Laravel secara aman tanpa repot mengelola token JWT atau duplikasi endpoint API.

2. **Pertanyaan Penguji**: *"Menu sidebar untuk Owner sudah disembunyikan dari Barista di `AuthenticatedLayout.tsx`. Apakah itu sudah cukup aman?"*
   * **Kunci Jawaban**: **Tidak cukup.** Menyembunyikan menu di React hanya lapisan UX agar tampilan rapi, tetapi pengguna tetap bisa mengetik langsung URL seperti `/analytics` di address bar. Keamanan sesungguhnya berada di backend pada `routes/web.php` melalui `RoleMiddleware` (`role:owner`), yang memverifikasi `$user->role` di server dan langsung membalas `403 Forbidden` jika tidak berhak.

3. **Pertanyaan Penguji**: *"Mengapa pada migrasi `stock_usages` dan `waste_logs` digunakan `restrictOnDelete()` dan bukan `cascadeOnDelete()`?"*
   * **Kunci Jawaban**: Untuk menjaga integritas **jejak audit (*audit trail*)**. Jika memakai `cascadeOnDelete()`, menghapus satu akun barista atau satu batch bahan akan ikut menghapus seluruh riwayat pemakaian stok dan kerugian finansial (`financial_loss`) terkait. Dengan `restrictOnDelete()`, database menolak penghapusan permanen data induk yang sudah memiliki transaksi, dan `ProfileController::destroy()` juga memvalidasi hal ini sebelum menghapus akun.

4. **Pertanyaan Penguji**: *"Apa alasan memilih tipe data `decimal(10, 2)` untuk stok dan `decimal(12, 2)` untuk harga (`cost_per_unit`), bukan `float`?"*
   * **Kunci Jawaban**: Tipe `float` menggunakan representasi biner (*floating-point*) yang rentan menghasilkan selisih pembulatan kecil (misal `0.1 + 0.2 = 0.30000000000000004`). Untuk perhitungan stok bahan dan nominal uang rupiah (`financial_loss`), `decimal` menyimpan angka eksak sehingga saldo stok dan laporan keuangan selalu presisi.

5. **Pertanyaan Penguji**: *"Bagaimana cara aplikasi melindungi terminal bar bersama agar staf lain tidak bisa menekan tombol Back setelah staf sebelumnya logout?"*
   * **Kunci Jawaban**: Melalui middleware `PreventBackHistory` (alias `nocache`) pada semua route `auth`. Middleware ini menyematkan header HTTP `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache`, dan `Expires` agar browser tidak menyimpan halaman privat ke dalam *Back-Forward Cache (BFCache)*, serta mengaktifkan `Inertia::encryptHistory()` pada *secure context*.

6. **Pertanyaan Penguji**: *"Kenapa kolom `approved_by` dan `financial_loss` pada model `WasteLog` tidak dimasukkan ke dalam `$fillable`?"*
   * **Kunci Jawaban**: Untuk mencegah serangan *Mass Assignment*. Kolom `approved_by` dan `financial_loss` hanya boleh diisi oleh logika server saat Supervisor menyetujui laporan (`approve()`), bukan berasal dari input request form pengguna.
