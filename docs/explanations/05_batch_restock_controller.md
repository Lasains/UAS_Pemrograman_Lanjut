# Penjelasan Modul 05: BatchController & Alur Penerimaan Restock
## Panduan Pemula — Sistem Inventaris Kafe

> **Untuk Siapa**: Tim mahasiswa yang baru belajar Controller dan Form Request di Laravel.  
> **Pendekatan**: Analogi proses penerimaan kiriman barang dari supplier di gudang kafe.  
> **Kaitan dengan Kode**: [`docs/Plan Backend/PLAN_05_BATCH_RESTOCK_CONTROLLER.md`](../Plan%20Backend/PLAN_05_BATCH_RESTOCK_CONTROLLER.md)

---

## Konsep Dasar: "Controller = Manajer Gudang yang Terima & Catat Kiriman"

Bayangkan proses penerimaan kiriman susu dari supplier:

```
1. 🚚 Truk supplier datang — Barista terima kiriman
2. 📋 Barista isi formulir: nama bahan, tanggal expired, jumlah, harga
3. ✅ Formulir dicek: apakah data masuk akal? (tanggal valid? jumlah > 0?)
4. 🏷️ Sistem buat label/kode untuk batch ini
5. 📦 Batch dicatat di sistem — stok bertambah
6. 🎉 Selesai — stok tersedia untuk digunakan
```

Dalam kode Laravel:
```
1. Barista buka form → Controller::create() kirim form ke browser
2. Barista isi form → Browser kirim data ke server (POST /batches)
3. Form Request → Validasi semua input secara otomatis
4. Controller::store() → Generate batch code jika perlu
5. DB::transaction → Simpan ke database
6. Redirect → Notifikasi sukses di halaman inventory
```

---

## Apa itu Form Request?

### Analogi Kafe
Form Request ibarat **petugas penerima dokumen di kantor** yang cek formulir sebelum diserahkan ke manajer:
- "Nama bahan sudah dipilih? ✅"
- "Tanggal expired di masa depan? ✅"
- "Jumlah lebih dari 0? ✅"
- "Kode batch belum dipakai orang lain? ✅"

Jika ada yang tidak beres, dokumen **dikembalikan ke barista** dengan catatan "kolom X perlu diperbaiki" — manajer (Controller) tidak perlu tahu soal ini sama sekali.

### Mengapa Tidak Validasi di Controller Langsung?

```php
// ❌ CARA LAMA — validasi di dalam Controller (kotor, susah ditest)
public function store(Request $request)
{
    $request->validate([
        'ingredient_id' => 'required|exists:ingredients,id',
        'expiry_date'   => 'required|date|after:today',
        // ... 10 aturan lagi
    ]);
    // ... logic store
}

// ✅ CARA BARU — pakai Form Request (bersih, terpisah, bisa ditest mandiri)
public function store(StoreBatchRequest $request)
{
    // $request SUDAH pasti valid saat masuk sini
    // Tidak perlu validasi lagi!
    IngredientBatch::create([...]);
}
```

---

## Penjelasan Per-Fungsi: `StoreBatchRequest`

---

### Fungsi: `rules()`

#### Tujuan
Mendefinisikan semua aturan validasi untuk setiap field di form penerimaan batch.

#### Input / Parameter
Tidak ada — mengambil data dari `$this->input(...)` secara internal.

#### Aturan-Aturan Penting dan Alasannya

**`ingredient_id`: `exists:ingredients,id`**
- Memastikan ID bahan yang dikirim dari form benar-benar ada di database
- Mencegah barista mengirim ID sembarangan via manipulasi form

**`batch_code`: `nullable` + `unique:ingredient_batches`**
- `nullable` → boleh kosong, nanti sistem auto-generate
- `unique` → jika diisi manual, harus belum ada yang pakai
- Mencegah dua batch punya kode yang sama (kacau saat FEFO)

**`expiry_date`: `after:received_date` + `after:today`**
- Aturan GANDA yang penting:
  - `after:received_date` → masa expired HARUS setelah barang diterima (logika dasar)
  - `after:today` → tidak masuk akal menerima barang yang sudah expired!

