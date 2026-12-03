# Panduan Belajar Kode Proyek BeanFlow (Persiapan UAS Pemrograman Lanjut)

Selamat datang di pusat dokumentasi belajar **BeanFlow** — Sistem Pemantauan Masa Kadaluwarsa dan Inventaris Bahan Baku Kafe.  
Dokumentasi ini disusun khusus untuk membantu mahasiswa pemula memahami **cara kerja kode asli di repositori**, alur bisnis kafe di baliknya, hingga alasan teknis di balik perbaikan **30 bug QA** menjelang presentasi/sidang UAS.

---

## 1. Gambaran Besar Proyek (Analogi Kafe)

Bayangkan sebuah kedai kopi (*coffee shop*) yang setiap hari menyimpan puluhan karton susu segar (*fresh milk*), sirup perisa, biji kopi (*roasted beans*), dan bahan makanan di *chiller* serta gudang. Tanpa sistem pencatatan yang rapi, kafe sering mengalami tiga masalah klasik:
1. **Stok Lama Terselip di Belakang (*Shrinkage*)**: Susu yang baru datang ditaruh di depan, sedangkan susu yang minggu lalu datang terdorong ke belakang sampai akhirnya basi sebelum sempat dipakai.
2. **Miskomunikasi Antar Staf**: Barista di bar bingung mana botol yang harus dibuka duluan saat jam sibuk (*rush hour*), Supervisor kesulitan melacak bahan mana yang hampir habis atau rusak, dan Owner tidak tahu berapa rupiah kerugian akibat bahan basi.
3. **Catatan Kertas Tidak Punya Pengaman**: Buku tulis tidak bisa memberi peringatan otomatis kalau susu tinggal 2 hari lagi kedaluwarsa, dan rawan salah hitung saat dua orang mencatat bersamaan.

**BeanFlow** menyelesaikan masalah ini dengan 3 mekanisme inti:
* **Algoritma FEFO (*First Expired, First Out*)**: Bukan sekadar "yang datang duluan dipakai duluan" (FIFO), melainkan **yang tanggal kedaluwarsanya paling dekat wajib dipakai duluan**. Sistem otomatis menyorot batch prioritas dengan badge `[★ REKOMENDASI FEFO]`, dan meminta alasan tertulis (*Smart Warning*) jika Barista memilih batch lain.
* **Early Warning Lampu Lalu Lintas**: Setiap batch bahan diberi warna status berdasarkan sisa hari sebelum kedaluwarsa (`expiry_date`):
  * 🟢 **Aman (`safe`)**: Sisa > 7 hari.
  * 🟡 **Peringatan Dini (`warning`)**: Sisa 3–7 hari.
  * 🔴 **Kritis / Kedaluwarsa (`critical`)**: Sisa < 3 hari atau sudah lewat hari ini.
* **Waste Write-Off (*No Hard Delete*)**: Bahan yang rusak/basi **tidak pernah dihapus permanen** dari database. Barista membuat laporan kerusakan (`pending`), lalu Supervisor memeriksa fisiknya dan menyetujui (`approved`) agar stok batch dinolkan (`disposed`) serta kerugian rupiahnya tercatat rapi untuk Owner.

---

## 2. Peta 3 Role Pengguna (`barista`, `supervisor`, `owner`)

Sistem menerapkan **Role-Based Access Control (RBAC)** melalui kolom `users.role` dan middleware `role:...` di `routes/web.php`. Berikut pembagian hak akses aktual di aplikasi:

| Fitur / Modul | Route Utama | Barista | Supervisor | Owner |
| :--- | :--- | :---: | :---: | :---: |
| **Dasbor Utama (Redirect Otomatis)** | `GET /dashboard` | Ke `/dashboard/barista` | Ke `/dashboard/barista` | Ke `/dashboard/owner` |
| **Dasbor Operasional Bar** | `GET /dashboard/barista` | ✅ Akses | ✅ Akses | ❌ Ditolak (`403`) |
| **Monitoring Inventaris & Detail Batch** | `GET /inventory`, `GET /batches/{batch}` | ✅ View | ✅ View & Aksi | ✅ View Only |
| **Input Restock Batch Baru** | `GET /batches/create`, `POST /batches` | ✅ Create | ✅ Create | ❌ Ditolak (`403`) |
| **Pemakaian Bahan (FEFO)** | `GET /stock-usages`, `POST /stock-usages` | ✅ Full | ✅ Full | ❌ Ditolak (`403`) |
| **Lapor Bahan Rusak (Waste)** | `GET /waste-logs/create`, `POST /waste-logs` | ✅ Create | ✅ Create | ❌ Ditolak (`403`) |
| **Master Data Kategori & Bahan** | `categories.*`, `ingredients.*` (CRUD) | ❌ Ditolak (`403`) | ✅ Full CRUD | ❌ Ditolak (`403`) |
| **Edit & Arsipkan (`disposed`) Batch** | `GET /batches/{batch}/edit`, `PATCH/DELETE /batches/{batch}` | ❌ Ditolak (`403`) | ✅ Full | ❌ Ditolak (`403`) |
| **Approval Center (Setujui/Tolak Waste)** | `GET /waste-logs`, `PATCH /waste-logs/{id}/approve\|reject` | ❌ Ditolak (`403`) | ✅ Full | ❌ Ditolak (`403`) |
| **Dasbor Finansial, Analitik & Export CSV** | `GET /dashboard/owner`, `/analytics`, `/analytics/export` | ❌ Ditolak (`403`) | ❌ Ditolak (`403`) | ✅ Full + Export |
| **Profil Pengguna** | `GET/PATCH/DELETE /profile` | ✅ Milik Sendiri | ✅ Milik Sendiri | ✅ Milik Sendiri |

> **Catatan Keamanan**: Rute registrasi publik (`/register`) di `routes/auth.php` telah dinonaktifkan karena BeanFlow adalah sistem internal kafe, dan seluruh rute terautentikasi dilindungi middleware `nocache` (`PreventBackHistory`) agar data tidak muncul saat tombol *Back* browser ditekan setelah logout.

---

## 3. Arsitektur Singkat Stack

BeanFlow dibangun di atas **monolith modern** menggunakan 4 teknologi utama:

1. **Laravel 11 (PHP 8.2+) — Otak & Penjaga Aturan Bisnis**  
   Mengatur routing (`routes/web.php`, `routes/auth.php`), proteksi akses (`RoleMiddleware`, `PreventBackHistory`), validasi input (*Form Request*), transaksi database (`DB::transaction`), dan kalkulasi tanggal dengan `Carbon`.
2. **MySQL + Eloquent ORM — Gudang Data Relasional**  
   Menyimpan 6 tabel inti (`users`, `categories`, `ingredients`, `ingredient_batches`, `stock_usages`, `waste_logs`) dengan relasi *foreign key* yang ketat (`restrictOnDelete` pada tabel transaksi agar jejak audit tidak hilang).
3. **Inertia.js 2.0 — Jembatan Tanpa REST API Terpisah**  
   Pada proyek React tradisional, programmer harus membuat API JSON terpisah (`/api/v1/...`), mengatur token JWT/CORS, lalu melakukan `fetch()` manual di frontend. Dengan **Inertia.js**, Controller Laravel cukup mengembalikan `Inertia::render('Nama/Halaman', $data)`, dan Inertia otomatis mengirimkan data tersebut sebagai *props* langsung ke komponen React di `resources/js/Pages/`. Navigasi terasa cepat seperti *Single Page Application* (SPA), tetapi routing dan autentikasinya tetap sederhana seperti Laravel standar.
4. **React 18 + TypeScript + Tailwind CSS + shadcn/ui + Recharts — Antarmuka Pengguna**  
   Menampilkan form interaktif memakai `useForm` dari `@inertiajs/react`, tipe data aman di `resources/js/types/inventory.d.ts`, komponen UI konsisten (`ExpiryBadge`, `InputError`, `Modal`, dll.), serta grafik analitik Owner menggunakan `Recharts`.

