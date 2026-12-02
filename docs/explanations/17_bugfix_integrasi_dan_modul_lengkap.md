# Dokumentasi Perbaikan & Integrasi Penuh Sistem Inventaris Kafe

Dokumen ini menjelaskan setiap fungsi dan komponen yang diperbaiki atau ditambahkan agar seluruh modul backend dan frontend berjalan sinkron dengan database MySQL dan aturan bisnis kafe.

---

## 1. Model `IngredientBatch` (`app/Models/IngredientBatch.php`)

### Fungsi: `getDaysUntilExpiryAttribute()`
* **Tujuan**: Menghitung sisa hari menuju tanggal kedaluwarsa secara akurat (bernilai negatif jika sudah lewat hari ini).
* **Input / Parameter**: Menggunakan properti `$this->expiry_date` pada model batch.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Mengambil tanggal hari ini pada pukul 00:00 (`Carbon::today()`).
  2. Menormalisasi tanggal kedaluwarsa ke pukul 00:00 (`startOfDay()`).
  3. Menghitung selisih hari bertanda (`diffInDays(..., false)`) agar Carbon 3 mengembalikan angka negatif untuk barang kedaluwarsa dan positif untuk barang yang masih aman.
* **Output / Return Value**: `int` (contoh: `-2` untuk lewat 2 hari, `0` untuk hari ini, `5` untuk 5 hari lagi).
* **Kaitan dengan Bagian Lain**: Digunakan oleh `ExpiryBadge` dan `getExpiryStatusAttribute()` untuk menyalakan lampu lalu lintas hijau/kuning/merah.

### Fungsi: `getUrgencyStatusAttribute()`
* **Tujuan**: Menyamakan nama atribut status kedaluwarsa antara backend (`expiry_status`) dan tipe TypeScript frontend (`urgency_status`).
* **Output / Return Value**: `string` (`'safe' | 'warning' | 'critical'`).

---

## 2. Master Data (`CategoryController` & `IngredientController`)

### Fungsi: `CategoryController::store(Request $request)` & `destroy(Category $category)`
* **Tujuan**: Menambah kategori bahan (seperti Dairy, Syrup) dan mencegah penghapusan kategori yang masih dipakai oleh bahan baku.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. `store`: Memvalidasi nama kategori unik, lalu membuat `slug` otomatis dengan `Str::slug()`.
  2. `destroy`: Mengecek apakah masih ada bahan baku pada kategori tersebut; jika masih ada, penghapusan ditolak dengan pesan error yang ramah.
* **Kaitan dengan Bagian Lain**: Melayani halaman `Ingredients/Index.tsx` milik Supervisor.

### Fungsi: `IngredientController::index()`, `store()`, `update()`, `destroy()`
* **Tujuan**: Menampilkan dan mengelola daftar master bahan baku beserta total stok aktifnya.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. `index`: Mengambil seluruh bahan beserta kategori dan menjumlahkan stok batch yang berstatus `'active'`.
  2. `store` & `update`: Memvalidasi nama unik, satuan (`ml`, `gram`, `pcs`), stok minimum, dan batas hari peringatan.
  3. `destroy`: Menolak penghapusan jika bahan sudah memiliki riwayat batch agar jejak audit tidak hilang.

---

## 3. Pemakaian Stok FEFO (`StockUsageController`)

### Fungsi: `StockUsageController::index()`
* **Tujuan**: Menyajikan daftar bahan dan batch aktifnya yang sudah diurutkan berdasarkan kedaluwarsa terdekat (FEFO), seperti menaruh kotak susu paling lama di rak paling depan chiller.
* **Output / Return Value**: Merender `Usage/Index.tsx` dengan props `ingredients` (batch pertama ditandai `is_fefo_recommended = true`) dan `recentUsages`.

