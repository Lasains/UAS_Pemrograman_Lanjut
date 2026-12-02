# Penjelasan Modul 07: WasteLogController & Approval Workflow
## Panduan Pemula — Sistem Inventaris Kafe

> **Untuk Siapa**: Tim mahasiswa pengembang yang ingin memahami cara kerja sistem persetujuan dua tahap (*two-tier approval workflow*), pencatatan kerugian uang kafe, dan perlindungan audit trail.  
> **Pendekatan**: Analogi berita acara pemusnahan barang rusak di dapur kafe.  
> **Kaitan dengan Kode**: [`docs/Plan Backend/PLAN_07_WASTE_DISPOSAL_CONTROLLER.md`](../Plan%20Backend/PLAN_07_WASTE_DISPOSAL_CONTROLLER.md)

---

## Konsep Dasar: "Mengapa Barista Tidak Boleh Langsung Membuang Susu Basi?"

Bayangkan skenario berikut di kafe:
> *Seorang barista menemukan 2 botol susu yang baunya sudah asam dan menggumpal. Jika barista langsung membuangnya begitu saja ke tempat sampah tanpa persetujuan, apa yang terjadi?*
> 1. Stok di komputer masih mencatat ada 2 botol susu (asimetri data dengan barang fisik).
> 2. Pemilik kafe (*Owner*) heran mengapa uang modal beli susu hilang tanpa hasil penjualan.
> 3. Timbul celah kecurangan: karyawan nakal bisa saja mengaku "susunya basi" padahal susunya dibawa pulang.

Untuk mencegah masalah ini, kafe menerapkan **Sistem Berita Acara Pemusnahan (Waste Write-Off)**:
1. **Barista melapor**: Buat tiket "Saya menemukan susu basi" (status: *Pending*).
2. **Supervisor memeriksa**: Datang ke kulkas, cium baunya, dan periksa fisiknya.
3. **Supervisor menyetujui**: Menekan tombol **Approve**. Pada detik itulah sistem memotong stok dan menghitung nominal rupiah kerugian modal kafe.

---

## Penjelasan Per-Komponen & Per-Fungsi

---

### Komponen 1: Form Request `StoreWasteLogRequest`

Form Request ini bertindak sebagai **"Pemeriksa Berkas Laporan"**. Sebelum laporan bahan rusak dicatat, sistem memeriksa apakah barang yang dilaporkan masuk akal.

---

#### Fungsi: `rules()`
* **Tujuan**: Memastikan data input laporan lengkap dan memiliki format yang valid.
* **Input / Parameter**:
  * `ingredient_batch_id`: Nomor identitas batch bahan yang rusak.
  * `waste_quantity`: Jumlah bahan yang rusak.
  * `reason`: Alasan kerusakan.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memeriksa apakah batch yang dipilih ada di tabel database (`exists`).
  2. Memeriksa kuantitas minimal 0.01 dan berupa angka.
  3. Memastikan alasan pemusnahan diisi minimal 5 karakter (contoh: "Susu berbau asam dan menggumpal") agar supervisor tahu masalahnya.
* **Output / Return Value**: Aturan validasi Laravel.
* **Kaitan dengan Bagian Lain**: Melindungi Controller dari input form yang tidak valid atau kosong.

---

#### Fungsi: `withValidator($validator)`
* **Tujuan**: Melakukan verifikasi fisik ke database sebelum laporan diterima.
* **Input / Parameter**: Objek validator Laravel aktif.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Mengambil data batch dari database.
  2. Mengecek status batch: jika batch sudah berstatus `disposed` (sudah dibuang) atau `exhausted` (stoknya memang sudah nol), tolak laporan.
  3. Mengecek jumlah: jika barista lapor membuang 5 Liter susu padahal di sistem sisa botol itu cuma 2 Liter, tolak laporan karena tidak mungkin membuang lebih banyak dari yang tersedia.
* **Output / Return Value**: Menambahkan pesan error spesifik jika ditemukan kejanggalan.
* **Kaitan dengan Bagian Lain**: Mencegah stok menjadi angka negatif di kemudian hari.

---

### Komponen 2: Controller `WasteLogController`

