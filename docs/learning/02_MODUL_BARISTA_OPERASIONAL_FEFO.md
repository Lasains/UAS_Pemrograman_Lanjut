# Modul 02: Role Barista — Operasional Bar, FEFO & Lapor Waste

> **Cakupan Modul**: Seluruh fitur operasional harian **Role Barista** (juga dapat diakses oleh Supervisor pada grup route `role:barista,supervisor` di `routes/web.php`).  
> **Prasyarat**: Sudah memahami [`01_MODUL_FONDASI_ARSITEKTUR_RBAC.md`](./01_MODUL_FONDASI_ARSITEKTUR_RBAC.md).

---

## 1. Analogi Kafe — "Shift Pagi Barista di Coffee Bar"

Bayangkan kamu adalah seorang **Barista** yang baru membuka *coffee bar* di pagi hari:
1. **Mengecek Prioritas Chiller (`Dasbor Barista`)**: Begitu login, kamu melihat papan prioritas: susu merek A tinggal 2 hari lagi kedaluwarsa (merah 🔴), sirup vanila tinggal 5 hari (kuning 🟡), dan jika ada susu yang sudah lewat tanggal kedaluwarsa, papan itu memisahkannya ke blok peringatan merah agar tidak ikut diseduh.
2. **Menerima Kiriman Supplier (`Penerimaan Batch`)**: Saat mobil supplier datang membawa 10 botol susu baru, kamu mencatat tanggal terima, tanggal kedaluwarsa, jumlah stok, dan harga beli per unitnya sebagai **batch baru** dengan kode unik.
3. **Mengambil Susu Sesuai FEFO (`Catat Pemakaian FEFO`)**: Saat jam sibuk, sistem otomatis menyorot botol mana yang kedaluwarsanya paling dekat (`[★ REKOMENDASI FEFO]`). Jika terpaksa membuka botol lain yang lebih baru (misal botol lama sudah terlanjur dibawa ke meja sebelah), sistem memunculkan pop-up **Smart Warning** dan mewajibkanmu menulis alasannya.
4. **Melapor Susu Menggumpal (`Lapor Bahan Rusak`)**: Jika kamu menemukan 1 botol susu sudah bau asam meski belum tanggal kedaluwarsa, kamu **tidak boleh membuang datanya diam-diam**. Kamu mengirim laporan kerusakan (`pending`) agar Supervisor memverifikasi fisik dan menyetujui penghapusan stoknya.

---

## 2. Peta Keterkaitan Fitur Role Barista (`Frontend ↔ Backend ↔ Database`)

| Fitur Utama | Route (`routes/web.php`) | React Page (`resources/js/Pages/`) | Controller & Form Request | Model & Tabel DB |
| :--- | :--- | :--- | :--- | :--- |
| **Dasbor Operasional Bar** | `GET /dashboard/barista` | `Barista/Dashboard.tsx` | `DashboardController::barista()` | `IngredientBatch`, `StockUsage` (`ingredient_batches`, `stock_usages`) |
| **Penerimaan Batch (Restock)** | `GET /batches/create`, `POST /batches` | `Batches/Create.tsx` | `IngredientBatchController::create()`, `store()`, `StoreBatchRequest` | `Ingredient`, `IngredientBatch` (`ingredients`, `ingredient_batches`) |
| **Catat Pemakaian (FEFO)** | `GET /stock-usages`, `POST /stock-usages` | `Usage/Index.tsx` | `StockUsageController::index()`, `store()` | `Ingredient`, `IngredientBatch`, `StockUsage` (`ingredient_batches`, `stock_usages`) |
| **Lapor Bahan Rusak (Waste)** | `GET /waste-logs/create`, `POST /waste-logs` | `Waste/Create.tsx` | `WasteLogController::create()`, `store()` | `IngredientBatch`, `WasteLog` (`ingredient_batches`, `waste_logs`) |

---

## 3. Diagram Alur Bisnis (`mermaid`)

