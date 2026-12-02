# Penjelasan Modul 04: Autentikasi & RBAC Middleware
## Panduan Pemula — Sistem Inventaris Kafe

> **Untuk Siapa**: Tim mahasiswa yang baru belajar konsep keamanan aplikasi web di Laravel.  
> **Pendekatan**: Analogi sistem keamanan gedung kafe dengan kartu akses berlevel.  
> **Kaitan dengan Kode**: [`docs/Plan Backend/PLAN_04_AUTH_RBAC_MIDDLEWARE.md`](../Plan%20Backend/PLAN_04_AUTH_RBAC_MIDDLEWARE.md)

---

## Konsep Dasar: "Keamanan Kafe = Tiga Lapis Penjaga"

Bayangkan kafe kita seperti **gedung kantor modern** yang punya tiga lapis keamanan:

```
🚪 Pintu Utama    → Satpam 1: "Punya ID card? Boleh masuk."
                    (= Middleware auth: sudah login?)

🗝️ Ruangan Khusus → Satpam 2: "ID card kamu level berapa?"
                    (= Middleware role:X: role cocok?)

📋 Lemari Arsip   → Satpam 3: "File ini memang boleh kamu ambil?"
                    (= Laravel Policy: kondisi bisnis valid?)
```

Kenapa harus tiga lapis? Karena satu lapis saja tidak cukup:

- Satpam 1 saja → Semua karyawan bisa masuk ke ruangan siapa saja
- Satpam 2 saja → Orang luar bisa masuk jika tahu kode level
- Satpam 3 saja → Tidak ada yang jaga pintu utama

---

## Lapis 1: Middleware `auth` — "Punya ID Card?"

### Tujuan
Memastikan **hanya pengguna yang sudah login** yang bisa akses halaman-halaman aplikasi.

### Cara Kerja
Setiap request ke server, middleware `auth` otomatis cek: "Ada sesi login di browser ini?" Jika tidak → langsung diarahkan ke halaman login.

### Analogi Kafe
Ibarat **satpam di pintu masuk** yang cek kartu karyawan. Tanpa kartu? Balik ke luar.

```php
// Di routes/web.php — semua rute di dalam grup ini perlu login
Route::middleware(['auth'])->group(function () {
    Route::get('/inventory', ...);  // Tidak bisa diakses tanpa login
    Route::get('/waste-logs', ...); // Tidak bisa diakses tanpa login
});
```

---

## Lapis 2: `RoleMiddleware` — "Kartu Kamu Level Berapa?"

### Tujuan
Setelah dipastikan sudah login, middleware ini mengecek **jabatan (role)** pengguna. Hanya role tertentu yang boleh masuk ke area tertentu.

### Analogi Kafe
Ibarat **kartu akses berlevel** di gedung:
- 🏆 Kartu Gold (Owner) → masuk ke ruang laporan keuangan
- 🔑 Kartu Silver (Supervisor) → masuk ke ruang gudang, bisa approve dokumen
- ☕ Kartu Bronze (Barista) → masuk ke area bar, tidak bisa ke ruang keuangan

### Cara Kerja dalam Kode

```php
// Supervisor bisa akses /ingredients (CRUD bahan baku)
Route::middleware(['role:supervisor'])->group(function () {
    Route::resource('ingredients', IngredientController::class);
});

// Supervisor DAN Barista bisa akses /batches/create (input restock)
Route::middleware(['role:barista,supervisor'])->group(function () {
    Route::post('/batches', [IngredientBatchController::class, 'store']);
});

// Hanya Owner yang bisa akses /analytics
Route::middleware(['role:owner'])->group(function () {
    Route::get('/analytics', [DashboardController::class, 'analytics']);
});
```

### Apa yang Terjadi Jika Role Salah?

Jika barista mencoba akses `/analytics` langsung dari URL bar:
1. Browser kirim request ke server
2. Middleware `auth` → ✅ sudah login
3. Middleware `role:owner` → ❌ role barista, bukan owner
4. **Server balas: 403 Forbidden** (akses ditolak)

Barista tidak bisa bypass ini meskipun tahu URL-nya — keamanan ada di server, bukan di browser.

