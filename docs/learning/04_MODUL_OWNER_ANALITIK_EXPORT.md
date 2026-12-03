# Modul 04: Role Owner — Dasbor Finansial, Analitik & Export CSV

> **Cakupan Modul**: Seluruh fitur eksekutif milik **Role Owner** di `routes/web.php` (grup `role:owner` serta akses *view-only* ke `/inventory` dan `/batches/{batch}`).  
> **Prasyarat**: Sudah memahami [`01_MODUL_FONDASI_ARSITEKTUR_RBAC.md`](./01_MODUL_FONDASI_ARSITEKTUR_RBAC.md).

---

## 1. Analogi Kafe — "Pemilik Kafe Membaca Laporan Keuangan Bulanan"

Bayangkan kamu adalah **Pemilik (*Owner*) Kafe**:
* Kamu tidak berdiri di mesin espresso untuk menyeduh kopi, dan tidak ikut menghitung botol susu di gudang setiap pagi. Itu tugas Barista dan Supervisor.
* Sebaliknya, **hak aksesmu bersifat *View-Only* pada operasional** (dilarang mencatat pemakaian, mengedit batch, atau menyetujui waste) untuk menjaga pemisahan tugas (*segregation of duties*) dan mencegah manipulasi laporan keuangan oleh satu pihak.
* Yang kamu butuhkan adalah **gambaran uang & risiko**:
  1. Berapa total nilai rupiah seluruh bahan baku aktif di gudang saat ini (*Total Asset Value*)?
  2. Berapa nilai rupiah bahan yang kritis (`< 3` hari kedaluwarsa) dan terancam menjadi kerugian?
  3. Berapa total kerugian nyata bulan ini dari bahan rusak yang **sudah disetujui** Supervisor (`status = 'approved'`), bukan yang masih pengajuan (`pending`)?
  4. Seberapa patuh Barista mengikuti urutan FEFO?
  5. Mengunduh laporan audit resmi dalam format `.csv` yang aman dibuka di Excel/LibreOffice Calc tanpa risiko rumus berbahaya (*CSV Formula Injection*).

---

## 2. Peta Keterkaitan Fitur Role Owner (`Frontend ↔ Backend ↔ Database`)

| Fitur Utama | Route (`routes/web.php`) | React Page (`resources/js/Pages/`) | Controller Method | Model & Tabel DB |
| :--- | :--- | :--- | :--- | :--- |
| **Dasbor Eksekutif Owner** | `GET /dashboard/owner` | `Dashboard.tsx` | `DashboardController::owner()` | `IngredientBatch`, `WasteLog`, `StockUsage` |
| **Laporan Analitik & Waste** | `GET /analytics` | `Analytics/Index.tsx` | `DashboardController::analytics()` | `WasteLog`, `StockUsage`, `Ingredient` |
| **Export Laporan CSV** | `GET /analytics/export` | *(Streamed File Download)* | `DashboardController::export()` + `sanitizeCsvCell()` | `WasteLog` (`waste_logs`, `ingredient_batches`, `users`) |
| **Monitoring Inventaris (View Only)** | `GET /inventory`, `GET /batches/{batch}` | `Inventory/Index.tsx`, `Batches/Show.tsx` | `IngredientBatchController::index()`, `show()` | `Ingredient`, `IngredientBatch` |

---

## 3. Diagram Alur Bisnis (`mermaid`)

### Flowchart: Kalkulasi Metrik Finansial & Export CSV Aman

```mermaid
flowchart TD
    A["Owner Membuka /analytics atau /analytics/export"] --> B["Middleware (auth, nocache, role:owner)"]
    B --> C["Query WasteLog::where('status', 'approved')"]
    C --> D["Abaikan status pending & rejected agar angka kerugian akurat"]
    D --> E{"Jenis Request?"}
    E -->|"Halaman Analitik"| F["Hitung totalWasteLoss, wasteByIngredient, & rasio FEFO"]
    F --> G["Render Analytics/Index.tsx (KPI + Recharts + Format Rupiah Ringkas)"]
    E -->|"Export CSV"| H["Buka StreamedResponse (php://output)"]
    H --> I["Iterasi Tiap Baris -> sanitizeCsvCell()"]
    I --> J{"Diawali =, +, -, @, tab, atau CR?"}
    J -->|"Ya"| K["Sisipkan apostrof (') di depan nilai sel"]
    J -->|"Tidak"| L["Tulis nilai asli ke fputcsv()"]
    K --> M["Download laporan-waste-YYYYMMDD-His.csv"]
    L --> M
```

