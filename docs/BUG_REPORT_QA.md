# Laporan Pengujian QA & Pencatatan Bug (Destructive & Negative Testing)

> **Proyek**: Sistem Pemantauan Masa Kadaluwarsa & Inventaris Kafe (BeanFlow)  
> **Tanggal Mulai**: 2026-12-01  
> **Pembaruan Terakhir**: 2026-12-02 (Eksekusi `TC-61` s.d. `TC-78` + Simulasi Ulang 10 Bug via `/browser` + `php artisan test` `49 passed`)  
> **Cakupan Uji**: `TC-01` s.d. `TC-78` (6 Modul Utama — 100% Teruji)  
> **Mode Pencatatan**: Real-time per Test Case & verifikasi perbaikan pasca-implementasi Wave 1–4

---

## Ringkasan Progres & Temuan

| Metrik | Jumlah | Keterangan |
|---|---:|---|
| Total Test Case | 78 | `TC-01` s.d. `TC-78` |
| Pass Awal & Uji Baru (`TC-61..78`) | 48 | `34` dari `TC-01..60` + `14` dari `TC-61..78` |
| **Pass (Fixed — Verified via `/browser`)** | **10** | `BUG-01, 02, 04, 05, 11, 16, 20, 21, 23, 24` |
| **Fixed — Menunggu Uji Browser (`TC-01..60`)** | **16** | `13` jalur backend/validasi lolos `php artisan test`; `3` UI (`BUG-09, 25, 26`) belum disimulasi ulang di browser |
| **Fail (Bug Baru `TC-61..78` — Open)** | **4** | `BUG-27` (`TC-63`), `BUG-28` (`TC-66`), `BUG-29` (`TC-67`), `BUG-30` (`TC-71`) |
| Blocked / Skip / Pending | 0 | Seluruh `78/78` skenario telah dijalankan |

> **Total Bug Tercatat Sepanjang Siklus QA**: **30 Bug** (`BUG-01` s.d. `BUG-30`) — `10` *Verified Fixed via `/browser`*, `16` *Fixed (Menunggu Uji Browser)*, `4` *Open (Baru dari `TC-61..78`)*.

---

## 1. Daftar Bug Ditemukan (Detail & Akar Masalah Kode)

