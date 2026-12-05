# ParkirPintar

**ParkirPintar** adalah aplikasi web manajemen parkir pintar (*smart parking management system*) berbasis **Laravel** yang dirancang untuk membantu pengelola lahan parkir modern dalam menangani operasional kendaraan masuk (*check-in*), kendaraan keluar (*check-out*) berbasis pemindai barcode/QR Code, alokasi area parkir otomatis, perhitungan tarif akurat, serta pelaporan okupansi dan pendapatan secara *real-time*.

Proyek ini dikembangkan untuk studi kasus **K07 – Kelompok 6** pada mata kuliah **Komputasi Awan (DevOps – CI/CD Pipeline Jenkins & Containerization)**.

---

## Fitur Utama & Aturan Bisnis

1. **Autentikasi Penanggung Jawab**
   - Login dan logout dengan pembatasan akses halaman operasional menggunakan middleware `auth`.
2. **Manajemen Master Area Parkir**
   - Operasi CRUD area parkir beserta pengaturan kapasitas slot motor dan mobil serta status aktif area.
3. **Check-In Kendaraan & Alokasi Area Otomatis**
   - Alokasi area parkir secara berurutan hingga penuh (*sequential fill*).
   - Penolakan otomatis terhadap plat nomor ganda yang masih memiliki tiket aktif di dalam area parkir.
   - Penerbitan karcis digital lengkap dengan **Barcode Code128** dan **QR Code 2D**.
4. **Check-Out & Perhitungan Tarif Otomatis**
   - Pencarian tiket melalui kamera *webcam scanner* (Code128 / QR Code), unggah gambar karcis, atau input manual.
   - **Grace Period:** 15 menit pertama gratis (`Rp0`).
   - **Tarif Motor:** `Rp2.000` jam pertama + `Rp1.000/jam` berikutnya (maksimal `Rp20.000`).
   - **Tarif Mobil:** `Rp5.000` jam pertama + `Rp3.000/jam` berikutnya (maksimal `Rp50.000`).
   - Pembulatan durasi parkir dilakukan ke atas (*ceiling* per jam) setelah melewati masa *grace period*.
   - Cetak struk/invoice pembayaran rapi dalam format 1 halaman.
5. **Laporan Operasional**
   - Laporan okupansi *real-time*, daftar kendaraan aktif, riwayat transaksi, laporan pendapatan harian/periode, serta ekspor laporan.
6. **Healthcheck Endpoint (`GET /health`)**
   - Endpoint publik untuk memantau kesiapan aplikasi dan koneksi database MySQL (`HTTP 200 healthy` / `HTTP 503 unhealthy`).

---

## Stack Teknologi

| Komponen | Teknologi |
| :--- | :--- |
| **Backend / Framework** | PHP 8.4, Laravel 13.x |
| **Database** | MySQL 8.4 |
| **Testing** | PHPUnit 12.5 (56 tests, 119 assertions) |
| **Containerization** | Docker (Multi-stage build) & Docker Compose |
| **CI/CD** | Jenkins LTS, GitHub Webhook, Ngrok, Docker Hub |

---

## Struktur Endpoint Utama

| Method | Endpoint | Keterangan |
| :---: | :--- | :--- |
| `GET` | `/health` | Cek status aplikasi dan koneksi database (untuk *Smoke Test*) |
| `GET` / `POST` | `/login` | Halaman masuk dan autentikasi pengguna |
| `POST` | `/logout` | Keluar dari sesi pengguna |
| `GET` | `/` | Dashboard utama (okupansi, tiket aktif, statistik harian) |
| `Resource` | `/parking-areas` | Manajemen master area parkir |
| `GET` / `POST` | `/check-in` | Form *check-in* kendaraan dan alokasi slot |
| `GET` | `/check-in/success/{transaction}` | Halaman karcis masuk (Barcode & QR Code) |
| `GET` / `POST` | `/check-out`, `/check-out/process` | Pemindaian tiket, kalkulasi tarif, dan *check-out* |
| `GET` | `/check-out/receipt/{transaction}` | Struk/invoice pembayaran parkir |
| `GET` | `/reports/occupancy`, `/reports/active`, `/reports/history`, `/reports/revenue`, `/reports/export` | Laporan okupansi, kendaraan aktif, riwayat, pendapatan, dan ekspor |

---

## Menjalankan Aplikasi dengan Docker Compose

### 1. Siapkan File Environment
Salin `.env.example` menjadi `.env`, lalu sesuaikan variabel yang diperlukan (`APP_KEY`, `APP_IMAGE`, dan kredensial MySQL):

```bash
cp .env.example .env
```

### 2. Jalankan Container
```bash
docker compose up -d db
docker compose run --rm app php artisan migrate --force --seed
docker compose up -d app
```

### 3. Akses Aplikasi
- Aplikasi Web: **http://127.0.0.1:8000**
- Healthcheck: **http://127.0.0.1:8000/health**

### Akun Demo (Seeder Default)

| Nama | Email | Password |
| :--- | :--- | :--- |
| Windah Lamuri | `windah@parkirpintar.id` | `12345678` |
| Samuel Shiva | `samuel@parkirpintar.id` | `12345678` |
| Admin ParkirPintar | `admin@parkirpintar.local` | `password` |

---

## Pengujian Otomatis (QA & PHPUnit)

Pengujian otomatis mencakup **56 test cases (119 assertions)** yang terbagi menjadi *Unit Test* dan *Feature Test* pada folder `tests/`:
- **Unit Test:** `ParkingFeeCalculatorTest`, `ParkingAllocationServiceTest`
- **Feature Test:** `AuthTest`, `ParkingAreaTest`, `CheckInTest`, `AreaAllocatorTest`, `CheckOutTest`, `ReportTest`, `HealthCheckTest`, `DatabaseSeederTest`

Menjalankan pengujian melalui container target `test` (seperti pada pipeline Jenkins):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\jenkins-test.ps1
```

Atau langsung melalui Laravel Artisan (jika dependensi lokal terpasang):

```bash
php artisan test
```

---

## Pipeline CI/CD (Jenkins)

Pipeline didefinisikan pada `Jenkinsfile` dan dipicu otomatis melalui **GitHub Webhook** dengan 6 stage berurutan:
1. **Checkout:** Mengambil kode terbaru dari branch `main`.
2. **Test:** Membangun image target `test`, menjalankan 56 test PHPUnit, dan menghasilkan laporan JUnit XML (`test-results/junit.xml` & `build/logs/junit.xml`).
3. **Build Image:** Membangun image produksi (`--target production`) dengan tag `:%BUILD_NUMBER%` dan `:latest`.
4. **Push Image:** Mengunggah kedua tag image ke Docker Hub (`dimasdwiaja/parkirpintar`) menggunakan Jenkins Credentials (`dockerhub-credentials`).
5. **Deploy:** Memvalidasi konfigurasi Compose, menarik image terbaru, menyalakan database, menjalankan migrasi, dan memperbarui container aplikasi.
6. **Smoke Test:** Menjalankan `scripts/smoke-test.ps1` untuk memverifikasi `GET /health` mengembalikan HTTP `200` (`healthy`).

---

## Tim Pengembang (Kelompok 6 – K07)

| Nama | NIM | Peran |
| :--- | :--- | :--- |
| Ifli Najzahya Ramadhani | 102062400084 | Tech Lead / Backend |
| Andrew Napitupulu | 102062400063 | DevOps Engineer |
| Dimas Arya Irwansyah | 102062400113 | Container Engineer |
| Dimas Dwi Suryo Aji | 102062400139 | QA Engineer & Tech Writer |