---

## Fungsi: `RoleMiddleware::handle()`

### Tujuan
Satu middleware universal yang bisa dipakai untuk semua kombinasi role.

### Input / Parameter
- `$request` — Data request HTTP yang masuk
- `$next` — Fungsi untuk lanjutkan ke tujuan jika lolos
- `...$roles` — Satu atau lebih nama role yang diizinkan

### Alur Logika Bisnis

1. Cek: apakah user sudah login? (jika tidak → redirect ke login)
2. Ambil role user yang sedang login
3. Cek: apakah role user ada dalam daftar role yang diizinkan?
4. Jika **ada** → lanjutkan request ke Controller
5. Jika **tidak ada** → stop, balas dengan error 403 Forbidden

### Output / Return Value
- Berhasil: `$next($request)` — lanjutkan ke Controller
- Gagal: `abort(403)` — hentikan request dengan pesan error

### Analogi Kafe
Ibarat **mesin card reader di pintu** yang:
1. Baca chip kartu karyawan
2. Bandingkan dengan daftar level yang diizinkan di database
3. Bip hijau (masuk) atau bip merah + pintu tidak terbuka (tolak)

---

## Lapis 3: Laravel Policy — "File Ini Memang Boleh Kamu Ambil?"

### Tujuan
Policy adalah cek keamanan **paling spesifik** — memvalidasi kondisi bisnis pada level satu resource tunggal.

### Analogi Kafe
Berbeda dari kartu akses (yang hanya cek jabatan), Policy ibarat **prosedur audit dokumen**:
- "Apakah dokumen ini memang statusnya bisa disetujui?" (masih `pending`?)
- "Apakah kamu tidak menyetujui dokumen yang kamu sendiri yang buat?"

### Contoh Nyata: `WasteLogPolicy::approve()`

```
SKENARIO: Ibu Sari (Supervisor) ingin approve tiket pemusnahan

Cek 1: Apakah Ibu Sari seorang Supervisor?
        → ✅ Ya

Cek 2: Apakah tiket ini masih berstatus 'pending'?
        → ✅ Ya (belum ada yang approve)

Cek 3: Apakah tiket ini BUKAN buatan Ibu Sari sendiri?
        → ✅ Benar (yang buat adalah Andi si Barista)

HASIL: ✅ Approve diizinkan
```

Vs. skenario yang ditolak:

```
SKENARIO: Ibu Sari coba approve tiket yang dia sendiri yang buat

Cek 3: Apakah tiket ini BUKAN buatan Ibu Sari sendiri?
        → ❌ Tidak — ini tiket buatannya sendiri!

HASIL: ❌ 403 Forbidden — "four-eyes principle" dilanggar
```

### Mengapa Perlu "Four-Eyes Principle"?

> *"Empat mata lebih baik dari dua mata"*

Dalam akuntansi dan manajemen keuangan, tidak boleh ada satu orang yang bisa **membuat sekaligus menyetujui** transaksi. Ini mencegah kecurangan (fraud). Jika Ibu Sari bisa approve tiket buatannya sendiri, dia bisa:
1. Buat tiket "musnahkan 100 pcs croissant" (padahal masih bagus)
2. Approve sendiri
3. Ambil croissantnya untuk kepentingan pribadi
4. Tidak ada yang tahu!

Dengan four-eyes principle, harus ada orang lain yang approve → lebih sulit untuk berbuat curang.

---

## Redirect Login Berdasarkan Role

### Tujuan
Setelah login berhasil, setiap role langsung diarahkan ke halaman yang paling relevan untuk pekerjaannya. Tidak semua orang perlu ke halaman yang sama.

### Analogi Kafe
Ibarat **lift otomatis** yang tahu lantai tujuan berdasarkan ID card karyawan:
- Pak Budi (Owner) → langsung ke lantai 3 (ruang laporan)
- Ibu Sari (Supervisor) → langsung ke lantai 2 (ruang gudang)
- Andi (Barista) → langsung ke lantai 1 (area bar)

### Alur Logika Bisnis

