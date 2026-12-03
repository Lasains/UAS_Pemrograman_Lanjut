# Modul 03: Role Supervisor — Master Data, Manajemen Batch & Approval Waste

> **Cakupan Modul**: Seluruh fitur pengawasan dan pengendalian mutu milik **Role Supervisor** di `routes/web.php` (grup `role:supervisor`, serta akses monitoring `/inventory` dan `/batches/{batch}`).  
> **Prasyarat**: Sudah memahami [`01_MODUL_FONDASI_ARSITEKTUR_RBAC.md`](./01_MODUL_FONDASI_ARSITEKTUR_RBAC.md) dan [`02_MODUL_BARISTA_OPERASIONAL_FEFO.md`](./02_MODUL_BARISTA_OPERASIONAL_FEFO.md).

---

## 1. Analogi Kafe — "Kepala Gudang & Pengendali Mutu (Quality Control)"

Jika Barista adalah petugas di garis depan bar, maka **Supervisor** adalah **Kepala Gudang sekaligus Pengendali Mutu**:
1. **Mengatur Katalog Gudang (`Master Data Kategori & Bahan`)**: Supervisor yang menentukan daftar kategori resmi (*Dairy*, *Syrup*, *Coffee Beans*), nama bahan baku, satuan ukur (`ml`, `gram`, `botol`), batas stok minimum, dan berapa hari sebelum kedaluwarsa alarm kuning menyala (`warning_days`). Satuan ukur tidak boleh diubah seenaknya jika bahan sudah punya batch aktif agar harga per unit dan hitungan stok tidak kacau.
2. **Memantau Lampu Lalu Lintas Gudang (`Monitoring Inventaris`)**: Supervisor melihat seluruh bahan baku dan batch-nya di `/inventory`, lengkap dengan tab indikator **Aman (🟢)**, **Peringatan (🟡)**, dan **Kritis (🔴)** serta estimasi potensi kerugian rupiah jika bahan kritis tidak segera dipakai.
3. **Mengoreksi Salah Input & Mengarsipkan Batch (`Edit & Arsip Batch`)**: Jika ada salah ketik saat penerimaan barang (misal salah jumlah stok awal atau tanggal kedaluwarsa), hanya Supervisor yang boleh mengoreksinya. Dan jika batch harus "dihapus", aturannya **No Hard Delete**: batch hanya diarsipkan menjadi `disposed` dengan sisa stok `0`.
4. **Memutuskan Laporan Bahan Rusak (`Approval Center Waste`)**: Ketika Barista melapor ada susu yang basi (`pending`), Supervisor mengecek fisiknya lalu menekan **Setujui** (`approved`) atau **Tolak** (`rejected`). Saat disetujui, stok batch otomatis dinolkan (`disposed`) dan nominal kerugian finansial dicatat untuk Owner.

---

## 2. Peta Keterkaitan Fitur Role Supervisor (`Frontend ↔ Backend ↔ Database`)

| Fitur Utama | Route (`routes/web.php`) | React Page (`resources/js/Pages/`) | Controller & Form Request | Model & Tabel DB |
| :--- | :--- | :--- | :--- | :--- |
| **Master Kategori & Bahan** | `categories.*`, `ingredients.*` (except `show`) | `Ingredients/Index.tsx` | `CategoryController`, `IngredientController` | `Category`, `Ingredient` (`categories`, `ingredients`) |
| **Monitoring Inventaris & Detail Batch** | `GET /inventory`, `GET /batches/{batch}` | `Inventory/Index.tsx`, `Batches/Show.tsx` | `IngredientBatchController::index()`, `show()` | `Ingredient`, `IngredientBatch` |
| **Koreksi & Arsip Batch** | `GET /batches/{batch}/edit`, `PATCH/DELETE /batches/{batch}` | `Batches/Edit.tsx` | `IngredientBatchController::edit()`, `update()`, `destroy()`, `UpdateBatchRequest` | `IngredientBatch` (`ingredient_batches`) |
| **Waste Approval Center** | `GET /waste-logs`, `PATCH /waste-logs/{wasteLog}/approve\|reject` | `Waste/Index.tsx` | `WasteLogController::index()`, `approve()`, `reject()` | `WasteLog`, `IngredientBatch` (`waste_logs`, `ingredient_batches`) |