---

## 4. Bedah Kode Per Fungsi & Komponen

### Bagian Backend (Laravel)

#### Fungsi: `DashboardController::owner()`
* **Lokasi**: `app/Http/Controllers/DashboardController.php`
* **Tujuan**: Menghitung seluruh metrik keuangan dan kesehatan stok untuk halaman utama Owner.
* **Input / Parameter**: Tidak ada parameter route; membaca seluruh batch aktif, waste bulan berjalan, dan statistik kepatuhan FEFO.
* **Alur Logika Bisnis**:
  1. Mengambil seluruh `$activeBatches` via `IngredientBatch::active()->with('ingredient.category')->get()` dan menempelkan accessor `expiry_status`, `days_until_expiry`, `total_value`.
  2. Menghitung `$totalAssetValue` (jumlah `total_value` semua batch aktif) dan `$criticalAssetValue` (khusus yang berstatus `'critical'`).
  3. Menghitung `$monthlyWasteLoss` dari `WasteLog::where('status', 'approved')` pada bulan dan tahun berjalan (`sum('financial_loss')`).
  4. Menghitung `$fefoComplianceRate` dalam persen: `(compliantUsages / totalUsages) * 100` (default `100.0` jika belum ada transaksi pemakaian).
  5. Mengelompokkan valuasi aset per kategori (`$assetByCategory`) dan distribusi status kedaluwarsa (`$expiryBreakdown`) untuk grafik.
* **Output / Return Value**: `Inertia::render('Dashboard', ['metrics', 'fefoComplianceRate', 'assetByCategory', 'expiryBreakdown'])`.
* **Cuplikan Kode (`app/Http/Controllers/DashboardController.php`)**:
  ```php
  $totalAssetValue = (float) $activeBatches->sum('total_value');
  $criticalAssetValue = (float) $activeBatches->where('expiry_status', 'critical')->sum('total_value');
  $monthlyWasteLoss = (float) WasteLog::where('status', 'approved')
      ->whereMonth('updated_at', Carbon::now()->month)
      ->whereYear('updated_at', Carbon::now()->year)
      ->sum('financial_loss');
  ```
* **Kaitan dengan Bagian Lain**: Data langsung dirender oleh kartu KPI dan 2 grafik batang `Recharts` di `Dashboard.tsx`.

---

#### Fungsi: `DashboardController::analytics()`
* **Lokasi**: `app/Http/Controllers/DashboardController.php`
* **Tujuan**: Menyediakan rincian kerugian finansial akibat bahan rusak yang sudah disetujui, perbandingan pemakaian patuh FEFO vs deviasi, serta 20 riwayat waste terbaru.
* **Input / Parameter**: Tidak ada.
* **Alur Logika Bisnis**:
  1. Mengambil `$approvedWastes` khusus `where('status', 'approved')` urut terbaru (`latest('updated_at')`).
  2. Menjumlahkan `$totalWasteLoss`, menghitung `$pendingCount`, serta menghitung `$compliantCount` dan `$deviationCount` dari `StockUsage`.
  3. Mengelompokkan `$approvedWastes` berdasarkan nama bahan (`$wasteByIngredient`) dan mengurutkannya dari kerugian terbesar (`sortByDesc('total_loss')`).
* **Output / Return Value**: `Inertia::render('Analytics/Index', [...])`.
* **Cuplikan Kode (`app/Http/Controllers/DashboardController.php`)**:
  ```php
  $approvedWastes = WasteLog::with(['batch.ingredient.category', 'reporter', 'approver'])
      ->where('status', 'approved')
      ->latest('updated_at')
      ->get();
  $totalWasteLoss = (float) $approvedWastes->sum('financial_loss');
  ```