---

## 4. Peta Modul Pembelajaran (Daftar Isi)

Pelajari modul secara berurutan sesuai daftar berikut:

1. **[`01_MODUL_FONDASI_ARSITEKTUR_RBAC.md`](./01_MODUL_FONDASI_ARSITEKTUR_RBAC.md)**  
   *Fondasi Arsitektur Bersama, Skema Database, Auth & RBAC* — Memahami request lifecycle Laravel + Inertia, 6 tabel ERD, cara kerja `RoleMiddleware` & `PreventBackHistory`, serta proteksi hapus akun.
2. **[`02_MODUL_BARISTA_OPERASIONAL_FEFO.md`](./02_MODUL_BARISTA_OPERASIONAL_FEFO.md)**  
   *Role Barista: Dasbor Bar, Restock, FEFO Usage & Lapor Waste* — Membedah query FEFO, modal *Smart Warning* deviasi, `DB::transaction` + `lockForUpdate()`, dan anti-stale reload.
3. **[`03_MODUL_SUPERVISOR_MASTER_APPROVAL.md`](./03_MODUL_SUPERVISOR_MASTER_APPROVAL.md)**  
   *Role Supervisor: Master Data, Manajemen Batch & Approval Waste* — Membedah CRUD Kategori/Bahan, validasi *slug* & `unit`, sinkronisasi tab Lampu Lalu Lintas, aturan *No Hard Delete*, dan Approval Waste bebas *race condition*.
4. **[`04_MODUL_OWNER_ANALITIK_EXPORT.md`](./04_MODUL_OWNER_ANALITIK_EXPORT.md)**  
   *Role Owner: Dasbor Finansial, Grafik Recharts & Export CSV Aman* — Membedah agregasi valuasi aset & kerugian waste (`approved`), penanganan label/nilai ekstrem di Recharts, serta proteksi *CSV Formula Injection*.
5. **[`05_MODUL_BEDAH_BUG_QA_DAN_SOLUSI.md`](./05_MODUL_BEDAH_BUG_QA_DAN_SOLUSI.md)**  
   *Bedah Lengkap 30 Bug QA (`BUG-01` s.d. `BUG-30`), Solusi & Trade-Off* — Analisis akar masalah, cuplikan kode *Before vs After*, alasan teknis solusi, serta alternatif solusi lain dan mengapa tidak dipilih.

---

## 5. Panduan Cara Belajar untuk Persiapan UAS

### Urutan Membaca yang Disarankan
1. **Mulai dari Modul 01** agar paham "peta jalan" dari klik tombol di browser hingga data tersimpan di MySQL.
2. **Lanjut ke Modul 02, 03, dan 04** untuk menguasai alur kerja tiap role. Saat membaca, buka juga file kode asli yang disebutkan agar terbiasa menavigasi folder `app/` dan `resources/js/Pages/`.
3. **Tutup dengan Modul 05** untuk melatih pola pikir *defensive coding* — bagian ini sangat sering menjadi nilai plus saat dosen menguji kasus ekstrem (*edge cases*) dan keamanan.

### Cara Membaca Alur Kode Secara Cepat
Setiap kali mempelajari satu fitur di proyek ini, selalu telusuri 5 titik berurutan:
```text
routes/web.php  ──▶  Form Request (app/Http/Requests/)  ──▶  Controller (app/Http/Controllers/)
                                                                       │
resources/js/Pages/...  ◀──  Inertia::render(..., $props)  ◀──  Model & DB (app/Models/)
```

### Cara Memakai Bank Soal di Akhir Tiap Modul
Di bagian akhir setiap modul tersedia **Kuis Pemahaman & Simulasi Tanya-Jawab Sidang UAS**. Cobalah menjawab pertanyaan tersebut dengan kata-katamu sendiri terlebih dahulu (tanpa melihat kunci jawaban), lalu bandingkan dengan jawaban yang disediakan untuk melatih kelancaran menjelaskan konsep teknis secara lisan di depan penguji.