### A. Sequence Diagram: Pemakaian Bahan Semi-Otomatis FEFO + Smart Warning Deviasi

```mermaid
sequenceDiagram
    actor Barista
    participant UI as "Usage/Index.tsx (React)"
    participant Ctrl as "StockUsageController::store()"
    participant DB as "MySQL (DB::transaction)"

    Barista->>UI: Pilih bahan baku
    UI->>UI: Auto-select batch teratas (topFefoBatch)
    alt Barista patuh rekomendasi FEFO
        Barista->>UI: Isi quantity_used & klik Simpan
        UI->>Ctrl: POST /stock-usages
    else Barista pilih batch lain (deviasi FEFO)
        Barista->>UI: Klik kartu batch non-FEFO
        UI-->>Barista: Tampilkan Modal Peringatan Deviasi
        Barista->>UI: Isi deviation_reason & klik Konfirmasi
        UI->>Ctrl: POST /stock-usages (dengan deviation_reason)
    end
    Ctrl->>DB: lockForUpdate() pada batch terpilih
    Ctrl->>Ctrl: Cek expiry_date >= today, stok cukup, & usage_date >= received_date
    Ctrl->>Ctrl: Bandingkan batch_id vs topFefoBatch->id
    Ctrl->>DB: Potong current_stock (set exhausted jika 0) & INSERT stock_usages
    DB-->>Ctrl: Commit transaksi
    Ctrl-->>UI: Redirect + flash success + props batches terbaru
    UI->>UI: useEffect sinkronkan ingredient_batch_id jika batch lama habis
```

### B. Flowchart: Pengecekan Kelayakan Batch di Backend

```mermaid
flowchart TD
    A["Request Pemakaian Masuk ke StockUsageController::store()"] --> B["Kunci Baris Batch: lockForUpdate()"]
    B --> C{"Apakah expiry_date < hari ini?"}
    C -->|"Ya (Expired)"| D["Tolak 422: Arahkan ke Lapor Bahan Rusak"]
    C -->|"Tidak"| E{"Apakah status == active DAN current_stock >= quantity_used?"}
    E -->|"Tidak"| F["Tolak 422: Stok tidak mencukupi"]
    E -->|"Ya"| G{"Apakah usage_date >= received_date?"}
    G -->|"Tidak"| H["Tolak 422: Tanggal pemakaian mendahului tanggal terima"]
    G -->|"Ya"| I{"Apakah batch_id == topFefoBatch.id?"}
    I -->|"Ya"| J["is_fefo_compliant = true"]
    I -->|"Tidak"| K{"deviation_reason terisi?"}
    K -->|"Kosong"| L["Tolak 422: Alasan deviasi wajib diisi"]
    K -->|"Terisi"| M["is_fefo_compliant = false"]
    J --> N["Potong current_stock & Simpan StockUsage"]
    M --> N
```

---

## 4. Bedah Kode Per Fungsi & Komponen

### Bagian Backend (Laravel)

#### Fungsi: `DashboardController::barista()`
* **Lokasi**: `app/Http/Controllers/DashboardController.php`
* **Tujuan**: Menyiapkan ringkasan operasional harian bagi Barista: daftar prioritas bahan yang masih layak pakai, daftar terpisah untuk batch yang sudah kedaluwarsa, serta 10 transaksi pemakaian hari ini.
* **Input / Parameter**: Tidak ada parameter route; membaca tanggal hari ini via `Carbon::today()`.
* **Alur Logika Bisnis**:
  1. Mengambil `$activeBatches` menggunakan `IngredientBatch::active()->notExpired()->fefoOrder()->with('ingredient.category')->get()`.
  2. Mengambil `$expiredBatches` secara terpisah (`status = 'active'` tetapi `expiry_date < Carbon::today()`) agar bahan basi **tidak tercampur** ke daftar prioritas pakai.
  3. Mengelompokkan `$activeBatches` per `ingredient_id` menjadi `$healthItems`, menjumlahkan `total_stock`, lalu mengambil batch paling atas (`$batches->first()`) sebagai `priorityBatch` dan mengurutkannya berdasarkan `days_until` terdekat.
  4. Mengambil 10 pemakaian terbaru hari ini (`$todayUsages`) dan menghitung metrik ringkas (`$stats`).