Controller ini adalah **"Manajer Alur Berita Acara"** yang menangani pembuatan tiket, antrean verifikasi, hingga eksekusi persetujuan.

---

#### Fungsi: `index(Request $request)`
* **Tujuan**: Menampilkan daftar seluruh tiket laporan pemusnahan barang bagi Supervisor dan Owner.
* **Input / Parameter**: HTTP Request dengan filter opsional (status pending/approved/rejected, filter bahan, dan rentang tanggal).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Menyiapkan kueri data waste logs lengkap dengan nama bahan, nama barista yang melapor, dan nama supervisor yang menyetujui.
  2. Menghitung jumlah tiket yang masih berstatus `pending` (untuk badge merah notifikasi di dashboard supervisor).
  3. Menghitung total kerugian finansial bulan ini (khusus tiket yang sudah `approved`) untuk laporan Owner.
  4. Membagi data menjadi 15 baris per halaman (*pagination*).
* **Output / Return Value**: Merender tampilan Inertia `WasteLogs/Index`.
* **Kaitan dengan Bagian Lain**: Dashboard utama Supervisor untuk melihat tugas pemeriksaan fisik yang belum diselesaikan.

---

#### Fungsi: `create()`
* **Tujuan**: Menampilkan formulir bagi Barista untuk melaporkan bahan rusak.
* **Input / Parameter**: Tidak ada.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Mencari semua batch bahan baku di rak/kulkas yang statusnya masih `active` atau `expired` dan masih ada sisa stoknya (`current_stock > 0`).
  2. Melampirkan informasi sisa hari kedaluwarsa dan warna lampu peringatan (*traffic light*).
* **Output / Return Value**: Merender formulir Inertia `WasteLogs/Create` berisi dropdown batch yang bisa dipilih.
* **Kaitan dengan Bagian Lain**: Digunakan oleh Barista saat menemukan bahan yang tidak layak konsumsi di area bar.

---

#### Fungsi: `store(StoreWasteLogRequest $request)`
* **Tujuan**: Menerbitkan tiket laporan pemusnahan baru dengan status awal `pending`.
* **Input / Parameter**: Data laporan tervalidasi dari `StoreWasteLogRequest`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Mengambil identitas barista yang sedang login (`Auth::id()`).
  2. Menyimpan baris baru di tabel `waste_logs` dengan status `'pending'`.
  3. Kolom `approved_by` dan `financial_loss` sengaja **dibiarkan kosong (null)** karena barang belum dicek dan belum disetujui.
  4. Stok batch fisik **belum dipotong** pada tahap ini.
* **Output / Return Value**: Mengarahkan kembali pengguna ke halaman riwayat dengan notifikasi sukses pembuatan tiket.
* **Kaitan dengan Bagian Lain**: Menambahkan 1 antrean baru yang akan muncul di layar Supervisor.

---

#### Fungsi: `approve(Request $request, WasteLog $wasteLog)`
* **Tujuan**: Menyetujui pemusnahan barang setelah supervisor memeriksa fisik bahan secara nyata.
* **Input / Parameter**: Tiket `WasteLog` yang ingin disetujui.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. **Pengecekan Izin (`$this->authorize`)**: Memastikan yang menekan tombol adalah Supervisor dan menerapkan prinsip empat mata (*Supervisor tidak boleh menyetujui tiket buatannya sendiri*).
  2. **Buka Transaksi Database (`DB::transaction`)**:
     * Kunci baris data batch (`lockForUpdate`) agar tidak ada kasir lain yang memakai bahan ini saat sedang diproses.
     * Potong stok batch di gudang: `stok_baru = stok_lama - jumlah_dibuang`.
     * Jika stoknya menjadi nol, tandai status batch menjadi `'disposed'`.
     * **Hitung Uang Modal yang Hangus**:
       $$\text{Kerugian} = \text{Jumlah Dibuang} \times \text{Harga Beli per Unit}$$
     * Perbarui tiket pemusnahan: status diubah jadi `'approved'`, catat ID supervisor yang menyetujui, dan simpan nominal kerugian rupiahnya.
* **Output / Return Value**: Redirect ke daftar tiket dengan pesan informasi nominal rupiah kerugian yang tercatat.
* **Kaitan dengan Bagian Lain**: Memperbarui laporan keuangan Owner secara otomatis dan mengurangi stok di tabel inventaris.