### Fungsi: `StockUsageController::store(Request $request)`
* **Tujuan**: Mencatat pemakaian bahan barista, memotong stok secara aman, dan mewajibkan alasan jika barista tidak mengambil batch prioritas FEFO.
* **Input / Parameter**: `ingredient_batch_id`, `quantity_used`, `deviation_reason` (opsional jika patuh FEFO), `notes`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Membungkus proses dalam `DB::transaction` dan mengunci baris batch (`lockForUpdate()`) agar tidak terjadi bentrok stok jika dua barista mencatat bersamaan.
  2. Memastikan stok batch mencukupi; jika kurang, transaksi dibatalkan dengan pesan validasi.
  3. Membandingkan batch pilihan dengan batch FEFO teratas; jika berbeda dan alasan deviasi kosong, validasi menolak permintaan.
  4. Mengurangi `current_stock` dan mengubah status batch menjadi `'exhausted'` bila stok mencapai 0.

---

## 4. Pelaporan & Persetujuan Bahan Rusak (`WasteLogController`)

### Fungsi: `WasteLogController::store(Request $request)`
* **Tujuan**: Mencatat laporan bahan rusak dari Barista dengan status awal `'pending'` tanpa langsung memotong stok gudang.
* **Alur Logika Bisnis**: Memvalidasi jumlah rusak tidak melebihi stok aktif, menghitung estimasi `financial_loss`, lalu menyimpan tiket laporan.

### Fungsi: `WasteLogController::approve(Request $request, WasteLog $wasteLog)` & `reject()`
* **Tujuan**: Memberikan keputusan Supervisor atas laporan bahan rusak.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. `approve`: Di dalam `DB::transaction`, memverifikasi tiket masih `'pending'`, menghitung kerugian final (`waste_quantity * cost_per_unit`), mengubah status tiket menjadi `'approved'`, lalu memotong `current_stock` batch menjadi `0` dan menandai status batch `'disposed'` (tanpa hard delete).
  2. `reject`: Mengubah status tiket menjadi `'rejected'` tanpa menyentuh stok batch.

---

## 5. Dasbor & Analitik (`DashboardController`)

### Fungsi: `barista()`, `owner()`, `analytics()`, `export()`
* **Tujuan**: Menyediakan ringkasan operasional untuk Barista serta metrik finansial dan ekspor CSV untuk Owner.
* **Kaitan dengan Bagian Lain**: Terhubung ke `Barista/Dashboard.tsx`, `Dashboard.tsx` (Owner), dan `Analytics/Index.tsx`.

---

## 6. Komponen Halaman Frontend (`resources/js/Pages/**`)

### Komponen: `UsageIndex`, `BatchesCreate`, `WasteCreate`, `WasteIndex`, `Dashboard`, `AnalyticsIndex`, `IngredientsIndex`, `BatchesEdit`, `BatchesShow`, `InventoryIndex`
* **Tujuan**: Menghubungkan seluruh antarmuka React/Inertia ke backend Laravel menggunakan `useForm` dan `router` (menggantikan data dummy lokal), memperbaiki rute navigasi di `AuthenticatedLayout.tsx`, serta memotong string tanggal ISO-8601 (`slice(0, 10)`) pada tampilan `Inventory/Index.tsx` agar tampil ringkas dalam format `yyyy-mm-dd(x hari)`.
* **Alur Logika Bisnis**: Setiap form mengirim request HTTP ke route Laravel, menampilkan error validasi dari backend melalui `InputError`, dan memperbarui tampilan otomatis via Inertia props.

---

## Bugfix #18 — Route `/stock-usages/create` (404 Fix)

**Tanggal:** 28 November 2026  
**Ditemukan via:** Playwright E2E Test

### Fungsi: `Route::get('/stock-usages/create', fn() => redirect()->route('stock-usages.index'))`