* **Output / Return Value**: `Inertia::render('Barista/Dashboard', [...])` dengan props `healthItems`, `expiredBatches`, `todayUsages`, dan `stats`.
* **Cuplikan Kode (`app/Http/Controllers/DashboardController.php`)**:
  ```php
  $activeBatches = IngredientBatch::active()
      ->notExpired()
      ->fefoOrder()
      ->with('ingredient.category')
      ->get();

  $expiredBatches = IngredientBatch::active()
      ->whereDate('expiry_date', '<', Carbon::today())
      ->fefoOrder()
      ->with('ingredient')
      ->get();
  ```
* **Kaitan dengan Bagian Lain**: Data dirender oleh `Barista/Dashboard.tsx` dan di-refresh berkala via `router.reload`.

---

#### Fungsi: `IngredientBatch::scopeActive()` & `IngredientBatch::scopeFefoOrder()`
* **Lokasi**: `app/Models/IngredientBatch.php`
* **Tujuan**: Menstandarkan filter batch yang masih aktif/ada stoknya (`scopeActive`) dan pengurutan FEFO (`scopeFefoOrder`) di seluruh aplikasi tanpa duplikasi query.
* **Input / Parameter**: Objek `Builder $query` dari Eloquent.
* **Alur Logika Bisnis**:
  1. `scopeActive()` memfilter `where('status', 'active')->where('current_stock', '>', 0)`.
  2. `scopeNotExpired()` melengkapi dengan `whereDate('expiry_date', '>=', Carbon::today())`.
  3. `scopeFefoOrder()` mengurutkan `orderBy('expiry_date', 'asc')` sehingga tanggal kedaluwarsa terdekat selalu di urutan paling atas.
* **Output / Return Value**: `Builder` Eloquent yang bisa dirangkai (*chaining*).
* **Cuplikan Kode (`app/Models/IngredientBatch.php`)**:
  ```php
  public function scopeActive(Builder $query): Builder
  {
      return $query->where('status', 'active')->where('current_stock', '>', 0);
  }
  public function scopeNotExpired(Builder $query): Builder
  {
      return $query->whereDate('expiry_date', '>=', Carbon::today());
  }
  public function scopeFefoOrder(Builder $query): Builder
  {
      return $query->orderBy('expiry_date', 'asc');
  }
  ```
* **Kaitan dengan Bagian Lain**: Dipakai bersama oleh `DashboardController::barista()`, `StockUsageController::index()`, `StockUsageController::store()`, dan `WasteLogController::create()`.

---

#### Fungsi: `IngredientBatchController::store(StoreBatchRequest $request)`
* **Lokasi**: `app/Http/Controllers/IngredientBatchController.php` (validasi di `app/Http/Requests/StoreBatchRequest.php`).
* **Tujuan**: Menyimpan batch bahan baku baru yang diterima dari supplier dengan kode batch unik dan saldo awal yang konsisten.
* **Input / Parameter**: `StoreBatchRequest $request` berisi `ingredient_id`, `batch_code` (opsional), `initial_stock`, `cost_per_unit`, `received_date`, `expiry_date`, `notes`.
* **Alur Logika Bisnis**:
  1. Validasi di `StoreBatchRequest`: memastikan `received_date <= today`, `expiry_date > received_date`, dan `expiry_date > today`.
  2. Jika `batch_code` diisi, diubah ke huruf besar (`strtoupper(trim(...))`); jika kosong, memanggil `$this->generateBatchCode()`.
  3. Membungkus `IngredientBatch::create([...])` dalam `DB::transaction(...)` dengan `current_stock` disamakan dengan `initial_stock` dan `status = 'active'`.
  4. Menangkap `UniqueConstraintViolationException` jika terjadi tabrakan kode batch konkuren dan mengembalikan pesan error ramah.
