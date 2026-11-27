<h1 align="center">APLIKASI PEMINJAMAN BAHAN DAN ALAT LABORATORIUM PROGRAM STUDI KESEHATAN</h1>

SILK adalah aplikasi web untuk mengelola peminjaman, pengembalian, dan inventaris alat serta bahan laboratorium, termasuk pemesanan ruangan. Proyek MBKM ini dibuat untuk tujuan pembelajaran.

**Teknologi:** Laravel 10, PHP 8.1 atau lebih baru, MySQL 8, Blade dengan Flowbite.

## Anggota Tim

-   Bima Ryan Alfarizi (Ketua tim)
-   Anwar Musyadad
-   Gustian Prayoga Januar

## Tujuan dan Manfaat

1. Mengotomatisasi proses peminjaman dan pengembalian peralatan laboratorium.
2. Mengurangi risiko kehilangan atau kerusakan alat akibat pencatatan manual.
3. Memudahkan pelacakan riwayat penggunaan alat dan bahan.
4. Memantau ketersediaan stok alat dan bahan.
5. Membantu mahasiswa dan dosen merencanakan penggunaan alat dan ruangan.

## Peran Pengguna

| Peran     | Yang bisa dilakukan                                                                                   |
| --------- | ----------------------------------------------------------------------------------------------------- |
| Admin     | Dashboard, data admin dan staff, mahasiswa, dosen, kelas, mata kuliah, dokumen SPO, laporan           |
| Staff     | Dashboard, data barang, kategori, satuan, ruangan, verifikasi peminjaman dan pengembalian, laporan    |
| Mahasiswa | Katalog, keranjang, meminjam alat dan bahan, mengembalikan, melihat riwayat                           |
| Dosen     | Sama seperti mahasiswa, ditambah memesan ruangan                                                      |

## Alur Peminjaman

**Alat dan bahan**

1. Peminjam memasukkan barang ke keranjang lalu mengajukan peminjaman (`Belum Diserahkan`).
2. Staff menerima atau menolak setiap barang. Semua barang harus diputuskan sebelum diserahkan.
3. Staff menyerahkan barang (`Diserahkan`) dan stok barang yang diterima berkurang. Jika semua barang ditolak, peminjaman menjadi `Ditolak`.
4. Peminjam mengisi jumlah kembali dan kondisi tiap barang.
5. Staff memverifikasi pengembalian (`Dikembalikan`).

Aturan stok saat verifikasi:

| Kondisi              | Jumlah kembali masuk stok? | Catatan staff |
| -------------------- | -------------------------- | ------------- |
| Dikembalikan / Habis | Ya                         | Tidak wajib   |
| Hilang               | Ya (hanya yang kembali)    | Wajib         |
| Rusak                | Tidak                      | Wajib         |

**Ruangan (khusus dosen)**

-   Dosen mengisi tanggal, jam mulai, dan jam selesai pada hari yang sama.
-   Jadwal yang tumpang tindih ditolak. Jadwal bersambung (selesai 11:00, mulai 11:00) diperbolehkan.
-   Peminjaman alat yang mencantumkan ruangan tidak memblokir jadwal ruangan.
-   Staff dapat menyerahkan atau menolak pengajuan.

## Menjalankan dengan Docker

Cara ini untuk pengembangan di komputer lokal, **bukan untuk server produksi**. Yang dibutuhkan hanya Docker.

1. Clone repositori.

    ```bash
    git clone https://github.com/Gustian3051/silk.git
    cd silk
    ```

2. Salin `.env.example` menjadi `.env`.

    ```bash
    cp .env.example .env
    ```

3. Ubah nilai berikut di `.env` (tambahkan baris yang belum ada). Isi kedua password dengan nilai Anda sendiri.

    ```env
    APP_DEBUG=true
    APP_URL=http://localhost:8000

    DB_HOST=db
    DB_DATABASE=silk
    DB_USERNAME=silk
    DB_PASSWORD=isi-password-database
    DB_ROOT_PASSWORD=isi-password-root
    DB_SEED=true

    MAIL_HOST=mailpit
    MAIL_PORT=1025
    MAIL_ENCRYPTION=null
    ```