```
Contoh yang DITOLAK:
  received_date: 2026-10-31 (hari ini)
  expiry_date:   2026-10-30 (kemarin) ← ❌ after:received_date GAGAL

  received_date: 2026-10-31 (hari ini)
  expiry_date:   2026-10-31 (hari ini) ← ❌ after:today GAGAL (harus SETELAH hari ini)

Contoh yang DITERIMA:
  received_date: 2026-10-31 (hari ini)
  expiry_date:   2026-11-15 (15 hari lagi) ← ✅ Lolos semua
```

#### Output
- Lolos: Controller `store()` bisa dieksekusi
- Gagal: Browser mendapatkan daftar error per-field, barista lihat pesan dalam Bahasa Indonesia

---

### Fungsi: `prepareForValidation()`

#### Tujuan
Mempersiapkan dan membersihkan data SEBELUM validasi dijalankan.

#### Input / Parameter
Tidak ada — modifikasi data request langsung via `$this->merge([...])`.

#### Alur Logika Bisnis

1. **Cek `received_date`**: Jika barista tidak mengisi tanggal terima (sering terjadi karena "ya hari ini lah"), sistem otomatis isi dengan `now()->toDateString()`
2. **Bersihkan `batch_code`**: Jika diisi, hapus spasi di awal/akhir dan jadikan huruf besar (MILK-001, bukan " milk-001 ")

#### Analogi Kafe
Ibarat **formulir dengan nilai default**: kolom "Tanggal Terima" sudah terisi hari ini secara default — barista tidak perlu isi kalau memang diterima hari ini.

---

## Penjelasan Per-Fungsi: `IngredientBatchController`

---

### Fungsi: `index(Request $request)`

#### Tujuan
Menampilkan daftar semua batch dengan kemampuan filter dan pencarian.

#### Input / Parameter
`$request` — bisa berisi query string filter:
- `?ingredient_id=1` → tampilkan hanya batch Fresh Milk
- `?status=active` → hanya batch yang aktif
- `?expiry=critical` → hanya batch yang akan expired dalam 3 hari
- `?search=MILK` → cari berdasarkan kode atau nama bahan

#### Alur Logika Bisnis

1. Mulai query dari semua batch (termasuk relasi ingredient dan kategori)
2. Jika ada filter → tambahkan kondisi WHERE ke query
3. Sort default: expiry_date ASC (batch yang paling dekat expired tampil duluan — FEFO!)
4. Paginate 15 item per halaman
5. Attach accessor ke setiap batch (expiry_status, days_until_expiry, total_value)
6. Hitung summary statistik (berapa batch kritis, warning, dsb.)
7. Kirim semua data ke halaman React via Inertia

#### Output
Halaman `Batches/Index` dengan daftar batch, filter aktif, dan kartu summary.

#### Analogi Kafe
Ibarat **papan display gudang** yang menampilkan semua stok — supervisor bisa filter "tampilkan hanya yang mau expired minggu ini" atau cari "batch mana yang susu".

---

### Fungsi: `create()`

#### Tujuan
Mengirim data yang diperlukan oleh form tambah batch baru ke frontend.

#### Alur Logika Bisnis

1. Ambil semua bahan dari database (untuk dropdown "Pilih Bahan")
2. Siapkan tanggal hari ini untuk pre-fill field "Tanggal Terima"
3. Preview kode batch yang akan di-generate (transparansi ke barista)
4. Kirim ke halaman `Batches/Create`

#### Analogi Kafe
Ibarat manajer yang **menyiapkan formulir kosong** sebelum diberikan ke barista — formulir sudah ada daftar bahan di dropdown dan tanggal hari ini sudah terisi.

---

### Fungsi: `store(StoreBatchRequest $request)`

#### Tujuan
Menyimpan data batch baru ke database setelah validasi berhasil.

#### Input / Parameter
`$request` — Sudah **dijamin valid** oleh `StoreBatchRequest`. Controller tidak perlu cek ulang.