* **Output / Return Value**: Redirect ke `dashboard.barista` (untuk Barista) atau `inventory.index` (untuk Supervisor) dengan flash `success`.
* **Cuplikan Kode (`app/Http/Controllers/IngredientBatchController.php`)**:
  ```php
  DB::transaction(function () use ($request, $batchCode) {
      IngredientBatch::create([
          'ingredient_id' => $request->integer('ingredient_id'),
          'batch_code'    => $batchCode,
          'initial_stock' => $request->input('initial_stock'),
          'current_stock' => $request->input('initial_stock'),
          'received_date' => $request->input('received_date'),
          'expiry_date'   => $request->input('expiry_date'),
          'cost_per_unit' => $request->input('cost_per_unit'),
          'status'        => 'active',
      ]);
  });
  ```
* **Kaitan dengan Bagian Lain**: Menghubungkan form `Batches/Create.tsx` ke tabel `ingredient_batches`.

---

#### Fungsi: `StockUsageController::index()`
* **Lokasi**: `app/Http/Controllers/StockUsageController.php`
* **Tujuan**: Memuat daftar bahan beserta batch aktif yang layak pakai (`notExpired`) dalam urutan FEFO serta menandai batch teratas sebagai rekomendasi utama.
* **Input / Parameter**: Tidak ada.
* **Alur Logika Bisnis**:
  1. Mengambil seluruh `Ingredient` dengan eager-load `batches` yang sudah difilter `active()->notExpired()->fefoOrder()`.
  2. Untuk setiap batch per bahan, menambahkan atribut `is_fefo_recommended = ($index === 0)` serta accessor `expiry_status`, `urgency_status`, dan `days_until_expiry`.
  3. Menghitung `$expiredBatchesCount` (jumlah batch `active` yang sudah lewat hari ini) untuk menampilkan banner peringatan di UI agar segera dilaporkan ke menu Waste.
* **Output / Return Value**: `Inertia::render('Usage/Index', ['ingredients', 'recentUsages', 'expiredBatchesCount'])`.
* **Cuplikan Kode (`app/Http/Controllers/StockUsageController.php`)**:
  ```php
  $ingredients = Ingredient::with('category')
      ->with(['batches' => fn ($query) => $query->active()->notExpired()->fefoOrder()])
      ->orderBy('name')
      ->get()
      ->map(function (Ingredient $ingredient) {
          $batches = $ingredient->batches->values()->map(function (IngredientBatch $batch, int $index) {
              $batch->append(['expiry_status', 'urgency_status', 'days_until_expiry']);
              $batch->setAttribute('is_fefo_recommended', $index === 0);
              return $batch;
          });
          $ingredient->setRelation('batches', $batches);
          return $ingredient;
      });
  ```
* **Kaitan dengan Bagian Lain**: Mengirimkan data awal ke `Usage/Index.tsx`.

---

#### Fungsi: `StockUsageController::store(Request $request)`
* **Lokasi**: `app/Http/Controllers/StockUsageController.php`
* **Tujuan**: Mencatat pemakaian bahan oleh Barista, memotong stok batch secara atomik, dan mendeteksi kepatuhan atau deviasi FEFO.
* **Input / Parameter**: `$request` berisi `ingredient_batch_id`, `quantity_used`, `usage_date` (opsional), `deviation_reason` (opsional/wajib saat deviasi), `notes`.
* **Alur Logika Bisnis**:
  1. Validasi awal input (`usage_date` maksimal hari ini `before_or_equal:today`, `quantity_used >= 0.01`).
  2. Membuka `DB::transaction` dan mengunci baris batch dengan `IngredientBatch::lockForUpdate()->findOrFail(...)`.
  3. Menolak (`422`) jika batch sudah kedaluwarsa (`expiry_date < Carbon::today()`), jika status bukan `'active'` atau `current_stock < quantity_used`, atau jika `usage_date < received_date`.
  4. Menentukan `$topFefoBatch` terkini di server untuk bahan tersebut, lalu mengecek `$isFefoCompliant = $topFefoBatch && $topFefoBatch->id === $batch->id`.
  5. Jika tidak patuh FEFO dan `deviation_reason` kosong, melempar `ValidationException`.
  6. Mengurangi `current_stock` (jika `<= 0`, mengubah `status = 'exhausted'`), menyimpan batch, lalu membuat record `StockUsage`.
