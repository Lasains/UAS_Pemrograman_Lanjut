# Modul 05: Bedah Lengkap 30 Bug QA (`BUG-01` s.d. `BUG-30`), Solusi Aktual & Trade-Off

> **Cakupan Modul**: Bedah menyeluruh **30 temuan bug** dari `docs/BUG_REPORT_QA.md` yang diverifikasi langsung terhadap kode aktual terbaru di repositori (termasuk `BUG-27` s.d. `BUG-30` yang telah selesai diperbaiki di kode).  
> **Prasyarat**: Sudah membaca Modul 01–04 atau memahami alur dasar proyek **BeanFlow**.

---

## 1. Pengantar: Peta Besar 5 Pola Bug & Layer Pertahanan

Seluruh 30 bug QA yang ditemukan selama pengujian *destructive & negative testing* terbagi ke dalam **5 pola besar**:

1. **Pelanggaran Logika Bisnis & Integritas Data**: `BUG-01`, `BUG-02`, `BUG-03`, `BUG-06`, `BUG-07`, `BUG-08`, `BUG-12`, `BUG-13`, `BUG-15`, `BUG-19`, `BUG-24`.
2. **Broken Access Control (RBAC & Auth)**: `BUG-05`, `BUG-11`, `BUG-27`, `BUG-29`.
3. **Race Condition & Concurrency (Backend & Frontend)**: `BUG-04`, `BUG-09`, `BUG-10`, `BUG-21`.
4. **Validasi Input & Unhandled DB Exceptions (`500`)**: `BUG-14`, `BUG-17`, `BUG-18`, `BUG-20`, `BUG-22`, `BUG-28`.
5. **Keamanan Data, Session Cache, & UI Edge-Cases**: `BUG-16`, `BUG-23`, `BUG-25`, `BUG-26`, `BUG-30`.

```mermaid
flowchart LR
    L1["1. Frontend Guard (disabled, modal, format KPI)"] --> L2["2. Route Middleware (auth, nocache, role:...)"]
    L2 --> L3["3. Form Request & Validasi (rules, after, 422)"]
    L3 --> L4["4. Controller Transaction (DB::transaction + lockForUpdate)"]
    L4 --> L5["5. DB Constraints (UNIQUE, NOT NULL, restrictOnDelete)"]
```

---

## 2. Bedah Detail `BUG-01` s.d. `BUG-30`

### A. Modul Pemakaian Bahan (FEFO)

#### `BUG-01` — Batch Kadaluwarsa Muncul sebagai `★ REKOMENDASI FEFO` dan Bisa Dipakai
* **Modul & Role Terdampak**: Pemakaian Bahan (`/stock-usages`) — Barista, Supervisor.
* **Severity & Kategori**: `Critical` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: `IngredientBatch::scopeActive()` hanya memfilter `status = 'active'` dan `current_stock > 0` tanpa mengecualikan `expiry_date < today`. `StockUsageController::store()` juga tidak memeriksa apakah tanggal kedaluwarsa sudah lewat.
* **Kode Solusi Aktual di Repositori**:
  - `app/Models/IngredientBatch.php` (`scopeNotExpired`) & `app/Http/Controllers/StockUsageController.php` (`index`, `store`):
  ```php
  // BEFORE
  $query->active()->fefoOrder();

  // AFTER (IngredientBatch.php + StockUsageController.php)
  public function scopeNotExpired(Builder $query): Builder
  {
      return $query->whereDate('expiry_date', '>=', Carbon::today());
  }
  // Di StockUsageController::store():
  if ($batch->status === 'active' && Carbon::parse($batch->expiry_date)->startOfDay()->lt(Carbon::today())) {
      throw ValidationException::withMessages([
          'ingredient_batch_id' => "Batch {$batch->batch_code} sudah kedaluwarsa...",
      ]);
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: `scopeNotExpired()` menyaring batch basi dari daftar pilihan FEFO di UI, sementara pengecekan di `store()` menutup celah apabila ada request `POST` langsung dari Console/API.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - *Cron Job / Scheduled Task harian* untuk otomatis mengubah status menjadi `'expired'` setiap tengah malam. **Alasan tidak dipilih**: Jika cron terlambat berjalan atau server dimatikan semalam (umum di lingkungan lokal/UAS), bahan basi tetap lolos di pagi hari. Pengecekan *real-time* berbasis `Carbon::today()` jauh lebih deterministik.

#### `BUG-02` — State `ingredient_batch_id` Tertinggal pada Batch yang Sudah Habis (`exhausted`)
* **Modul & Role Terdampak**: Pemakaian Bahan (`/stock-usages`) — Barista, Supervisor.
* **Severity & Kategori**: `High` — Stale Client State.
* **Akar Masalah (*Root Cause*)**: `useForm` di `Usage/Index.tsx` hanya menginisialisasi `ingredient_batch_id` saat komponen pertama kali *mount*; ketika batch #1 habis (`exhausted`), `reset()` tidak menyinkronkan ID ke batch aktif berikutnya.
* **Kode Solusi Aktual di Repositori**:
  - `resources/js/Pages/Usage/Index.tsx` (`useEffect` baris 49–58):
  ```tsx
  // BEFORE: tidak ada sinkronisasi ulang saat props `batches` berubah
  onSuccess: () => reset('quantity_used', 'deviation_reason', 'notes')

  // AFTER (Usage/Index.tsx)
  useEffect(() => {
      const stillValid = batches.some((b) => String(b.id) === String(data.ingredient_batch_id));
      if (!stillValid) {
          setData((prev) => ({
              ...prev,
              ingredient_batch_id: topFefoBatch ? String(topFefoBatch.id) : '',
              deviation_reason: '',
          }));
      }
  }, [ingredients, selectedIngredientId, batches, topFefoBatch, data.ingredient_batch_id]);
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Setiap kali props `ingredients` diperbarui oleh Inertia setelah submit sukses, `useEffect` otomatis mendeteksi jika ID lama hilang dan memindahkannya ke `topFefoBatch.id` terbaru.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Memaksa *full page reload* (`window.location.reload()`). **Alasan tidak dipilih**: Menghilangkan keunggulan SPA Inertia.js, mereset state UI lain, dan memperlambat operasional barista saat jam sibuk.