#### Alur Logika Bisnis

1. **Tentukan batch code**: jika user isi → pakai itu. Jika kosong → generate otomatis
2. **DB::transaction** — bungkus operasi database dalam transaksi:
   - Jika berhasil → commit (data tersimpan permanen)
   - Jika gagal di tengah jalan → rollback (tidak ada data setengah tersimpan)
3. Buat record `IngredientBatch` baru:
   - `current_stock` = `initial_stock` (stok sisa = stok yang diterima, belum ada yang pakai)
   - `status` = `'active'` (baru diterima = aktif)
4. Jika ada konflik kode batch (race condition) → tangkap error, minta user coba lagi
5. Redirect ke halaman inventory dengan notifikasi sukses

#### Aturan Bisnis Kritis: `current_stock = initial_stock`

```php
IngredientBatch::create([
    'initial_stock' => $request->input('initial_stock'),  // Misal: 24 botol
    'current_stock' => $request->input('initial_stock'),  // Juga 24 botol — SENGAJA SAMA
    // ...
]);
```

Kenapa harus sama? Karena:
- `initial_stock` = jumlah yang **diterima dari supplier** (tidak pernah berubah)
- `current_stock` = jumlah yang **tersisa sekarang** (berkurang tiap pemakaian)
- Saat pertama dibuat, belum ada yang pakai → keduanya harus sama

#### Output / Return Value
- Sukses → `redirect → /inventory` + notifikasi "Batch MILK-A berhasil ditambahkan"
- Gagal validasi → `redirect back` + error per-field tampil di form
- Gagal database → `redirect back` + pesan error umum

---

### Fungsi: `destroy(IngredientBatch $batch)` — Bukan Hapus Sungguhan!

#### Tujuan
"Menghapus" batch dari tampilan aktif — tapi **tanpa benar-benar menghapus data** dari database.

#### Mengapa Tidak Boleh Hard Delete?

```
Bayangkan skenario ini:
  1. Batch "MILK-A-001" sudah dipakai 5 kali (ada di tabel stock_usages)
  2. Supervisor hapus batch ini → data batch hilang dari database
  3. Catatan stock_usages sekarang "yatim piatu" — merujuk batch yang tidak ada
  4. Laporan pemakaian untuk Pak Budi (Owner) menjadi kacau/error
```

Ini adalah business rule yang sudah ditentukan sejak PLAN_01: **data batch tidak pernah dihapus**.

#### Alur Logika Bisnis

1. **Guard 1**: Cek apakah batch ini sudah punya riwayat pemakaian (`stockUsages()->exists()`)
   - Jika ada → tolak, tampilkan pesan "gunakan jalur pemusnahan resmi"
2. **Guard 2**: Cek apakah batch ini sudah berstatus `disposed`
   - Jika sudah → tidak perlu diulang
3. **Action**: Update `status` = `'disposed'` (bukan `delete()`)

#### Analogi Kafe
Ibarat **mengarsipkan berkas** ke gudang arsip — berkasnya masih ada, tapi tidak tampil di rak aktif. Bisa dicari jika perlu audit, tapi tidak mengganggu operasional sehari-hari.

---

### Fungsi Private: `generateBatchCode()`

#### Tujuan
Membuat kode batch otomatis yang unik berdasarkan tanggal + nomor urut harian.

#### Alur Logika Bisnis

1. Buat prefix: `"BATCH-"` + tanggal hari ini `"20261031"` + `"-"`
   → Hasilnya: `"BATCH-20261031-"`

2. Cari di database: sudah ada batch dengan prefix ini hari ini?
   - Tidak ada → kode pertama hari ini = `"BATCH-20261031-01"`
   - Ada (misal terakhir `"BATCH-20261031-04"`) → ambil "04", +1 = 5 → `"BATCH-20261031-05"`

3. Pad dengan nol di depan: `5` → `"05"` (selalu 2 digit)

#### Output / Return Value
String kode batch unik, contoh: `"BATCH-20261031-01"`, `"BATCH-20261031-07"`