* **Output / Return Value**: Redirect ke `stock-usages.index` dengan flash `success` sesuai kepatuhan FEFO.
* **Cuplikan Kode (`app/Http/Controllers/StockUsageController.php`)**:
  ```php
  $usage = DB::transaction(function () use ($request, $validated) {
      $batch = IngredientBatch::lockForUpdate()->findOrFail($validated['ingredient_batch_id']);
      $topFefoBatch = IngredientBatch::where('ingredient_id', $batch->ingredient_id)
          ->active()->notExpired()->fefoOrder()->first();
      $isFefoCompliant = $topFefoBatch && $topFefoBatch->id === $batch->id;

      $newStock = max(0, (float) $batch->current_stock - (float) $validated['quantity_used']);
      $batch->current_stock = $newStock;
      if ($newStock <= 0) $batch->status = 'exhausted';
      $batch->save();

      return StockUsage::create([/* ... */ 'is_fefo_compliant' => $isFefoCompliant]);
  });
  ```
* **Kaitan dengan Bagian Lain**: Berinteraksi dengan `Usage/Index.tsx` dan memodifikasi tabel `ingredient_batches` + `stock_usages`.

---

#### Fungsi: `WasteLogController::store(Request $request)`
* **Lokasi**: `app/Http/Controllers/WasteLogController.php`
* **Tujuan**: Menyimpan pengajuan laporan bahan rusak berstatus `pending` dari Barista tanpa memotong stok sebelum disetujui Supervisor.
* **Input / Parameter**: `$request` berisi `ingredient_batch_id`, `waste_quantity`, `reason`.
* **Alur Logika Bisnis**:
  1. Memvalidasi input (`waste_quantity >= 0.01`, `reason` wajib).
  2. Membuka `DB::transaction` dan mengunci batch dengan `lockForUpdate()`.
  3. Memastikan batch masih `active` dan `waste_quantity <= current_stock`.
  4. Mengecek apakah sudah ada `WasteLog` berstatus `'pending'` pada batch tersebut; jika ada, menolak (`422`) agar tidak terjadi laporan ganda bertumpuk.
  5. Membuat `WasteLog` baru (`status = 'pending'`, `reported_by = $request->user()->id`) dan menghitung estimasi `financial_loss = waste_quantity * cost_per_unit` di server.
* **Output / Return Value**: Redirect ke `waste-logs.create` dengan pesan sukses menunggu persetujuan Supervisor.
* **Cuplikan Kode (`app/Http/Controllers/WasteLogController.php`)**:
  ```php
  DB::transaction(function () use ($request, $validated) {
      $batch = IngredientBatch::lockForUpdate()->findOrFail($validated['ingredient_batch_id']);
      if (WasteLog::where('ingredient_batch_id', $batch->id)->where('status', 'pending')->exists()) {
          throw ValidationException::withMessages(['ingredient_batch_id' => '...']);
      }
      $wasteLog = new WasteLog([/* ... 'status' => 'pending' */]);
      $wasteLog->financial_loss = (float) $validated['waste_quantity'] * (float) $batch->cost_per_unit;
      $wasteLog->save();
  });
  ```
* **Kaitan dengan Bagian Lain**: Menerima data dari `Waste/Create.tsx` dan nantinya diproses oleh Supervisor di `Waste/Index.tsx`.

---

