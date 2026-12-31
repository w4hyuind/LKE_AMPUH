LKE AMPUH PN Kediri - Paket Lintas Versi PHP (PHP 5.3+ sampai PHP 8.4+)
=======================================================================

Isi paket:
- api.php     : Wrapper error JSON, shutdown handler, tangkap Throwable & Exception
- app.php     : Backend utama lintas versi PHP & perbaikan jaringan LAN
- compat.php  : Helper & polyfill otomatis (dipakai hanya bila fungsi belum tersedia
                di versi PHP lama; pada PHP 5.5+/5.6+/7.x/8.x fungsi bawaan dipakai)
- config.php  : Pengaturan koneksi database & password awal
- index.html  : Frontend (tahan error storage/crypto di HTTP LAN)

Kompatibilitas:
- Mendukung PHP 5.3, 5.4, 5.5, 5.6, 7.0-7.4, dan 8.0-8.4+.
- Tidak memakai sintaks khusus PHP 5.4+ ([...]), 7+ (??, <=>), atau fungsi usang
  yang dihapus di PHP 7/8 (mysql_*, ereg*, mcrypt, each, create_function, utf8_encode).
- Bebas warning null-to-string pada PHP 8.1+ dan undefined array key pada PHP 8.0+.

Cara pemasangan / update:
1. Backup folder aplikasi dan database lama terlebih dahulu.
2. Salin api.php, app.php, compat.php, dan index.html ke folder aplikasi di server.
3. Jangan timpa config.php jika kredensial database atau KODE_AKSES sudah diubah.
4. Pastikan ekstensi PHP aktif: pdo_mysql, json (mbstring & openssl disarankan).
5. Restart Apache/web server bila melakukan perubahan konfigurasi PHP.