* **Tujuan**: Mencegah error 404 ketika pengguna mengakses `/stock-usages/create` langsung (misalnya dari bookmark atau link lama), karena form FEFO terintegrasi di halaman index (`/stock-usages`), bukan di halaman terpisah.
* **Input / Parameter**: HTTP GET request ke `/stock-usages/create`
* **Alur Logika Bisnis**:
  1. Laravel menerima request GET ke `/stock-usages/create`
  2. Closure langsung memanggil `redirect()->route('stock-usages.index')`
  3. Browser mendapat HTTP 302 → redirect ke `/stock-usages`
  4. Pengguna landing di halaman form FEFO yang benar
* **Output / Return Value**: HTTP 302 Redirect ke `stock-usages.index`
* **Kaitan dengan Bagian Lain**: Alias safety net untuk `stock-usages.index`. Tidak mengubah logika apapun.

**Analogi Kafe**: Seperti menambahkan tanda panah di pintu gudang "Kalau mau catat pemakaian, masuk dari pintu depan" — pengguna tidak perlu tahu pintu mana yang "resmi".

---

## Bugfix #19 — Perbaikan Link Aksi Batch di Inventory & Quick-Login Barista

**Tanggal:** 28 November 2026  
**Ditemukan via:** Playwright E2E CRUD Test

### 1. Komponen: `Index` (`resources/js/Pages/Inventory/Index.tsx`)
* **Tujuan**: Memperbaiki tautan tombol aksi di daftar rincian batch agar tidak mengarah ke URL 404, serta menyediakan tombol **Edit Batch** bagi Supervisor.
* **Input / Parameter**: Props `ingredients`, `summaryStats`, serta data user login dari `usePage().props.auth.user`.
* **Alur Logika Bisnis**:
  1. Membaca `role` user yang sedang login untuk menentukan apakah pengguna adalah `supervisor` (`isSupervisor`).
  2. Mengarahkan tombol **"Pakai di Bar"** ke `route('stock-usages.index', { batch_id: batch.id })` (menggantikan `/usage/create` yang 404).
  3. Mengarahkan tombol **"Lapor Basi"** ke `route('waste-logs.create', { batch_id: batch.id })` (menggantikan `/waste/create` yang 404).
  4. Menampilkan tombol **"Edit Batch"** ke `route('batches.edit', batch.id)` khusus untuk Supervisor agar dapat mengoreksi stok/catatan/tanggal batch langsung dari UI.
* **Output / Return Value**: JSX halaman Monitoring Inventaris dengan seluruh tombol aksi yang valid.
* **Kaitan dengan Bagian Lain**: Terhubung ke `StockUsageController@index`, `WasteLogController@create`, dan `IngredientBatchController@edit`.

### 2. Komponen: `Login` & `handleQuickLogin` (`resources/js/Pages/Auth/Login.tsx`)
* **Tujuan**: Menyelaraskan kredensial kartu demo 1-Klik akun Barista dengan `UserSeeder.php`.
* **Input / Parameter**: Objek `DemoAccount` yang berisi `email` dan `password` masing-masing role.
* **Alur Logika Bisnis**:
  1. Menambahkan properti `password` di array `DEMO_ACCOUNTS` (`@AnGgA123` untuk Barista, `password` untuk Supervisor dan Owner).
  2. Menjadikan `'@AnGgA123'` sebagai nilai awal form (karena default pilihan kartu adalah Barista).
  3. Saat kartu demo diklik, `handleQuickLogin` mengirim `account.email` dan `account.password` ke route `login`.
* **Output / Return Value**: Request POST login dengan kredensial yang sesuai database seeder.
* **Kaitan dengan Bagian Lain**: Terhubung ke `UserSeeder.php` dan `AuthenticatedSessionController@store`.

---

## Bugfix #20 — Pembatasan Akses `/inventory` (Barista Forbidden 403)

**Tanggal:** 28 November 2026

