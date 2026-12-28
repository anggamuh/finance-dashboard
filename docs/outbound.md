# Workspace Finance dan Outbound

Login biasa membuka /workspace. Tautan langsung setelah login tetap mengikuti tujuan semula selama perannya diizinkan. Sidebar Finance dan header Outbound memiliki tautan Ganti aplikasi.

## Pemasangan

Cadangkan database dan konfigurasi sebelum migrasi. Atur APP_URL sesuai domain HTTPS yang dipakai HP. Jalankan instalasi dependensi, build aset, migrasi dan pemberian akses melalui terminal server. Ganti alamat contoh dengan akun tepercaya yang sudah ada.

```sh
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan optimize:clear
php artisan migrate --force
php artisan workspace:role admin@example.com owner
php artisan config:cache
```

Migrasi memberi akun lama akses finance saja. Akun baru dari registrasi publik menunggu pemberian peran. Perintah workspace:role menerima owner atau super_admin untuk dua aplikasi, warehouse untuk Outbound, finance untuk Finance, dan pending untuk menonaktifkan akses ke kedua aplikasi. Peran tidak bisa diatur sendiri melalui form pendaftaran. Tinjau akun lama sebelum membuka akses internet.

## Google Sheets

Sebelum scan produksi, isi dua variabel ini di .env server dengan URL /exec dan kunci pemasangan yang sudah dipakai scanner lama. Jangan commit nilai asli. Jalankan php artisan config:cache setelah perubahan.

```dotenv
OUTBOUND_SHEETS_URL=
OUTBOUND_SHEETS_KEY=
```

Jika keduanya kosong, aplikasi memakai database saja. Dalam mode Sheets, Apps Script lama tetap menjadi sumber utama scan dan daftar online. Aplikasi menyimpan salinan harian di database untuk laporan. Skrip lama hanya mendukung tahun 2026. Jangan pindah sumber saat sudah ada scan pada tanggal yang sama. Tidak ada pemindahan otomatis data lokal ke Google Sheets. Gunakan cache bersama yang mendukung lock, misalnya database atau Redis.

## Operasional

1. Di /outbound/settings, periksa tanggal, nama folder dan siapkan tab harian saat menggunakan Sheets. Tab yang sudah ada tidak ditimpa.
2. Di Scanner, pilih toko lalu izinkan kamera. Gunakan mode SPX untuk QR paket atau barcode resi. Bunyi tinggi menandakan resi masuk antrean perangkat. Tunggu status Tersimpan. Jaga halaman tetap terbuka sampai antrean kosong. Jika sesi berakhir, masuk lagi memakai akun dan perangkat yang sama.
3. Monitoring menampilkan scan bersama. Jam hanya tersedia untuk scan yang tercatat lewat aplikasi ini. Riwayat hanya berisi aktivitas akun di browser tersebut. Hapus riwayat tidak menghapus data server atau antrean. Urungkan memerlukan operator asal dan menghapus scan yang bersangkutan dari sumber aktif.
4. Saat closing, isi kolom Online seperti biasa atau pilih file XLSX maksimal 10 MB di Closing. Sheet pertama harus memiliki header No. Resi, Nomor Resi atau Tracking Number di baris pertama. Gunakan kolom bertipe teks. Hanya daftar resi unik untuk toko dan tanggal pilihan yang dikirim ke server. Impor mengganti daftar pembanding di dashboard sampai dibatalkan. Kolom Online Google Sheets tetap utuh. Scan dapat dilanjutkan setelah pukul 15.00.
5. Dashboard, Monitoring dan Closing menyegarkan data setiap 15 detik ketika halaman terlihat. Unduhan laporan CSV mencakup tanggal yang sudah dibuka dan disinkronkan pada bulan pilihan. Buka ulang tanggal terdahulu untuk memuat perubahan eksternal.

Antrean dan riwayat browser scanner lama tidak ikut pindah domain. Selesaikan antrean lama sebelum berpindah. Saat uji awal bandingkan satu resi nyata dengan kolom Export dan Hasil Scan di tab tujuan.

## Pengujian

```sh
npm run build
php artisan test --filter='OutboundTest|AuthenticationTest|RegistrationTest'
```

Tes koneksi memakai respons simulasi. Kamera fisik dan akses Apps Script perlu dites setelah server dikonfigurasi. Untuk kembali ke versi sebelumnya, pertahankan tabel dan cadangan sampai data dipastikan aman. Rollback migrasi menghapus salinan harian dan peran.

## Mode layar penuh dan rekap

- Pilih ikon layar penuh di atas kamera. Jika browser membatasi layar penuh, panel mengisi area halaman. Tombol keluar mengembalikan tampilan biasa tanpa menghentikan kamera.
- Indikator Tetap nyala berarti permintaan menjaga layar aktif berhasil. Ikuti HP berarti pengaturan daya perangkat tetap berlaku. Berpindah halaman atau menyembunyikan tab akan menghentikan kamera dan melepas pengunci layar.
- Jika satu resi terdaftar di tepat satu toko lain, scanner meminta konfirmasi. Pilihan Pindah & simpan mengubah toko untuk scan selanjutnya. Jika belum ada daftar atau ada lebih dari satu kecocokan, periksa toko yang dipilih secara manual. Preferensi ini dapat diubah di Pengaturan.
- Laporan menampilkan volume per tanggal dari CSV bulan terpilih. Tanggal yang belum pernah disinkronkan tidak disertakan.
- Pilih Closing, toko dan tanggal, lalu Cetak / PDF. Untuk arsip akhir, pastikan antrean sudah kosong, segarkan data, lalu pilih Simpan sebagai PDF di dialog cetak bila tersedia.

## Multi-scan dan suara

Scan biasa tetap membaca satu resi secara otomatis. Multi-scan memakai kamera yang sama dengan tombol pengambilan terpisah. Pilih satu toko dan tanggal, mulai multi-scan, arahkan ke beberapa paket, lalu tekan Baca resi. Periksa jumlah dan kode, terutama untuk Kurir lain karena label juga dapat memiliki kode produk. Hilangkan centang yang tidak sesuai, lalu pilih Simpan. Ulangi akan membuang hasil sementara. Perubahan mode atau meninggalkan halaman juga membuang hasil yang belum dikonfirmasi.

Setiap pengambilan mencari maksimal 30 simbol (QR atau barcode), termasuk kode ganda. Hanya resi unik yang memenuhi filter ditampilkan. Duplikat dan resi yang teridentifikasi milik toko lain tidak bisa dicentang. Tidak ada jaminan semua label dalam bingkai terbaca. Bila kurang, ulangi dengan lebih sedikit paket. Kamera diproses di perangkat.

Pengaturan → Sebut jumlah paket tersimpan menggunakan suara browser dalam bahasa Indonesia, mengikuti Suara dan volume scanner. Default setiap 50 paket, dengan pilihan 10, 25, 50 atau 100. Pengumuman hanya dipicu saat penambahan yang dikonfirmasi server dari perangkat ini melintasi ambang toko dan tanggal aktif, bukan oleh pemuatan dashboard atau duplikat. Gunakan Tes suara di HP untuk memeriksa dukungan. Beep saat masuk antrean tetap terpisah dari konfirmasi server.