---

## 3. Diagram Alur Bisnis (`mermaid`)

### A. State Diagram: Siklus Hidup Status Batch (`No Hard Delete`)

```mermaid
stateDiagram-v2
    [*] --> active: "Restock Batch Baru (current_stock = initial_stock)"
    active --> exhausted: "Pemakaian / Koreksi Stok hingga 0"
    exhausted --> active: "Koreksi Supervisor menaikkan stok > 0"
    active --> disposed: "Approve Waste ATAU Arsip Supervisor (current_stock = 0)"
    active --> expired: "Melewati expiry_date (dicegah dari FEFO)"
    expired --> disposed: "Dilaporkan & di-approve di Waste Center"
```

### B. Sequence Diagram: Waste Approval Center (Bebas Race Condition)

```mermaid
sequenceDiagram
    actor Supervisor
    participant UI as "Waste/Index.tsx (React)"
    participant Ctrl as "WasteLogController::approve()"
    participant DB as "MySQL (DB::transaction)"

    Supervisor->>UI: Klik "Setujui" pada laporan pending
    UI->>UI: Set processingId & submittingRef = true (tombol disabled)
    UI->>Ctrl: PATCH /waste-logs/{id}/approve
    Ctrl->>DB: lockForUpdate() pada WasteLog & IngredientBatch
    alt Laporan bukan pending lagi
        Ctrl-->>UI: Redirect + flash warning ("sudah diproses sebelumnya")
    else Batch tidak active atau stok < waste_quantity
        Ctrl-->>UI: Redirect + flash error ("Approval ditolak...")
    else Valid untuk disetujui
        Ctrl->>DB: Hitung financial_loss = waste_quantity * cost_per_unit
        Ctrl->>DB: Update WasteLog (status = approved, approved_by = Supervisor)
        Ctrl->>DB: Update Batch (current_stock = 0, status = disposed)
        Ctrl->>DB: Auto-reject laporan pending lain pada batch yang sama
        DB-->>Ctrl: Commit transaksi
        Ctrl-->>UI: Redirect + flash success
    end
    UI->>UI: onFinish -> reset processingId = null
```

---

## 4. Bedah Kode Per Fungsi & Komponen

### Bagian Backend (Laravel)

#### Fungsi: `CategoryController::store()`, `update()`, `destroy()` & `validateCategoryPayload()`
* **Lokasi**: `app/Http/Controllers/CategoryController.php`
* **Tujuan**: Mengelola CRUD kategori bahan baku dengan jaminan `slug` selalu valid (tidak kosong) dan unik, serta melindungi kategori yang sudah dipakai bahan baku.
* **Input / Parameter**: `Request $request` berisi `name`, serta `Category $category` pada `update()`/`destroy()`.
* **Alur Logika Bisnis**:
  1. `validateCategoryPayload()` memvalidasi `name` (`required`, `max:100`, `unique:categories,name`) dan menjalankan closure kustom yang mengonversi `Str::slug(trim($value))`.
  2. Jika hasil `slug === ''` (misal input hanya emoji `"☕🔥"` atau tanda `"---"`), validasi gagal (`422`).
  3. Jika `slug` sudah dipakai kategori lain (misal `"Kopi Uji!"` menghasilkan slug sama dengan `"Kopi Uji"`), validasi juga gagal (`422`).
  4. `store()` dan `update()` membungkus simpan ke database dalam `try ... catch (UniqueConstraintViolationException)` sebagai pengaman ganda.
  5. `destroy()` mengecek `$category->ingredients()->exists()`; jika masih punya bahan, menolak hapus dengan flash `error`.
* **Output / Return Value**: Redirect ke `ingredients.index` dengan flash `success` atau `error`.
* **Cuplikan Kode (`app/Http/Controllers/CategoryController.php`)**:
  ```php
  $slug = Str::slug(trim((string) $value));
  if ($slug === '') {
      $fail('Nama kategori harus mengandung minimal satu huruf atau angka yang valid.');
      return;
  }
  $slugExists = Category::where('slug', $slug)
      ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
      ->exists();
  ```