1. User input email + password → klik Login
2. Laravel verifikasi kredensial
3. Berhasil → ambil data user yang login
4. `match($user->role)` → cocokkan role dengan halaman tujuan
5. Redirect ke halaman yang sesuai

```
Owner      → /dashboard/owner   (laporan finansial, grafik tren)
Supervisor → /inventory         (daftar batch, stok, early warning)
Barista    → /dashboard/barista (form pemakaian, rekomendasi FEFO)
```

---

## Shared Data untuk Frontend (HandleInertiaRequests)

### Tujuan
Data user (termasuk role) perlu dikirim ke semua halaman React agar UI bisa menyesuaikan tampilan — misalnya menyembunyikan menu yang tidak relevan.

### Analogi Kafe
Ibarat **papan nama di dada karyawan** yang terlihat oleh semua orang. Kasir (frontend) bisa lihat jabatan seseorang dan menyesuaikan pelayanan — tapi tetap tidak bisa memberi akses yang lebih dari yang diizinkan manajer (backend).

### Yang Dikirim ke Semua Halaman

```typescript
// Di setiap halaman React, data ini tersedia via usePage().props
{
  auth: {
    user: {
      id: 3,
      name: "Andi (Barista)",
      email: "barista@kafe.com",
      role: "barista"          // ← Digunakan untuk conditional menu
    }
  },
  flash: {
    success: "Pemakaian berhasil dicatat!", // ← Notifikasi setelah redirect
    error: null,
    info: null
  }
}
```

### Peringatan Penting!

> [!WARNING]
> **Sembunyikan menu di frontend ≠ keamanan sungguhan!**  
> Menyembunyikan tombol "Approve Waste" di navbar hanya membuat UI lebih rapi — tapi tidak mencegah orang yang tahu URL-nya langsung request ke server. Keamanan sesungguhnya ada di **middleware dan policy di backend**.

Analogi: Menyembunyikan tombol lift lantai 3 dari orang yang tidak berkepentingan itu bagus untuk UX. Tapi jika pintu lift lantai 3 tidak dikunci, semua orang tetap bisa masuk. Kunci pintunya (= middleware) adalah keamanan yang nyata.

---

## Ringkasan: Siapa Bisa Akses Apa

```
URL                              | Owner  | Supervisor | Barista
─────────────────────────────────|────────|────────────|─────────
GET  /dashboard/owner            |   ✅   |     ❌     |   ❌
GET  /analytics                  |   ✅   |     ❌     |   ❌
GET  /analytics/export           |   ✅   |     ❌     |   ❌
─────────────────────────────────|────────|────────────|─────────
GET  /ingredients                |   ❌   |     ✅     |   ❌
POST /ingredients                |   ❌   |     ✅     |   ❌
PATCH /waste-logs/{id}/approve   |   ❌   |     ✅*    |   ❌
GET  /waste-logs                 |   ❌   |     ✅     |   ❌
─────────────────────────────────|────────|────────────|─────────
GET  /dashboard/barista          |   ❌   |     ✅     |   ✅
GET  /stock-usages               |   ❌   |     ✅     |   ✅
POST /batches                    |   ❌   |     ✅     |   ✅
POST /stock-usages               |   ❌   |     ✅     |   ✅
POST /waste-logs                 |   ❌   |     ✅     |   ✅
─────────────────────────────────|────────|────────────|─────────
GET  /inventory                  |   ✅   |     ✅     |   ❌**

* Supervisor hanya bisa approve tiket yang bukan buatannya sendiri
** Barista yang mengakses /inventory otomatis diarahkan ke /dashboard/barista
```

---

## Pengarahan Otomatis Setelah Login & Perbaikan Sistem Auth

Saat karyawan berhasil login, daftar akun baru, atau verifikasi email, sistem harus mengarahkan mereka ke "ruangan kerja" yang sesuai dengan jabatannya — bukan ke satu halaman yang sama.

