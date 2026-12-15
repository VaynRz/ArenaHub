# ArenaHub

ArenaHub merupakan aplikasi berbasis web yang digunakan untuk mengelola room mabar, scrim, dan turnamen esports. Melalui aplikasi ini, pemain dapat mencari teman bermain berdasarkan role, bergabung ke dalam pertandingan, mencatat hasil permainan, serta melihat peringkat pemain melalui sistem MMR dan leaderboard.

## Fitur

- **Room Mabar dan Turnamen**  
  Pengguna dapat membuat atau bergabung ke room pertandingan dengan pembagian Tim A dan Tim B. Setiap room juga menyediakan pilihan role sesuai dengan game yang dimainkan.

- **Multi-Game**  
  Mendukung beberapa game, seperti Mobile Legends, Valorant, PUBG Mobile, dan Dota 2. Admin juga dapat menambahkan kategori game lainnya.

- **MMR dan Tier**  
  Poin MMR akan diperbarui berdasarkan hasil pertandingan Turnamen:
  - Menang: +25 poin
  - Kalah: -15 poin
  - Seri: +5 poin

  Pemain juga memiliki tier berdasarkan jumlah MMR, mulai dari Bronze, Silver, Gold, hingga Mythic/Pro. Tersedia juga fitur pemilihan MVP.

- **Leaderboard dan Profil Pemain**  
  Menampilkan peringkat pemain, statistik pertandingan, player card, dan riwayat permainan.

- **Dispute dan Admin**  
  Pemain dapat mengajukan dispute apabila terdapat masalah pada hasil pertandingan. Admin memiliki akses untuk mengelola pengguna, kategori game, dan room.

- **Notifikasi dan Pembaruan Room**  
  Informasi slot room dapat diperbarui secara real-time. Sistem juga menyediakan notifikasi aktivitas dan pengingat jadwal pertandingan.

- **PWA**  
  ArenaHub dapat dipasang pada perangkat desktop maupun mobile. Beberapa halaman juga dapat diakses dalam kondisi offline.

- **Keamanan Akun**  
  Menggunakan proteksi CSRF, pembatasan percobaan login, fitur unggah avatar, serta pemulihan kata sandi melalui kode verifikasi email.

## Teknologi

| Bagian | Teknologi |
|---|---|
| Backend | PHP 8.0+ (Native PHP, mysqli) |
| Database | MySQL / MariaDB |
| Frontend | HTML5, CSS3, Tailwind CSS |
| JavaScript | Vanilla JavaScript |

## Instalasi

Untuk menjalankan ArenaHub di komputer lokal, ikuti langkah berikut.

### 1. Clone Repository

Buka terminal pada folder `htdocs` (XAMPP) atau `www` (Laragon), kemudian jalankan perintah:

```bash
git clone https://github.com/VaynRz/ArenaHub.git
```

### 2. Jalankan XAMPP

Aktifkan Apache dan MySQL melalui XAMPP Control Panel.

### 3. Konfigurasi Database

Secara default, aplikasi menggunakan konfigurasi database lokal berikut:

- Host: `localhost`
- Username: `root`
- Password: kosong
- Database: `arenahub_db`

Database, tabel, dan data awal akan dibuat secara otomatis ketika aplikasi pertama kali dijalankan.

Jika menggunakan konfigurasi database yang berbeda, buat file `config.php` di folder utama:

```php
<?php
return [
    'app_env' => 'local',
    'db_host' => 'localhost',
    'db_user' => 'root',
    'db_pass' => '',
    'db_name' => 'arenahub_db',
];
```

### 4. Konfigurasi Email (Opsional)

Untuk menggunakan fitur reset password melalui email, buat file `mail_config.local.php` di folder utama:

```php
<?php
return [
    'username'   => 'emailkamu@gmail.com',
    'password'   => 'app-password-smtp',
    'from_email' => 'emailkamu@gmail.com',
];
```

Ganti informasi tersebut dengan konfigurasi email yang digunakan.

### 5. Jalankan Aplikasi

Buka browser dan akses alamat berikut:

```text
http://localhost/ArenaHub
```