* **Kaitan dengan Bagian Lain**: Dirender oleh `Analytics/Index.tsx`.

---

#### Fungsi: `DashboardController::export(Request $request)` & `sanitizeCsvCell(?string $value)`
* **Lokasi**: `app/Http/Controllers/DashboardController.php`
* **Tujuan**: Mengunduh seluruh laporan waste berstatus `approved` dalam format `.csv` secara *streaming* tanpa memakan memori besar dan aman dari *CSV Formula Injection*.
* **Input / Parameter**: `Request $request` (untuk `export()`) dan `?string $value` (untuk `sanitizeCsvCell()`).
* **Alur Logika Bisnis**:
  1. `export()` membuat `response()->streamDownload(...)` dengan header `Content-Type: text/csv; charset=UTF-8` dan menulis baris header kolom via `fputcsv()`.
  2. Untuk setiap kolom teks yang berasal dari input/nama (`batch_code`, nama bahan, `reason`, nama pelapor, nama approver), memanggil `$this->sanitizeCsvCell(...)`.
  3. Di dalam `sanitizeCsvCell()`: jika string kosong/null kembalikan `'-'`; jika diawali karakter pemicu formula spreadsheet (`=`, `+`, `-`, `@`, `\t`, `\r` — termasuk jika didahului spasi/karakter kontrol `[\x00-\x20]*`), fungsi menempelkan tanda kutip tunggal `'` di depannya agar Excel/Calc memperlakukannya sebagai teks biasa.
* **Output / Return Value**: `StreamedResponse` file `laporan-waste-YYYYMMDD-His.csv`.
* **Cuplikan Kode (`app/Http/Controllers/DashboardController.php`)**:
  ```php
  return response()->streamDownload(function () use ($logs) {
      $handle = fopen('php://output', 'w');
      fputcsv($handle, ['ID', 'Tanggal', 'Kode Batch', 'Bahan', 'Jumlah Rusak', 'Kerugian (Rp)', 'Alasan', 'Pelapor', 'Disetujui Oleh']);
      foreach ($logs as $log) {
          fputcsv($handle, [
              $log->id, $log->updated_at?->toDateTimeString(),
              $this->sanitizeCsvCell($log->batch?->batch_code),
              $this->sanitizeCsvCell($log->batch?->ingredient?->name),
              $log->waste_quantity, $log->financial_loss,
              $this->sanitizeCsvCell($log->reason),
              $this->sanitizeCsvCell($log->reporter?->name),
              $this->sanitizeCsvCell($log->approver?->name),
          ]);
      }
      fclose($handle);
  }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
  ```
* **Kaitan dengan Bagian Lain**: Dipicu dari tombol `"Export Laporan CSV"` di `Analytics/Index.tsx`.

---

### Bagian Frontend (React + TypeScript & Helper)

#### Komponen: `Dashboard` (`resources/js/Pages/Dashboard.tsx`)
* **Tujuan**: Menampilkan 4 kartu KPI eksekutif dan 2 grafik batang Recharts (`Valuasi Aset per Kategori` dan `Distribusi Status Kedaluwarsa Batch`) untuk Owner.
* **Input / Parameter**: Props `metrics`, `fefoComplianceRate`, `assetByCategory`, `expiryBreakdown`.
* **Alur Logika Bisnis**:
  1. Memeriksa `user.role !== 'owner'`; jika bukan Owner, mengembalikan `<BaristaDashboard />` (sebagai pengaman UI).
  2. Merender angka KPI memakai `formatRupiahKpi(...)` dengan `title` tooltip berisi angka penuh dan CSS `break-words [overflow-wrap:anywhere]` + `min-w-0 overflow-hidden` agar angka triliunan tidak merusak grid.
  3. Mengonfigurasi `<XAxis>` memakai `truncateChartLabel(val, 14)` dan `<YAxis width={72}>` memakai `formatAxisRupiah(val)`.