### Bagian Frontend (React + TypeScript)

#### Komponen: `BaristaDashboard` (`resources/js/Pages/Barista/Dashboard.tsx`)
* **Tujuan**: Menampilkan ringkasan status stok bar, kartu prioritas FEFO, blok peringatan batch expired, dan menjaga data tetap segar tanpa *refresh* manual.
* **Input / Parameter**: Props `healthItems`, `expiredBatches`, `todayUsages`, `stats`.
* **Alur Logika Bisnis**:
  1. Menggunakan `useEffect` dengan `reloadingRef` untuk menjalankan `router.reload({ only: ['healthItems', 'expiredBatches', 'todayUsages', 'stats'] })` saat jendela browser mendapat `focus`, tab kembali `visible` (`visibilitychange`), atau setiap interval `30000` ms (30 detik).
  2. `reloadingRef` mencegah request reload bertumpuk jika reload sebelumnya belum selesai.
* **Output / Return Value**: Tampilan dasbor responsif dengan tombol pintas ke `/stock-usages`, `/batches/create`, dan `/waste-logs/create`.
* **Cuplikan Kode Tampilan (`Barista/Dashboard.tsx`)**:
  ```tsx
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
      document.addEventListener('visibilitychange', handleVisibilityChange);
      const intervalId = window.setInterval(reloadDashboard, 30000);
      return () => { /* cleanup listener & interval */ };
  }, []);
  ```
* **Kaitan dengan Bagian Lain**: Terhubung langsung ke `DashboardController::barista()`.

---

#### Komponen: `UsageIndex` (`resources/js/Pages/Usage/Index.tsx`)
* **Tujuan**: Menyediakan form interaktif pencatatan pemakaian bahan berbasis FEFO lengkap dengan modal peringatan deviasi.
* **Input / Parameter**: Props `ingredients`, `recentUsages`, `expiredBatchesCount`.
* **Alur Logika Bisnis**:
  1. Menyaring bahan yang memiliki batch aktif (`ingredientsWithStock`) dan otomatis mengambil `topFefoBatch = batches[0]` sebagai pilihan default.
  2. Menggunakan `useEffect` untuk menyinkronkan ulang `data.ingredient_batch_id` ke `topFefoBatch.id` jika batch yang sebelumnya dipilih sudah habis/hilang dari props terbaru setelah submit sukses.
  3. Saat Barista memilih batch non-FEFO (`handleBatchSelect`), memunculkan modal konfirmasi deviasi (`setShowDeviationModal(true)`).
  4. Pada `confirmDeviationAndSubmit()`, tombol dikunci dengan `processing`, dan modal baru ditutup di dalam callback `onSuccess` agar jika validasi backend gagal, pesan error tetap terlihat di modal.
* **Output / Return Value**: Halaman form FEFO + daftar riwayat pemakaian terbaru + banner peringatan jika `expiredBatchesCount > 0`.
* **Cuplikan Kode Tampilan (`Usage/Index.tsx`)**:
  ```tsx
  const { data, setData, post, processing, errors, reset } = useForm({
      ingredient_batch_id: topFefoBatch ? String(topFefoBatch.id) : '',
      quantity_used: '',
      deviation_reason: '',
      notes: '',
  });

  const handleBatchSelect = (batch: IngredientBatch) => {
      const deviating = Boolean(topFefoBatch && batch.id !== topFefoBatch.id);
      setData({
          ...data,
          ingredient_batch_id: String(batch.id),
          deviation_reason: deviating ? data.deviation_reason : '',
      });
      if (deviating) setShowDeviationModal(true);
  };
  ```
* **Kaitan dengan Bagian Lain**: Mengirim `POST` ke `StockUsageController::store()`.

---