### 1. Route: `GET /inventory` (`routes/web.php`)
* **Tujuan**: Memastikan hanya `supervisor` dan `owner` yang dapat mengakses halaman Monitoring Inventaris & Kedaluwarsa (`/inventory`), sedangkan `barista` ditolak (`403 Forbidden`).
* **Input / Parameter**: Middleware `role:supervisor,owner`.
* **Alur Logika Bisnis**:
  1. Setiap request `GET /inventory` melewati middleware `auth` lalu `role:supervisor,owner`.
  2. Jika role pengguna adalah `barista`, `RoleMiddleware` langsung mengembalikan HTTP `403 Forbidden`.
  3. `supervisor` dan `owner` tetap dapat mengakses halaman seperti biasa.
* **Output / Return Value**: Render halaman `Inventory/Index` untuk Supervisor & Owner, atau `403` untuk Barista.
* **Kaitan dengan Bagian Lain**: Terhubung ke `RoleMiddleware` dan sidebar `AuthenticatedLayout.tsx`.

### 2. Fungsi: `IngredientBatchController::store(StoreBatchRequest $request)` (`app/Http/Controllers/IngredientBatchController.php`)
* **Tujuan**: Mencegah Barista terkena error `403` setelah berhasil menyimpan penerimaan batch baru.
* **Input / Parameter**: Data batch tervalidasi dari `StoreBatchRequest` dan user yang sedang login (`$request->user()`).
* **Alur Logika Bisnis**:
  1. Menyimpan batch baru ke `ingredient_batches` dalam `DB::transaction`.
  2. Mengecek role pengguna: jika `barista`, redirect ke `dashboard.barista`; jika `supervisor`/`owner`, redirect ke `inventory.index`.
* **Output / Return Value**: `RedirectResponse` ke dashboard sesuai role dengan pesan sukses.
* **Kaitan dengan Bagian Lain**: Selaras dengan tombol navigasi pada komponen `BatchesCreate` (`resources/js/Pages/Batches/Create.tsx`).

---

## Bugfix #21 — Redirect Barista dari `/inventory` ke Dasbor Barista

**Tanggal:** 28 November 2026

### Fungsi: `IngredientBatchController::index(Request $request)` (`app/Http/Controllers/IngredientBatchController.php`)
* **Tujuan**: Mengarahkan pengguna dengan role `barista` yang mencoba membuka `/inventory` langsung ke halaman `dashboard.barista` alih-alih menampilkan error `403`.
* **Input / Parameter**: `Request $request` yang membawa user login (`$request->user()`).
* **Alur Logika Bisnis**:
  1. Memeriksa role pengguna di awal method `index()`.
  2. Jika `$request->user()?->role === 'barista'`, langsung mengembalikan `redirect()->route('dashboard.barista')`.
  3. Untuk `supervisor` dan `owner`, melanjutkan query stok bahan & batch FEFO lalu me-render `Inventory/Index`.
* **Output / Return Value**: `RedirectResponse` ke `dashboard.barista` untuk Barista, atau `Inertia\Response` untuk Supervisor & Owner.
* **Kaitan dengan Bagian Lain**: Berjalan bersama `routes/web.php` dan `DashboardController::barista()`.


---

## Bugfix #22 — Perbaikan Integritas QA (`BUG-17`, `BUG-18`, `BUG-19`, `BUG-20`, `BUG-22`): Validasi Master Kategori & Bahan

### Fungsi: `CategoryController::store()`, `update()`, & `validateCategoryPayload()` (`app/Http/Controllers/CategoryController.php`)
* **Tujuan**: Mencegah error server `500` ketika nama kategori hanya berisi emoji/simbol (menghasilkan `slug` kosong) atau nama berbeda tanda baca yang bentrok pada kolom `slug` (`BUG-17`, `BUG-18`, `BUG-22`).
* **Input / Parameter**: `Request $request` berisi `name`, serta ID opsional `$ignoreId` saat memperbarui kategori yang sudah ada.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memvalidasi `name` wajib diisi, maksimal 100 karakter, dan unik di tabel `categories`.
  2. Membentuk `$slug = Str::slug(trim((string) $value))`; menolak dengan validasi `422` jika `$slug === ''` atau jika `$slug` sudah terdaftar di kategori lain.
  3. Menangkap `UniqueConstraintViolationException` sebagai pengaman tambahan jika ada dua request masuk bersamaan di milidetik yang sama agar selalu menghasilkan error validasi `422`, bukan `500`.
