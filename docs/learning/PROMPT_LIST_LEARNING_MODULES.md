# PROMPT LIST: Pembuatan Modul Pembelajaran Kode & Bedah Bug QA (BeanFlow)

> **Tujuan**: Rangkaian prompt bertahap (*multi-step prompts*) untuk AI Coding Agent di workspace (Antigravity / Claude Code / Cursor) agar menghasilkan modul pembelajaran kode yang akurat, ramah pemula, dan siap digunakan untuk **persiapan UAS Pemrograman Lanjut**.  
> **Target Output**: 6 file Markdown terstruktur di folder `docs/learning/`.

---

## Panduan Penggunaan (Wajib Dibaca Sebelum Menjalankan)

1. **Jalankan Secara Bertahap (1 Prompt = 1 Sesi / 1 Giliran)**  
   Jangan menggabungkan semua prompt dalam satu kali kirim. Memecah Prompt 0 s.d. Prompt 5 menjaga *attention budget* AI tetap fokus, mencegah pemotongan output, dan memastikan AI membaca seluruh file kode sumber terkait secara tuntas.
2. **Rekomendasi Model & Pengaturan**
   * Gunakan model dengan kemampuan penalaran & pembacaan kode yang kuat (mis. Claude Sonnet/Opus atau Gemini Pro).
   * Jika agent mendukung pengaturan *temperature*, gunakan nilai rendah (`0.1 – 0.3`) agar penjelasan teknis akurat dan tidak berhalusinasi.
3. **Verifikasi Setelah Setiap Prompt**
   * Pastikan file `.md` tercipta di `docs/learning/`.
   * Cek apakah cuplikan kode dan nama fungsi benar-benar sesuai dengan isi file di repositori.
   * Jika hasilnya terlalu singkat atau ada file yang terlewat dibaca, minta agent membaca ulang file spesifik tersebut lalu memperbarui bagian yang kurang.

---

## Global Rules (Disertakan / Dirujuk di Setiap Prompt)

Setiap prompt di bawah sudah mengunci aturan berikut agar AI tidak mengarang isi kode:
* **Source-of-Truth Rule**: AI **wajib membaca file kode aktual** di repositori sebelum menulis penjelasan. Dilarang menebak nama fungsi, kolom database, atau logika validasi dari ingatan.
* **Format Penjelasan Per Fungsi (`AGENTS.md`)**: Setiap fungsi/method/komponen penting wajib dijelaskan dengan struktur: *Tujuan, Input/Parameter, Alur Logika Bisnis (langkah demi langkah), Output/Return Value, dan Kaitan dengan Bagian Lain*.
* **Gaya Bahasa**: Bahasa Indonesia ramah pemula (mahasiswa tingkat lanjut/UAS), gunakan **analogi dunia nyata kafe** sebelum masuk ke istilah teknis.
* **5 Elemen Wajib Per Modul Role**:
  1. Analogi kafe & alur bisnis.
  2. Penjelasan kode per fungsi/komponen + peta keterkaitan `Frontend ↔ Backend ↔ Database`.
  3. Diagram alur / *sequence diagram* (`mermaid`).
  4. Cuplikan kode nyata & perbandingan *Before vs After* dari perbaikan bug QA terkait.
  5. Kuis pemahaman & simulasi tanya-jawab sidang UAS (pertanyaan penguji + contoh jawaban kuat).

---

## Prompt 0 — Membuat Indeks & Peta Belajar (`docs/learning/README.md`)

Salin dan kirim prompt berikut terlebih dahulu:

```markdown
# Peran & Tujuan
Kamu adalah Senior Fullstack Engineer sekaligus Mentor Pemrograman Lanjut yang membimbing mahasiswa pemula mempersiapkan presentasi/sidang UAS untuk proyek **BeanFlow** (Sistem Pemantauan Masa Kadaluwarsa dan Inventaris Bahan Baku Kafe — Laravel 11 + Inertia.js React + TypeScript + MySQL).

# Tugas
Buat file indeks pembelajaran di `docs/learning/README.md` yang menjadi pintu masuk utama untuk mempelajari seluruh isi kode proyek ini.

# Langkah Wajib Sebelum Menulis (Anti-Halusinasi)
1. Baca `PRD.md`, `AGENTS.md`, `routes/web.php`, `routes/auth.php`, dan daftar file di `app/` serta `resources/js/Pages/`.
2. Pastikan setiap nama file, route, role, dan fitur yang kamu tulis 100% sesuai dengan fakta di repositori.

# Struktur Wajib `docs/learning/README.md`
1. **Gambaran Besar Proyek (Analogi Kafe)**: Apa masalah nyata kafe yang diselesaikan oleh BeanFlow (FEFO, Early Warning Lampu Lalu Lintas, Waste Write-Off).
2. **Peta 3 Role Pengguna**: Jelaskan hak akses dan tanggung jawab masing-masing role (`barista`, `supervisor`, `owner`) dalam bentuk tabel ringkas sesuai `routes/web.php` dan `PRD.md`.
3. **Arsitektur Singkat Stack**: Jelaskan bagaimana Laravel 11, Inertia.js, React + TypeScript, dan MySQL saling terhubung (termasuk alasan kenapa tidak perlu menulis REST API JSON terpisah untuk halaman web).
4. **Peta Modul Pembelajaran (Daftar Isi)**:
   - `01_MODUL_FONDASI_ARSITEKTUR_RBAC.md` — Fondasi Arsitektur Bersama, Skema Database, Auth & RBAC
   - `02_MODUL_BARISTA_OPERASIONAL_FEFO.md` — Role Barista: Dasbor Bar, Restock, FEFO Usage & Lapor Waste
   - `03_MODUL_SUPERVISOR_MASTER_APPROVAL.md` — Role Supervisor: Master Data, Manajemen Batch & Approval Waste
   - `04_MODUL_OWNER_ANALITIK_EXPORT.md` — Role Owner: Dasbor Finansial, Grafik Recharts & Export CSV Aman
   - `05_MODUL_BEDAH_BUG_QA_DAN_SOLUSI.md` — Bedah Lengkap 30 Bug QA (`BUG-01` s.d. `BUG-30`), Solusi & Trade-off
5. **Panduan Cara Belajar untuk Persiapan UAS**: Urutan membaca modul, tips memahami alur `Route -> Request -> Controller -> Model -> React Page`, dan cara memakai bank soal di akhir tiap modul.

# Batasan
- Jangan membuat file modul 01–05 dulu; fokus hanya pada `docs/learning/README.md`.
- Gunakan bahasa Indonesia yang jelas, terstruktur, dan ramah pemula.
```

---

## Prompt 1 — Modul 01: Fondasi Arsitektur Bersama, Database & RBAC

Salin dan kirim setelah `README.md` selesai:

```markdown
# Peran & Tujuan
Kamu adalah Senior Fullstack Engineer & Mentor Pemrograman Lanjut. Tugasmu membuat **Modul 01** untuk mahasiswa pemula yang sedang mempersiapkan UAS proyek **BeanFlow**.

# Tugas
Buat file `docs/learning/01_MODUL_FONDASI_ARSITEKTUR_RBAC.md` yang membahas fondasi arsitektur bersama yang dipakai oleh seluruh 3 role (`barista`, `supervisor`, `owner`).

# File Wajib Dibaca Sebelum Menulis
Baca seluruh file berikut secara langsung:
- `PRD.md` (bagian ERD & RBAC)
- `AGENTS.md`
- `bootstrap/app.php`
- `routes/web.php` dan `routes/auth.php`
- `app/Http/Middleware/RoleMiddleware.php`, `PreventBackHistory.php`, `HandleInertiaRequests.php`
- `database/migrations/0001_01_01_000000_create_users_table.php` dan seluruh file di `database/migrations/2026_01_01_*.php`
- `app/Models/User.php`, `Category.php`, `Ingredient.php`, `IngredientBatch.php`, `StockUsage.php`, `WasteLog.php`
- `app/Http/Controllers/ProfileController.php` dan `app/Http/Controllers/Auth/RegisteredUserController.php`
- `resources/js/Layouts/AuthenticatedLayout.tsx`
- `resources/js/types/inventory.d.ts`

# Struktur Wajib Dokumen
1. **Analogi Kafe — "Denah Dapur, Kunci Pintu, & Buku Catatan"**
   - Jelaskan peran Database (gudang arsip), Middleware (satpam pintu), Controller (kepala operasional), dan React/Inertia (layar kasir/bar).
2. **Arsitektur Request Lifecycle (Laravel + Inertia.js)**
   - Diagram `mermaid` (`flowchart LR` atau `sequenceDiagram`) yang menggambarkan perjalanan 1 request dari klik di React -> `routes/web.php` -> Middleware -> Controller -> Model/MySQL -> `Inertia::render(...)` -> React Page.
3. **Bedah Skema Database (6 Tabel Utama & Relasi Eloquent)**
   - Jelaskan fungsi tiap tabel (`users`, `categories`, `ingredients`, `ingredient_batches`, `stock_usages`, `waste_logs`), tipe data penting (mis. `decimal(10,2)` untuk stok/harga, `enum` role & status), dan kenapa dipakai `restrictOnDelete()` pada tabel transaksi.
4. **Bedah Kode Per Fungsi / Komponen** (Wajib ikuti format `AGENTS.md`: *Tujuan, Input/Parameter, Alur Logika Bisnis, Output, Kaitan dengan Bagian Lain*):
   - `RoleMiddleware::handle()`
   - `PreventBackHistory::handle()`
   - `HandleInertiaRequests::share()`
   - `User::dashboardRoute()` (dan helper role di `User.php`)
   - `ProfileController::destroy()`
   - `AuthenticatedLayout` (bagian filtering menu sidebar berdasarkan role)
5. **Pelajaran dari Bug QA Terkait Fondasi & Auth**
   - Tampilkan perbandingan *Before vs After* secara ringkas untuk `BUG-28` (Delete Account 500 FK constraint), `BUG-29` (penutupan `/register` publik), dan `BUG-30` (BFCache setelah logout via `nocache` / `PreventBackHistory`).
6. **Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS (Minimal 5 Soal + Kunci Jawaban)**
   - Sertakan pertanyaan konseptual yang sering ditanyakan dosen (misal: *"Kenapa pakai Inertia.js?"*, *"Bagaimana sistem mencegah Barista membuka halaman Owner lewat URL bar?"*, *"Kenapa user yang punya riwayat transaksi tidak boleh di-hard-delete?"*).

# Batasan
- Pastikan sintaks Mermaid valid (kutip label node yang memakai tanda kurung atau karakter khusus, misal `A["Middleware (auth, nocache)"]`).
- Hanya kutip kode dan nama fungsi yang benar-benar ada di file yang kamu baca.
```

---

## Prompt 2 — Modul 02: Role Barista — Operasional Bar, FEFO & Lapor Waste

Salin dan kirim setelah Modul 01 selesai:

```markdown
# Peran & Tujuan
Kamu adalah Senior Fullstack Engineer & Mentor Pemrograman Lanjut. Tugasmu membuat **Modul 02** yang membedah seluruh alur kerja dan kode untuk **Role Barista** di proyek **BeanFlow**.

# Tugas
Buat file `docs/learning/02_MODUL_BARISTA_OPERASIONAL_FEFO.md`.

# File Wajib Dibaca Sebelum Menulis
Baca seluruh file berikut secara langsung:
- `routes/web.php` (grup `role:barista,supervisor`)
- `app/Http/Controllers/DashboardController.php` (fokus method `barista()`)
- `app/Models/IngredientBatch.php` (scope `active()`, `fefoOrder()`, accessor `days_until_expiry`, `expiry_status`)
- `app/Http/Controllers/IngredientBatchController.php` (fokus `create()`, `store()`)
- `app/Http/Requests/StoreBatchRequest.php`
- `app/Http/Controllers/StockUsageController.php` (seluruh method)
- `app/Http/Controllers/WasteLogController.php` (fokus `create()`, `store()`)
- `resources/js/Pages/Barista/Dashboard.tsx`
- `resources/js/Pages/Batches/Create.tsx`
- `resources/js/Pages/Usage/Index.tsx`
- `resources/js/Pages/Waste/Create.tsx`
- `resources/js/Components/ExpiryBadge.tsx`

# Struktur Wajib Dokumen
1. **Analogi Kafe — "Shift Pagi Barista di Coffee Bar"**
   - Ceritakan tugas harian barista di BeanFlow: cek prioritas bahan di chiller (Dasbor Barista), terima kiriman susu baru (Restock Batch), ambil susu yang paling cepat basi (FEFO Usage), dan lapor jika ada susu menggumpal (Lapor Waste).
2. **Peta Keterkaitan Fitur Role Barista (`Frontend ↔ Backend ↔ Database`)**
   - Tabel pemetaan 4 fitur utama Barista: Route, React Page, Controller Method, Form Request/Model, dan Tabel DB yang disentuh.
3. **Diagram Alur Bisnis (`mermaid`)**
   - Buat minimal 2 diagram Mermaid:
     a. *Sequence Diagram* **Pemakaian Bahan Semi-Otomatis FEFO + Smart Warning Deviasi** (dari Barista pilih bahan -> auto-select batch FEFO teratas -> skenario patuh vs skenario deviasi muncul modal alasan -> `DB::transaction` + `lockForUpdate()`).
     b. *Flowchart* **Pengecekan Kelayakan Batch** (`expiry_date >= today`, `current_stock > 0`, `status = active`).
4. **Bedah Kode Per Fungsi & Komponen** (Wajib format `AGENTS.md`: *Tujuan, Input/Parameter, Alur Logika Bisnis, Output, Kaitan dengan Bagian Lain*):
   - Backend: `DashboardController::barista()`, `IngredientBatch::scopeActive()`, `IngredientBatch::scopeFefoOrder()`, `IngredientBatchController::store()`, `StockUsageController::index()`, `StockUsageController::store()`, `WasteLogController::store()`.
   - Frontend: `Barista/Dashboard.tsx` (termasuk mekanisme anti-stale reload), `Usage/Index.tsx` (sinkronisasi state `ingredient_batch_id` dan modal deviasi FEFO), `Waste/Create.tsx`.
5. **Pelajaran dari Bug QA pada Role Barista (*Before vs After*)**
   - Bedah ringkas dengan cuplikan kode nyata dari perbaikan: `BUG-01` (batch expired masuk FEFO), `BUG-02` (state batch tertinggal setelah habis), `BUG-03` (`usage_date` masa depan/lampau), `BUG-04` (double-click modal deviasi), `BUG-06` & `BUG-10` (laporan waste pending bertumpuk/race condition), `BUG-24` (kartu prioritas FEFO tampilkan expired), `BUG-26` (stale data antar-tab).
6. **Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS (Minimal 6 Soal + Kunci Jawaban)**
   - Fokus pada pertanyaan teknis yang sering diuji dosen: *"Apa bedanya FIFO dan FEFO?"*, *"Kenapa harus pakai `DB::transaction` dan `lockForUpdate()` saat potong stok?"*, *"Bagaimana sistem menangani jika 2 barista klik simpan di detik yang sama?"*, *"Kenapa validasi frontend saja tidak cukup?"*.

# Batasan
- Gunakan bahasa Indonesia yang mudah dipahami mahasiswa pemula.
- Pastikan semua nama variabel, kolom DB, dan cuplikan kode 100% akurat sesuai file yang dibaca.
```

---

## Prompt 3 — Modul 03: Role Supervisor — Master Data, Batch & Approval Waste

Salin dan kirim setelah Modul 02 selesai:

```markdown
# Peran & Tujuan
Kamu adalah Senior Fullstack Engineer & Mentor Pemrograman Lanjut. Tugasmu membuat **Modul 03** yang membedah seluruh alur kerja dan kode untuk **Role Supervisor** di proyek **BeanFlow**.

# Tugas
Buat file `docs/learning/03_MODUL_SUPERVISOR_MASTER_APPROVAL.md`.

# File Wajib Dibaca Sebelum Menulis
Baca seluruh file berikut secara langsung:
- `routes/web.php` (grup `role:supervisor` serta route bersama `/inventory` dan `/batches/{batch}`)
- `app/Http/Controllers/CategoryController.php`
- `app/Http/Controllers/IngredientController.php`
- `app/Http/Controllers/IngredientBatchController.php` (fokus `index()`, `show()`, `edit()`, `update()`, `destroy()`)
- `app/Http/Requests/UpdateBatchRequest.php`
- `app/Http/Controllers/WasteLogController.php` (fokus `index()`, `approve()`, `reject()`)
- `resources/js/Pages/Ingredients/Index.tsx`
- `resources/js/Pages/Inventory/Index.tsx`
- `resources/js/Pages/Batches/Edit.tsx` & `resources/js/Pages/Batches/Show.tsx`
- `resources/js/Pages/Waste/Index.tsx`

# Struktur Wajib Dokumen
1. **Analogi Kafe — "Kepala Gudang & Pengendali Mutu (Quality Control)"**
   - Jelaskan posisi Supervisor sebagai penjaga integritas data master (kategori & bahan), pengawas lampu lalu lintas stok di gudang, pengoreksi salah input batch, dan pemberi persetujuan pemusnahan bahan rusak (*Waste Approval*).
2. **Peta Keterkaitan Fitur Role Supervisor (`Frontend ↔ Backend ↔ Database`)**
   - Tabel pemetaan modul Master Data, Monitoring Inventaris, Edit/Arsip Batch, dan Waste Approval Center.
3. **Diagram Alur Bisnis (`mermaid`)**
   - Buat minimal 2 diagram Mermaid:
     a. *State Diagram* atau *Flowchart* **Siklus Hidup Status Batch** (`active` -> `exhausted` / `expired` / `disposed`) termasuk aturan **No Hard Delete**.
     b. *Sequence Diagram* **Waste Approval Center** (Barista lapor `pending` -> Supervisor klik Setujui/Tolak -> `DB::transaction` + `lockForUpdate()` -> potong stok ke `0`, set `disposed`, hitung `financial_loss`, auto-reject laporan `pending` lain di batch yang sama).
4. **Bedah Kode Per Fungsi & Komponen** (Wajib format `AGENTS.md`):
   - Backend: `CategoryController::store/update/destroy()`, `IngredientController::store/update/destroy()`, `IngredientBatchController::index/update/destroy()`, `UpdateBatchRequest::rules/after()`, `WasteLogController::index/approve/reject()`.
   - Frontend: `Ingredients/Index.tsx` (modal konfirmasi hapus & `<InputError>`), `Inventory/Index.tsx` (sinkronisasi counter tab Lampu Lalu Lintas vs filter baris tabel), `Waste/Index.tsx` (state `processingId` untuk cegah double-click).
5. **Pelajaran dari Bug QA pada Role Supervisor (*Before vs After*)**
   - Bedah ringkas dengan cuplikan kode nyata: `BUG-07` (over-approval waste), `BUG-08` & `BUG-15` (arsip batch yang masih punya waste pending & stok tidak dinolkan), `BUG-09` (tombol approve/reject tanpa disabled), `BUG-11` (barista tembus `/waste-logs`), `BUG-12`, `BUG-13`, `BUG-14` (validasi edit batch), `BUG-16` (counter tab inventaris), `BUG-17`, `BUG-18`, `BUG-22` (slug kategori duplikat/emoji -> 500), `BUG-19` (ubah `unit` saat batch ada), `BUG-20` & `BUG-21` (overflow `minimum_stock` & double-click hapus).
6. **Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS (Minimal 6 Soal + Kunci Jawaban)**
   - Fokus: *"Kenapa data bahan rusak tidak di-DELETE permanen dari database?"*, *"Apa bahayanya jika `slug` kategori tidak divalidasi sebelum masuk database?"*, *"Bagaimana sistem mencegah kerugian finansial tercatat ganda saat 2 supervisor klik Setujui bersamaan?"*.

# Batasan
- Pastikan seluruh penjelasan logika bisnis sesuai `AGENTS.md` dan kode aktual di repo.
```

---

## Prompt 4 — Modul 04: Role Owner — Dasbor Finansial, Analitik & Export CSV

Salin dan kirim setelah Modul 03 selesai:

```markdown
# Peran & Tujuan
Kamu adalah Senior Fullstack Engineer & Mentor Pemrograman Lanjut. Tugasmu membuat **Modul 04** yang membedah seluruh alur kerja dan kode untuk **Role Owner** di proyek **BeanFlow**.

# Tugas
Buat file `docs/learning/04_MODUL_OWNER_ANALITIK_EXPORT.md`.

# File Wajib Dibaca Sebelum Menulis
Baca seluruh file berikut secara langsung:
- `routes/web.php` (grup `role:owner` dan akses view `/inventory`, `/batches/{batch}`)
- `app/Http/Controllers/DashboardController.php` (fokus method `owner()`, `analytics()`, `export()`, serta helper sanitasi CSV jika ada)
- `resources/js/Pages/Dashboard.tsx`
- `resources/js/Pages/Analytics/Index.tsx`
- `resources/js/lib/utils.ts`

# Struktur Wajib Dokumen
1. **Analogi Kafe — "Pemilik Kafe Membaca Laporan Keuangan Bulanan"**
   - Jelaskan kenapa Owner bersifat *View-Only* pada operasional harian (tidak bisa mengedit stok atau menyetujui waste langsung) dan fokus pada valuasi aset bahan, nilai bahan kritis, tren pemakaian vs pemborosan (*waste*), serta audit laporan CSV.
2. **Peta Keterkaitan Fitur Role Owner (`Frontend ↔ Backend ↔ Database`)**
   - Tabel pemetaan Dasbor Owner (`/dashboard/owner`), Halaman Analitik (`/analytics`), dan Export CSV (`/analytics/export`).
3. **Diagram Alur Bisnis (`mermaid`)**
   - *Flowchart* proses **Kalkulasi Metrik Finansial & Export CSV Aman** (dari query agregasi database -> filter `status = 'approved'` pada `waste_logs` -> sanitasi karakter pemicu formula spreadsheet -> streaming file `.csv` ke browser).
4. **Bedah Kode Per Fungsi & Komponen** (Wajib format `AGENTS.md`):
   - Backend: `DashboardController::owner()`, `DashboardController::analytics()`, `DashboardController::export()` (dan helper sanitasi CSV-nya).
   - Frontend: `Dashboard.tsx` (kartu KPI & penanganan angka nominal ekstrem), `Analytics/Index.tsx` (konfigurasi grafik `Recharts`, pemotongan label panjang, dan `tickFormatter` sumbu Y), `lib/utils.ts` (fungsi helper yang dipakai).
5. **Pelajaran dari Bug QA pada Role Owner (*Before vs After*)**
   - Bedah ringkas dengan cuplikan kode nyata: `BUG-05` (Owner bisa buka `/stock-usages`), `BUG-23` (*CSV Formula Injection* pada kolom `Alasan`), `BUG-25` (overflow kartu KPI & label Recharts pada nama 150 karakter / nilai triliunan), `BUG-27` (Owner bisa buka `/dashboard/barista` via URL bar).
6. **Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS (Minimal 5 Soal + Kunci Jawaban)**
   - Fokus: *"Kenapa Owner tidak diberi akses edit stok/approve waste?"*, *"Apa itu CSV Formula Injection dan bagaimana kode proyek ini mencegahnya?"*, *"Dari mana angka `total_approved_loss` dihitung dan kenapa harus memfilter status `approved`?"*.

# Batasan
- Hanya dokumentasikan fungsi, prop, dan query yang benar-benar ada di kode yang kamu baca.
```

---

## Prompt 5 — Modul 05: Bedah Lengkap 30 Bug QA, Solusi Aktual & Trade-Off Alternatif

Salin dan kirim setelah Modul 04 selesai. Prompt ini khusus memenuhi kebutuhan pendalaman **semua 30 bug** beserta **alasan solusi & perbandingan alternatifnya**:

```markdown
# Peran & Tujuan
Kamu adalah Senior Software Engineer & QA Security Reviewer yang membimbing mahasiswa memahami *defensive coding* melalui studi kasus nyata dari pengujian QA proyek **BeanFlow**.

# Tugas
Buat file `docs/learning/05_MODUL_BEDAH_BUG_QA_DAN_SOLUSI.md` yang membedah **seluruh 30 bug (`BUG-01` s.d. `BUG-30`)** secara lengkap, sistematis, dan jujur berdasarkan kode aktual terbaru di repositori.

# File Wajib Dibaca Sebelum Menulis
1. Baca `docs/BUG_REPORT_QA.md` seluruhnya sebagai daftar referensi `BUG-01` s.d. `BUG-30`.
2. **PENTING (Verifikasi Kode Aktual)**: Di `docs/BUG_REPORT_QA.md`, `BUG-27` s.d. `BUG-30` sempat tercatat `Open`, namun kode di repositori sudah diperbaiki. Oleh karena itu, kamu **WAJIB membaca file kode aktual terbaru** di repositori untuk memverifikasi implementasi perbaikan seluruh 30 bug, antara lain:
   - `routes/web.php`, `routes/auth.php`, `bootstrap/app.php`
   - `app/Http/Middleware/PreventBackHistory.php`, `RoleMiddleware.php`
   - `app/Models/IngredientBatch.php`
   - `app/Http/Controllers/StockUsageController.php`, `WasteLogController.php`, `IngredientBatchController.php`, `CategoryController.php`, `IngredientController.php`, `DashboardController.php`, `ProfileController.php`, `Auth/RegisteredUserController.php`
   - `app/Http/Requests/StoreBatchRequest.php`, `UpdateBatchRequest.php`
   - `resources/js/Pages/Usage/Index.tsx`, `Waste/Index.tsx`, `Inventory/Index.tsx`, `Ingredients/Index.tsx`, `Barista/Dashboard.tsx`, `Dashboard.tsx`, `Analytics/Index.tsx`

# Struktur Wajib Dokumen
1. **Pengantar: Peta Besar 5 Pola Bug dalam Proyek Ini**
   - Kelompokkan `BUG-01` s.d. `BUG-30` ke dalam 5 kategori besar:
     1. Pelanggaran Logika Bisnis & Integritas Data
     2. *Broken Access Control* (RBAC & Auth)
     3. *Race Condition & Concurrency* (Backend & Frontend)
     4. Validasi Input & *Unhandled DB Exceptions (500)*
     5. Keamanan Data, *Session Cache*, & UI Edge-Cases
   - Sertakan diagram `mermaid` ringkas yang memetakan 5 kategori tersebut ke layer pertahanan aplikasi (Frontend Guard -> Route Middleware -> Form Request -> Controller Transaction/Lock -> DB Constraints).
2. **Bedah Detail `BUG-01` s.d. `BUG-30` (Wajib Lengkap Semua 30 Bug, Jangan Ada yang Dilewati atau Digabung Tanpa Detail)**
   Kelompokkan per modul agar mudah dibaca, namun **setiap ID Bug (`BUG-01` sampai `BUG-30`) wajib memiliki blok tersendiri** dengan template baku berikut:
   ```markdown
   ### `BUG-XX` — [Judul Bug]
   * **Modul & Role Terdampak**: ...
   * **Severity & Kategori**: ...
   * **Akar Masalah (*Root Cause*)**: Penjelasan singkat penyebab bug pada kode lama.
   * **Kode Solusi Aktual di Repositori**:
     - Sebutkan path file & nama fungsi/barisnya.
     - Tampilkan cuplikan kode **Before (Bermasalah)** vs **After (Solusi Aktual)** (jika perubahan ada di backend dan frontend, tampilkan yang paling krusial).
   * **Mengapa Kode Ini Menjadi Solusi**: Penjelasan teknis langkah demi langkah bagaimana kode baru menutup celah bug tersebut.
   * **Alternatif Solusi & Alasan Tidak Dipilih**:
     - Sebutkan minimal **1–2 alternatif solusi teknis lain** yang sebenarnya bisa dipakai di industri/Laravel/React.
     - Jelaskan *trade-off* (kelebihan/kekurangan) dan **mengapa alternatif tersebut tidak dipilih** dalam konteks proyek BeanFlow (misalnya faktor kesederhanaan, konsistensi audit, performa, atau prinsip YAGNI).
   ```
3. **Ringkasan Taktis & Bank Pertanyaan Penguji UAS tentang Bug/Keamanan**
   - Minimal 8 pertanyaan "jebakan" dosen penguji terkait bug-bug di atas beserta kerangka jawaban terbaiknya (mis. *Pessimistic Locking vs Optimistic Locking*, *Soft-archive `disposed` vs SoftDeletes Laravel*, *Sanitasi CSV vs Ekspor Excel `.xlsx`*, *Middleware `nocache` vs Meta Tag HTML*).

# Batasan & Kontrol Kualitas
- Jangan menyingkat `BUG-15` s.d. `BUG-30` dengan kalimat "sama seperti di atas". Setiap bug dari `BUG-01` sampai `BUG-30` harus dibahas utuh.
- Jika setelah membaca kode aktual kamu menemukan ada detail pada `BUG-27`..`BUG-30` yang belum sepenuhnya tertutup atau berbeda dari ekspektasi `BUG_REPORT_QA.md`, catat secara jujur berdasarkan fakta kode yang kamu baca.
```