#### Analogi Kafe
Ibarat **mesin nomor antrian** di teller bank — setiap hari mulai dari 01, bertambah otomatis, tidak perlu barista hitung manual.

---

## Ringkasan Alur Lengkap

```
BARISTA TERIMA KIRIMAN SUSU 24 BOTOL
        ↓
Buka /batches/create
        ↓
Controller::create() → kirim form ke browser
(dropdown bahan sudah ada, tanggal hari ini sudah terisi)
        ↓
Barista pilih "Fresh Milk Diamond 1L"
Isi: Jumlah=24, Harga=18500, Expired=15 Nov 2026
Kode batch dikosongkan (biarkan sistem generate)
        ↓
Klik "Simpan Batch" → POST /batches
        ↓
StoreBatchRequest::prepareForValidation()
→ received_date diisi otomatis: "2026-10-31"

StoreBatchRequest::rules()
→ ingredient_id ada? ✅
→ expiry_date (15 Nov) after today (31 Okt)? ✅
→ initial_stock (24) > 0? ✅
→ Semua valid!
        ↓
Controller::store()
→ batch_code kosong → generateBatchCode() → "BATCH-20261031-04"
→ DB::transaction → IngredientBatch::create([
    batch_code:    "BATCH-20261031-04",
    initial_stock: 24,
    current_stock: 24,  ← sama dengan initial_stock!
    status:        'active',
    ...
  ])
→ commit!
        ↓
redirect /inventory + "Batch BATCH-20261031-04 berhasil ditambahkan"
        ↓
FEFO dashboard kini menampilkan batch baru
```

---

---

### Fungsi: `show(IngredientBatch $batch)`

#### Tujuan
Menampilkan rincian lengkap dari satu batch tertentu beserta riwayat pemakaian stok dan riwayat laporan pemusnahannya.

#### Input / Parameter
* `$batch`: Instance model `IngredientBatch` yang di-resolve otomatis via Route Model Binding.

#### Alur Logika Bisnis (Langkah demi Langkah)
1. Memuat relasi (*eager load*): `ingredient.category`, `stockUsages.user`, `wasteLogs.reporter`, dan `wasteLogs.approver`.
2. Menambahkan (*append*) atribut virtual accessor: `expiry_status`, `days_until_expiry`, dan `total_value`.
3. Mengambil 10 riwayat pemakaian terbaru dan riwayat laporan pemusnahan yang terhubung dengan batch ini.
4. Merender tampilan Inertia `Batches/Show` dengan membawa data batch, stockUsages, dan wasteLogs.

#### Output / Return Value
Instance `Inertia\Response` yang merender halaman detail batch di browser.

#### Kaitan dengan Bagian Lain
Menyajikan halaman audit trail lengkap bagi supervisor dan owner saat mengklik salah satu baris batch di tabel inventaris.

---

### Fungsi: `edit(IngredientBatch $batch)`

#### Tujuan
Menyiapkan formulir koreksi data batch untuk supervisor jika terdapat kesalahan pencatatan saat penerimaan awal.

#### Input / Parameter
* `$batch`: Instance model `IngredientBatch` yang ingin dikoreksi.

#### Alur Logika Bisnis (Langkah demi Langkah)
1. Memuat relasi kategori bahan (`ingredient.category`).
2. Menghitung accessor `expiry_status` dan `days_until_expiry`.
3. Mengambil seluruh master bahan untuk pilihan dropdown.
4. Mengirim data ke antarmuka Inertia `Batches/Edit`.

#### Output / Return Value
Instance `Inertia\Response`.

#### Kaitan dengan Bagian Lain
Hanya dapat diakses oleh role Supervisor untuk mencegah barista mengubah data fisik tanpa izin.

---

### Fungsi: `update(UpdateBatchRequest $request, IngredientBatch $batch)`

#### Tujuan
Menyimpan hasil koreksi data batch yang telah divalidasi ke dalam database.