### Fungsi: `User::dashboardRoute()`
* **Tujuan**: Menentukan nama rute halaman utama yang tepat berdasarkan jabatan (`role`) pengguna yang sedang login.
* **Input / Parameter**: Tidak ada parameter (membaca properti `$this->role` dari user yang sedang aktif, misalnya `'barista'`, `'supervisor'`, atau `'owner'`).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Membaca nilai `role` milik user.
  2. Jika `'owner'` → kembalikan `'dashboard.owner'`.
  3. Jika `'supervisor'` → kembalikan `'inventory.index'`.
  4. Jika `'barista'` → kembalikan `'dashboard.barista'`.
  5. Jika di luar daftar di atas → kembalikan `'inventory.index'` sebagai cadangan aman.
* **Output / Return Value**: String nama rute Laravel (contoh: `'dashboard.barista'`).
* **Kaitan dengan Bagian Lain**: Dipanggil oleh `AuthenticatedSessionController::store()` saat login berhasil dan oleh rute `/dashboard` di `routes/web.php` saat ada fitur bawaan Laravel (seperti registrasi atau verifikasi email) yang mengarah ke `/dashboard`.

### Fungsi: `AuthenticatedSessionController::store(LoginRequest $request)`
* **Tujuan**: Memproses permintaan login karyawan, membuat sesi login yang aman, lalu mengarahkan ke halaman kerja sesuai jabatan.
* **Input / Parameter**: `$request` — Berisi `email`, `password`, dan opsi `remember` dari halaman `Auth/Login.tsx`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memvalidasi email dan password melalui `$request->authenticate()`.
  2. Membuat ulang ID sesi (`regenerate()`) untuk mencegah serangan pembajakan sesi (*session fixation*).
  3. Memanggil `$request->user()->dashboardRoute()` untuk mendapatkan rute tujuan sesuai jabatan, lalu melakukan redirect ke sana.
* **Output / Return Value**: `RedirectResponse` menuju halaman dashboard sesuai role (atau URL tujuan sebelumnya jika ada).
* **Kaitan dengan Bagian Lain**: Terhubung dengan form login di `resources/js/Pages/Auth/Login.tsx` dan `User::dashboardRoute()`.

### Kebijakan Registrasi Publik (`routes/auth.php` — Dinonaktifkan pada `BUG-29`)
* **Tujuan**: Menutup akses pendaftaran mandiri oleh tamu luar kafe agar tidak ada orang asing yang bisa membuat akun `barista` sendiri lewat URL `/register`.
* **Input / Parameter**: Request `GET /register` atau `POST /register` dari tamu (*guest*).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Route publik `GET /register` dan `POST /register` dihapus dari grup `guest` pada `routes/auth.php`.
  2. Tautan `route('register')` pada `resources/js/Pages/Welcome.tsx` dihapus agar tidak memicu error rute Ziggy saat komponen dirender.
  3. Setiap request langsung ke `/register` kini otomatis dijawab Laravel dengan `404 Not Found`.
* **Output / Return Value**: HTTP `404 Not Found`; pembuatan akun operasional kafe hanya dikelola internal lewat seeder/administrator database (`UserSeeder`).
* **Kaitan dengan Bagian Lain**: Diuji oleh `RegistrationTest.php`; `AuthenticatedSessionController` tetap menangani login untuk akun resmi kafe.

### Fungsi: `PreventBackHistory::handle(Request $request, Closure $next)` & `AuthenticatedSessionController::destroy(Request $request)` (`BUG-30`)
* **Tujuan**: Mencegah halaman rahasia kafe muncul kembali ketika tombol **Back (`<-`)** browser ditekan setelah karyawan menekan **"Keluar Sistem"** di terminal bar bersama.
* **Input / Parameter**: `$request` (HTTP request ke rute terautentikasi) dan `$next` (handler rute tujuan).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Sebelum meneruskan request ke controller, middleware `PreventBackHistory` (alias `'nocache'` di `bootstrap/app.php`) mengaktifkan `Inertia::encryptHistory()` pada konteks aman (`localhost`, `127.0.0.1`, `::1`, atau HTTPS), lalu mereset flag factory di blok `finally` agar tidak bocor ke request tamu.
  2. Setelah controller menghasilkan respons (halaman Inertia, redirect, maupun unduhan CSV `StreamedResponse`), middleware memasang header `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache`, dan `Expires: Sat, 01 Jan 2000 00:00:00 GMT` agar browser mematikan *Back-Forward Cache* (`BFCache`).
  3. Saat logout di `AuthenticatedSessionController::destroy()`, setelah session di-invalidate dan token CSRF diregenerasi, sistem memanggil `Inertia::encryptHistory(false)` dan `Inertia::clearHistory()` sehingga kunci dekripsi history browser langsung terhapus ketika diarahkan ke `/login`.
