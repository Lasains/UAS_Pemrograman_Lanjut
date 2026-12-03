# Penjelasan Halaman Profil (`resources/js/Pages/Profile/Edit.tsx`)

### Fungsi: `Edit({ mustVerifyEmail, status })`
* **Tujuan**: Menampilkan halaman pengaturan profil pengguna (ubah nama/email dan ubah password) tanpa menampilkan tombol hapus akun sementara waktu, agar staf kafe tidak menghapus akun operasional secara tidak sengaja.
* **Input / Parameter**:
  * `mustVerifyEmail` (`boolean`): Menandakan apakah email perlu verifikasi ulang saat diubah.
  * `status` (`string`, opsional): Pesan status dari session (misal notifikasi link verifikasi terkirim).
* **Alur Logika Bisnis (Langkah demi Langkah)**:
  1. Membungkus konten halaman di dalam `AuthenticatedLayout` dengan judul `"Profile"`.
  2. Merender kartu formulir `UpdateProfileInformationForm` untuk memperbarui nama dan email akun.
  3. Merender kartu formulir `UpdatePasswordForm` untuk mengganti password akun.
  4. Bagian `DeleteUserForm` sengaja tidak dirender sementara di UI (komponen `Partials/DeleteUserForm.tsx` dan route backend `DELETE /profile` tetap dipertahankan untuk kompatibilitas tes dan fleksibilitas pengembalian).
* **Output / Return Value**: Elemen JSX halaman `/profile` yang responsif.
* **Kaitan dengan Bagian Lain**: Terhubung ke `ProfileController::edit()`, `ProfileController::update()`, dan `PasswordController::update()`.