* **Cuplikan Kode Tampilan (`Dashboard.tsx`)**:
  ```tsx
  <div className="rounded-2xl bg-surface-container border border-surface-border p-5 min-w-0 overflow-hidden">
      <p
          title={`Rp ${Math.round(dataMetrics.total_asset_value).toLocaleString('id-ID')}`}
          className="text-xl xl:text-2xl font-bold text-content-high mt-2 break-words [overflow-wrap:anywhere]"
      >
          {formatRupiahKpi(dataMetrics.total_asset_value)}
      </p>
  </div>
  ```

#### Komponen: `AnalyticsIndex` (`resources/js/Pages/Analytics/Index.tsx`)
* **Tujuan**: Menampilkan ringkasan kerugian waste, grafik kerugian per bahan, tabel 20 riwayat waste disetujui, serta tautan unduh CSV (`route('analytics.export')`).
* **Alur Logika Bisnis**:
  1. Menangani *empty state* dengan rapi saat `wasteByIngredient.length === 0` atau `recentWastes.length === 0`.
  2. Membungkus kolom teks panjang di tabel dengan `max-w-[220px] [overflow-wrap:anywhere]` agar layout tidak meluber.
* **Cuplikan Kode Tampilan (`Analytics/Index.tsx`)**:
  ```tsx
  <a
      href={route('analytics.export')}
      className="inline-flex items-center gap-2 rounded-xl bg-brand-primary px-4 py-2.5 text-xs font-semibold text-white hover:bg-brand-primary/90"
  >
      <Download className="w-4 h-4" />
      Export Laporan CSV
  </a>
  ```

#### Helper: `formatRupiahKpi()`, `formatAxisRupiah()`, `truncateChartLabel()`
* **Lokasi**: `resources/js/lib/utils.ts`
* **Tujuan**: Memformat angka nominal ekstrem dan teks label grafik panjang agar tetap terbaca rapi di layar desktop maupun mobile.
* **Alur Logika Bisnis**:
  1. `formatRupiahKpi()` menyingkat angka `>= 1 Miliar` (`M`), `>= 1 Triliun` (`T`), dan `>= 1 Kuadriliun` (`Kd`), sementara angka di bawah 1 Miliar dicetak penuh dengan pemisah ribuan `id-ID`.
  2. `formatAxisRupiah()` menyingkat label sumbu Y grafik (`rb`, `Jt`, `M`, `T`, `Kd`) agar tidak terpotong batas kiri `YAxis`.
  3. `truncateChartLabel(label, maxLength)` memotong teks lebih panjang dari `maxLength` dan menambahkan elipsis `…`.
* **Cuplikan Kode Helper (`lib/utils.ts`)**:
  ```ts
  export function truncateChartLabel(label: string, maxLength = 14): string {
      if (!label) return '-';
      return label.length > maxLength ? `${label.slice(0, maxLength - 1)}…` : label;
  }
  ```

---

## 5. Pelajaran dari Bug QA pada Role Owner (*Before vs After*)

| ID Bug | Masalah Sebelumnya (*Before*) | Perbaikan Aktual di Kode (*After*) |
| :--- | :--- | :--- |
| **`BUG-05`** | Owner bisa membuka `GET /stock-usages` (`200 OK`) lewat URL bar meski tidak berhak mencatat pemakaian. | Route `GET /stock-usages` dan `/stock-usages/create` dipindahkan ke dalam grup `middleware(['role:barista,supervisor'])` di `routes/web.php` sehingga Owner langsung mendapat `403`. |
| **`BUG-23`** | Export CSV menulis mentah kolom `Alasan` berisi `=CMD\|' /C calc'!A0`, rentan dieksekusi Excel sebagai formula (*CSV Formula Injection*). | `DashboardController::export()` memanggil `sanitizeCsvCell()` yang memberi awalan apostrof `'` pada string berawalan `=`, `+`, `-`, `@`, tab, atau CR. |
| **`BUG-25`** | Nama bahan 150 karakter & nilai kuadriliun membuat kartu KPI dan label `XAxis`/`YAxis` Recharts meluber/bertumpuk. | Ditambahkan `formatRupiahKpi()`, `formatAxisRupiah()`, `truncateChartLabel()` di `lib/utils.ts` serta `min-w-0` dan `[overflow-wrap:anywhere]` di `Dashboard.tsx` & `Analytics/Index.tsx`. |
| **`BUG-27`** | Owner bisa membuka `GET /dashboard/barista` (`200 OK`) langsung dari URL bar. | Route `GET /dashboard/barista` dipindahkan ke dalam grup `middleware(['role:barista,supervisor'])` di `routes/web.php`. |