* **Output / Return Value**: Data kategori tersimpan rapi ke database, atau pesan error validasi di bawah input nama kategori.
* **Kaitan dengan Bagian Lain**: Terhubung ke form `Tambah Kategori Baru` dan `<InputError message={categoryForm.errors.name} />` di `Ingredients/Index.tsx`.

### Fungsi: `IngredientController::store()`, `update()`, & `validateIngredientPayload()` (`app/Http/Controllers/IngredientController.php`)
* **Tujuan**: Mencegah crash `500` akibat nilai `minimum_stock` melampaui kapasitas `decimal(10, 2)` (`BUG-20`) dan melindungi satuan `unit` bahan agar tidak bisa diganti setelah memiliki riwayat batch (`BUG-19`).
* **Input / Parameter**: `Request $request` berisi `category_id`, `name`, `unit`, `minimum_stock`, `warning_days`, serta model `$ingredient` opsional saat update.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memusatkan seluruh aturan validasi di `validateIngredientPayload()` agar tidak ada duplikasi antara `store()` dan `update()`.
  2. Menambahkan batas `'max:99999999.99'` pada `minimum_stock` beserta pesan error Bahasa Indonesia untuk `minimum_stock`, `warning_days`, dan `unit`.
  3. Khusus saat `update()`, mengecek `$ingredient->batches()->exists()`; bila bahan sudah memiliki riwayat batch dan input `unit` berbeda dari nilai lama, tolak dengan error validasi `422` pada field `unit`.
* **Output / Return Value**: Master bahan tersimpan/diperbarui atau error validasi `422` dikembalikan ke antarmuka.
* **Kaitan dengan Bagian Lain**: Bekerja bersama komponen `<InputError>` baru di `resources/js/Pages/Ingredients/Index.tsx`.
* **Analogi Kafe**: Kategori kopi tidak boleh diberi label stiker kosong berisi emoji saja tanpa tulisan, dan satuan takaran susu yang sudah terlanjur dipakai berbulan-bulan di nota beli (`botol`) tidak boleh tiba-tiba diganti menjadi `pcs` supaya pembukuan harga modal tidak kacau.

---

## Bugfix #23 — Perbaikan Keamanan, Audit Akun, Anti-BFCache, & Isolasi Dasbor Barista (`BUG-27`, `BUG-28`, `BUG-29`, `BUG-30`)

**Tanggal:** 2 Desember 2026  
**Ditemukan via:** QA Simulasi `TC-61` s.d. `TC-78`

### 1. Pengetatan Route `GET /dashboard/barista` (`routes/web.php` — `BUG-27` / `TC-63`)
* **Tujuan**: Memastikan halaman dasbor operasional Barista (`/dashboard/barista`) hanya dapat dibuka oleh `barista` dan `supervisor`, sehingga `owner` yang mengetik URL tersebut langsung ditolak (`403 Forbidden`).
* **Input / Parameter**: HTTP GET request ke `/dashboard/barista` dari pengguna yang sudah login dengan atribut `role`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Route `GET /dashboard/barista` (`dashboard.barista`) dipindahkan dari grup umum `auth` ke dalam grup `middleware(['role:barista,supervisor'])` di `routes/web.php`.
  2. Saat `owner` mencoba mengakses URL tersebut, `RoleMiddleware` memeriksa role dan langsung menghentikan request dengan HTTP `403`.
  3. `barista` dan `supervisor` tetap menerima halaman `Barista/Dashboard` seperti biasa.