* **Kaitan dengan Bagian Lain**: Digunakan oleh form kategori di `Ingredients/Index.tsx`.

---

#### Fungsi: `IngredientController::store()`, `update()`, `destroy()` & `validateIngredientPayload()`
* **Lokasi**: `app/Http/Controllers/IngredientController.php`
* **Tujuan**: Mengelola master data bahan baku beserta ambang stok minimum dan hari peringatan, sekaligus mencegah perubahan `unit` jika bahan sudah punya batch.
* **Input / Parameter**: `Request $request` (`category_id`, `name`, `unit`, `minimum_stock`, `warning_days`) dan `Ingredient $ingredient`.
* **Alur Logika Bisnis**:
  1. `validateIngredientPayload()` menetapkan batas aman sesuai tipe kolom database: `minimum_stock` (`min:0`, `max:99999999.99` sesuai `decimal(10,2)`) dan `warning_days` (`integer`, `min:1`, `max:365`).
  2. Saat `update()`, jika `$ingredient->batches()->exists()` dan `unit` diubah dari nilai lama, melempar `ValidationException` (`422`) karena nilai stok & `cost_per_unit` batch lama terikat pada satuan awal.
  3. `destroy()` menolak penghapusan jika `$ingredient->batches()->exists()`.
* **Output / Return Value**: Redirect ke `ingredients.index` dengan pesan status.
* **Cuplikan Kode (`app/Http/Controllers/IngredientController.php`)**:
  ```php
  if ($ingredient && $ingredient->batches()->exists() && trim((string) $validated['unit']) !== $ingredient->unit) {
      throw ValidationException::withMessages([
          'unit' => "Satuan bahan tidak dapat diubah karena {$ingredient->name} sudah memiliki riwayat batch.",
      ]);
  }
  ```
* **Kaitan dengan Bagian Lain**: Terhubung dengan `Ingredients/Index.tsx` dan menjadi induk bagi `ingredient_batches`.

---

#### Fungsi: `IngredientBatchController::index()`, `update()`, `destroy()`
* **Lokasi**: `app/Http/Controllers/IngredientBatchController.php`
* **Tujuan**: Menampilkan monitoring stok/kedaluwarsa (`/inventory`), memproses koreksi data batch (`update`), dan mengarsipkan batch tanpa *hard delete* (`destroy`).
* **Input / Parameter**: `Request $request` untuk filter `index()`, `UpdateBatchRequest` + `IngredientBatch` untuk `update()`, dan `IngredientBatch` untuk `destroy()`.
* **Alur Logika Bisnis**:
  1. `index()`: Mengambil seluruh `Ingredient` beserta batch `active()->fefoOrder()`. Menghitung `summaryStats` (`safeCount`, `warningCount`, `criticalCount`) per **bahan unik yang memiliki minimal 1 batch di status tersebut** (`$ingredients->filter(fn ($i) => $i->batches->contains('expiry_status', ...))->count()`).
  2. `update()`: Mengunci baris batch via `lockForUpdate()` dalam `DB::transaction`. Jika `current_stock <= 0` (dan status bukan `disposed`), otomatis mengubah `status = 'exhausted'`; sebaliknya jika sebelumnya `exhausted` dan stok dinaikkan `> 0`, mengembalikan `status = 'active'`.
  3. `destroy()`: Dalam `DB::transaction` + `lockForUpdate()`, menjalankan 3 penjagaan berurutan: tolak jika punya `stockUsages()->exists()`, tolak jika punya `wasteLogs()->where('status', 'pending')->exists()`, dan tolak jika sudah `disposed`. Jika lolos, mengubah `status = 'disposed'` dan `current_stock = 0`.
* **Output / Return Value**: `Inertia::render('Inventory/Index', ...)` atau `RedirectResponse` dengan flash message.
* **Cuplikan Kode (`app/Http/Controllers/IngredientBatchController.php`)**:
  ```php
  // Di destroy():
  if ($lockedBatch->stockUsages()->exists()) {
      return ['status' => 'has_usages', 'batch_code' => $lockedBatch->batch_code];
  }
  if ($lockedBatch->wasteLogs()->where('status', 'pending')->exists()) {
      return ['status' => 'has_pending_waste', 'batch_code' => $lockedBatch->batch_code];
  }
  $lockedBatch->update(['status' => 'disposed', 'current_stock' => 0]);
  ```