* **Output / Return Value**: `Response` dengan header anti-cache pada seluruh rute `auth`, serta `RedirectResponse` ke `/` dengan flag pembersih history Inertia saat logout.
* **Kaitan dengan Bagian Lain**: Didaftarkan sebagai alias `'nocache'` pada `bootstrap/app.php` dan dipasang di grup `auth` pada `routes/web.php` serta `routes/auth.php`.
* **Analogi Kafe**: Seperti **mesin penghancur struk otomatis dan loker berkunci**: begitu barista selesai shift dan mengembalikan kartu aksesnya (*logout*), catatan layar kasir di meja sebelumnya langsung terhapus dan pintu area bar tidak bisa dibuka lagi hanya dengan menekan tombol mundur.

### Fungsi: `DashboardController::barista()` dan `DashboardController::owner()`
* **Tujuan**: Menyediakan controller penghubung agar rute `/dashboard/barista` dan `/dashboard/owner` bisa menampilkan halaman React masing-masing tanpa error *class not found*.
* **Input / Parameter**: Tidak ada parameter.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. `barista()` merender komponen Inertia `Barista/Dashboard`.
  2. `owner()` merender komponen Inertia `Dashboard`.
* **Output / Return Value**: Objek `Inertia\Response` yang memuat halaman React terkait.
* **Kaitan dengan Bagian Lain**: Dipanggil oleh `routes/web.php` saat user Barista atau Owner diarahkan setelah login.

---

*Dokumen ini mendampingi spesifikasi teknis di [`PLAN_04_AUTH_RBAC_MIDDLEWARE.md`](../Plan%20Backend/PLAN_04_AUTH_RBAC_MIDDLEWARE.md). Untuk kode PHP lengkap setiap file, lihat dokumen teknis tersebut.*


---

## Pembaruan Bugfix QA (`BUG-05` & `BUG-11`): Pengetatan Route RBAC Operasional

### Konfigurasi Route: `Route::middleware(['role:barista,supervisor'])` & `Route::middleware(['role:supervisor'])` (`routes/web.php`)
* **Tujuan**: Menutup celah akses langsung via URL bar agar halaman pencatatan pemakaian stok (`/stock-usages`) tidak dapat dibuka oleh Owner (`BUG-05`) dan halaman Approval Center Waste (`/waste-logs`) tidak dapat dibuka oleh Barista maupun Owner (`BUG-11`).
* **Input / Parameter**: HTTP GET request dari pengguna yang sudah login dengan atribut `role` (`barista`, `supervisor`, atau `owner`).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Request `GET /stock-usages` dan `/stock-usages/create` dimasukkan ke grup `role:barista,supervisor` (sama seperti `POST /stock-usages`).
  2. Request `GET /waste-logs` dimasukkan ke grup `role:supervisor` (sama seperti `PATCH /waste-logs/{wasteLog}/approve` dan `reject`).
  3. Jika role user tidak sesuai (misalnya Owner membuka `/stock-usages` atau Barista membuka `/waste-logs`), `RoleMiddleware` langsung memblokir dengan respons HTTP `403 Forbidden`.
* **Output / Return Value**: Halaman Inertia `200 OK` untuk role berhak, atau halaman error `403 Forbidden` untuk role tanpa izin.
* **Kaitan dengan Bagian Lain**: Selaras 100% dengan visibilitas menu navigasi sidebar pada `resources/js/Layouts/AuthenticatedLayout.tsx`.
* **Analogi Kafe**: Seperti mengunci pintu masuk ke belakang meja espresso agar pemilik kafe tidak tidak sengaja menginput transaksi seduh, dan mengunci ruang brankas keputusan Supervisor agar barista tidak bisa melihat seluruh rekap klaim kerugian antar-shift.