* **Output / Return Value**: `Inertia\Response` (`200 OK`) untuk Barista/Supervisor, atau HTTP `403 Forbidden` untuk Owner.
* **Kaitan dengan Bagian Lain**: Konsisten dengan daftar menu grup `OPERASIONAL BAR` di `resources/js/Layouts/AuthenticatedLayout.tsx` dan diuji pada `MasterDataAndDashboardTest.php`.
* **Analogi Kafe**: Seperti mengunci pintu masuk area belakang mesin espresso agar pemilik kafe (`owner`) yang hanya bertugas memantau pembukuan tidak masuk ke ruang kerja operasional bar.

### 2. Fungsi: `ProfileController::destroy(Request $request)` (`app/Http/Controllers/ProfileController.php` — `BUG-28` / `TC-66`)
* **Tujuan**: Mencegah server crash HTTP `500` akibat pelanggaran *foreign key* (`restrictOnDelete()`) saat akun staf yang pernah mencatat transaksi mencoba menghapus akunnya sendiri, sekaligus menjaga jejak audit tetap utuh.
* **Input / Parameter**: `$request` berisi `password` konfirmasi akun aktif (`$request->user()`).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memvalidasi `password` pengguna dengan aturan `current_password`.
  2. **Sebelum** memanggil `Auth::logout()`, mengecek apakah `$user` sudah memiliki catatan di `stockUsages()`, `reportedWasteLogs()`, atau `approvedWasteLogs()`.
  3. Jika salah satu riwayat ditemukan, menolak permintaan dengan `ValidationException` pada field `account` sehingga sesi tetap login dan muncul pesan penolakan ramah (bukan `500`).
  4. Jika belum ada riwayat sama sekali, menjalankan `Auth::logout()`, menghapus akun di dalam blok `try/catch (QueryException)` (jika tiba-tiba terbentur constraint DB, login-kan kembali user dan tolak dengan pesan ramah), lalu mengosongkan session, meregenerasi CSRF token, mereset/membersihkan history Inertia, dan redirect ke `/`.
* **Output / Return Value**: Redirect ke `/profile` dengan error validasi `account` (jika ber-riwayat) atau redirect ke `/` setelah akun bersih terhapus.
* **Kaitan dengan Bagian Lain**: Terhubung ke modal konfirmasi `DeleteUserForm.tsx`, tabel `stock_usages` & `waste_logs`, dan diuji pada `ProfileTest.php`.
* **Analogi Kafe**: Seperti karyawan yang pernah menandatangani nota pemakaian susu atau berita acara bahan basi: namanya tidak boleh dihilangkan dari buku arsip kasir supaya catatan keuangan kafe tetap bisa diaudit.

### 3. Komponen: `DeleteUserForm` (`resources/js/Pages/Profile/Partials/DeleteUserForm.tsx` — `BUG-28` / `TC-66`)
* **Tujuan**: Menampilkan pesan penolakan penghapusan akun (`errors.account`) langsung di dalam modal konfirmasi agar pengguna tidak kebingungan ketika penghapusan ditolak karena riwayat audit.
* **Input / Parameter**: Props opsional `className` (`string`) serta `errors` validasi Inertia dari `useForm({ password: '' })`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Saat form modal disubmit via `destroy(route('profile.destroy'))`, jika backend mengembalikan `ValidationException` pada key `account`, Inertia memicu callback `onError` sehingga modal tetap terbuka.
  2. Komponen membaca `(errors as Record<string, string | undefined>).account` dan menampilkan kotak peringatan merah (`role="alert"`) tepat di dalam modal di atas input password.
  3. Jika user menekan tombol `Cancel`, `closeModal()` membersihkan seluruh `errors` dan mereset input password.