---

#### Fungsi: `reject(Request $request, WasteLog $wasteLog)`
* **Tujuan**: Menolak laporan pemusnahan jika hasil pemeriksaan fisik membuktikan bahan ternyata masih bagus atau laporannya keliru.
* **Input / Parameter**: Tiket `WasteLog` yang ingin ditolak.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memeriksa izin hak akses Supervisor.
  2. Mengubah status tiket menjadi `'rejected'` dan mencatat siapa supervisor yang menolak.
  3. **Stok batch tidak dipotong** dan nilai kerugian finansial tetap bernilai `null`.
* **Output / Return Value**: Redirect ke daftar tiket dengan notifikasi penolakan.
* **Kaitan dengan Bagian Lain**: Tiket tetap tersimpan selamanya di database (tidak dihapus) sebagai rekam jejak audit internal kafe.

---

## Rangkuman Siklus Tiket Pemusnahan

```
[Pagi Hari]
Barista Dini menemukan susu menggumpal
└── Klik "Lapor Bahan Rusak" -> Isi 2 Botol Susu Diamond
└── Tiket #1 Terbit (Status: PENDING, Stok Fisik Belum Berkurang)

[Siang Hari]
Supervisor Sari datang ke chiller untuk memeriksa fisik
├── Opsi A (Setuju):
│   └── Sari klik "Approve"
│   └── Stok Susu Diamond di sistem berkurang 2 botol
│   └── Tercatat kerugian modal: 2 botol x Rp18.500 = Rp37.000
│   └── Tiket #1 berstatus APPROVED
│
└── Opsi B (Tolak):
    └── Susu ternyata cuma dingin beku (bukan basi), Sari klik "Reject"
    └── Stok tidak berubah sama sekali
    └── Tiket #1 berstatus REJECTED
```

---

---

## Implementasi Controller Penghubung Halaman (`WasteLogController`)

### Fungsi: `WasteLogController::index()`
* **Tujuan**: Menampilkan halaman daftar/monitoring laporan bahan rusak agar rute `/waste-logs` dapat diakses tanpa error.
* **Input / Parameter**: Tidak ada parameter.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memanggil `Inertia::render('Waste/Index')` untuk menampilkan halaman React daftar laporan waste.
* **Output / Return Value**: Objek `Inertia\Response` yang memuat halaman `Waste/Index`.
* **Kaitan dengan Bagian Lain**: Terhubung dengan rute `GET /waste-logs` (`waste-logs.index`) di `routes/web.php` dan komponen `resources/js/Pages/Waste/Index.tsx`.

### Fungsi: `WasteLogController::create()`
* **Tujuan**: Menampilkan halaman form pelaporan bahan rusak (*Lapor Bahan Rusak*) untuk Barista dan Supervisor.
* **Input / Parameter**: Tidak ada parameter.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memanggil `Inertia::render('Waste/Create')` untuk menampilkan form pelaporan write-off.
* **Output / Return Value**: Objek `Inertia\Response` yang memuat halaman `Waste/Create`.
* **Kaitan dengan Bagian Lain**: Dipanggil saat pengguna mengklik menu **Lapor Bahan Rusak** (`/waste-logs/create`, nama rute `waste-logs.create`) di `AuthenticatedLayout.tsx` dan `Barista/Dashboard.tsx`.

---

*Dokumen ini merupakan penjelasan ramah pemula pendamping spesifikasi teknis di [`PLAN_07_WASTE_DISPOSAL_CONTROLLER.md`](../Plan%20Backend/PLAN_07_WASTE_DISPOSAL_CONTROLLER.md).*


---

## Pembaruan Bugfix QA (`BUG-06`, `BUG-07`, `BUG-09`, `BUG-10`): Penguncian Antrean Pending & Re-Validasi Approval

