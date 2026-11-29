<?php
/**
 * Konfigurasi pengiriman email (dipakai fitur "Lupa Sandi").
 *
 * CARA MENGISI (Gmail):
 * 1. Buka akun Google pengirim -> Keamanan -> aktifkan "Verifikasi 2 Langkah".
 * 2. Buka https://myaccount.google.com/apppasswords lalu buat "Kata sandi aplikasi"
 *    (nama bebas, misal ArenaHub). Google memberi 16 karakter, contoh: abcd efgh ijkl mnop
 * 3. Isi 'username' dengan alamat Gmail pengirim dan 'password' dengan 16 karakter tadi
 *    (spasi boleh dibiarkan). JANGAN pakai kata sandi login Gmail biasa.
 *
 * Selama 'username' / 'password' masih kosong, aplikasi berjalan dalam MODE UJI LOKAL:
 * email tidak dikirim, kode ditulis ke mail_outbox.log dan ditampilkan di layar
 * (hanya jika diakses lewat localhost).
 *
 * PENTING: jangan unggah file ini ke GitHub publik setelah diisi.
 */
return [
    'host'       => 'smtp.gmail.com',
    'port'       => 465,
    'secure'     => 'ssl',            // 'ssl' (port 465), 'tls' (STARTTLS, port 587), atau 'none' (hanya untuk uji)
    'username'   => '',               // contoh: arenahub.app@gmail.com
    'password'   => '',               // App Password 16 karakter
    'from_email' => '',               // kosongkan = sama dengan username
    'from_name'  => 'ArenaHub',
    'timeout'    => 15,
];