### `BUG-01` — Batch Kadaluwarsa Muncul sebagai `★ REKOMENDASI FEFO` dan Bisa Dipakai (`TC-01`)
* **Modul / Fitur**: Pemakaian Bahan (FEFO) (`/stock-usages`)
* **Role Terdampak**: Barista (serta Supervisor yang memakai form `/stock-usages`)
* **Severity**: `Critical`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Tester)**: Batch yang tanggal kedaluwarsanya sudah lewat hari ini (`expired`) tetap tampil di urutan teratas dengan badge `★ REKOMENDASI FEFO` dan sukses disubmit (stok terpotong).
* **Expected Result**: Sistem wajib menolak pemakaian bahan dari batch yang `expiry_date`-nya sudah lewat hari ini dan mengarahkan Barista ke menu `"Lapor Bahan Rusak"`.
* **Akar Masalah di Kode**:
  1. [IngredientBatch.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Models/IngredientBatch.php#L71-L83) (`scopeActive()`): Hanya memfilter `status = 'active'` dan `current_stock > 0` tanpa mengecualikan `expiry_date < Carbon::today()`. Saat dipasangkan dengan `scopeFefoOrder()` (`orderBy('expiry_date', 'asc')`), batch yang sudah lewat tanggal kedaluwarsa otomatis berada di posisi paling atas (`index === 0`).
  2. [StockUsageController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/StockUsageController.php#L24-L35) (`index()`): Memberi flag `is_fefo_recommended = ($index === 0)` tanpa mengecek apakah batch masih layak pakai (`days_until_expiry >= 0`).
  3. [StockUsageController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/StockUsageController.php#L75-L79) (`store()`): Validasi stok hanya mengecek `$batch->status !== 'active'` dan sisa stok, tidak memeriksa apakah tanggal `expiry_date` batch sudah lewat dari hari ini.

### `BUG-02` — State `ingredient_batch_id` Tertinggal pada Batch yang Sudah Habis (`exhausted`) (`TC-05`)
* **Modul / Fitur**: Pemakaian Bahan (FEFO) (`/stock-usages`)
* **Role Terdampak**: Barista, Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Logika Bisnis (Stale Client State)
* **Hasil Aktual (Pengamatan Tester)**: Setelah batch teratas dihabiskan hingga `0` (`exhausted`), tampilan kartu UI tampak menyorot batch aktif berikutnya, namun saat form langsung disubmit tanpa mengklik kartu batch baru secara manual, request masih mengirim ID batch lama yang sudah habis dan gagal dengan pesan error stok tidak mencukupi.
* **Expected Result**: Frontend otomatis memperbarui `data.ingredient_batch_id` ke batch FEFO aktif berikutnya setelah submit sukses (atau mengosongkan state bila tidak ada batch tersisa).
* **Akar Masalah di Kode**:
  1. [Usage/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Usage/Index.tsx#L32-L42) (`UsageIndex`): Nilai visual `selectedBatch` melakukan fallback ke `topFefoBatch` (`batches.find(...) ?? topFefoBatch`), tetapi state form `data.ingredient_batch_id` yang dikirim ke `post(route('stock-usages.store'))` hanya diinisialisasi satu kali saat mount.
  2. [Usage/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Usage/Index.tsx#L73-L75) (`submit()`): `onSuccess: () => reset('quantity_used', 'deviation_reason', 'notes')` tidak menyinkronkan ulang `ingredient_batch_id` ke `batches[0]?.id` yang terbaru dari props Inertia.

### `BUG-03` — Input `usage_date` Menerima Tanggal Masa Depan & Lampau Tanpa Batas (`TC-06`)
* **Modul / Fitur**: Pemakaian Bahan (FEFO) (`/stock-usages`)
* **Role Terdampak**: Barista, Supervisor (dan Owner pada metrik dasbor)
* **Severity**: `Medium`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Tester)**: Request `POST /stock-usages` dengan `usage_date: "2099-12-31"` atau `"1900-01-01"` tetap diterima dan disimpan sebagai transaksi pemakaian valid.
* **Expected Result**: Sistem menolak `usage_date` di masa depan (`> today`) maupun sebelum tanggal terima batch (`received_date`).
* **Akar Masalah di Kode**:
  1. [StockUsageController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/StockUsageController.php#L63) (`store()`): Validasi hanya menetapkan `'usage_date' => ['nullable', 'date']` tanpa aturan `before_or_equal:today` maupun pengecekan terhadap `$batch->received_date`.

### `BUG-04` — Tombol `"Konfirmasi & Simpan"` pada Modal Deviasi FEFO Tidak Memiliki Proteksi `disabled={processing}` (`TC-07`)
* **Modul / Fitur**: Pemakaian Bahan (FEFO) (`/stock-usages`)
* **Role Terdampak**: Barista, Supervisor
* **Severity**: `Critical`
* **Kategori**: Race Condition & Concurrency
* **Hasil Aktual (Pengamatan Tester)**: Klik cepat berulang pada tombol `"Konfirmasi & Simpan"` di modal `"Peringatan Deviasi FEFO"` tidak terblokir di UI karena tombol tidak memakai state `disabled={processing}`, sehingga dapat memicu submit ganda / error setelah modal tertutup.
* **Expected Result**: Tombol `"Konfirmasi & Simpan"` wajib disabled saat `processing === true` dan modal hanya ditutup setelah request sukses (`onSuccess`).
* **Akar Masalah di Kode**:
  1. [Usage/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Usage/Index.tsx#L78-L84) (`confirmDeviationAndSubmit()`): Memanggil `setShowDeviationModal(false)` sebelum `post(...)` selesai, sehingga bila validasi backend gagal, modal sudah terlanjur tertutup.
  2. [Usage/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Usage/Index.tsx#L328-L335): Atribut tombol hanya `disabled={!data.deviation_reason.trim()}` tanpa `|| processing`.

### `BUG-05` — Halaman `/stock-usages` Dapat Dibuka oleh Owner (`200 OK`) Meski Tidak Berhak Mencatat Pemakaian (`TC-12`)
* **Modul / Fitur**: Pemakaian Bahan (FEFO) (`/stock-usages`)
* **Role Terdampak**: Owner (Broken Access Control)
* **Severity**: `High`
* **Kategori**: Bypass Hak Akses
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**: Saat login sebagai `Owner` (`owner@kafe.com`) dan membuka langsung `http://127.0.0.1:8000/stock-usages`, server merespons `200 OK` dan menampilkan seluruh form pemakaian bahan serta daftar batch & riwayat pemakaian Barista. Ketika tombol `"Catat Pemakaian Stok"` disubmit (`POST /stock-usages`), barulah server mengembalikan `403 Forbidden` (`"Akses ditolak. Anda tidak memiliki izin untuk mengakses halaman ini."`).
* **Expected Result**: Baik `GET /stock-usages` (dan `/stock-usages/create`) maupun `POST /stock-usages` wajib langsung diblokir dengan `403 Forbidden` untuk role `Owner`.
* **Akar Masalah di Kode**:
  1. [routes/web.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/routes/web.php#L31-L42): Route `GET /stock-usages` dan `GET /stock-usages/create` berada di luar grup `Route::middleware(['role:barista,supervisor'])`, berbeda dengan `POST /stock-usages` yang berada di dalam middleware role tersebut.

### `BUG-06` — Sistem Mengizinkan Banyak Laporan Waste `pending` Bertumpuk pada Batch yang Sama Melebihi Sisa Stok (`TC-16`)
* **Modul / Fitur**: Waste Write-Off (`/waste-logs/create`, `POST /waste-logs`)
* **Role Terdampak**: Barista, Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**: Pada batch uji `TC16-TEST-01` (sisa stok `10` botol, harga Rp 1.000/botol), Barista berhasil mengirim Laporan #1 (`waste_quantity = 8`, alasan `"Test TC-16 laporan 1"`) dengan status `PENDING`, lalu langsung mengirim Laporan #2 pada batch yang sama dengan `waste_quantity = 8` (`"Test TC-16 laporan 2"`) dan kembali sukses (`302` -> `200`, `PENDING`), sehingga terdapat 2 laporan pending dengan total klaim `16` botol (`Rp 16.000`) untuk stok yang hanya `10` botol.
* **Expected Result**: Sistem wajib mencegah pembuatan laporan waste ganda pada batch yang masih memiliki laporan berstatus `pending` (atau membatasi total `waste_quantity` pending agar tidak melebihi `current_stock`).
* **Akar Masalah di Kode**:
  1. [WasteLogController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/WasteLogController.php#L90-L106) (`store()`): Validasi hanya membandingkan `waste_quantity` terhadap `current_stock` satu per satu tanpa `DB::transaction`/`lockForUpdate` dan tanpa memeriksa akumulasi `WasteLog::where('ingredient_batch_id', $batch->id)->where('status', 'pending')`.

---

### `BUG-07` — Approval Waste Tidak Memvalidasi Ulang Stok & Status Batch, Mengakibatkan Over-Approval dan Kerugian Ganda (`TC-17`)
* **Modul / Fitur**: Waste Write-Off (`/waste-logs`, `PATCH /waste-logs/{wasteLog}/approve`)
* **Role Terdampak**: Supervisor, Owner (laporan analitik)
* **Severity**: `Critical`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Pada batch `TC16-TEST-01` (`initial_stock = 10`), setelah ada 2 laporan pending masing-masing `8` botol, Barista memakai `6` botol sehingga `current_stock` turun menjadi `4.00`.
  2. Saat Supervisor klik `"Setujui"` pada Laporan #1 (`8` botol), request `PATCH /waste-logs/5/approve` sukses (`303`), batch `TC16-TEST-01` dipotong ke `0.00` (`status: disposed`), dan `total_approved_loss` naik Rp 8.000 (menjadi Rp 218.000) meski stok aktual yang tersisa hanya `4` botol.
  3. Lebih parah lagi, saat Supervisor klik `"Setujui"` pada Laporan #2 (`8` botol) untuk batch `TC16-TEST-01` yang sudah `disposed` dan bersisa `0.00`, request `PATCH /waste-logs/6/approve` tetap sukses (`303`) dan `total_approved_loss` kembali bertambah Rp 8.000 (menjadi Rp 226.000) — total kerugian tercatat Rp 16.000 untuk satu batch yang hanya tersisa 4 botol.
* **Expected Result**: Saat approval, sistem wajib memeriksa bahwa batch masih berstatus `active` dan `current_stock >= waste_quantity` (menolak approval bila stok tidak mencukupi atau batch sudah `disposed`/`exhausted`), serta otomatis membatalkan/menolak laporan `pending` lain pada batch yang sama setelah salah satu disetujui.
* **Akar Masalah di Kode**:
  1. [WasteLogController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/WasteLogController.php#L118-L139) (`approve()`): Mengunci `$lockedLog` dan `$batch`, tetapi sama sekali tidak memeriksa `$batch->status !== 'active'` maupun `(float) $batch->current_stock < (float) $lockedLog->waste_quantity` sebelum mengubah `status = 'approved'` dan menambah kerugian finansial, serta tidak me-reject/mengunci laporan pending lain pada batch yang sudah `disposed`.

### `BUG-08` — `DELETE /batches/{id}` Mengarsipkan Batch yang Masih Memiliki Waste `pending` dan Membiarkan `current_stock` Tidak Nol (`TC-18`)
* **Modul / Fitur**: Waste Write-Off & Manajemen Batch (`DELETE /batches/{batch}`, `DELETE /waste-logs/{id}`)
* **Role Terdampak**: Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. `DELETE /waste-logs/7` oleh Barista & Supervisor ditolak `404 Not Found` (aman, tidak ada endpoint hard delete waste log), dan `DELETE /batches/20` oleh Barista ditolak `403 Forbidden`.
  2. Namun saat Supervisor mengirim `DELETE /batches/20` pada batch `TC18-TEST-01` (yang memiliki `0` `stock_usages` tetapi masih memiliki 1 laporan waste `pending` id `7`), sistem tetap mengarsipkan batch ke `status: "disposed"` (redirect ke `/inventory` dengan flash `"Batch TC18-TEST-01 telah diarsipkan (disposed)."`).
  3. Data batch `20` tetap ada (bukan hard delete), **tetapi** `current_stock` dibiarkan `"5.00"` (tidak dinolkan menjadi `0.00`), dan laporan waste id `7` tetap berstatus `PENDING` dengan tombol `"Setujui"` & `"Tolak"` masih aktif di `/waste-logs` (rentan di-approve lagi seperti `BUG-07`).
* **Expected Result**: Sistem tidak melakukan *Hard Delete*, wajib menolak pengarsipan batch yang masih memiliki laporan waste `pending`, serta menolkan `current_stock` (di dalam `DB::transaction`) ketika batch diubah menjadi `disposed`.
* **Akar Masalah di Kode**:
  1. [IngredientBatchController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/IngredientBatchController.php#L191-L212) (`destroy()`): Guard hanya mengecek `$batch->stockUsages()->exists()`, tidak memeriksa `$batch->wasteLogs()->where('status', 'pending')->exists()`, dan `update(['status' => 'disposed'])` tidak menyertakan `'current_stock' => 0`.

---

### `BUG-09` — Tombol `"Setujui"` dan `"Tolak"` di `/waste-logs` Tidak Memiliki State `disabled`/Loading Saat Request Berjalan (`TC-19`)
* **Modul / Fitur**: Waste Write-Off (`/waste-logs`)
* **Role Terdampak**: Supervisor
* **Severity**: `Medium`
* **Kategori**: Race Condition & Concurrency (UI Guard Missing; Backend Aman)
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Inspeksi DOM & kode komponen `WasteIndex` menunjukkan tombol `"Setujui"` (`PATCH /waste-logs/8/approve`) dan `"Tolak"` memiliki `disabled === false` tanpa pelacakan state loading/processing saat diklik, sehingga user dapat mengklik berkali-kali dengan cepat.
  2. Pada pengujian konkuren 2x `PATCH /waste-logs/8/approve` bersamaan (`Promise.all`), **backend berhasil mencegah kerugian ganda**: `approved_count` hanya naik `+1` (`3 -> 4`), `total_approved_loss` hanya naik `+Rp 2.000` (`226.000 -> 228.000`), stok batch `21` (`TC19-TEST-01`) menjadi `0.00` (`disposed`), dan request kedua mendapat flash warning `"Laporan waste ini sudah diproses sebelumnya."`.
  3. Catatan tambahan pada `TC-20` (simulasi `approve` & `reject` bersamaan untuk `wlId = 9` pada batch `22`): hasil akhir data tetap konsisten (`approved` oleh Supervisor, batch `22` `disposed` stok `0.00`, `rejected_count` tetap `1`), namun muncul *race condition* pada session flash message (GET setelah `approve` menampilkan warning milik `reject`). Perlu dicatat bahwa secara kode di [WasteLogController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/WasteLogController.php#L155-L170), method `reject()` belum memakai `DB::transaction` + `lockForUpdate()`, sehingga masih berisiko menimpa jika overlap terjadi di sub-milidetik yang sama sebelum `approve()` commit.
* **Expected Result**: Tombol `"Setujui"` dan `"Tolak"` wajib disabled saat request berlangsung untuk mencegah double submit dan kerancuan flash message di UI.
* **Akar Masalah di Kode**:
  1. [Waste/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Waste/Index.tsx#L31-L37) & [Waste/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Waste/Index.tsx#L163-L178): `handleApprove` dan `handleReject` memanggil `router.patch(...)` secara langsung tanpa state `processingId` untuk mendisable tombol selama request berlangsung.

### `BUG-10` — Submit Laporan Waste dari 2 Tab / Concurrently Menciptakan 2 Laporan `PENDING` Kembar (`TC-21`)
* **Modul / Fitur**: Waste Write-Off (`/waste-logs/create`, `POST /waste-logs`)
* **Role Terdampak**: Barista, Supervisor
* **Severity**: `High`
* **Kategori**: Race Condition & Concurrency
* **Hasil Aktual (Pengamatan Tester)**: Saat mengirim laporan bahan rusak secara bersamaan dari 2 tab atau concurrent `fetch` di Console pada batch yang sama, kedua request sama-sama lolos dan memunculkan 2 laporan `PENDING` kembar di bagian `"RIWAYAT LAPORAN TERBARU"`.
* **Expected Result**: Request kedua wajib ditolak sehingga hanya 1 laporan `PENDING` yang tersimpan untuk kejadian kerusakan batch yang sama.
* **Akar Masalah di Kode**:
  1. [WasteLogController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/WasteLogController.php#L77-L111) (`store()`): Pembuatan `WasteLog` tidak dibungkus `DB::transaction` + `lockForUpdate()` pada batch terkait dan tidak memeriksa apakah sudah ada `WasteLog` berstatus `pending` untuk batch tersebut.

### `BUG-11` — Halaman Approval Center (`/waste-logs`) Dapat Dibuka oleh Barista (`200 OK`) (`TC-25`)
* **Modul / Fitur**: Waste Write-Off (`/waste-logs`)
* **Role Terdampak**: Barista (Broken Access Control)
* **Severity**: `Medium`
* **Kategori**: Bypass Hak Akses
* **Hasil Aktual (Pengamatan Tester)**: Saat Barista mengetik langsung `http://127.0.0.1:8000/waste-logs` di URL bar, halaman `Approval Center Bahan Rusak` terbuka dengan status `200 OK` beserta seluruh ringkasan kerugian (`total_approved_loss`) dan daftar laporan semua pengguna. Namun eksekusi aksi `PATCH /waste-logs/{id}/approve` dan `PATCH /waste-logs/{id}/reject` via Console ditolak dengan `HTTP 403 Forbidden`.
* **Expected Result**: Akses `GET /waste-logs` seharusnya dibatasi (`role:supervisor` atau `role:supervisor,owner`), bukan terbuka untuk Barista.
* **Akar Masalah di Kode**:
  1. [routes/web.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/routes/web.php#L28-L29): Route `GET /waste-logs` ditempatkan di dalam `middleware(['auth'])` saja (di luar `role:supervisor`), padahal menu navigasi `"Approval Center (Waste)"` di [AuthenticatedLayout.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Layouts/AuthenticatedLayout.tsx#L102-L107) hanya diperuntukkan bagi `['supervisor']`.

### `BUG-12` — Koreksi Batch (`UpdateBatchRequest`) Menerima `expiry_date` Lampau & Partial Update `received_date > expiry_date` (`TC-28`)
* **Modul / Fitur**: Manajemen Batch & Inventaris (`/batches/{batch}/edit`, `PATCH /batches/{batch}`)
* **Role Terdampak**: Supervisor
* **Severity**: `Critical`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Tester)**:
  1. Saat mengedit batch aktif di `/batches/{id}/edit`, mengubah `Tanggal Kedaluwarsa` menjadi kemarin (`2026-11-30`) berhasil tersimpan dan batch tetap berstatus `active`.
  2. Saat mengirim partial `PATCH /batches/{id}` hanya dengan `{ received_date: '2026-12-01' }` (tanpa menyertakan `expiry_date`), sistem juga menerima perubahan sehingga `received_date` menjadi lebih baru daripada `expiry_date` batch (`2026-11-30`).
* **Expected Result**: Koreksi batch aktif wajib menolak `expiry_date` yang sudah kadaluwarsa (atau memperbarui status) serta selalu memvalidasi konsistensi `expiry_date > received_date` terhadap data tersimpan di database meski request dikirim secara partial.
* **Akar Masalah di Kode**:
  1. [UpdateBatchRequest.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Requests/UpdateBatchRequest.php#L67-L79): Aturan `expiry_date` tidak memiliki `after:today` (berbeda dengan [StoreBatchRequest.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Requests/StoreBatchRequest.php#L67-L72)) dan menggunakan `sometimes`, sehingga `after:received_date` tidak memeriksa `received_date` tersimpan saat hanya satu field tanggal dikirim dalam `PATCH`.

### `BUG-13` — Koreksi `current_stock` Bisa Melebihi `initial_stock` dan Tidak Mengubah Status ke `exhausted` Saat `0` (`TC-29`)
* **Modul / Fitur**: Manajemen Batch & Inventaris (`/batches/{batch}/edit`, `PATCH /batches/{batch}`)
* **Role Terdampak**: Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Tester)**:
  1. Saat Supervisor mengisi `Sisa Stok = 999` pada batch yang `Stok Awal`-nya `10`, perubahan berhasil disimpan (`current_stock > initial_stock`).
  2. Saat `Sisa Stok` diubah menjadi `0`, status batch pada halaman `/batches/{id}` tetap `ACTIVE` (tidak otomatis berubah menjadi `EXHAUSTED`).
* **Expected Result**: Sistem menolak `current_stock > initial_stock` (kecuali `initial_stock` ikut disesuaikan), dan otomatis mengubah status batch menjadi `exhausted` saat `current_stock` menjadi `0`.
* **Akar Masalah di Kode**:
  1. [UpdateBatchRequest.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Requests/UpdateBatchRequest.php#L51-L57): Validasi `current_stock` hanya membatasi `min:0` dan `max:99999999.99` tanpa batas terhadap `initial_stock`.
  2. [IngredientBatchController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/IngredientBatchController.php#L169-L175) (`update()`): Memanggil `$batch->update($request->validated())` secara langsung tanpa menyinkronkan `status = 'exhausted'` ketika `current_stock <= 0` (berbeda dengan [StockUsageController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/StockUsageController.php#L96-L98)).

### `BUG-14` — Mengosongkan `Kode Batch` di Edit Batch Gagal di Layer Database dengan Pesan Generik (`TC-30`)
* **Modul / Fitur**: Manajemen Batch & Inventaris (`/batches/{batch}/edit`, `PATCH /batches/{batch}`)
* **Role Terdampak**: Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Logika Bisnis (Validasi & Integritas DB)
* **Hasil Aktual (Pengamatan Tester)**: Ketika field `Kode Batch` pada `/batches/{id}/edit` dikosongkan (`""`) lalu disubmit, sistem tidak menampilkan error validasi `422` spesifik pada field `Kode Batch`, melainkan memunculkan pesan error generik `"Gagal memperbarui data batch. Silakan coba lagi."`.
* **Expected Result**: Validasi `422` wajib menolak input kosong secara langsung di bawah field `Kode Batch` (misal `"Kode batch wajib diisi."`), tanpa membiarkan nilai `null` lolos ke query SQL `UPDATE`.
* **Akar Masalah di Kode**:
  1. [UpdateBatchRequest.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Requests/UpdateBatchRequest.php#L35-L41): Rule `'batch_code'` diset `['sometimes', 'nullable', 'string', 'max:50', ...]`, sehingga string kosong yang dikonversi middleware `ConvertEmptyStringsToNull` menjadi `null` lolos validasi.
  2. [IngredientBatchController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/IngredientBatchController.php#L171-L185) (`update()`): Saat `$batch->update($request->validated())` mencoba menulis `batch_code = NULL` ke kolom database `NOT NULL`, database melempar exception yang ditangkap oleh `catch (\Exception $e)` lalu dikembalikan sebagai flash error generik `"Gagal memperbarui data batch. Silakan coba lagi."`.

### `BUG-15` — Pengarsipan Batch (`DELETE /batches/{batch}`) Tetap Berjalan Saat Ada Waste `pending` dan Meninggalkan `current_stock > 0` (`TC-31`)
* **Modul / Fitur**: Manajemen Batch & Inventaris (`DELETE /batches/{batch}`)
* **Role Terdampak**: Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Logika Bisnis
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Pada batch `TC31-TEST-01` (`id: 25`, `initial_stock: 5.00`, `0` `stock_usages`) yang memiliki 1 laporan waste `pending` (`id: 16`, `2.00` botol), request `DELETE /batches/25` tetap sukses (`303` -> `/inventory`, flash: `"Batch TC31-TEST-01 telah diarsipkan (disposed)."`).
  2. Setelah diarsipkan (`status: "disposed"`), `current_stock` batch `25` tetap `"5.00"` (tidak dinolkan), dan laporan waste `id: 16` tetap berstatus `pending` di `/waste-logs` meski batch induknya sudah `disposed`.
* **Expected Result**: Sistem wajib menolak pengarsipan batch yang masih memiliki laporan waste berstatus `pending`, serta memastikan `current_stock` menjadi `0` dalam transaksi ketika status diubah menjadi `disposed`.
* **Akar Masalah di Kode**:
  1. [IngredientBatchController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/IngredientBatchController.php#L191-L212) (`destroy()`): Hanya memeriksa `$batch->stockUsages()->exists()`, tidak memeriksa `$batch->wasteLogs()->where('status', 'pending')->exists()`, dan `update(['status' => 'disposed'])` tidak menyertakan `'current_stock' => 0`.

### `BUG-16` — Counter Tab Urgensi di `/inventory` Tidak Sinkron dengan Filter Tabel Bahan Baku (`TC-36`)
* **Modul / Fitur**: Manajemen Batch & Inventaris (`/inventory`)
* **Role Terdampak**: Supervisor, Owner
* **Severity**: `Medium`
* **Kategori**: Validasi Input Ekstrem / Edge-Case UI Logic
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Klasifikasi per batch sudah akurat (`-1` & `2` hari = `critical`, `3` & `7` hari = `warning`, `8` hari = `safe`).
  2. Namun ketika bahan `Vanilla Latte Syrup 750ml` memiliki 1 batch `critical` (`TC36-D2`, `2` hari), 2 batch `warning` (`TC36-D3`, `TC36-D7`), dan 1 batch `safe` (`TC36-D8`), tab **`🟡 Peringatan (3–7 Hari)`** menampilkan angka **`2`**, tetapi saat diklik tabel justru kosong (`"Tidak ada bahan baku ditemukan — Coba sesuaikan kata kunci pencarian atau tab filter Anda."`).
* **Expected Result**: Jumlah angka pada badge tab dan baris yang tampil di tabel harus konsisten (bahan yang memiliki batch `warning`/`safe` tetap muncul saat tab tersebut dipilih, atau badge dan filter sama-sama memakai basis perhitungan yang konsisten).
* **Akar Masalah di Kode**:
  1. [IngredientBatchController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/IngredientBatchController.php#L47-L56) (`index()`): `summaryStats` (`safeCount`, `warningCount`, `criticalCount`) menghitung jumlah **semua batch aktif**.
  2. [Inventory/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Inventory/Index.tsx#L190-L202) (`filteredIngredients`): Penyaringan tabel hanya memeriksa `nearest` (1 batch FEFO terdekat) per bahan, sehingga batch `warning`/`safe` milik bahan yang punya 1 batch `critical` tidak pernah tampil di tab `warning`/`safe`.

### `BUG-17` — Duplikasi `slug` Kategori Memicu `500 Internal Server Error` (`UniqueConstraintViolationException`) (`TC-40`)
* **Modul / Fitur**: Master Data (Kategori & Bahan) (`/ingredients`, `POST /categories`)
* **Role Terdampak**: Supervisor
* **Severity**: `Critical`
* **Kategori**: Pelanggaran Logika Bisnis (Unhandled DB Exception 500)
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Kategori `"Kopi Uji"` berhasil dibuat (`slug: kopi-uji`).
  2. Saat menambahkan kategori baru bernama `"Kopi Uji!"` (berbeda dari `"Kopi Uji"` sehingga lolos validasi `unique:categories,name`), aplikasi crash dengan **`HTTP 500 Internal Server Error`** (`Illuminate\Database\UniqueConstraintViolationException: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'kopi-uji' for key 'categories.categories_slug_unique'`) dan memunculkan modal error Laravel di browser.
* **Expected Result**: Sistem wajib memvalidasi keunikan `slug` (mengembalikan pesan validasi `422` yang ramah atau membuat slug unik) sebelum menyimpan ke database, bukan melempar error `500`.
* **Akar Masalah di Kode**:
  1. [CategoryController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/CategoryController.php#L24-L41) (`store()`) dan [CategoryController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/CategoryController.php#L46-L68) (`update()`): Validasi hanya mengecek `unique:categories,name`, lalu langsung memanggil `Str::slug($validated['name'])` yang menghasilkan `slug` identik untuk nama yang hanya berbeda spasi atau tanda baca.

---

### `BUG-18` — Kategori Emoji/Simbol Menghasilkan `slug` Kosong & Crash `500` pada Input Berikutnya (`TC-41`)
* **Modul / Fitur**: Master Data (Kategori & Bahan) (`/ingredients`, `POST /categories`)
* **Role Terdampak**: Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Validasi Input & Unhandled DB Exception `500`
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Supervisor berhasil menyimpan kategori `"☕🔥"` (`id: 13`) dengan nilai tersimpan `slug: ""` (string kosong).
  2. Saat Supervisor kembali mengirim kategori baru berisi simbol `"---"`, request crash dengan **`HTTP 500 Internal Server Error`** (`Illuminate\Database\UniqueConstraintViolationException: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '' for key 'categories.categories_slug_unique'`).
* **Expected Result**: Sistem wajib menolak nama kategori yang menghasilkan `slug` kosong (hanya emoji/tanda baca) dengan error validasi `422`, atau menghasilkan slug fallback yang valid dan unik.
* **Akar Masalah di Kode**:
  1. [CategoryController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/CategoryController.php#L24-L41) (`store()`): `Str::slug('☕🔥')` dan `Str::slug('---')` sama-sama menghasilkan `""`, dan tidak ada validasi untuk memastikan hasil slug tidak kosong maupun unik sebelum `Category::create(...)`.

---

### `BUG-19` — `PATCH /ingredients/{id}` Mengizinkan Perubahan `unit` Saat Stok Batch Masih Aktif (`TC-43`)
* **Modul / Fitur**: Master Data (Kategori & Bahan) (`PATCH /ingredients/{id}`)
* **Role Terdampak**: Supervisor
* **Severity**: `Medium`
* **Kategori**: Inkonsistensi Integritas Data Master & Batch
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Request `PATCH /ingredients/6` (`"Fresh Milk Diamond 1L"`, `total_current_stock: "8.00"`) dengan mengubah `unit` dari `"botol"` menjadi `"pcs"` berhasil diterima sistem (`302`), dan data bahan berubah menjadi `unit: "pcs"` meski stok batch aktif masih ada (kemudian dikembalikan ke `"botol"`).
  2. Request `PATCH /ingredients/6` dengan duplikasi nama `"UHT Full Cream 1L"` ditolak dengan benar (`422`, `"The name has already been taken."`).
* **Expected Result**: Perubahan `unit` (satuan ukur) seharusnya ditolak (`422`) apabila bahan tersebut sudah memiliki riwayat batch atau stok aktif, karena kuantitas dan `cost_per_unit` batch lama terikat pada satuan sebelumnya.
* **Akar Masalah di Kode**:
  1. [IngredientController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/IngredientController.php#L83-L98) (`update()`): Validasi hanya memeriksa `'unit' => ['required', 'string', 'max:30']` tanpa mengecek `$ingredient->batches()->exists()` sebelum mengizinkan pembaruan kolom `unit`.

---

### `BUG-20` — `minimum_stock` Ekstrem Memicu Error `500` Database & Pesan Validasi `Stok Min`/`Warning` Tersembunyi di UI (`TC-46`)
* **Modul / Fitur**: Master Data (Kategori & Bahan) (`/ingredients`, `POST /ingredients`)
* **Role Terdampak**: Supervisor
* **Severity**: `High`
* **Kategori**: Unhandled DB Overflow Exception `500` & Error UI Tidak Ditampilkan
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Pengiriman `POST /ingredients` dengan `minimum_stock: 999999999999` lolos validasi Laravel (`min:0` tanpa batas `max`) dan crash dengan **`HTTP 500 Internal Server Error`** (`Illuminate\Database\QueryException: SQLSTATE[22003]: Numeric value out of range: 1264 Out of range value for column 'minimum_stock' at row 1`).
  2. Nilai `minimum_stock: -100` serta `warning_days: 0`, `-5`, `500`, dan `1.5` ditolak backend (`422` via JSON, `302` dengan `props.errors` via Inertia). Namun saat dikirim lewat form UI `/ingredients` (`minimum_stock: -100`, `warning_days: 500`), walaupun response `/ingredients` membawa `props.errors: {"minimum_stock":"The minimum stock field must be at least 0.","warning_days":"The warning days field must not be greater than 365."}`, **tidak ada satu pun pesan error yang muncul di layar** di bawah field `Stok Min *` maupun `Warning (Hari) *`.
* **Expected Result**: `minimum_stock` memiliki batas `max` sesuai presisi kolom DB (`decimal(10, 2)` -> `max:99999999.99`) agar mengembalikan `422` alih-alih `500`, dan seluruh pesan error validasi untuk field `unit`, `minimum_stock`, serta `warning_days` wajib tampil di UI.
* **Akar Masalah di Kode**:
  1. [IngredientController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/IngredientController.php#L50-L55) (`store()`) serta `update()`: Aturan `minimum_stock` hanya `['required', 'numeric', 'min:0']` tanpa batas `max` yang sesuai kolom `decimal(10, 2)` pada [2026_01_01_000003_create_ingredients_table.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/database/migrations/2026_01_01_000003_create_ingredients_table.php).
  2. [Ingredients/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Ingredients/Index.tsx#L161-L195): Komponen `<InputError>` hanya dipasang pada field kategori `name` (`L83`), bahan `category_id` (`L145`), dan bahan `name` (`L158`), tetapi tidak dirender untuk `unit`, `minimum_stock`, dan `warning_days`.

---

### `BUG-21` — Double-Click Cepat Tombol Hapus Kategori/Bahan Memicu Modal Error `404 NOT FOUND` (`TC-44`)
* **Modul / Fitur**: Master Data (Kategori & Bahan) (`/ingredients`, tombol `"Hapus kategori"` & `"Hapus bahan"`)
* **Role Terdampak**: Supervisor
* **Severity**: `Medium`
* **Kategori**: Race Condition Frontend & Penanganan Error Tidak Ramah (Unhandled `404` Modal)
* **Hasil Aktual (Pengamatan Simulasi Chrome DevTools MCP)**:
  1. Pemeriksaan DOM dan props React pada `button[title="Hapus kategori"]` serta `button[title="Hapus bahan"]` menunjukkan tidak ada atribut `disabled` maupun dialog konfirmasi sebelum memanggil `router.delete(...)`.
  2. Pada pengujian klik ganda dengan jeda `30ms` terhadap tombol `"Hapus kategori"` (`TC44-DELAY-CAT`, `id: 21`): pada `15ms` status `disabled` tombol masih `false`; Network mencatat `DELETE /categories/21 [net::ERR_ABORTED]` diikuti `DELETE /categories/21 [404]`. Data kategori sudah terhapus di server, tetapi UI memunculkan **modal overlay Inertia `404 NOT FOUND`** (`iframe` `about:srcdoc`).
  3. Kejadian yang sama terulang pada tombol `"Hapus bahan"` (`TC44-DELAY-ING`, `id: 16`): Network mencatat `DELETE /ingredients/16 [net::ERR_ABORTED]` dan `DELETE /ingredients/16 [404]`, memunculkan modal error `404 NOT FOUND` di browser (dan pada uji `Promise.all` API `DELETE /categories/17`, request ke-2 juga mengembalikan `404 NotFoundHttpException`).
* **Expected Result**: Tombol hapus wajib memiliki konfirmasi dan langsung dinonaktifkan (`disabled`) selama proses penghapusan berjalan agar klik cepat berulang tidak mengirim request `DELETE` ganda yang berujung pada modal `404 NOT FOUND`.
* **Akar Masalah di Kode**:
  1. [Ingredients/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Ingredients/Index.tsx#L110-L116) dan [Ingredients/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Ingredients/Index.tsx#L230-L237): Handler `onClick` langsung mengeksekusi `router.delete(route('categories.destroy', cat.id))` dan `router.delete(route('ingredients.destroy', ing.id))` tanpa state `processing`/`disabled` maupun konfirmasi pengguna.

---

### `BUG-22` — `PATCH /categories/{id}` Mengizinkan Emoji (`slug` Kosong) dan Crash `500` saat Slug Bentrok (`TC-52`)
* **Modul / Fitur**: Master Data (Kategori & Bahan) (`PATCH /categories/{category}`)
* **Role Terdampak**: Supervisor
* **Severity**: `High`
* **Kategori**: Pelanggaran Validasi Input & Unhandled DB Exception `500`
* **Hasil Aktual (Pengamatan Simulasi Manual / Wawancara QA)**:
  1. Request `PATCH /categories/{id}` dengan spasi kosong `"   "` ditolak `422` (`"Nama kategori wajib diisi."`).
  2. Request `PATCH /categories/{id}` dengan emoji/simbol `"🔥--"` berhasil `302` dan menyimpan `slug: ""` (string kosong).
  3. Request `PATCH /categories/{id}` dengan `"TC52 Kategori!"` (sementara kategori `"TC52 Kategori"` sudah ada) crash dengan **`HTTP 500 Internal Server Error`** (`UniqueConstraintViolationException`) karena menghasilkan `slug` identik `tc52-kategori`.
* **Expected Result**: Endpoint update kategori wajib memvalidasi agar hasil `slug` tidak kosong maupun bentrok dengan `slug` kategori lain (`422`, bukan `500`).
* **Akar Masalah di Kode**:
  1. [CategoryController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/CategoryController.php#L46-L63) (`update()`): Validasi hanya mengecek `Rule::unique('categories', 'name')->ignore($category->id)` tanpa validasi non-empty & keunikan pada kolom `slug` hasil `Str::slug($validated['name'])`.

---

### `BUG-23` — Export Laporan CSV Rentan *CSV Formula Injection* pada Kolom `Alasan` (`TC-53`)
* **Modul / Fitur**: Dashboard, Analitik & Export (`GET /analytics/export`)
* **Role Terdampak**: Owner
* **Severity**: `Critical`
* **Kategori**: Keamanan (CSV Formula Injection)
* **Hasil Aktual (Pengamatan Simulasi Manual / Wawancara QA)**:
  1. Setelah laporan bahan rusak dengan alasan `=CMD|' /C calc'!A0` / `=1+1` disetujui Supervisor dan diunduh lewat tombol `"Export Laporan CSV"` di `/analytics`, payload tertulis mentah ke kolom `Alasan` pada file `.csv` tanpa sanitasi atau prefiks pengaman.
  2. Saat dibuka di aplikasi spreadsheet (Excel/Calc), sel tersebut terbaca dan diperlakukan sebagai formula aktif.
* **Expected Result**: Setiap nilai sel teks yang diawali karakter pemicu formula (`=`, `+`, `-`, `@`, tab, atau carriage return) wajib disanitasi (misalnya diberi awalan apostrof `'` atau tab) sebelum ditulis ke CSV.
* **Akar Masalah di Kode**:
  1. [DashboardController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/DashboardController.php#L171-L188) (`export()`): Fungsi langsung memanggil `fputcsv($handle, [...])` dengan data mentah `$log->reason` dan nama bahan/user tanpa mekanisme escaping formula spreadsheet.

---

### `BUG-24` — Kartu `"Prioritas FEFO Bahan Bar"` di `/dashboard/barista` Menampilkan Batch Expired (`TC-56`)
* **Modul / Fitur**: Dashboard, Analitik & Export (`/dashboard/barista`)
* **Role Terdampak**: Barista
* **Severity**: `Critical`
* **Kategori**: Pelanggaran Keamanan Pangan & Logika FEFO
* **Hasil Aktual (Pengamatan Simulasi Manual / Wawancara QA)**:
  1. Ketika terdapat batch berstatus `active` dengan `expiry_date` yang sudah melewati hari ini (misalnya `TC56-EXP-01`, `days_until < 0`), batch tersebut tetap ditampilkan sebagai **Prioritas FEFO** pada panel `"Prioritas FEFO Bahan Bar"` di `/dashboard/barista` dan stoknya tetap dijumlahkan pada total stok bahan bar.
* **Expected Result**: Batch yang sudah kedaluwarsa (`expiry_date < today`) wajib dipisahkan/dikeluarkan dari rekomendasi prioritas pemakaian FEFO serta ditandai khusus agar tidak ikut diseduh oleh barista.
* **Akar Masalah di Kode**:
  1. [DashboardController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/DashboardController.php#L21-L47) (`barista()`): Kueri hanya memanggil `IngredientBatch::active()->fefoOrder()` tanpa filter `whereDate('expiry_date', '>=', Carbon::today())`, sementara `scopeActive()` di [IngredientBatch.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Models/IngredientBatch.php#L71-L75) hanya memfilter `status = 'active'` dan `current_stock > 0`.
  2. [Barista/Dashboard.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Barista/Dashboard.tsx#L103-L117): Komponen langsung merender seluruh `healthItems` sebagai daftar prioritas FEFO.

---

### `BUG-25` — Overflow Layout Kartu KPI & Pemotongan Label Recharts pada Nama 150 Karakter / Nilai Triliunan (`TC-57`)
* **Modul / Fitur**: Dashboard, Analitik & Export (`/dashboard/owner`, `/analytics`)
* **Role Terdampak**: Owner
* **Severity**: `Medium`
* **Kategori**: UI/Layout Overflow & Keterbacaan Visual
* **Hasil Aktual (Pengamatan Simulasi Manual / Wawancara QA)**:
  1. Saat terdapat kategori/bahan dengan panjang nama `100`–`150` karakter tanpa spasi dan valuasi batch ekstrem (`~Rp 10 kuadriliun`), label sumbu `XAxis`/`YAxis` grafik Recharts terpotong dan saling bertabrakan.
  2. Angka nominal ekstrem pada kartu KPI dan label grafik meluber keluar batas kontainer serta memicu overflow horizontal layout.
* **Expected Result**: Nama kategori/bahan yang panjang harus dipotong rapi (*ellipsis* + tooltip lengkap) pada sumbu grafik, `YAxis` memakai formatter ringkas (Jt/M/T) dengan lebar cukup, dan angka KPI wajib responsif (`break-words`/ukuran adaptif) agar tidak merusak grid.
* **Akar Masalah di Kode**:
  1. [Dashboard.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Dashboard.tsx#L61-L130) & [Analytics/Index.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Analytics/Index.tsx#L58-L96): Kartu KPI mencetak angka penuh `toLocaleString('id-ID')` tanpa `break-words`/pemendekan skala, dan konfigurasi `<XAxis>`/`<YAxis>` Recharts tidak mengatur pemotongan string panjang maupun `tickFormatter` / `width` sumbu Y.

---

### `BUG-26` — Data di `/dashboard/barista` Menjadi *Stale* Saat Stok Dihabiskan di Tab Lain (`TC-60`)
* **Modul / Fitur**: Dashboard, Analitik & Export (`/dashboard/barista`)
* **Role Terdampak**: Barista
* **Severity**: `Medium`
* **Kategori**: Sinkronisasi State Antar-Tab (UX / Operational Accuracy)
* **Hasil Aktual (Pengamatan Simulasi Manual / Wawancara QA)**:
  1. Saat Tab 1 membuka `/dashboard/barista` (menampilkan stok `TC60-STALE-01` tersisa `2 pcs`) dan Tab 2 mencatat pemakaian habis (`2 pcs`) pada batch tersebut di `/stock-usages`, tampilan Tab 1 tetap menampilkan stok `2 pcs` (stale) tanpa pembaruan otomatis, dan baru sinkron setelah `F5`/refresh manual atau navigasi ulang.
* **Expected Result**: Halaman dasbor operasional melakukan penyegaran data berkala (*polling* ringan / sinkronisasi saat `window focus` / `visibilitychange`) agar barista di bar melihat ketersediaan stok terbaru tanpa harus selalu refresh manual.
* **Akar Masalah di Kode**:
  1. [Barista/Dashboard.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Pages/Barista/Dashboard.tsx#L31-L149): Komponen hanya merender props statis dari initial visit tanpa hook `router.reload({ only: ['healthItems', 'todayUsages', 'stats'] })` berbasis interval atau event fokus tab browser.

---

## 1B. Status Verifikasi Perbaikan (`BUG-01` s.d. `BUG-26`)

> Implementasi perbaikan Wave 1–4 telah dilakukan pada branch `develop` dan terverifikasi lewat `php artisan test` (`49 passed (226 assertions)`), `npm run build` (`tsc && vite build`), serta simulasi ulang 10 bug secara langsung di Chrome lewat `/browser`.

| ID Bug | TC Terkait | Status Terkini | Bukti Verifikasi Terbaru |
|---|---|---|---|
| `BUG-01` | `TC-01` | **Pass (Fixed)** | `/browser` (`cb00c58c`) + `StockUsageFefoTest`: batch expired disembunyikan dari daftar FEFO, muncul banner `Lapor Bahan Rusak`, dan `POST /stock-usages` dibalas `422`. |
| `BUG-02` | `TC-05` | **Pass (Fixed)** | `/browser` (`cb00c58c`): setelah `MILK-A-KRITIS` habis (`exhausted`), form otomatis memakai `MILK-B-WARNING` tanpa klik kartu ulang/refresh dan sukses memotong `8 -> 7`. |
| `BUG-03` | `TC-06` | **Fixed — Menunggu Uji Browser** | `StockUsageFefoTest`: aturan `before_or_equal:today` & pengecekan `< received_date` lulus via PHPUnit (belum disimulasi ulang manual di browser). |
| `BUG-04` | `TC-07` | **Pass (Fixed)** | `/browser` (`cb00c58c`): double-click `"Konfirmasi & Simpan"` hanya mengirim 1 `POST`, tombol `disabled` (`"Menyimpan..."`), modal tetap terbuka, dan `<InputError>` tampil di dalam modal. |
| `BUG-05` | `TC-12` | **Pass (Fixed)** | `/browser` (`b16de78b`) + `StockUsageFefoTest`: Owner mengakses `GET /stock-usages` & `/stock-usages/create` dibalas HTTP `403 Forbidden`. |
| `BUG-06` | `TC-16` | **Fixed — Menunggu Uji Browser** | `WasteLogWorkflowTest`: `store()` memakai `lockForUpdate()` & menolak laporan `pending` kedua pada batch yang sama (belum disimulasi ulang di browser). |
| `BUG-07` | `TC-17` | **Fixed — Menunggu Uji Browser** | `WasteLogWorkflowTest`: `approve()` menolak jika `current_stock < waste_quantity` atau batch tidak `active`, serta auto-reject sisa `pending` lain (belum disimulasi ulang di browser). |
| `BUG-08` | `TC-18` | **Fixed — Menunggu Uji Browser** | `WasteLogWorkflowTest`: `DELETE /batches/{batch}` menolak pengarsipan batch dengan waste `pending` & menolkan `current_stock = 0` saat `disposed` (belum diuji browser). |
| `BUG-09` | `TC-19` | **Fixed — Menunggu Uji Browser** | Kode UI (`disabled={processingId !== null}` di `Waste/Index.tsx`) & transaksi `reject()` sudah diterapkan; belum diuji klik cepat langsung di browser. |
| `BUG-10` | `TC-21` | **Fixed — Menunggu Uji Browser** | `WasteLogWorkflowTest` + `lockForUpdate()` di `WasteLogController::store()` menutup duplikasi `pending` konkuren; belum diuji `Promise.all` ulang di browser. |
| `BUG-11` | `TC-25` | **Pass (Fixed)** | `/browser` (`cb00c58c`) + `WasteLogWorkflowTest`: Barista membuka `GET /waste-logs` ditolak HTTP `403 Forbidden`. |
| `BUG-12` | `TC-28` | **Fixed — Menunggu Uji Browser** | `MasterDataAndDashboardTest`: `UpdateBatchRequest::after()` menolak `expiry_date` lampau & partial `PATCH` `received_date >= expiry_date` (belum diuji browser). |
| `BUG-13` | `TC-29` | **Fixed — Menunggu Uji Browser** | `MasterDataAndDashboardTest`: menolak `current_stock > initial_stock` & otomatis mengubah `status` ke `'exhausted'` saat `0` (belum diuji browser). |
| `BUG-14` | `TC-30` | **Fixed — Menunggu Uji Browser** | `MasterDataAndDashboardTest`: mengosongkan `batch_code` saat update mengembalikan error validasi `422` pada `batch_code` (belum diuji browser). |
| `BUG-15` | `TC-31` | **Fixed — Menunggu Uji Browser** | `WasteLogWorkflowTest`: arsip batch ber-`pending` waste ditolak & arsip bersih menolkan `current_stock` dalam transaksi (belum diuji browser). |
| `BUG-16` | `TC-36` | **Pass (Fixed)** | `/browser` (`b16de78b`) + `MasterDataAndDashboardTest`: badge tab `/inventory` sama persis 1:1 dengan jumlah `tbody tr` (`🟡 Peringatan` 3=3, `🟢 Aman` 4=4, `🔴 Kritis` 2=2; `Fresh Milk` muncul di ketiganya). |
| `BUG-17` | `TC-40` | **Fixed — Menunggu Uji Browser** | `MasterDataAndDashboardTest`: duplikasi `slug` (`"Kopi Uji!"` vs `"Kopi Uji"`) ditolak `422` pada `name`, bukan `500` (belum diuji browser). |
| `BUG-18` | `TC-41` | **Fixed — Menunggu Uji Browser** | `MasterDataAndDashboardTest`: nama kategori emoji/simbol (`"☕🔥"`, `"---"`) ditolak `422` pada `name` (belum diuji browser). |
| `BUG-19` | `TC-43` | **Fixed — Menunggu Uji Browser** | `MasterDataAndDashboardTest`: `PATCH /ingredients/{id}` menolak perubahan `unit` dengan `422` jika riwayat batch sudah ada (belum diuji browser). |
| `BUG-20` | `TC-46` | **Pass (Fixed)** | `/browser` (`b16de78b`) + `MasterDataAndDashboardTest`: `<InputError>` tampil di bawah `Stok Min *` & `Warning (Hari) *`, dan `minimum_stock = 999999999999` dibalas `422` (bukan `500`). |
| `BUG-21` | `TC-44` | **Pass (Fixed)** | `/browser` (`b16de78b`): double-click 30ms hapus kategori membuka modal `"Konfirmasi Hapus Kategori"` tanpa request `DELETE`; double-click 30ms `"YA, HAPUS"` hanya mengirim 1 `DELETE` (`303` -> `200`, zero `404`). |
| `BUG-22` | `TC-52` | **Fixed — Menunggu Uji Browser** | `MasterDataAndDashboardTest`: `PATCH /categories/{id}` menolak emoji (`"🔥--"`) dan slug bentrok dengan `422` (belum diuji browser). |
| `BUG-23` | `TC-53` | **Pass (Fixed)** | `/browser` (`b16de78b`) + `MasterDataAndDashboardTest`: `GET /analytics/export` (`200`, CSV) meng-escape sel `=CMD|' /C calc'!A0` menjadi `"'=CMD|' /C calc'!A0"`. |
| `BUG-24` | `TC-56` | **Pass (Fixed)** | `/browser` (`cb00c58c`) + `MasterDataAndDashboardTest`: `/dashboard/barista` memisahkan `QA-EXP-01` ke blok peringatan merah terpisah dan `Prioritas FEFO` menampilkan `QA-CROISSANT-OK` stok `5`. |
| `BUG-25` | `TC-57` | **Fixed — Menunggu Uji Browser** | `lib/utils.ts`, `Dashboard.tsx`, & `Analytics/Index.tsx` sudah lulus `npm run build` (`tsc && vite build`); layout visual 150-char/triliunan belum diuji browser. |
| `BUG-26` | `TC-60` | **Fixed — Menunggu Uji Browser** | Hook `router.reload` (`focus`, `visibilitychange`, 30s) di `Barista/Dashboard.tsx` sudah dibangun & lulus `npm run build`; belum diuji antar-tab langsung di browser. |

---

## 1C. Daftar Bug Baru Ditemukan (`TC-61` s.d. `TC-78` — Status Open)

### `BUG-27` — Owner Dapat Mengakses `/dashboard/barista` Langsung via URL Bar (`200 OK`) (`TC-63`)
* **Modul / Fitur**: Dashboard, Analitik & Export (`/dashboard/barista`)
* **Role Terdampak**: Owner (Pemisahan Peran / Access Control)
* **Severity**: `Medium`
* **Kategori**: Bypass Hak Akses
* **Hasil Aktual (Pengamatan Tester)**: Saat login sebagai **Owner** (`owner@kafe.com`) dan mengetik langsung `http://127.0.0.1:8000/dashboard/barista` di address bar, halaman dasbor operasional Barista terbuka (`200 OK`) beserta daftar prioritas FEFO bar dan tautan ke rute operasional bar.
* **Expected Result**: Akses ke `/dashboard/barista` seharusnya dibatasi khusus untuk `role:barista,supervisor` (`403 Forbidden` bagi Owner) agar konsisten dengan struktur sidebar `OPERASIONAL BAR`.
* **Akar Masalah di Kode**:
  1. [routes/web.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/routes/web.php#L28-L29): Route `GET /dashboard/barista` diletakkan langsung di grup `middleware(['auth'])` (di luar grup `role:barista,supervisor` pada `L31-L49`), padahal di [AuthenticatedLayout.tsx](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/resources/js/Layouts/AuthenticatedLayout.tsx#L47-L59) menu `"Dasbor Barista"` hanya diberikan untuk `['barista', 'supervisor']`.

### `BUG-28` — `Delete Account` Memicu Error `500` Database Saat User Memiliki Riwayat `stock_usages` / `waste_logs` (`TC-66`)
* **Modul / Fitur**: Autentikasi & Profil (`/profile`, `DELETE /profile`)
* **Role Terdampak**: Barista, Supervisor
* **Severity**: `Critical`
* **Kategori**: Unhandled DB Foreign Key Exception (`500`)
* **Hasil Aktual (Pengamatan Tester)**: Saat akun yang pernah mencatat transaksi pemakaian stok (`stock_usages`) atau pelaporan bahan rusak (`waste_logs`) melakukan `"Delete Account"` di `/profile` dengan password valid, server crash dengan **HTTP `500 Internal Server Error`** akibat pelanggaran constraint foreign key database.
* **Expected Result**: Sistem wajib mencegah penghapusan permanen user yang terikat pada catatan audit transaksi (`422` pesan penolakan ramah atau fitur nonaktif/soft-archive user) tanpa melempar error `500` ke pengguna.
* **Akar Masalah di Kode**:
  1. [ProfileController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/ProfileController.php#L46-L62) (`destroy()`): Langsung mengeksekusi `$user->delete()` tanpa memeriksa relasi `stockUsages()->exists()` maupun `reportedWasteLogs()->exists()`.
  2. [create_stock_usages_table.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/database/migrations/2026_01_01_000005_create_stock_usages_table.php#L24-L26) & [create_waste_logs_table.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/database/migrations/2026_01_01_000006_create_waste_logs_table.php#L25-L29): Keduanya mendefinisikan foreign key user dengan `->restrictOnDelete()` untuk menjaga jejak audit.

### `BUG-29` — Halaman Registrasi Publik (`/register`) Terbuka Bebas untuk Pengguna Luar (`TC-67`)
* **Modul / Fitur**: Autentikasi & Profil (`/register`)
* **Role Terdampak**: Guest / Tamu
* **Severity**: `Critical`
* **Kategori**: Broken Access Control / Registrasi Tanpa Otorisasi
* **Hasil Aktual (Pengamatan Tester)**: Tamu publik dapat membuka `http://127.0.0.1:8000/register` (`200 OK`) dan membuat akun baru secara mandiri yang langsung masuk sebagai `barista` terautentikasi (catatan: injeksi payload `role=owner` pada `POST /register` berhasil diabaikan oleh server dan user tetap tercatat sebagai `barista`).
* **Expected Result**: Pada sistem operasional internal kafe, pendaftaran akun staf baru seharusnya ditutup dari akses tamu publik (dinonaktifkan atau hanya dapat dibuat oleh Supervisor/Owner) agar pihak luar tidak dapat mendaftarkan akun `barista` sendiri.
* **Akar Masalah di Kode**:
  1. [routes/auth.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/routes/auth.php#L14-L18): Rute publik `GET /register` dan `POST /register` masih aktif dalam grup `middleware('guest')` bawaan Laravel Breeze, dan [RegisteredUserController.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/app/Http/Controllers/Auth/RegisteredUserController.php#L32-L52) langsung membuat user `role => 'barista'` serta memanggil `Auth::login($user)`.

### `BUG-30` — Tombol Back Browser Setelah `Logout` Masih Menampilkan Halaman Ter-Cache (`BFCache`) (`TC-71`)
* **Modul / Fitur**: Autentikasi & Profil (Logout & Session Cache)
* **Role Terdampak**: Barista, Supervisor, Owner (Terminal Bar Bersama)
* **Severity**: `High`
* **Kategori**: Session Exposure via Browser Back-Forward Cache
* **Hasil Aktual (Pengamatan Tester)**: Setelah user menekan `"Keluar Sistem"` dan diarahkan ke `/login`, menekan tombol **Back (`<-`)** pada browser masih menampilkan tampilan halaman sebelumnya (data stok / formulir terakhir dari BFCache browser), meskipun pengiriman request aksi (`POST`) pasca-logout sudah ditolak oleh server (`401`/`419`/`302` ke `/login`).
* **Expected Result**: Seluruh rute terautentikasi wajib mengirimkan header anti-cache (`Cache-Control: no-store, no-cache, must-revalidate, max-age=0`) agar menekan tombol Back setelah logout langsung memaksa reload ke `/login` tanpa memperlihatkan sisa data layar akun sebelumnya.
* **Akar Masalah di Kode**:
  1. [bootstrap/app.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/bootstrap/app.php#L13-L22) dan [routes/web.php](file:///home/lasains/ssd2/matkul/pemograman%20lanjut/projek/routes/web.php#L17): Grup route `auth` belum memiliki middleware penambah header HTTP `Cache-Control: no-store` untuk mematikan *Back-Forward Cache* (`BFCache`) pada halaman privat.

---

## 2. Matriks Status Eksekusi (`TC-01` s.d. `TC-78`)

| ID | Modul / Fitur | Role | Skenario Uji | Severity Target | Status | ID Bug |
|---|---|---|---|---|---|---|
| TC-01 | Pemakaian Bahan (FEFO) | Barista | Memakai batch expired (`expiry_date` lewat hari ini) | Critical | Pass (Fixed) | BUG-01 |
| TC-02 | Pemakaian Bahan (FEFO) | Barista | Pemakaian melebihi sisa stok batch | Critical | Pass | - |
| TC-03 | Pemakaian Bahan (FEFO) | Barista | Bypass alasan deviasi FEFO pakai spasi/manipulasi modal | Critical | Pass | - |
| TC-04 | Pemakaian Bahan (FEFO) | Barista | Memotong stok batch berstatus `exhausted`/`disposed` | Critical | Pass | - |
| TC-05 | Pemakaian Bahan (FEFO) | Barista | State ID batch tertinggal setelah batch habis (`exhausted`) | High | Pass (Fixed) | BUG-02 |
| TC-06 | Pemakaian Bahan (FEFO) | Barista | Manipulasi `usage_date` ke masa depan/lampau | Medium | Fixed (Menunggu Uji Browser) | BUG-03 |
| TC-07 | Pemakaian Bahan (FEFO) | Barista | Double-click `"Konfirmasi & Simpan"` di modal deviasi FEFO | Critical | Pass (Fixed) | BUG-04 |
| TC-08 | Pemakaian Bahan (FEFO) | Barista | Dua Barista potong sisa stok terakhir bersamaan di 2 tab | Critical | Pass | - |
| TC-09 | Pemakaian Bahan (FEFO) | Barista | Input `Jumlah Dipakai` negatif, nol, mikro, atau raksasa | High | Pass | - |
| TC-10 | Pemakaian Bahan (FEFO) | Barista | Input 10.000 karakter, XSS, & SQLi pada deviasi/catatan | High | Pass | - |
| TC-11 | Pemakaian Bahan (FEFO) | Barista | Kosongkan/manipulasi `ingredient_batch_id` non-angka | High | Pass | - |
| TC-12 | Pemakaian Bahan (FEFO) | Owner | Owner akses `/stock-usages` langsung via URL bar | High | Pass (Fixed) | BUG-05 |
| TC-13 | Pemakaian Bahan (FEFO) | Guest / Tamu | Submit pemakaian saat sesi logout/CSRF expired | High | Pass | - |
| TC-14 | Waste Write-Off | Barista | Lapor `Jumlah Rusak` melebihi sisa stok aktif | Critical | Pass | - |
| TC-15 | Waste Write-Off | Barista | Lapor waste pada batch yang baru habis dipakai di tab lain | Critical | Pass | - |
| TC-16 | Waste Write-Off | Barista | Banyak laporan `pending` pada batch sama melampaui stok | High | Fixed (Menunggu Uji Browser) | BUG-06 |
| TC-17 | Waste Write-Off | Supervisor | Stok berkurang sebelum Supervisor klik `"Setujui"` | Critical | Fixed (Menunggu Uji Browser) | BUG-07 |
| TC-18 | Waste Write-Off | Barista & Supervisor | Mencoba *Hard Delete* data waste/batch | Critical | Fixed (Menunggu Uji Browser) | BUG-08 |
| TC-19 | Waste Write-Off | Supervisor | Approval waste ganda dengan klik cepat `"Setujui"` | Critical | Fixed (Menunggu Uji Browser) | BUG-09 |
| TC-20 | Waste Write-Off | Supervisor | Dua Supervisor klik `"Setujui"` & `"Tolak"` bersamaan | Critical | Pass | - |
| TC-21 | Waste Write-Off | Barista | Double-click / 2 tab submit laporan bahan rusak bersamaan | High | Fixed (Menunggu Uji Browser) | BUG-10 |
| TC-22 | Waste Write-Off | Supervisor | Replay request `approve`/`reject` pada laporan non-pending | Critical | Pass | - |
| TC-23 | Waste Write-Off | Barista | Input `Jumlah Rusak` `-10`, `0`, `999999999999`, alasan kosong | High | Pass | - |
| TC-24 | Waste Write-Off | Barista | Input 10.000 karakter, XSS, & SQLi pada `Alasan Kerusakan` | High | Pass | - |
| TC-25 | Waste Write-Off | Barista | Barista akses `/waste-logs` & tembak endpoint `approve`/`reject` | Critical | Pass (Fixed) | BUG-11 |
| TC-26 | Waste Write-Off | Owner | Owner lapor waste atau menembak endpoint `approve` | Critical | Pass | - |
| TC-27 | Manajemen Batch & Inventaris | Barista / Supervisor | Tambah batch dengan `expiry_date` hari ini/kemarin/< terima | High | Pass | - |
| TC-28 | Manajemen Batch & Inventaris | Supervisor | Edit `expiry_date` jadi lampau / `received_date` > `expiry_date` | Critical | Fixed (Menunggu Uji Browser) | BUG-12 |
| TC-29 | Manajemen Batch & Inventaris | Supervisor | Edit `Sisa Stok` > `Stok Awal` atau `0` tanpa ubah status | High | Fixed (Menunggu Uji Browser) | BUG-13 |
| TC-30 | Manajemen Batch & Inventaris | Supervisor | Kosongkan `Kode Batch` saat Edit Batch (picu error NOT NULL) | High | Fixed (Menunggu Uji Browser) | BUG-14 |
| TC-31 | Manajemen Batch & Inventaris | Supervisor | Arsipkan (`DELETE`) batch yang punya `waste_logs` `pending` | High | Fixed (Menunggu Uji Browser) | BUG-15 |
| TC-32 | Manajemen Batch & Inventaris | Barista / Supervisor | Restock bersamaan dengan `Kode Batch` kosong (tabrakan kode) | High | Pass | - |
| TC-33 | Manajemen Batch & Inventaris | Barista / Supervisor | Double-click cepat `"Simpan Batch Masuk"` | High | Pass | - |
| TC-34 | Manajemen Batch & Inventaris | Barista / Supervisor | Input `Stok Awal`/`Sisa Stok`/`Harga` negatif, nol, raksasa | High | Pass | - |
| TC-35 | Manajemen Batch & Inventaris | Barista / Supervisor | Input `Kode Batch` > 50 char, XSS, & `Catatan` 10.000 char | High | Pass | - |
| TC-36 | Manajemen Batch & Inventaris | Supervisor | Batas hari Lampu Lalu Lintas (`-1`,`2`,`3`,`7`,`8`) & search ekstrem | Medium | Pass (Fixed) | BUG-16 |
| TC-37 | Manajemen Batch & Inventaris | Barista | Barista akses `/inventory`, edit, atau hapus batch | Critical | Pass | - |
| TC-38 | Manajemen Batch & Inventaris | Owner | Owner akses `/batches/create`, edit, atau hapus batch | Critical | Pass | - |
| TC-39 | Manajemen Batch & Inventaris | Barista / Supervisor | Manipulasi `ingredient_id` palsu/non-angka via Inspect Element | High | Pass | - |
| TC-40 | Master Data (Kategori & Bahan) | Supervisor | Dua kategori berbeda menghasilkan `slug` identik (error 500) | Critical | Fixed (Menunggu Uji Browser) | BUG-17 |
| TC-41 | Master Data (Kategori & Bahan) | Supervisor | Kategori berisi emoji/simbol saja (`slug` kosong) | High | Fixed (Menunggu Uji Browser) | BUG-18 |
| TC-42 | Master Data (Kategori & Bahan) | Supervisor | Hapus kategori berbahan atau bahan ber-batch | High | Pass | - |
| TC-43 | Master Data (Kategori & Bahan) | Supervisor | Ubah `unit` atau duplikasi nama via `PATCH /ingredients/{id}` | Medium | Fixed (Menunggu Uji Browser) | BUG-19 |
| TC-44 | Master Data (Kategori & Bahan) | Supervisor | Double-click cepat tombol hapus kategori/bahan | Medium | Pass (Fixed) | BUG-21 |
| TC-45 | Master Data (Kategori & Bahan) | Supervisor | Dua Supervisor tambah bahan/kategori sama bersamaan | High | Pass | - |
| TC-46 | Master Data (Kategori & Bahan) | Supervisor | Input `Stok Min`/`Warning` ekstrem & error UI tersembunyi | High | Pass (Fixed) | BUG-20 |
| TC-47 | Master Data (Kategori & Bahan) | Supervisor | Input 10.000 karakter & XSS pada kategori/bahan/satuan | High | Pass | - |
| TC-48 | Master Data (Kategori & Bahan) | Supervisor | Kosongkan field wajib atau `category_id` palsu via Inspect | High | Pass | - |
| TC-49 | Master Data (Kategori & Bahan) | Supervisor | SQL Injection pattern pada form Kategori & Bahan | High | Pass | - |
| TC-50 | Master Data (Kategori & Bahan) | Barista | Barista akses `/ingredients` & endpoint master data | Critical | Pass | - |
| TC-51 | Master Data (Kategori & Bahan) | Owner | Owner akses `/ingredients` & endpoint master data | Critical | Pass | - |
| TC-52 | Master Data (Kategori & Bahan) | Supervisor | Update kategori dengan spasi kosong atau slug bentrok | High | Fixed (Menunggu Uji Browser) | BUG-22 |
| TC-53 | Dashboard, Analitik & Export | Owner | CSV Formula Injection pada `"Export Laporan CSV"` | Critical | Pass (Fixed) | BUG-23 |
| TC-54 | Dashboard, Analitik & Export | Owner | Kerugian waste pakai `updated_at` / bocor data non-approved | High | Pass | - |
| TC-55 | Dashboard, Analitik & Export | Owner | Dashboard & analitik saat semua data kosong (`0` baris) | High | Pass | - |
| TC-56 | Dashboard, Analitik & Export | Barista | Kartu prioritas FEFO di `/dashboard/barista` tampilkan batch expired | Critical | Pass (Fixed) | BUG-24 |
| TC-57 | Dashboard, Analitik & Export | Owner | Grafik Recharts & kartu KPI dengan nama 150 char / nilai triliunan | Medium | Fixed (Menunggu Uji Browser) | BUG-25 |
| TC-58 | Dashboard, Analitik & Export | Owner | Karakter `,`, `"`, dan `\n` merusak struktur kolom CSV | Medium | Pass | - |
| TC-59 | Dashboard, Analitik & Export | Owner | Klik berulang `"Export Laporan CSV"` pada data besar | Medium | Pass | - |
| TC-60 | Dashboard, Analitik & Export | Barista | Data stale di `/dashboard/barista` saat stok habis di tab lain | Medium | Fixed (Menunggu Uji Browser) | BUG-26 |
| TC-61 | Dashboard, Analitik & Export | Barista | Barista akses `/dashboard/owner`, `/analytics`, `/analytics/export` | Critical | Pass | - |
| TC-62 | Dashboard, Analitik & Export | Supervisor | Supervisor akses `/dashboard/owner`, `/analytics`, `/analytics/export` | Critical | Pass | - |
| TC-63 | Dashboard, Analitik & Export | Owner | Owner akses `/dashboard/barista` langsung via URL bar | Medium | Fail | BUG-27 |
| TC-64 | Dashboard, Analitik & Export | Owner | Parameter query ekstrem/XSS pada `/analytics` & export | High | Pass | - |
| TC-65 | Dashboard, Analitik & Export | Guest / Tamu | Unduh `/analytics/export` tanpa login | Critical | Pass | - |
| TC-66 | Autentikasi & Profil | Barista / Supervisor | `Delete Account` saat user punya riwayat `stock_usages`/`waste_logs` (500) | Critical | Fail | BUG-28 |
| TC-67 | Autentikasi & Profil | Guest / Tamu | Registrasi terbuka `/register` & injeksi `role=owner` | Critical | Fail | BUG-29 |
| TC-68 | Autentikasi & Profil | Barista | Privilege escalation menyisipkan `role=owner` di `PATCH /profile` | Critical | Pass | - |
| TC-69 | Autentikasi & Profil | Guest / Tamu | Brute-force `/login` > 5x & bypass throttle dengan huruf kapital | High | Pass | - |
| TC-70 | Autentikasi & Profil | Barista | Ubah email di `/profile` ke email milik akun lain | High | Pass | - |
| TC-71 | Autentikasi & Profil | Barista | Tombol Back browser setelah `Logout` untuk kirim aksi lama | High | Fail | BUG-30 |
| TC-72 | Autentikasi & Profil | Guest / Tamu | Double submit `/register` di 2 tab dengan email sama | High | Pass | - |
| TC-73 | Autentikasi & Profil | Barista | Double-click `"Save"` pada `Update Password` di `/profile` | Medium | Pass | - |
| TC-74 | Autentikasi & Profil | Guest / Tamu | Login dengan email rusak, 10.000 char, atau SQLi `' OR 1=1 --` | Critical | Pass | - |
| TC-75 | Autentikasi & Profil | Barista | Input `Name` 10.000 karakter atau XSS `<script>alert(1)</script>` | High | Pass | - |
| TC-76 | Autentikasi & Profil | Barista | Update password `1` karakter atau `5000` karakter | Medium | Pass | - |
| TC-77 | Autentikasi & Profil | Guest / Tamu | Reset password dengan token palsu atau email tak terdaftar | High | Pass | - |
| TC-78 | Autentikasi & Profil | Barista | Akses `/login`/`/register` saat login atau kirim `user_id` akun lain | High | Pass | - |