* **Output / Return Value**: Elemen JSX section & modal hapus akun dengan kotak error audit yang jelas.
* **Kaitan dengan Bagian Lain**: Terhubung ke `ProfileController::destroy()`.

### 4. Penutupan Registrasi Publik (`routes/auth.php` & `resources/js/Pages/Welcome.tsx` — `BUG-29` / `TC-67`)
* **Tujuan**: Menutup celah keamanan agar tamu dari luar kafe tidak dapat mendaftar akun `barista` sendiri lewat halaman `/register`.
* **Input / Parameter**: Request HTTP `GET /register` dan `POST /register` dari pengguna yang belum login.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Menghapus definisi route `GET /register` (`name('register')`) dan `POST /register` beserta import `RegisteredUserController` dari grup `guest` di `routes/auth.php`.
  2. Menghapus tautan `<Link href={route('register')}>` dari `resources/js/Pages/Welcome.tsx` agar tidak muncul error runtime Ziggy ketika komponen `Welcome` dirender.
* **Output / Return Value**: Seluruh akses ke `/register` kini menghasilkan `404 Not Found` dan tidak membuat user baru di database.
* **Kaitan dengan Bagian Lain**: Diuji di `tests/Feature/Auth/RegistrationTest.php`; halaman login `Login.tsx` memang sudah tidak menampilkan link registrasi.
* **Analogi Kafe**: Seperti menonaktifkan formulir "Daftar Jadi Pegawai Sendiri" di depan pintu kafe — hanya manajer kafe yang berhak membuatkan akun pegawai resmi.

### 5. Middleware `PreventBackHistory::handle()` (`app/Http/Middleware/PreventBackHistory.php`, `bootstrap/app.php`, `routes/web.php`, `routes/auth.php`) & `AuthenticatedSessionController::destroy()` (`BUG-30` / `TC-71`)
* **Tujuan**: Memastikan setelah pengguna menekan **"Keluar Sistem"**, menekan tombol **Back (`<-`)** browser tidak lagi menampilkan sisa tampilan halaman privat dari *Back-Forward Cache* (`BFCache`) maupun riwayat SPA Inertia.
* **Input / Parameter**: `$request` pada rute grup `auth` dan `$next` pipeline middleware.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Middleware `PreventBackHistory` (didaftarkan dengan alias `'nocache'` di `bootstrap/app.php` dan dipasang pada grup `auth` di `routes/web.php` & `routes/auth.php`) mengaktifkan `Inertia::encryptHistory()` saat request berada di konteks aman (`localhost`/`127.0.0.1`/HTTPS) dan meresetnya kembali di blok `finally`.
  2. Setelah `$next($request)` selesai (termasuk untuk `Inertia::render`, `RedirectResponse`, dan `StreamedResponse` CSV di `DashboardController::export()`), middleware menempelkan header `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache`, dan `Expires: Sat, 01 Jan 2000 00:00:00 GMT`.
  3. Pada `AuthenticatedSessionController::destroy()`, setelah session di-invalidate dan token CSRF diregenerasi, dipanggil `Inertia::encryptHistory(false)` dan `Inertia::clearHistory()` sebelum `redirect('/')` agar browser menghapus kunci dekripsi history di `sessionStorage` saat merender `/login`.
* **Output / Return Value**: Response HTTP dengan header anti-cache lengkap, serta redirect logout yang memaksa tombol Back memuat ulang dari server dan dialihkan ke `/login`.
* **Kaitan dengan Bagian Lain**: Terhubung ke tombol `"Keluar Sistem"` di `AuthenticatedLayout.tsx`, `DashboardController::export()`, serta diuji pada `AuthenticationTest.php` & `MasterDataAndDashboardTest.php`.
* **Analogi Kafe**: Seperti membersihkan papan tulis pesanan dan mengunci pintu terminal kasir saat pergantian shift — karyawan berikutnya tidak bisa mengintip layar shift sebelumnya hanya dengan memutar balik halaman.