* **Kaitan dengan Bagian Lain**: Terhubung ke `Inventory/Index.tsx` dan `Batches/Edit.tsx`.

---

#### Fungsi: `UpdateBatchRequest::rules()` & `UpdateBatchRequest::after()`
* **Lokasi**: `app/Http/Requests/UpdateBatchRequest.php`
* **Tujuan**: Memvalidasi input koreksi batch termasuk pengiriman *partial PATCH* (hanya sebagian field yang dikirim).
* **Input / Parameter**: Payload `PATCH /batches/{batch}` dan route parameter `$this->route('batch')`.
* **Alur Logika Bisnis**:
  1. `prepareForValidation()` menormalisasi `batch_code` menjadi huruf kapital tanpa spasi pinggir (`trim(strtoupper(...))`).
  2. `rules()` mewajibkan `batch_code` tetap tidak boleh kosong (`['sometimes', 'required', ...]`) dan unik kecuali untuk ID batch ini sendiri.
  3. `after()` mengambil nilai efektif `received_date` dan `expiry_date` dengan fallback ke nilai yang sudah tersimpan di database (`$this->input('...', $batch->...)`).
  4. Memastikan `expiry_date > received_date`, jika batch masih `active` dan `expiry_date` diubah maka wajib `> today`, dan memastikan `current_stock <= initial_stock`.
* **Output / Return Value**: Array tervalidasi atau error validasi `422` per field.
* **Cuplikan Kode (`app/Http/Requests/UpdateBatchRequest.php`)**:
  ```php
  $effectiveReceived = $this->input('received_date', $batch->received_date?->toDateString());
  $effectiveExpiry = $this->input('expiry_date', $batch->expiry_date?->toDateString());
  if ($this->exists('expiry_date') && $batch->status === 'active' && $expiry->lte(Carbon::today())) {
      $validator->errors()->add('expiry_date', 'Tanggal kedaluwarsa batch aktif harus di masa depan (setelah hari ini).');
  }
  ```
* **Kaitan dengan Bagian Lain**: Dijalankan otomatis sebelum `IngredientBatchController::update()`.

---

#### Fungsi: `WasteLogController::index()`, `approve()`, `reject()`
* **Lokasi**: `app/Http/Controllers/WasteLogController.php`
* **Tujuan**: Menampilkan antrian persetujuan waste (`index`) dan memproses keputusan Supervisor (`approve`/`reject`) secara atomik.
* **Input / Parameter**: `Request $request` dan `WasteLog $wasteLog`.
* **Alur Logika Bisnis**:
  1. `index()`: Memfilter laporan berdasarkan status (`pending`, `approved`, `rejected`) dengan paginasi 15 baris serta menghitung metrik ringkasan (termasuk `total_approved_loss` khusus status `'approved'`).
  2. `approve()`: Membuka `DB::transaction`, mengunci `$lockedLog` lalu `$batch` dengan `lockForUpdate()`. Menolak jika laporan bukan `pending`, batch tidak `active`, atau `current_stock < waste_quantity`. Jika valid: set `approved_by`, hitung `financial_loss`, set `status = 'approved'`, ubah batch menjadi `current_stock = 0` & `status = 'disposed'`, dan **auto-reject** seluruh laporan `pending` lain di batch yang sama.
  3. `reject()`: Membuka `DB::transaction` + `lockForUpdate()` pada `$lockedLog`. Jika masih `pending`, mengubah `status = 'rejected'` dan mencatat `approved_by` tanpa menyentuh stok batch.