### Fungsi: `WasteLogController::store(Request $request)` (`app/Http/Controllers/WasteLogController.php`)
* **Tujuan**: Mencegah laporan bahan rusak ganda/bertumpuk (`pending` > 1 tiket) pada batch yang sama baik lewat pengiriman berurutan maupun double-tab konkuren (`BUG-06`, `BUG-10`).
* **Input / Parameter**: `Request $request` berisi `ingredient_batch_id`, `waste_quantity`, dan `reason`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Memvalidasi input dasar (`ingredient_batch_id`, `waste_quantity >= 0.01`, `reason`).
  2. Membuka `DB::transaction` dan mengunci baris batch tujuan dengan `IngredientBatch::lockForUpdate()`.
  3. Memastikan batch berstatus `active` dan `waste_quantity <= current_stock`.
  4. Memeriksa apakah sudah ada `WasteLog` berstatus `pending` untuk batch tersebut; jika ada, transaksi ditolak dengan error validasi `422`.
  5. Menghitung estimasi `financial_loss` (`waste_quantity * cost_per_unit`) lalu menyimpan laporan baru berstatus `pending`.
* **Output / Return Value**: `RedirectResponse` ke `waste-logs.create` dengan pesan sukses atau error validasi pada `ingredient_batch_id`/`waste_quantity`.
* **Kaitan dengan Bagian Lain**: Bekerja bersama guard `IngredientBatchController::destroy()` dan modal konfirmasi di `Waste/Create.tsx`.

### Fungsi: `WasteLogController::approve(Request $request, WasteLog $wasteLog)` (`app/Http/Controllers/WasteLogController.php`)
* **Tujuan**: Mencegah *over-approval* dan kerugian finansial ganda ketika stok batch sudah berubah atau status batch tidak lagi aktif sebelum tombol `"Setujui"` ditekan (`BUG-07`).
* **Input / Parameter**: `Request $request` (user Supervisor), `WasteLog $wasteLog` (tiket target).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Di dalam `DB::transaction`, mengunci `$lockedLog` (`lockForUpdate()`). Jika status bukan `pending`, kembalikan `already_processed`.
  2. Mengunci baris batch induk `$batch = IngredientBatch::lockForUpdate()`.
  3. Memastikan `$batch->status === 'active'` dan `$batch->current_stock >= $lockedLog->waste_quantity`; bila tidak terpenuhi, approval dibatalkan dengan pesan error tanpa memotong stok atau mencatat kerugian fiktif.
  4. Mengubah status log menjadi `approved` (dengan `approved_by` dan `financial_loss`), menolkan `current_stock` batch menjadi `0` dengan status `disposed`, serta otomatis mengubah sisa tiket `pending` lain pada batch yang sama menjadi `rejected`.
* **Output / Return Value**: `RedirectResponse` membawa flash `success`, `warning`, atau `error`.
* **Kaitan dengan Bagian Lain**: Terhubung langsung ke kolom total kerugian pada `DashboardController::owner()` dan `analytics()`.

### Fungsi: `WasteLogController::reject(Request $request, WasteLog $wasteLog)` (`app/Http/Controllers/WasteLogController.php`)
* **Tujuan**: Menutup potensi *race condition* ketika dua Supervisor menekan `"Setujui"` dan `"Tolak"` pada milidetik yang sama (`BUG-09` / catatan `TC-20`).
* **Input / Parameter**: `Request $request` (Supervisor), `WasteLog $wasteLog`.
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Membungkus proses dalam `DB::transaction` dan mengunci baris `WasteLog::lockForUpdate()`.
  2. Mengecek apakah `$lockedLog->status === 'pending'`; jika sudah berubah oleh proses lain, menolak dengan pesan peringatan.
  3. Menetapkan `approved_by` dan `status = 'rejected'` tanpa mengubah stok batch.
* **Output / Return Value**: `RedirectResponse` dengan flash `success` atau `warning`.
* **Kaitan dengan Bagian Lain**: Berpasangan dengan penguncian tombol (`disabled={processingId !== null}`) di `resources/js/Pages/Waste/Index.tsx`.
* **Analogi Kafe**: Satu karton susu rusak hanya boleh punya satu formulir berita acara aktif (tidak boleh ada dua formulir kembar untuk kerusakan yang sama); sebelum Supervisor menandatangani pembuangan, ia mengecek ulang ke dalam kulkas apakah susunya benar-benar masih ada sebanyak yang tertulis di formulir.