---

## 6. Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS

1. **Pertanyaan Penguji**: *"Mengapa Owner tidak diberi tombol untuk mengedit stok atau menyetujui laporan waste sendiri?"*
   * **Kunci Jawaban**: Untuk menerapkan prinsip **Segregation of Duties** (pemisahan tugas). Jika satu akun bisa sekaligus mengubah stok, menyetujui bahan rusak, dan melihat laporan keuangan, maka celah manipulasi data sangat besar. Di BeanFlow, Barista mencatat operasional, Supervisor memverifikasi fisik & menyetujui waste, sedangkan Owner berperan sebagai auditor/pengambil keputusan yang hanya membaca laporan (`View-Only`).

2. **Pertanyaan Penguji**: *"Apa itu serangan CSV Formula Injection yang ditemukan di QA (`BUG-23`), dan bagaimana kode kalian mencegahnya?"*
   * **Kunci Jawaban**: *CSV Formula Injection* terjadi ketika input pengguna yang diawali karakter seperti `=`, `+`, `-`, atau `@` (contoh `=CMD|' /C calc'!A0`) diekspor mentah ke file `.csv` lalu dibuka di Excel/Calc—aplikasi spreadsheet akan menganggapnya sebagai rumus dan bisa mengeksekusi perintah berbahaya. Di `DashboardController::sanitizeCsvCell()`, setiap sel yang diawali karakter pemicu tersebut dideteksi dengan `preg_match` lalu diberi prefiks tanda kutip tunggal `'` agar dibaca sebagai teks biasa.

3. **Pertanyaan Penguji**: *"Dari mana angka `totalWasteLoss` dan `monthly_waste_loss` dihitung? Kenapa laporan `pending` tidak ikut dijumlahkan?"*
   * **Kunci Jawaban**: Keduanya dihitung dari penjumlahan kolom `waste_logs.financial_loss` **khusus yang berstatus `'approved'`**. Laporan `pending` masih berupa klaim sepihak Barista yang belum diverifikasi fisiknya oleh Supervisor (dan bisa saja ditolak jika ternyata kemasan masih layak), sehingga belum sah diakui sebagai kerugian finansial kafe.

4. **Pertanyaan Penguji**: *"Kenapa `DashboardController::export()` memakai `response()->streamDownload()` alih-alih membangun seluruh string CSV di dalam variabel PHP?"*
   * **Kunci Jawaban**: Karena `streamDownload()` menulis data baris demi baris langsung ke output stream HTTP (`php://output`), sehingga penggunaan RAM server tetap rendah meskipun jumlah baris riwayat waste di database sangat banyak.

5. **Pertanyaan Penguji**: *"Bagaimana kalian mengatasi tampilan grafik Recharts dan kartu KPI agar tidak rusak jika ada nama bahan super panjang atau nilai aset mencapai triliunan?"*
   * **Kunci Jawaban**: Di sisi CSS/Tailwind, kartu KPI diberi `min-w-0 overflow-hidden` dan `[overflow-wrap:anywhere]`, serta angka nominal diformat dengan `formatRupiahKpi()` (menyingkat ke `M`/`T`/`Kd` sambil tetap menyimpan angka penuh di atribut `title`). Pada Recharts, `XAxis` memakai `truncateChartLabel()` (maks 14 karakter) dan `YAxis` memakai `formatAxisRupiah()` dengan `width={72}` agar label sumbu tetap rapi.