#### `BUG-03` — Input `usage_date` Menerima Tanggal Masa Depan & Lampau Tanpa Batas
* **Modul & Role Terdampak**: Pemakaian Bahan (`/stock-usages`) — Barista, Supervisor.
* **Severity & Kategori**: `Medium` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: Validasi di `StockUsageController::store()` hanya memakai `'usage_date' => ['nullable', 'date']`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/StockUsageController.php` (`store`, baris 69 & 95–101):
  ```php
  // BEFORE
  'usage_date' => ['nullable', 'date'],

  // AFTER
  'usage_date' => ['nullable', 'date', 'before_or_equal:today'],
  // + di dalam DB::transaction:
  if ($usageDate->lt(Carbon::parse($batch->received_date)->startOfDay())) {
      throw ValidationException::withMessages([
          'usage_date' => "Tanggal pemakaian tidak boleh lebih awal dari tanggal terima batch ({$batch->received_date->toDateString()}).",
      ]);
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Mengunci rentang tanggal pemakaian yang masuk akal: tidak boleh di masa depan dan tidak boleh mendahului tanggal barang diterima dari supplier.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menghapus input `usage_date` sepenuhnya dan memaksa selalu `now()`. **Alasan tidak dipilih**: Barista kadang perlu mencatat pemakaian shift kemarin yang tertunda, asalkan masih di antara `received_date` dan `today`.

#### `BUG-04` — Tombol `"Konfirmasi & Simpan"` pada Modal Deviasi FEFO Tidak Memiliki Proteksi `disabled={processing}`
* **Modul & Role Terdampak**: Pemakaian Bahan (`/stock-usages`) — Barista, Supervisor.
* **Severity & Kategori**: `Critical` — Race Condition & Concurrency (UI).
* **Akar Masalah (*Root Cause*)**: Tombol modal hanya mengecek `!data.deviation_reason.trim()` dan langsung memanggil `setShowDeviationModal(false)` sebelum request selesai.
* **Kode Solusi Aktual di Repositori**:
  - `resources/js/Pages/Usage/Index.tsx` (`confirmDeviationAndSubmit`, baris 95–103 & tombol modal):
  ```tsx
  // BEFORE
  setShowDeviationModal(false);
  post(route('stock-usages.store'), ...);

  // AFTER
  const confirmDeviationAndSubmit = () => {
      if (processing || !data.deviation_reason.trim()) return;
      post(route('stock-usages.store'), {
          onSuccess: () => {
              setShowDeviationModal(false);
              reset('quantity_used', 'deviation_reason', 'notes');
          },
      });
  };
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Mencegah submit ganda saat klik cepat dan memastikan modal tetap terbuka jika backend mengembalikan error validasi `422`.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menggunakan *debounce* 500ms pada event `onClick`. **Alasan tidak dipilih**: *Debounce* hanya menunda eksekusi, bukan mengunci tombol selama request jaringan lambat (> 500ms). Mengikat ke state `processing` Inertia jauh lebih tepat.

#### `BUG-05` — Halaman `/stock-usages` Dapat Dibuka oleh Owner (`200 OK`) Meski Tidak Berhak Mencatat Pemakaian
* **Modul & Role Terdampak**: Pemakaian Bahan (`/stock-usages`) — Owner.
* **Severity & Kategori**: `High` — Broken Access Control.
* **Akar Masalah (*Root Cause*)**: Route `GET /stock-usages` dan `/stock-usages/create` diletakkan di luar grup middleware `role:barista,supervisor` di `routes/web.php`.
* **Kode Solusi Aktual di Repositori**:
  - `routes/web.php` (baris 28–37):
  ```php
  // BEFORE: GET /stock-usages di luar role:barista,supervisor
  // AFTER:
  Route::middleware(['role:barista,supervisor'])->group(function () {
      Route::get('/stock-usages', [StockUsageController::class, 'index'])->name('stock-usages.index');
      Route::get('/stock-usages/create', fn() => redirect()->route('stock-usages.index'))->name('stock-usages.create');
      Route::post('/stock-usages', [StockUsageController::class, 'store'])->name('stock-usages.store');
  });
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Memblokir akses `GET` maupun `POST` dengan `403 Forbidden` secara seragam di layer routing sebelum Controller dieksekusi.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Pengecekan manual `if ($user->isOwner()) abort(403)` di dalam `StockUsageController::index()`. **Alasan tidak dipilih**: Mengotori Controller dengan logika otorisasi yang seharusnya terpusat di `routes/web.php` (prinsip *single source of truth* RBAC).

---

### B. Modul Waste Write-Off

#### `BUG-06` — Sistem Mengizinkan Banyak Laporan Waste `pending` Bertumpuk pada Batch yang Sama Melebihi Sisa Stok
* **Modul & Role Terdampak**: Waste Write-Off (`/waste-logs/create`) — Barista, Supervisor.
* **Severity & Kategori**: `High` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: `WasteLogController::store()` tidak memeriksa apakah sudah ada laporan `pending` untuk batch yang sama.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/WasteLogController.php` (`store`, baris 99–103):
  ```php
  // BEFORE: hanya cek $validated['waste_quantity'] <= $batch->current_stock

  // AFTER (di dalam DB::transaction + lockForUpdate)
  if (WasteLog::where('ingredient_batch_id', $batch->id)->where('status', 'pending')->exists()) {
      throw ValidationException::withMessages([
          'ingredient_batch_id' => "Batch {$batch->batch_code} sudah memiliki laporan bahan rusak berstatus pending. Tunggu keputusan Supervisor sebelum melapor ulang.",
      ]);
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menjamin maksimal hanya ada **1 laporan `pending`** aktif per batch pada satu waktu.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mengizinkan banyak laporan `pending` selama `SUM(pending.waste_quantity) + new_qty <= current_stock`. **Alasan tidak dipilih**: Ketika Supervisor menyetujui salah satu laporan waste, seluruh stok batch akan dinolkan menjadi `0` (`disposed`), sehingga laporan `pending` kedua otomatis menjadi tidak valid/membingungkan.

#### `BUG-07` — Approval Waste Tidak Memvalidasi Ulang Stok & Status Batch, Mengakibatkan Over-Approval dan Kerugian Ganda
* **Modul & Role Terdampak**: Waste Write-Off (`PATCH /waste-logs/{id}/approve`) — Supervisor, Owner.
* **Severity & Kategori**: `Critical` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: `WasteLogController::approve()` langsung memotong batch dan menambah `financial_loss` tanpa mengecek apakah `batch->status === 'active'` dan `current_stock >= waste_quantity`, serta membiarkan laporan `pending` lain tetap menggantung.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/WasteLogController.php` (`approve`, baris 135–167):
  ```php
  // BEFORE: langsung set status = 'approved' & batch disposed tanpa cek stok/status
  // AFTER:
  if ($batch->status !== 'active') {
      return ['status' => 'error', 'message' => "Approval ditolak: batch {$batch->batch_code} sudah berstatus {$batch->status}..."];
  }
  if ((float) $batch->current_stock < (float) $lockedLog->waste_quantity) {
      return ['status' => 'error', 'message' => "Approval ditolak: jumlah rusak ({$lockedLog->waste_quantity}) melebihi sisa stok aktual..."];
  }
  // ... setelah approve & set batch disposed:
  WasteLog::where('ingredient_batch_id', $batch->id)
      ->where('id', '!=', $lockedLog->id)
      ->where('status', 'pending')
      ->update(['status' => 'rejected', 'approved_by' => $request->user()->id]);
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Mencegah kerugian rupiah dihitung ganda atau melebihi stok fisik aktual yang tersisa di chiller.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Memotong `waste_quantity` secara otomatis mengikuti `current_stock` yang tersisa saat approve. **Alasan tidak dipilih**: Mengubah nominal laporan tanpa sepengetahuan pelapor melanggar integritas audit; lebih aman menolak dan meminta laporan baru sesuai stok aktual.

#### `BUG-08` — `DELETE /batches/{id}` Mengarsipkan Batch yang Masih Memiliki Waste `pending` dan Membiarkan `current_stock` Tidak Nol
* **Modul & Role Terdampak**: Waste Write-Off & Manajemen Batch (`DELETE /batches/{batch}`) — Supervisor.
* **Severity & Kategori**: `High` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: `IngredientBatchController::destroy()` hanya mengecek `stockUsages()->exists()`, tidak mengecek `wasteLogs()->where('status', 'pending')->exists()`, dan tidak menolkan `current_stock`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/IngredientBatchController.php` (`destroy`, baris 215–228):
  ```php
  // BEFORE
  $batch->update(['status' => 'disposed']);

  // AFTER
  if ($lockedBatch->wasteLogs()->where('status', 'pending')->exists()) {
      return ['status' => 'has_pending_waste', 'batch_code' => $lockedBatch->batch_code];
  }
  $lockedBatch->update([
      'status'        => 'disposed',
      'current_stock' => 0,
  ]);
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Mencegah adanya laporan waste `pending` yang menggantung pada batch yang sudah `disposed` serta memastikan saldo stok batch yang dibuang selalu `0`.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Otomatis me-reject waste `pending` saat batch diarsipkan. **Alasan tidak dipilih**: Menghilangkan konteks alasan kenapa waste ditolak; memaksa Supervisor memproses Approval Center terlebih dahulu menjaga alur audit tetap jelas.

#### `BUG-09` — Tombol `"Setujui"` dan `"Tolak"` di `/waste-logs` Tidak Memiliki State `disabled`/Loading Saat Request Berjalan
* **Modul & Role Terdampak**: Waste Write-Off (`/waste-logs`) — Supervisor.
* **Severity & Kategori**: `Medium` — Race Condition & Concurrency.
* **Akar Masalah (*Root Cause*)**: `Waste/Index.tsx` langsung memanggil `router.patch(...)` tanpa melacak ID yang sedang diproses, dan `WasteLogController::reject()` belum memakai `DB::transaction` + `lockForUpdate()`.
* **Kode Solusi Aktual di Repositori**:
  - `resources/js/Pages/Waste/Index.tsx` (`handleDecision`, baris 27–49) & `app/Http/Controllers/WasteLogController.php` (`reject`, baris 192–206):
  ```tsx
  // AFTER (Waste/Index.tsx)
  const [processingId, setProcessingId] = useState<number | null>(null);
  const submittingRef = useRef(false);
  const handleDecision = (id: number, action: 'approve' | 'reject') => {
      if (submittingRef.current || processingId !== null) return;
      submittingRef.current = true;
      setProcessingId(id);
      router.patch(route(`waste-logs.${action}`, id), {}, {
          preserveScroll: true,
          onFinish: () => { submittingRef.current = false; setProcessingId(null); },
      });
  };
  ```
* **Mengapa Kode Ini Menjadi Solusi**: `submittingRef` + `processingId` mencegah klik ganda di UI, sedangkan `lockForUpdate()` di `approve()` dan `reject()` menjamin konsistensi di database jika dua Supervisor mengklik bersamaan.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Membuat `useForm` terpisah untuk setiap baris tabel. **Alasan tidak dipilih**: Terlalu berat dan boros state React untuk tabel berpaginasi; satu state `processingId` jauh lebih ringkas (*YAGNI*).

#### `BUG-10` — Submit Laporan Waste dari 2 Tab / Concurrently Menciptakan 2 Laporan `PENDING` Kembar
* **Modul & Role Terdampak**: Waste Write-Off (`/waste-logs/create`) — Barista, Supervisor.
* **Severity & Kategori**: `High` — Race Condition & Concurrency.
* **Akar Masalah (*Root Cause*)**: `WasteLogController::store()` tidak memakai `DB::transaction` + `lockForUpdate()` sehingga dua request paralel sama-sama lolos pengecekan.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/WasteLogController.php` (`store`, baris 90–103):
  ```php
  // AFTER
  DB::transaction(function () use ($request, $validated) {
      $batch = IngredientBatch::lockForUpdate()->findOrFail($validated['ingredient_batch_id']);
      // ... cek pending exists() di dalam transaksi terkunci
  });
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Mengunci baris `IngredientBatch` membuat request kedua menunggu transaksi pertama selesai commit, sehingga pengecekan `pending` selalu melihat data terbaru.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menambah *unique partial index* di MySQL (`UNIQUE(ingredient_batch_id) WHERE status = 'pending'`). **Alasan tidak dipilih**: MySQL 8.0 tidak mendukung *filtered/partial unique index* secara native seperti PostgreSQL; memakai `lockForUpdate()` di Laravel jauh lebih portabel dan standar.

#### `BUG-11` — Halaman Approval Center (`/waste-logs`) Dapat Dibuka oleh Barista (`200 OK`)
* **Modul & Role Terdampak**: Waste Write-Off (`/waste-logs`) — Barista.
* **Severity & Kategori**: `Medium` — Broken Access Control.
* **Akar Masalah (*Root Cause*)**: Route `GET /waste-logs` berada di grup `auth` saja, di luar `role:supervisor`.
* **Kode Solusi Aktual di Repositori**:
  - `routes/web.php` (baris 50–67):
  ```php
  // AFTER: GET /waste-logs dipindahkan ke dalam grup role:supervisor
  Route::middleware(['role:supervisor'])->group(function () {
      Route::get('/waste-logs', [WasteLogController::class, 'index'])->name('waste-logs.index');
      Route::patch('/waste-logs/{wasteLog}/approve', [WasteLogController::class, 'approve'])->name('waste-logs.approve');
      Route::patch('/waste-logs/{wasteLog}/reject', [WasteLogController::class, 'reject'])->name('waste-logs.reject');
  });
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menutup akses halaman approval dan total kerugian rupiah kafe dari Barista dengan `403 Forbidden`.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mengizinkan Barista melihat `/waste-logs` dalam mode *read-only*. **Alasan tidak dipilih**: Sesuai `PRD.md` dan struktur sidebar `AuthenticatedLayout.tsx`, Approval Center memang khusus Supervisor, sementara Barista melihat riwayat laporannya sendiri di `/waste-logs/create`.

---

### C. Modul Manajemen Batch & Inventaris

#### `BUG-12` — Koreksi Batch (`UpdateBatchRequest`) Menerima `expiry_date` Lampau & Partial Update `received_date > expiry_date`
* **Modul & Role Terdampak**: Manajemen Batch (`/batches/{batch}/edit`) — Supervisor.
* **Severity & Kategori**: `Critical` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: `UpdateBatchRequest` memakai `sometimes` tanpa validasi lintas-kolom ke data tersimpan di database dan tanpa aturan `expiry_date > today` untuk batch aktif.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Requests/UpdateBatchRequest.php` (`after`, baris 122–158):
  ```php
  // AFTER
  $effectiveReceived = $this->input('received_date', $batch->received_date?->toDateString());
  $effectiveExpiry = $this->input('expiry_date', $batch->expiry_date?->toDateString());
  if ($expiry->lte($received)) { ... }
  if ($this->exists('expiry_date') && $batch->status === 'active' && $expiry->lte(Carbon::today())) {
      $validator->errors()->add('expiry_date', 'Tanggal kedaluwarsa batch aktif harus di masa depan (setelah hari ini).');
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menggunakan fallback nilai dari `$batch` memastikan *partial PATCH* tetap tervalidasi terhadap data yang sudah ada di database.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mewajibkan seluruh field dikirim pada `PATCH` (menghapus `sometimes`). **Alasan tidak dipilih**: Merusak fleksibilitas API/form partial update dan melanggar semantik HTTP `PATCH`.

#### `BUG-13` — Koreksi `current_stock` Bisa Melebihi `initial_stock` dan Tidak Mengubah Status ke `exhausted` Saat `0`
* **Modul & Role Terdampak**: Manajemen Batch (`/batches/{batch}/edit`) — Supervisor.
* **Severity & Kategori**: `High` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: Tidak ada perbandingan `current_stock <= initial_stock` di `UpdateBatchRequest` dan `IngredientBatchController::update()` tidak menyinkronkan `status` saat stok menjadi `0`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Requests/UpdateBatchRequest.php` (baris 160–168) & `app/Http/Controllers/IngredientBatchController.php` (`update`, baris 175–183):
  ```php
  // AFTER (UpdateBatchRequest.php)
  $effectiveInitial = (float) $this->input('initial_stock', $batch->initial_stock);
  $effectiveCurrent = (float) $this->input('current_stock', $batch->current_stock);
  if ($effectiveCurrent > $effectiveInitial) {
      $validator->errors()->add('current_stock', "Sisa stok tidak boleh melebihi stok awal ({$effectiveInitial}).");
  }
  // AFTER (IngredientBatchController::update)
  if ($newStock <= 0) {
      $payload['current_stock'] = 0;
      $payload['status'] = 'exhausted';
  } elseif ($lockedBatch->status === 'exhausted') {
      $payload['status'] = 'active';
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menjaga invarian bisnis (`0 <= current_stock <= initial_stock`) dan menyinkronkan siklus hidup status batch secara otomatis.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menyediakan dropdown manual untuk mengubah `status` di form Edit Batch. **Alasan tidak dipilih**: Rawan human error (Supervisor bisa lupa mengganti status ke `exhausted` atau keliru memaksa batch `disposed` kembali `active`).

#### `BUG-14` — Mengosongkan `Kode Batch` di Edit Batch Gagal di Layer Database dengan Pesan Generik
* **Modul & Role Terdampak**: Manajemen Batch (`/batches/{batch}/edit`) — Supervisor.
* **Severity & Kategori**: `High` — Validasi Input & Integritas DB.
* **Akar Masalah (*Root Cause*)**: Rule `'batch_code'` sempat memakai `'nullable'`, sehingga string kosong yang diubah middleware `ConvertEmptyStringsToNull` menjadi `null` lolos validasi lalu ditolak kolom `NOT NULL` di MySQL (`catch (\Exception)` mengembalikan error generik).
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Requests/UpdateBatchRequest.php` (baris 37–43):
  ```php
  // BEFORE: 'batch_code' => ['sometimes', 'nullable', 'string', ...]
  // AFTER:
  'batch_code' => [
      'sometimes',
      'required',
      'string',
      'max:50',
      Rule::unique('ingredient_batches', 'batch_code')->ignore($batchId),
  ],
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menghapus `'nullable'` dan menggantinya dengan `'required'` membuat Laravel langsung membalas `422` tepat di bawah field `Kode Batch`.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mengisi ulang `batch_code` otomatis dengan `generateBatchCode()` saat dikosongkan di edit. **Alasan tidak dipilih**: Mengubah kode batch fisik yang sudah tercetak di label kemasan saat proses edit justru membingungkan pelacakan di bar.

#### `BUG-15` — Pengarsipan Batch (`DELETE /batches/{batch}`) Tetap Berjalan Saat Ada Waste `pending` dan Meninggalkan `current_stock > 0`
* **Modul & Role Terdampak**: Manajemen Batch (`DELETE /batches/{batch}`) — Supervisor.
* **Severity & Kategori**: `High` — Pelanggaran Logika Bisnis.
* **Akar Masalah (*Root Cause*)**: Duplikasi skenario `BUG-08` pada `TC-31`: `IngredientBatchController::destroy()` belum memeriksa `wasteLogs()->where('status', 'pending')->exists()` dan tidak menolkan `current_stock`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/IngredientBatchController.php` (`destroy`, baris 205–231):
  ```php
  // AFTER: Dalam DB::transaction + lockForUpdate()
  if ($lockedBatch->wasteLogs()->where('status', 'pending')->exists()) {
      return ['status' => 'has_pending_waste', 'batch_code' => $lockedBatch->batch_code];
  }
  $lockedBatch->update(['status' => 'disposed', 'current_stock' => 0]);
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menyatukan proteksi transaksi + guard `pending` waste + pengosongan stok ke `0` dalam satu jalur `destroy()` yang atomik.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Memakai *SoftDeletes* bawaan Laravel (`deleted_at`). **Alasan tidak dipilih**: Dengan kolom `status = 'disposed'`, batch tetap tampil jelas di riwayat audit dan relasi `waste_logs` tetap bisa di-query normal tanpa perlu `withTrashed()` di mana-mana.

#### `BUG-16` — Counter Tab Urgensi di `/inventory` Tidak Sinkron dengan Filter Tabel Bahan Baku
* **Modul & Role Terdampak**: Monitoring Inventaris (`/inventory`) — Supervisor, Owner.
* **Severity & Kategori**: `Medium` — UI Edge-Case Logic.
* **Akar Masalah (*Root Cause*)**: Backend menghitung counter per **semua batch**, sedangkan frontend menyaring baris tabel berdasarkan **1 batch terdekat** saja.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/IngredientBatchController.php` (`index`, baris 49–55) & `resources/js/Pages/Inventory/Index.tsx` (`filteredIngredients`, baris 189–204):
  ```php
  // AFTER (Backend: hitung bahan unik yang punya minimal 1 batch di status tsb)
  'warningCount' => $ingredients->filter(fn (Ingredient $i) => $i->batches->contains('expiry_status', 'warning'))->count(),
  ```
  ```tsx
  // AFTER (Frontend: cocokkan dengan logika yang sama)
  return ing.batches?.some((b) => getBatchUrgency(b) === activeFilter) ?? false;
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menyamakan basis perhitungan backend dan filter frontend (1:1 per bahan unik).
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mengubah tabel `/inventory` menjadi tabel datar per batch (bukan per bahan). **Alasan tidak dipilih**: Jika satu bahan punya 10 batch, tabel menjadi terlalu panjang; tampilan grup per bahan dengan *expandable batch* jauh lebih ringkas.

---

### D. Modul Master Data (Kategori & Bahan)

#### `BUG-17` — Duplikasi `slug` Kategori Memicu `500 Internal Server Error`
* **Modul & Role Terdampak**: Master Data (`/ingredients`, `POST /categories`) — Supervisor.
* **Severity & Kategori**: `Critical` — Unhandled DB Exception (`500`).
* **Akar Masalah (*Root Cause*)**: Validasi hanya mengecek `unique:categories,name`, padahal `"Kopi Uji"` dan `"Kopi Uji!"` menghasilkan `Str::slug()` yang sama (`kopi-uji`) dan menabrak constraint `UNIQUE` kolom `slug`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/CategoryController.php` (`validateCategoryPayload`, baris 76–91):
  ```php
  // AFTER
  $slug = Str::slug(trim((string) $value));
  $slugExists = Category::where('slug', $slug)
      ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
      ->exists();
  if ($slugExists) {
      $fail('Kategori dengan nama atau slug serupa sudah terdaftar.');
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Memvalidasi keunikan `slug` sebelum `INSERT` dan mengembalikan error validasi `422` yang ramah.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menambahkan angka acak/suffix otomatis di belakang slug (mis. `kopi-uji-2`). **Alasan tidak dipilih**: Dalam master data kafe, memiliki kategori `"Kopi Uji"` dan `"Kopi Uji!"` secara bersamaan hanya akan membingungkan barista dan mengacaukan grafik kategori Owner.

#### `BUG-18` — Kategori Emoji/Simbol Menghasilkan `slug` Kosong & Crash `500` pada Input Berikutnya
* **Modul & Role Terdampak**: Master Data (`/ingredients`, `POST /categories`) — Supervisor.
* **Severity & Kategori**: `High` — Validasi Input & Unhandled DB Exception (`500`).
* **Akar Masalah (*Root Cause*)**: `Str::slug('☕🔥')` dan `Str::slug('---')` keduanya menghasilkan string kosong `""`, sehingga kategori simbol kedua menabrak constraint `UNIQUE` `slug = ''`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/CategoryController.php` (`validateCategoryPayload`, baris 79–82):
  ```php
  // AFTER
  if ($slug === '') {
      $fail('Nama kategori harus mengandung minimal satu huruf atau angka yang valid.');
      return;
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menolak nama kategori yang tidak mengandung karakter alfanumerik sebelum menyentuh database.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Membuat fallback slug `kategori-{timestamp}`. **Alasan tidak dipilih**: Nama kategori yang hanya berisi simbol/emoji seperti `"---"` tidak informatif sebagai label inventaris kafe.

#### `BUG-19` — `PATCH /ingredients/{id}` Mengizinkan Perubahan `unit` Saat Stok Batch Masih Aktif
* **Modul & Role Terdampak**: Master Data (`PATCH /ingredients/{id}`) — Supervisor.
* **Severity & Kategori**: `Medium` — Pelanggaran Integritas Data.
* **Akar Masalah (*Root Cause*)**: `IngredientController::update()` tidak memeriksa apakah bahan sudah memiliki batch sebelum mengubah kolom `unit`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/IngredientController.php` (`validateIngredientPayload`, baris 118–122):
  ```php
  // AFTER
  if ($ingredient && $ingredient->batches()->exists() && trim((string) $validated['unit']) !== $ingredient->unit) {
      throw ValidationException::withMessages([
          'unit' => "Satuan bahan tidak dapat diubah karena {$ingredient->name} sudah memiliki riwayat batch.",
      ]);
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Mengunci `unit` agar satuan stok dan `cost_per_unit` seluruh batch historis tetap konsisten.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mengonversi otomatis stok dan harga semua batch lama saat `unit` diubah. **Alasan tidak dipilih**: Konversi antar unit tidak selalu linier (misal `pcs` ke `ml`), berisiko merusak data historis dan *over-engineering*.

#### `BUG-20` — `minimum_stock` Ekstrem Memicu Error `500` Database & Pesan Validasi Tersembunyi di UI
* **Modul & Role Terdampak**: Master Data (`/ingredients`) — Supervisor.
* **Severity & Kategori**: `High` — DB Overflow (`500`) & Missing UI Error.
* **Akar Masalah (*Root Cause*)**: Validasi `minimum_stock` hanya `min:0` tanpa batas `max` kolom `decimal(10,2)`, dan `Ingredients/Index.tsx` tidak memasang `<InputError>` pada field `unit`, `minimum_stock`, dan `warning_days`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/IngredientController.php` (baris 98) & `resources/js/Pages/Ingredients/Index.tsx` (baris 214, 230, 243):
  ```php
  // AFTER (IngredientController.php)
  'minimum_stock' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
  ```
  ```tsx
  // AFTER (Ingredients/Index.tsx)
  <InputError message={ingredientForm.errors.unit} className="mt-1" />
  <InputError message={ingredientForm.errors.minimum_stock} className="mt-1" />
  <InputError message={ingredientForm.errors.warning_days} className="mt-1" />
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menyelaraskan batas validasi Laravel dengan kapasitas kolom MySQL `decimal(10,2)` (`99.999.999,99`) dan memastikan pengguna melihat pesan errornya di UI.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Memperbesar kolom DB menjadi `decimal(30,2)`. **Alasan tidak dipilih**: Stok kafe tidak masuk akal mencapai kuadriliun unit; membatasi input di layer validasi jauh lebih sehat.

#### `BUG-21` — Double-Click Cepat Tombol Hapus Kategori/Bahan Memicu Modal Error `404 NOT FOUND`
* **Modul & Role Terdampak**: Master Data (`/ingredients`) — Supervisor.
* **Severity & Kategori**: `Medium` — Race Condition Frontend.
* **Akar Masalah (*Root Cause*)**: Klik ikon hapus langsung mengeksekusi `router.delete(...)` tanpa konfirmasi maupun state `disabled`, sehingga klik ke-2 mengirim `DELETE` ke ID yang sudah terhapus (`404`).
* **Kode Solusi Aktual di Repositori**:
  - `resources/js/Pages/Ingredients/Index.tsx` (`requestDelete`, `confirmDelete`, baris 39–67 & Modal baris 305–323):
  ```tsx
  // AFTER
  const [isDeleting, setIsDeleting] = useState(false);
  const deletingRef = useRef(false);
  const confirmDelete = () => {
      if (!deleteTarget || deletingRef.current || isDeleting) return;
      deletingRef.current = true;
      setIsDeleting(true);
      router.delete(route(routeName, deleteTarget.id), {
          onFinish: () => { deletingRef.current = false; setIsDeleting(false); setDeleteTarget(null); },
      });
  };
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Modal konfirmasi mencegah penghapusan tidak sengaja, sementara `deletingRef` + `isDeleting` memblokir request `DELETE` ganda.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menggunakan `window.confirm()` bawaan browser. **Alasan tidak dipilih**: `window.confirm()` memblokir thread UI, tampilannya tidak konsisten dengan tema shadcn/ui kafe, dan sulit dikustomisasi state loading-nya.

#### `BUG-22` — `PATCH /categories/{id}` Mengizinkan Emoji (`slug` Kosong) dan Crash `500` saat Slug Bentrok
* **Modul & Role Terdampak**: Master Data (`PATCH /categories/{category}`) — Supervisor.
* **Severity & Kategori**: `High` — Validasi Input & Unhandled DB Exception (`500`).
* **Akar Masalah (*Root Cause*)**: `CategoryController::update()` dulu memiliki logika validasi terpisah dari `store()` dan tidak memvalidasi kelayakan/keunikan `slug`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/CategoryController.php` (`update` memanggil `validateCategoryPayload($request, $category->id)` pada baris 48):
  ```php
  // AFTER
  $payload = $this->validateCategoryPayload($request, $category->id);
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menyatukan validasi `store()` dan `update()` ke satu helper bersama (`validateCategoryPayload`) sehingga tidak ada lagi celah perilaku yang berbeda antara buat dan edit kategori.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Membuat Form Request terpisah `StoreCategoryRequest` dan `UpdateCategoryRequest`. **Alasan tidak dipilih**: Karena hanya memiliki 1 field (`name`), helper privat `validateCategoryPayload()` di `CategoryController` lebih ringkas dan menghindari duplikasi aturan closure slug.

---

### E. Modul Dashboard, Analitik & Export

#### `BUG-23` — Export Laporan CSV Rentan *CSV Formula Injection* pada Kolom `Alasan`
* **Modul & Role Terdampak**: Analitik & Export (`GET /analytics/export`) — Owner.
* **Severity & Kategori**: `Critical` — Keamanan (CSV Formula Injection).
* **Akar Masalah (*Root Cause*)**: `DashboardController::export()` langsung menulis `$log->reason` dan nama ke `fputcsv()` tanpa sanitasi karakter pemicu formula (`=`, `+`, `-`, `@`).
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/DashboardController.php` (`sanitizeCsvCell`, baris 216–227):
  ```php
  // AFTER
  private function sanitizeCsvCell(?string $value): string
  {
      if ($value === null || $value === '') {
          return '-';
      }
      if (preg_match('/^(?:[\x00-\x20]*[=+\-@]|[\t\r])/', $value) === 1) {
          return "'" . $value;
      }
      return $value;
  }
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menambahkan awalan apostrof `'` memaksa Excel/Calc memperlakukan sel sebagai literal teks biasa, bukan rumus aktif.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menghapus karakter `=`, `+`, `-`, `@` dari teks alasan. **Alasan tidak dipilih**: Menghapus tanda `-` atau `+` akan merusak isi kalimat alasan asli (misal `"-2 botol pecah"`); memberi prefiks `'` menjaga keutuhan teks audit sekaligus aman.

#### `BUG-24` — Kartu `"Prioritas FEFO Bahan Bar"` di `/dashboard/barista` Menampilkan Batch Expired
* **Modul & Role Terdampak**: Dasbor Barista (`/dashboard/barista`) — Barista.
* **Severity & Kategori**: `Critical` — Keamanan Pangan & Logika FEFO.
* **Akar Masalah (*Root Cause*)**: `DashboardController::barista()` tidak memfilter `notExpired()` saat menyusun `healthItems`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/DashboardController.php` (`barista`, baris 21–42) & `resources/js/Pages/Barista/Dashboard.tsx`:
  ```php
  // AFTER
  $activeBatches = IngredientBatch::active()->notExpired()->fefoOrder()->with('ingredient.category')->get();
  $expiredBatches = IngredientBatch::active()->whereDate('expiry_date', '<', Carbon::today())->fefoOrder()->with('ingredient')->get();
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Memisahkan bahan layak pakai ke `healthItems` dan bahan kedaluwarsa ke blok peringatan merah `expiredBatches` agar tidak salah diseduh.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menyembunyikan batch expired sepenuhnya dari dasbor Barista. **Alasan tidak dipilih**: Jika disembunyikan total, Barista bisa lupa melaporkan bahan basi tersebut ke menu Waste; menampilkannya di blok peringatan terpisah jauh lebih informatif.

#### `BUG-25` — Overflow Layout Kartu KPI & Pemotongan Label Recharts pada Nama 150 Karakter / Nilai Triliunan
* **Modul & Role Terdampak**: Dasbor Owner & Analitik (`/dashboard/owner`, `/analytics`) — Owner.
* **Severity & Kategori**: `Medium` — UI/Layout Overflow.
* **Akar Masalah (*Root Cause*)**: Angka KPI dicetak penuh tanpa pembatas lebar dan sumbu `XAxis`/`YAxis` Recharts tidak memotong label panjang maupun menyingkat skala rupiah.
* **Kode Solusi Aktual di Repositori**:
  - `resources/js/lib/utils.ts` (`formatRupiahKpi`, `formatAxisRupiah`, `truncateChartLabel`) + `Dashboard.tsx` & `Analytics/Index.tsx`:
  ```tsx
  // AFTER
  <XAxis dataKey="category" tickFormatter={(val) => truncateChartLabel(String(val ?? ''), 14)} />
  <YAxis width={72} tickFormatter={(val) => formatAxisRupiah(Number(val ?? 0))} />
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menyingkat tampilan angka ekstrem (`M`, `T`, `Kd`) sambil menyimpan angka penuh di atribut `title` tooltip, serta memotong label panjang sumbu X agar grafik tetap proporsional.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Memutar label `XAxis` miring 45° atau memperkecil ukuran font drastis. **Alasan tidak dipilih**: Teks 150 karakter tanpa spasi tetap akan menabrak batas bawah/samping kontainer meskipun diputar 45°.

#### `BUG-26` — Data di `/dashboard/barista` Menjadi *Stale* Saat Stok Dihabiskan di Tab Lain
* **Modul & Role Terdampak**: Dasbor Barista (`/dashboard/barista`) — Barista.
* **Severity & Kategori**: `Medium` — Sinkronisasi State Antar-Tab.
* **Akar Masalah (*Root Cause*)**: `BaristaDashboard` hanya merender props statis saat pertama kali dibuka.
* **Kode Solusi Aktual di Repositori**:
  - `resources/js/Pages/Barista/Dashboard.tsx` (baris 49–78):
  ```tsx
  // AFTER
  useEffect(() => {
      const reloadDashboard = () => {
          if (document.visibilityState === 'hidden' || reloadingRef.current) return;
          reloadingRef.current = true;
          router.reload({
              only: ['healthItems', 'expiredBatches', 'todayUsages', 'stats'],
              onFinish: () => { reloadingRef.current = false; },
          });
      };
      window.addEventListener('focus', reloadDashboard);
      document.addEventListener('visibilitychange', reloadDashboard);
      const intervalId = window.setInterval(reloadDashboard, 30000);
      return () => { /* cleanup */ };
  }, []);
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menyegarkan data dasbor secara otomatis dan ringan (`only: [...]`) setiap kali tab kembali aktif atau tiap 30 detik.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menggunakan WebSocket (Laravel Reverb / Pusher). **Alasan tidak dipilih**: Menambah kompleksitas infrastruktur daemon server tambahan hanya untuk dasbor skala kafe (*over-engineering* / melanggar YAGNI).

#### `BUG-27` — Owner Dapat Mengakses `/dashboard/barista` Langsung via URL Bar (`200 OK`)
* **Modul & Role Terdampak**: Dashboard (`/dashboard/barista`) — Owner.
* **Severity & Kategori**: `Medium` — Broken Access Control.
* **Akar Masalah (*Root Cause*)**: Route `GET /dashboard/barista` dulu berada di grup `auth` saja, di luar `role:barista,supervisor`.
* **Kode Solusi Aktual di Repositori**:
  - `routes/web.php` (baris 28–30):
  ```php
  // AFTER
  Route::middleware(['role:barista,supervisor'])->group(function () {
      Route::get('/dashboard/barista', [DashboardController::class, 'barista'])->name('dashboard.barista');
      // ...
  });
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Owner yang menembak `/dashboard/barista` langsung di address bar kini otomatis ditolak dengan `403 Forbidden`.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mengarahkan ulang (*redirect*) Owner ke `/dashboard/owner` di dalam `DashboardController::barista()`. **Alasan tidak dipilih**: Mengembalikan `403 Forbidden` via `RoleMiddleware` lebih konsisten dengan seluruh proteksi RBAC lain dan langsung memberi sinyal pelanggaran otorisasi saat audit keamanan.

---

### F. Modul Autentikasi & Profil

#### `BUG-28` — `Delete Account` Memicu Error `500` Database Saat User Memiliki Riwayat `stock_usages` / `waste_logs`
* **Modul & Role Terdampak**: Profil (`/profile`, `DELETE /profile`) — Barista, Supervisor.
* **Severity & Kategori**: `Critical` — Unhandled DB Foreign Key Exception (`500`).
* **Akar Masalah (*Root Cause*)**: `ProfileController::destroy()` langsung memanggil `$user->delete()` tanpa mengecek relasi `restrictOnDelete()` pada `stock_usages` dan `waste_logs`.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Controllers/ProfileController.php` (`destroy`, baris 57–77):
  ```php
  // AFTER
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
* **Mengapa Kode Ini Menjadi Solusi**: Mengecek relasi **sebelum** logout dan `delete()`, serta menyiapkan `try ... catch (QueryException)` sebagai pengaman cadangan agar tidak pernah muncul error `500`.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Mengubah foreign key menjadi `nullOnDelete()` atau `cascadeOnDelete()`. **Alasan tidak dipilih**: `cascadeOnDelete()` menghapus jejak audit keuangan, sedangkan `nullOnDelete()` menghilangkan identitas staf yang bertanggung jawab atas transaksi.

#### `BUG-29` — Halaman Registrasi Publik (`/register`) Terbuka Bebas untuk Pengguna Luar
* **Modul & Role Terdampak**: Autentikasi (`/register`) — Guest / Tamu.
* **Severity & Kategori**: `Critical` — Broken Access Control.
* **Akar Masalah (*Root Cause*)**: Rute publik `GET /register` dan `POST /register` bawaan Laravel Breeze masih aktif di `routes/auth.php`.
* **Kode Solusi Aktual di Repositori**:
  - `routes/auth.php` (baris 13–30):
  ```php
  // BEFORE: Route::get('register', ...) & Route::post('register', ...) aktif di middleware('guest')
  // AFTER: Kedua rute registrasi dihapus dari routes/auth.php; hanya login & reset password yang tersedia.
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Menutup total celah pembuatan akun `barista` mandiri oleh pihak luar (`404 Not Found` saat `/register` diakses).
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menambahkan fitur "Kelola Akun Staf" khusus Supervisor/Owner dengan `RegisteredUserController` yang dipindah ke `role:supervisor,owner`. **Alasan tidak dipilih**: Sesuai ruang lingkup `PRD.md`, manajemen akun staf cukup melalui seeder awal agar tidak menambah modul baru di luar scope UAS (*YAGNI*).

#### `BUG-30` — Tombol Back Browser Setelah `Logout` Masih Menampilkan Halaman Ter-Cache (`BFCache`)
* **Modul & Role Terdampak**: Autentikasi & Session Cache — Semua Role.
* **Severity & Kategori**: `High` — Session Exposure via Browser BFCache.
* **Akar Masalah (*Root Cause*)**: Rute `auth` tidak mengirimkan header HTTP `Cache-Control: no-store`, sehingga browser menyimpan halaman privat di *Back-Forward Cache*.
* **Kode Solusi Aktual di Repositori**:
  - `app/Http/Middleware/PreventBackHistory.php` (`handle`) + `bootstrap/app.php` (`'nocache'`) + `routes/web.php` (`middleware(['auth', 'nocache'])`):
  ```php
  // AFTER (PreventBackHistory.php)
  $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
  $response->headers->set('Pragma', 'no-cache');
  $response->headers->set('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
  ```
* **Mengapa Kode Ini Menjadi Solusi**: Header `no-store` memerintahkan browser agar **tidak menyimpan** halaman ke dalam BFCache maupun cache disk, dan `Inertia::encryptHistory()` mengamankan riwayat SPA di *secure context*.
* **Alternatif Solusi & Alasan Tidak Dipilih**:
  - Menambahkan meta tag HTML `<meta http-equiv="Cache-Control" content="no-store">`. **Alasan tidak dipilih**: Browser modern mengabaikan meta tag untuk *Back-Forward Cache (BFCache)*; hanya HTTP response header `Cache-Control: no-store` yang efektif mematikannya.

---

## 3. Ringkasan Taktis & Bank Pertanyaan Penguji UAS tentang Bug/Keamanan

1. **"Kenapa memakai *Pessimistic Locking* (`lockForUpdate()`) daripada *Optimistic Locking* (kolom `version`) untuk stok?"**
   * *Kerangka Jawaban*: Pada jam sibuk kafe, transaksi potong stok dan approval waste membutuhkan kepastian instan agar saldo tidak pernah negatif. `lockForUpdate()` di dalam `DB::transaction` langsung mengunci baris batch di level MySQL tanpa perlu menambah kolom `version` tambahan atau menulis logika *retry loop* di aplikasi.
2. **"Kenapa kalian memilih status `disposed` pada `ingredient_batches` daripada `SoftDeletes` (`deleted_at`) bawaan Laravel?"**
   * *Kerangka Jawaban*: `SoftDeletes` menyembunyikan baris secara global dari query Eloquent sehingga mudah terlewat saat membuat laporan audit Owner atau detail riwayat waste. Status `enum('active', 'exhausted', 'expired', 'disposed')` jauh lebih eksplisit menyatakan **alasan** kenapa batch berhenti beroperasi.
3. **"Mengapa sanitasi CSV (`sanitizeCsvCell`) lebih dipilih daripada mengganti format export ke Excel (`.xlsx`)?"**
   * *Kerangka Jawaban*: Export CSV via `streamDownload()` + `fputcsv()` tidak membutuhkan library eksternal tambahan (seperti PhpSpreadsheet/Laravel Excel), sangat ringan di RAM, dan cukup diamankan dengan satu fungsi `sanitizeCsvCell()` untuk memblokir *CSV Formula Injection*.
4. **"Kenapa validasi `UpdateBatchRequest` tidak cukup hanya mengandalkan `after:received_date` standar Laravel?"**
   * *Kerangka Jawaban*: Karena pada request `PATCH` parsial, pengirim bisa saja hanya mengirim `received_date` tanpa `expiry_date`. Aturan `after:received_date` standar akan gagal bekerja jika salah satu field tidak ada di payload, sehingga diperlukan `after()` yang membaca nilai fallback dari record `$batch` di database.
5. **"Kenapa `PreventBackHistory` memakai HTTP Header `Cache-Control: no-store` dan bukan `<meta>` tag HTML?"**
   * *Kerangka Jawaban*: Browser modern hanya menghormati HTTP response header `Cache-Control: no-store` untuk menonaktifkan *Back-Forward Cache (BFCache)*. Meta tag HTML di dalam `<head>` sering diabaikan saat pengguna menekan tombol Back.
6. **"Apa perbedaan efek antara error `422` dan `500` yang sering muncul di temuan QA (`BUG-14`, `BUG-17`, `BUG-20`, `BUG-28`)?"**
   * *Kerangka Jawaban*: Error `500` berarti aplikasi *crash* karena exception database tidak tertangani (misal `NOT NULL`, `UNIQUE`, `Out of range`, atau `Foreign Key` violation), yang merusak UX dan berpotensi membocorkan detail skema DB. Error `422 Unprocessable Entity` berarti sistem berhasil menangkap input tidak valid secara terkendali dan menampilkan pesan perbaikan yang ramah di bawah field form.
7. **"Jika frontend React sudah menonaktifkan tombol (`disabled={processing}`), kenapa backend tetap wajib pakai `DB::transaction` + `lockForUpdate()`?"**
   * *Kerangka Jawaban*: `disabled` di React hanya melindungi dari klik ganda pada satu browser yang sama. Jika dua pengguna berbeda (2 tab / 2 tablet) menekan tombol di milidetik yang sama—atau penyerang mengirim request paralel lewat skrip—hanya `DB::transaction` + `lockForUpdate()` di backend yang mampu menjaga integritas data.
8. **"Bagaimana kalian memastikan Owner tidak bisa mengintip dasbor Barista dan Barista tidak bisa membuka Approval Center?"**
   * *Kerangka Jawaban*: Dengan menerapkan `RoleMiddleware` (`role:...`) secara ketat pada seluruh route `GET` maupun `POST`/`PATCH`/`DELETE` di `routes/web.php`, bukan hanya menyembunyikan tautan menu di sidebar `AuthenticatedLayout.tsx`.