#### Komponen: `WasteCreate` (`resources/js/Pages/Waste/Create.tsx`)
* **Tujuan**: Memungkinkan Barista memilih batch aktif, melihat estimasi kerugian rupiah secara *real-time* (`estimatedLoss`), dan mengirim laporan kerusakan ke Supervisor.
* **Input / Parameter**: Props `batches` dan `recentReports`.
* **Alur Logika Bisnis**:
  1. Menginisialisasi `useForm` dengan batch pertama dan menghitung `estimatedLoss = Number(data.waste_quantity || 0) * Number(selectedBatch?.cost_per_unit || 0)`.
  2. Saat disubmit, memanggil `post(route('waste-logs.store'))` dan mereset `waste_quantity` serta `reason` saat `onSuccess`.
* **Output / Return Value**: Form pelaporan waste + tabel riwayat laporan milik Barista sendiri.
* **Cuplikan Kode Tampilan (`Waste/Create.tsx`)**:
  ```tsx
  const estimatedLoss =
      Number(data.waste_quantity || 0) * Number(selectedBatch?.cost_per_unit || 0);

  const submit: FormEventHandler = (e) => {
      e.preventDefault();
      post(route('waste-logs.store'), {
          onSuccess: () => reset('waste_quantity', 'reason'),
      });
  };
  ```
* **Kaitan dengan Bagian Lain**: Mengirim `POST` ke `WasteLogController::store()`.

---

## 5. Pelajaran dari Bug QA pada Role Barista (*Before vs After*)

| ID Bug | Masalah Sebelumnya (*Before*) | Perbaikan Aktual di Kode (*After*) |
| :--- | :--- | :--- |
| **`BUG-01`** | `scopeActive()` tidak mengecek `expiry_date`, sehingga batch yang sudah basi muncul di urutan #1 `[★ REKOMENDASI FEFO]` dan bisa dipakai. | Ditambahkan `scopeNotExpired()` (`whereDate('expiry_date', '>=', Carbon::today())`) di `IngredientBatch.php` serta blokir eksplisit `422` di `StockUsageController::store()`. |
| **`BUG-02`** | Setelah batch #1 habis (`exhausted`), `data.ingredient_batch_id` di `Usage/Index.tsx` masih menyimpan ID batch lama yang sudah habis. | Ditambahkan `useEffect` di `Usage/Index.tsx` yang mengecek `batches.some(...)`; jika tidak ada, otomatis memperbarui `ingredient_batch_id` ke `topFefoBatch.id`. |
| **`BUG-03`** | Input `usage_date` menerima tanggal tahun `2099` atau `1900` karena hanya divalidasi `['nullable', 'date']`. | `StockUsageController::store()` menambahkan aturan `'before_or_equal:today'` dan validasi `$usageDate->lt($batch->received_date)`. |
| **`BUG-04`** | Double-click `"Konfirmasi & Simpan"` pada modal deviasi tidak diblokir dan modal langsung ditutup sebelum server merespons. | `confirmDeviationAndSubmit()` mengecek `if (processing \|\| !data.deviation_reason.trim()) return;` dan menutup modal hanya di `onSuccess`. |
| **`BUG-06` & `BUG-10`** | Submit laporan waste dari 2 tab bersamaan membuat 2 laporan `pending` kembar melebihi sisa stok. | `WasteLogController::store()` dibungkus `DB::transaction` + `lockForUpdate()` serta mengecek `WasteLog::where(...)->where('status', 'pending')->exists()`. |
| **`BUG-24`** | Kartu `"Prioritas FEFO Bahan Bar"` di `/dashboard/barista` ikut menampilkan batch expired. | `DashboardController::barista()` memisahkan `->notExpired()` untuk `healthItems` dan melempar batch expired ke prop terpisah `expiredBatches`. |
| **`BUG-26`** | Data di `/dashboard/barista` menjadi *stale* saat stok dihabiskan di tab lain. | `Barista/Dashboard.tsx` menambahkan `useEffect` yang memanggil `router.reload` saat event `focus`, `visibilitychange`, dan interval 30 detik. |

---

## 6. Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS

1. **Pertanyaan Penguji**: *"Apa perbedaan mendasar antara FIFO dan FEFO, dan bagaimana implementasi FEFO di kode kalian?"*
   * **Kunci Jawaban**: **FIFO** (*First In, First Out*) mengutamakan barang yang **datang lebih dulu** (`received_date`), sedangkan **FEFO** (*First Expired, First Out*) mengutamakan barang yang **kedaluwarsanya paling dekat** (`expiry_date`). Di BeanFlow, FEFO diimplementasikan pada `IngredientBatch::scopeFefoOrder()` dengan `orderBy('expiry_date', 'asc')`, dikombinasikan dengan `scopeActive()` dan `scopeNotExpired()`, serta didukung indeks komposit `idx_fefo_query` di database.

2. **Pertanyaan Penguji**: *"Mengapa pada `StockUsageController::store()` kalian menggunakan `DB::transaction` dan `lockForUpdate()`? Apa yang terjadi jika tidak memakainya?"*
   * **Kunci Jawaban**: Tanpa `DB::transaction` dan `lockForUpdate()` (*pessimistic locking*), jika dua Barista di dua tablet mencatat pemakaian sisa stok terakhir (`1` botol) pada detik yang sama (*race condition*), keduanya bisa sama-sama lolos pengecekan stok `>= 1` dan memotong stok menjadi minus atau ganda. Dengan `lockForUpdate()`, baris batch dikunci oleh transaksi pertama hingga selesai commit, sehingga transaksi kedua membaca sisa stok terbaru (`0`) dan ditolak dengan aman.

3. **Pertanyaan Penguji**: *"Kenapa validasi `is_fefo_compliant` dan pemotongan stok tetap dihitung ulang di `StockUsageController::store()` padahal di `Usage/Index.tsx` sudah ada modal deviasi?"*
   * **Kunci Jawaban**: Karena validasi frontend (*client-side*) bisa dilewati lewat Inspect Element, Console, atau Postman. Server tidak pernah mempercayai status FEFO dari client; backend selalu mengambil ulang `$topFefoBatch` terkini dari database di dalam transaksi lalu membandingkannya dengan batch yang dikirim.

4. **Pertanyaan Penguji**: *"Jika ada batch susu yang tanggal kedaluwarsanya sudah lewat kemarin, apakah Barista masih bisa memakainya lewat form FEFO?"*
   * **Kunci Jawaban**: Tidak bisa. Secara tampilan, `StockUsageController::index()` menyaringnya dengan `scopeNotExpired()` dan menampilkan banner peringatan `expiredBatchesCount`. Secara keamanan backend, `StockUsageController::store()` menolak request dengan error `422` dan mengarahkan Barista ke menu **Lapor Bahan Rusak** (`/waste-logs/create`).

5. **Pertanyaan Penguji**: *"Bagaimana cara sistem mencegah laporan bahan rusak menumpuk untuk batch yang sama jika Barista mengklik dua kali atau melapor dari dua tab?"*
   * **Kunci Jawaban**: Di `WasteLogController::store()`, proses dibungkus `DB::transaction` dengan `lockForUpdate()` pada batch terkait, lalu sistem memeriksa `WasteLog::where('ingredient_batch_id', $batch->id)->where('status', 'pending')->exists()`. Jika sudah ada laporan `pending`, request kedua ditolak dengan `ValidationException` (`422`).

6. **Pertanyaan Penguji**: *"Bagaimana cara `Barista/Dashboard.tsx` menjaga agar Barista tidak melihat stok lama (*stale*) ketika rekan kerjanya baru saja menghabiskan stok di tab lain?"*
   * **Kunci Jawaban**: Komponen `BaristaDashboard` memasang *event listener* `focus` dan `visibilitychange` serta interval 30 detik di dalam `useEffect` untuk memanggil `router.reload({ only: ['healthItems', 'expiredBatches', 'todayUsages', 'stats'] })`, sehingga hanya prop dasbor yang dimuat ulang secara ringan tanpa *full page refresh*.