* **Output / Return Value**: `Inertia::render('Waste/Index', ...)` atau redirect dengan flash status.
* **Cuplikan Kode (`app/Http/Controllers/WasteLogController.php`)**:
  ```php
  $lockedLog->approved_by = $request->user()->id;
  $lockedLog->financial_loss = (float) $lockedLog->waste_quantity * (float) $batch->cost_per_unit;
  $lockedLog->status = 'approved';
  $lockedLog->save();

  $batch->update(['current_stock' => 0, 'status' => 'disposed']);

  WasteLog::where('ingredient_batch_id', $batch->id)
      ->where('id', '!=', $lockedLog->id)
      ->where('status', 'pending')
      ->update(['status' => 'rejected', 'approved_by' => $request->user()->id]);
  ```
* **Kaitan dengan Bagian Lain**: Berinteraksi dengan `Waste/Index.tsx` dan memengaruhi laporan kerugian Owner di `DashboardController`.

---

### Bagian Frontend (React + TypeScript)

#### Komponen: `IngredientsIndex` (`resources/js/Pages/Ingredients/Index.tsx`)
* **Tujuan**: Menyediakan halaman CRUD Master Kategori & Bahan yang aman dari klik ganda dan menampilkan error validasi di semua field.
* **Alur Logika Bisnis**:
  1. Menampilkan `<InputError>` untuk seluruh field form termasuk `unit`, `minimum_stock`, dan `warning_days`.
  2. Tombol hapus tidak langsung menembak `router.delete()`, melainkan memanggil `requestDelete()` untuk membuka **Modal Konfirmasi Hapus** (`deleteTarget`).
  3. `confirmDelete()` menggunakan guard ganda (`deletingRef.current || isDeleting`) agar double-click pada tombol `"YA, HAPUS"` hanya mengirim 1 request `DELETE`.
* **Cuplikan Kode Tampilan (`Ingredients/Index.tsx`)**:
  ```tsx
  <Modal show={deleteTarget !== null} onClose={closeDeleteModal} maxWidth="sm">
      <div className="p-6 space-y-4">
          <h3 className="text-base font-bold text-content-high">
              Konfirmasi Hapus {deleteTarget?.type === 'category' ? 'Kategori' : 'Bahan Baku'}
          </h3>
          <div className="flex justify-end gap-2 pt-2">
              <SecondaryButton onClick={closeDeleteModal} disabled={isDeleting}>Batal</SecondaryButton>
              <DangerButton onClick={confirmDelete} disabled={isDeleting}>
                  {isDeleting ? 'Menghapus...' : 'Ya, Hapus'}
              </DangerButton>
          </div>
      </div>
  </Modal>
  ```

#### Komponen: `InventoryIndex` (`resources/js/Pages/Inventory/Index.tsx`)
* **Tujuan**: Menampilkan tabel monitoring bahan baku beserta tab filter Lampu Lalu Lintas (`all`, `safe`, `warning`, `critical`).
* **Alur Logika Bisnis**:
  1. `filteredIngredients` menyaring bahan memakai `ing.batches?.some((b) => getBatchUrgency(b) === activeFilter)`. Artinya, jika sebuah bahan punya batch kritis sekaligus batch warning, bahan tersebut tampil di tab Kritis maupun tab Peringatan.
  2. `counts` menghitung jumlah bahan unik yang memiliki batch di masing-masing status—sinkron 1:1 dengan `summaryStats` dari backend dan jumlah baris `tbody tr` yang tampil.
* **Cuplikan Kode Tampilan (`Inventory/Index.tsx`)**:
  ```tsx
  const filteredIngredients = useMemo(() => {
      return ingredients.filter((ing) => {
          const matchesQuery =
              ing.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
              ing.category?.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
              ing.batches?.some((b) => b.batch_code.toLowerCase().includes(searchQuery.toLowerCase()));

          if (!matchesQuery) return false;
          if (activeFilter === 'all') return true;
          return ing.batches?.some((b) => getBatchUrgency(b) === activeFilter) ?? false;
      });
  }, [ingredients, searchQuery, activeFilter]);
  ```

#### Komponen: `WasteIndex` (`resources/js/Pages/Waste/Index.tsx`)
* **Tujuan**: Menampilkan ringkasan kerugian waste, filter tab status, dan tombol aksi `"Setujui"` / `"Tolak"` khusus Supervisor.
* **Alur Logika Bisnis**:
  1. Menggunakan state `processingId` dan `submittingRef` pada `handleDecision(id, action)` agar saat satu laporan sedang diproses, tombol aksi langsung `disabled` sehingga tidak terjadi klik ganda.