#### Input / Parameter
* `$request`: Instance `UpdateBatchRequest` berisi data koreksi yang sudah tervalidasi.
* `$batch`: Batch yang akan diperbarui.

#### Alur Logika Bisnis (Langkah demi Langkah)
1. Membuka transaksi database `DB::transaction`.
2. Menjalankan pembaruan data `$batch->update($request->validated())`.
3. Jika berhasil, me-redirect user kembali ke `inventory.index` dengan pesan flash sukses.
4. Jika terjadi galat, me-redirect kembali ke form dengan pesan error.

#### Output / Return Value
Instance `RedirectResponse`.

#### Kaitan dengan Bagian Lain
Memperbarui data fisik di tabel `ingredient_batches`, berdampak langsung pada kalkulasi total valuasi stok dan tanggal kedaluwarsa sistem.

---

## Penjelasan Per-Fungsi: `UpdateBatchRequest`

---

### Fungsi: `rules()`

#### Tujuan
Menentukan aturan validasi parsial (*sometimes*) saat supervisor mengoreksi data batch yang sudah ada.

#### Input / Parameter
Tidak ada (membaca data HTTP request).

#### Alur Logika Bisnis (Langkah demi Langkah)
1. Mengambil ID batch dari rute aktif `$this->route('batch')?->id`.
2. Menerapkan aturan `sometimes` pada seluruh kolom agar pembaruan parsial diizinkan.
3. Mengecualikan batch saat ini dari pengecekan unik kode batch via `Rule::unique()->ignore($batchId)`.
4. Mengizinkan `current_stock` bernilai minimal 0 untuk penyesuaian stok opname fisik.
5. Memvalidasi bahwa `expiry_date` tetap harus setelah `received_date`, namun tidak mewajibkan `after:today` agar batch historis tetap dapat dikoreksi.

#### Output / Return Value
Array berisi aturan validasi.

#### Kaitan dengan Bagian Lain
Menjaga konsistensi data sebelum masuk ke method `update()` di `IngredientBatchController`.

---

*Dokumen ini mendampingi spesifikasi teknis di [`PLAN_05_BATCH_RESTOCK_CONTROLLER.md`](../Plan%20Backend/PLAN_05_BATCH_RESTOCK_CONTROLLER.md). Untuk kode PHP lengkap, lihat dokumen teknis tersebut.*


---

## Pembaruan Bugfix QA (`BUG-08`, `BUG-12`, `BUG-13`, `BUG-14`, `BUG-15`, `BUG-16`): Integritas Edit, Arsip & Sinkronisasi Monitoring Batch

### Fungsi: `UpdateBatchRequest::rules()`, `prepareForValidation()`, dan `after()` (`app/Http/Requests/UpdateBatchRequest.php`)
* **Tujuan**: Menjaga konsistensi data koreksi batch meski request dikirim secara partial (`PATCH`), menolak `batch_code` kosong (`BUG-14`), menolak `expiry_date` kadaluwarsa atau `received_date >= expiry_date` (`BUG-12`), dan melarang `current_stock > initial_stock` (`BUG-13`).
* **Input / Parameter**: Data `PATCH` dari formulir koreksi batch (atau API partial).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Menghapus rule `'nullable'` dari `'batch_code'` dan menggantinya dengan `'required'` + pesan kustom agar string kosong tidak memicu error database `NOT NULL`.
  2. `prepareForValidation()` menormalisasi `batch_code` menjadi huruf kapital tanpa spasi tepi.
  3. `after()` mengambil model `$batch` dari route sebagai nilai fallback bila salah satu kolom tanggal atau stok tidak dikirim pada partial `PATCH`:
     * Memastikan `effectiveExpiry > effectiveReceived`.
     * Menolak perubahan `expiry_date <= hari ini` untuk batch berstatus `'active'`.
     * Memastikan `effectiveCurrent <= effectiveInitial`.
* **Output / Return Value**: Lolos ke controller bila valid, atau mengembalikan HTTP `422` dengan pesan error di masing-masing kolom terkait.
* **Kaitan dengan Bagian Lain**: Melindungi method `IngredientBatchController::update()` dan menampilkan error spesifik di `resources/js/Pages/Batches/Edit.tsx`.