4. Buat `APP_KEY`, lalu tempel hasilnya ke baris `APP_KEY=` di `.env`.

    ```bash
    docker compose build app
    docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
    ```

5. Jalankan.

    ```bash
    docker compose up -d --build
    ```

| Layanan                 | Alamat                |
| ----------------------- | --------------------- |
| Aplikasi                | http://localhost:8000 |
| Email (Mailpit)         | http://localhost:8025 |

Migrasi dijalankan otomatis setiap kali container mulai. Data contoh hanya diisi jika `DB_SEED=true` dan database masih kosong. Email tidak benar-benar terkirim, melainkan ditampung di Mailpit.

Port bisa diganti dengan `APP_PORT` dan `MAILPIT_PORT` di `.env` (sesuaikan juga `APP_URL`).

### Perintah harian

```bash
docker compose up -d --build                          # jalankan, juga setelah mengubah kode
docker compose logs -f app                            # lihat log
docker compose exec -u www-data app php artisan test  # jalankan test
docker compose down                                   # berhenti, data tetap ada
docker compose down -v                                # berhenti dan HAPUS semua data
```

Kode disalin ke dalam image, jadi perubahan kode baru berlaku setelah `docker compose up -d --build`.

## Menjalankan Tanpa Docker

Yang dibutuhkan: PHP 8.1+ (ekstensi `pdo_mysql`, `zip`, `gd`), Composer, dan MySQL 8. SQLite tidak didukung.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buat database MySQL, lalu sesuaikan `DB_*`, `APP_URL=http://localhost:8000`, dan pengaturan email di `.env` (untuk percobaan, pakai `MAIL_MAILER=log`). Setelah itu:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

## Akun Contoh

Hanya ada jika data contoh (seeder) dijalankan. **Jangan dipakai di server produksi.**

| Peran     | Username / NIM         | Password         |
| --------- | ---------------------- | ---------------- |
| Admin     | `admin`                | `password`       |
| Staff     | `staff`                | `password`       |
| Mahasiswa | `2205042`, `2205036`   | `@Poli` + NIM    |
| Dosen     | `anis`                 | `polindra`       |

Mahasiswa dan dosen wajib mengganti password awal saat pertama kali masuk.

## Keamanan Akun

-   Login dibatasi 5 percobaan per menit per akun (dan 30 per alamat IP), dengan kode verifikasi sekali pakai.
-   Reset password lewat email tersedia untuk mahasiswa. Link berlaku 60 menit.
-   Mengubah password mengeluarkan session di perangkat lain dan mencabut token API.

## API

Khusus mahasiswa. Login mengembalikan token, yang dikirim sebagai header `Authorization: Bearer <token>`.

| Method | Endpoint                   | Keterangan                                       |
| ------ | -------------------------- | ------------------------------------------------ |
| POST   | `/api/login`               | Isi `identifier` (NIM) dan `password`            |
| GET    | `/api/beranda`             | Daftar barang dan kategori                       |
| GET    | `/api/informasi-peminjaman`| Peminjaman yang menunggu atau ditolak            |
| GET    | `/api/{nama_barang}`       | Detail barang                                    |

Mahasiswa yang masih memakai password awal harus menggantinya lewat web sebelum bisa login di API.

## Test

Test memakai database MySQL bernama `silk_test`, dan **seluruh isinya dihapus** setiap kali test dijalankan. Di Docker, database ini dibuat otomatis. Tanpa Docker, buat dulu database kosong bernama `silk_test`, lalu jalankan:

```bash
php artisan test
```

Test juga dijalankan di GitHub Actions pada setiap push dan pull request ke `main`.

## Catatan untuk Deploy ke Server

-   Set `APP_ENV=production` dan `APP_DEBUG=false`.
-   Isi `APP_URL` dengan alamat asli. Link reset password dibuat dari nilai ini.
-   Gunakan HTTPS, password database yang kuat, dan jangan jalankan seeder.
-   Backup database sebelum `php artisan migrate`.
-   Jangan pernah menaruh password atau kredensial di `.env.example`.