* **Cuplikan Kode Tampilan (`Waste/Index.tsx`)**:
  ```tsx
  const handleDecision = (id: number, action: 'approve' | 'reject') => {
      if (submittingRef.current || processingId !== null) return;
      submittingRef.current = true;
      setProcessingId(id);
      router.patch(route(`waste-logs.${action}`, id), {}, {
          preserveScroll: true,
          onFinish: () => {
              submittingRef.current = false;
              setProcessingId(null);
          },
      });
  };
  ```

---

## 5. Pelajaran dari Bug QA pada Role Supervisor (*Before vs After*)

| ID Bug | Masalah Sebelumnya (*Before*) | Perbaikan Aktual di Kode (*After*) |
| :--- | :--- | :--- |
| **`BUG-07`** | `WasteLogController::approve()` tidak mengecek `current_stock < waste_quantity` dan status batch, memicu over-approval & kerugian ganda. | `approve()` memvalidasi `$batch->status === 'active'` dan `current_stock >= waste_quantity`, serta auto-reject sisa `pending` lain pada batch yang sama. |
| **`BUG-08` & `BUG-15`** | `DELETE /batches/{batch}` mengarsipkan batch yang masih punya waste `pending` dan membiarkan `current_stock > 0`. | `IngredientBatchController::destroy()` menolak arsip jika ada `wasteLogs()->where('status', 'pending')->exists()` dan menolkan `current_stock = 0` saat `disposed`. |
| **`BUG-09`** | Tombol `"Setujui"` & `"Tolak"` di `Waste/Index.tsx` tidak disabled saat proses berjalan; `reject()` belum pakai transaksi. | `Waste/Index.tsx` memakai `processingId` + `submittingRef`, dan `WasteLogController::reject()` dibungkus `DB::transaction` + `lockForUpdate()`. |
| **`BUG-11`** | Barista bisa membuka `GET /waste-logs` (`200 OK`) via URL bar. | Route `GET /waste-logs` dipindahkan ke dalam grup `middleware(['role:supervisor'])` di `routes/web.php`. |
| **`BUG-12`, `13`, `14`** | Edit batch menerima `expiry_date` lampau, `current_stock > initial_stock`, stok `0` tetap `active`, dan `batch_code` kosong memicu error DB generik. | `UpdateBatchRequest::after()` memvalidasi lintas-kolom + fallback DB untuk partial PATCH, `batch_code` wajib `required`, dan `update()` otomatis menyinkronkan status `exhausted`. |
| **`BUG-16`** | Angka badge tab di `/inventory` (hitung per batch) tidak cocok dengan baris tabel (filter batch terdekat saja). | `IngredientBatchController::index()` dan `Inventory/Index.tsx` sama-sama menghitung dan memfilter berbasis **kehadiran batch per bahan unik**. |
| **`BUG-17`, `18`, `22`** | Kategori dengan tanda baca berbeda (`"Kopi Uji!"`) atau emoji (`"☕🔥"`) menghasilkan slug duplikat/kosong dan crash `500`. | `CategoryController::validateCategoryPayload()` memvalidasi `Str::slug()` tidak kosong dan belum dipakai kategori lain (`422`). |
| **`BUG-19`** | Supervisor bisa mengubah `unit` bahan walau sudah ada batch aktif. | `IngredientController::validateIngredientPayload()` menolak perubahan `unit` dengan `422` jika `$ingredient->batches()->exists()`. |
| **`BUG-20` & `BUG-21`** | `minimum_stock` ekstrem memicu overflow `500`, `<InputError>` tersembunyi di 3 field, dan double-click hapus memicu modal `404`. | Ditambah batas `max:99999999.99`, `<InputError>` dipasang di semua field, serta modal konfirmasi + `deletingRef` di `Ingredients/Index.tsx`. |

---

## 6. Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS

1. **Pertanyaan Penguji**: *"Mengapa saat Supervisor menghapus batch (`DELETE /batches/{batch}`), datanya tidak dihapus permanen dari tabel `ingredient_batches`?"*
   * **Kunci Jawaban**: Karena proyek menerapkan prinsip **No Hard Delete** untuk menjaga integritas pembukuan dan *audit trail*. Jika baris batch dihapus permanen, riwayat pemakaian (`stock_usages`) dan laporan kerugian (`waste_logs`) akan kehilangan referensinya. Oleh karena itu, `IngredientBatchController::destroy()` hanya mengubah `status` menjadi `'disposed'` dan menolkan `current_stock` menjadi `0` (dan menolak arsip jika masih ada riwayat pemakaian atau waste `pending`).

2. **Pertanyaan Penguji**: *"Apa bahayanya jika `slug` kategori tidak divalidasi sebelum disimpan ke database?"*
   * **Kunci Jawaban**: Kolom `categories.slug` memiliki constraint `UNIQUE`. Dua nama berbeda seperti `"Kopi Uji"` dan `"Kopi Uji!"` menghasilkan `slug` yang identik (`kopi-uji`), sedangkan input emoji seperti `"☕🔥"` dan `"---"` sama-sama menghasilkan string kosong `""`. Tanpa validasi `Str::slug()` di `CategoryController`, database akan melempar `UniqueConstraintViolationException` (`HTTP 500`) alih-alih pesan validasi `422` yang ramah pengguna.

3. **Pertanyaan Penguji**: *"Bagaimana sistem mencegah kerugian finansial tercatat dua kali jika dua Supervisor menekan tombol Setujui pada laporan waste yang sama di waktu bersamaan?"*
   * **Kunci Jawaban**: Di backend, `WasteLogController::approve()` membungkus seluruh proses dalam `DB::transaction` dan mengunci baris laporan serta batch dengan `lockForUpdate()`. Transaksi pertama mengubah status menjadi `'approved'`, lalu transaksi kedua yang baru masuk melihat `$lockedLog->status !== 'pending'` dan langsung mengembalikan peringatan `"sudah diproses sebelumnya"`. Di frontend, `Waste/Index.tsx` juga menonaktifkan tombol memakai `processingId` dan `submittingRef`.

4. **Pertanyaan Penguji**: *"Kenapa `UpdateBatchRequest` membutuhkan method `after()` dengan fallback nilai dari database?"*
   * **Kunci Jawaban**: Karena endpoint `PATCH /batches/{batch}` mendukung *partial update* (hanya mengirim satu field, misal `received_date` saja tanpa `expiry_date`). Jika validasi hanya membandingkan field yang ada di request, perubahan partial bisa membuat `received_date >= expiry_date`. Method `after()` mengambil nilai yang tidak dikirim dari `$batch` di database agar konsistensi `expiry_date > received_date` dan `current_stock <= initial_stock` selalu terjaga.

5. **Pertanyaan Penguji**: *"Mengapa Supervisor dilarang mengubah satuan (`unit`) bahan baku jika bahan tersebut sudah memiliki riwayat batch?"*
   * **Kunci Jawaban**: Karena angka `initial_stock`, `current_stock`, dan `cost_per_unit` pada batch yang sudah tercatat di database bergantung pada satuan awalnya (misal Rp 24.000 per `botol`). Jika `unit` diubah sepihak menjadi `ml`, seluruh nilai stok dan perhitungan kerugian finansial menjadi tidak masuk akal.

6. **Pertanyaan Penguji**: *"Jelaskan bagaimana tab Lampu Lalu Lintas di `/inventory` tetap sinkron ketika satu bahan punya 2 batch dengan status urgensi berbeda!"*
   * **Kunci Jawaban**: `IngredientBatchController::index()` menghitung `safeCount`, `warningCount`, dan `criticalCount` berdasarkan jumlah **bahan unik** yang memiliki minimal satu batch di status tersebut (`$i->batches->contains('expiry_status', ...)`), dan `Inventory/Index.tsx` menggunakan logika yang sama persis (`ing.batches?.some(...)`). Hasilnya, jumlah angka pada badge tab selalu sama 1:1 dengan jumlah baris tabel yang tampil.