### Fungsi: `IngredientBatchController::index()` (`app/Http/Controllers/IngredientBatchController.php`)
* **Tujuan**: Menyelaraskan penghitungan `summaryStats` (`safeCount`, `warningCount`, `criticalCount`) per **bahan unik** dengan filter tabel `Inventory/Index.tsx` (`BUG-16`), sementara `estimatedLossRupiah` tetap menjumlahkan seluruh batch kritis.
* **Input / Parameter**: `Request $request` (filter opsional).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memuat semua `Ingredient` beserta koleksi `batches` aktifnya (`active()->fefoOrder()`).
  2. Menghitung `safeCount`, `warningCount`, dan `criticalCount` berdasarkan jumlah bahan baku yang memiliki minimal satu batch di kategori status tersebut.
  3. Menjumlahkan `total_value` seluruh batch dengan `expiry_status === 'critical'` sebagai `estimatedLossRupiah`.
* **Output / Return Value**: Props `ingredients`, `summaryStats`, dan `filters` ke halaman `Inventory/Index`.
* **Kaitan dengan Bagian Lain**: Membuat angka di badge tab `/inventory` selalu cocok 1:1 dengan baris bahan yang tampil saat tab diklik.

### Fungsi: `IngredientBatchController::update(UpdateBatchRequest $request, IngredientBatch $batch)` (`app/Http/Controllers/IngredientBatchController.php`)
* **Tujuan**: Menyinkronkan status batch secara otomatis menjadi `'exhausted'` apabila Supervisor mengubah `current_stock` menjadi `0` saat koreksi (`BUG-13`).
* **Input / Parameter**: `UpdateBatchRequest $request` (tervalidasi), `IngredientBatch $batch`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Mengunci baris batch (`lockForUpdate()`) di dalam `DB::transaction`.
  2. Jika `current_stock` ikut dikirim dan status batch bukan `'disposed'`, set `status = 'exhausted'` apabila `current_stock <= 0` (atau kembalikan ke `'active'` jika sebelumnya `'exhausted'` dan diisi stok `> 0`).
  3. Memperbarui record batch lalu memanggil `$batch->refresh()`.
* **Output / Return Value**: Redirect ke `inventory.index` dengan pesan sukses berisi kode batch terbaru.
* **Kaitan dengan Bagian Lain**: Menjaga konsistensi `scopeActive()` agar batch bersisa stok `0` tidak dianggap aktif di daftar FEFO.

### Fungsi: `IngredientBatchController::destroy(IngredientBatch $batch)` (`app/Http/Controllers/IngredientBatchController.php`)
* **Tujuan**: Mengarsipkan batch (`disposed`) tanpa *hard delete*, menolak pengarsipan apabila batch masih memiliki laporan waste `pending`, serta memastikan `current_stock` dinolkan menjadi `0` di dalam transaksi (`BUG-08`, `BUG-15`).
* **Input / Parameter**: `IngredientBatch $batch`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Di dalam `DB::transaction`, mengunci batch dengan `lockForUpdate()`.
  2. Menolak jika `stockUsages()->exists()` atau `wasteLogs()->where('status', 'pending')->exists()`.
  3. Jika batch belum `disposed`, memperbarui `status = 'disposed'` sekaligus `current_stock = 0`.
* **Output / Return Value**: Redirect disertai flash `error`, `warning`, atau `success`.
* **Kaitan dengan Bagian Lain**: Mencegah munculnya saldo stok "hantu" pada batch yang sudah diarsipkan dan mencegah tiket waste yatim di `/waste-logs`.
* **Analogi Kafe**: Sebelum kotak susu dipindahkan ke tempat sampah arsip gudang, kepala gudang harus memastikan tidak ada catatan laporan rusak yang masih menunggu tanda tangan — dan saat resmi dibuang ke tempat arsip, isinya wajib dicatat `0`.
