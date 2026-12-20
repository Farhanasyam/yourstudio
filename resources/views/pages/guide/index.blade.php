@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
@include('layouts.navbars.auth.topnav', ['title' => 'Panduan Penggunaan'])

@php
    $role = auth()->user()->role;
    $roleNames = ['kasir' => 'Kasir', 'admin' => 'Admin', 'superadmin' => 'Super Admin'];
    $all = ['kasir', 'admin', 'superadmin'];
    $admins = ['admin', 'superadmin'];
    $super = ['superadmin'];

    // Each guide: who can use the feature, where it lives, and how to use it
    $groups = [
        'Memulai' => [
            [
                'id' => 'memulai', 'icon' => 'fas fa-door-open', 'title' => 'Akun, Login & Peran', 'roles' => $all, 'route' => null,
                'intro' => 'Setiap pengguna masuk dengan akun sendiri. Menu yang terlihat menyesuaikan peran akun Anda.',
                'steps' => [
                    'Belum punya akun? Klik <b>Daftar</b> di halaman login dan isi data Anda.',
                    'Akun baru berstatus <b>menunggu persetujuan</b>. Super Admin akan menyetujuinya di menu Manajemen User, lalu Anda bisa login.',
                    'Login dengan email dan password. Untuk keluar, klik nama Anda di kanan atas lalu pilih <b>Keluar</b>.',
                ],
                'table' => [
                    'head' => ['Peran', 'Yang bisa dilakukan'],
                    'rows' => [
                        ['Kasir', 'Transaksi di kasir, buka/tutup shift, lihat riwayat & penjualan miliknya sendiri, cari dan cetak label barcode.'],
                        ['Admin', 'Semua fitur kasir, ditambah kelola barang, kategori, supplier, stok masuk, penyesuaian stok, kartu stok, membatalkan transaksi, dan Pengaturan Sistem.'],
                        ['Super Admin', 'Semua fitur, ditambah Laporan, Manajemen User, Pengaturan Invoice, Audit Log, dan menghapus transaksi.'],
                    ],
                ],
                'tips' => ['Setiap halaman daftar (barang, transaksi, stok, dan lainnya) punya kolom <b>pencarian dan filter</b> sendiri di atas tabelnya.'],
            ],
            [
                'id' => 'dashboard', 'icon' => 'ni ni-tv-2', 'title' => 'Dashboard', 'roles' => $all, 'route' => 'dashboard',
                'intro' => 'Halaman pertama setelah login: ringkasan penjualan, statistik, penjualan terbaru, barang stok menipis, dan tombol pintas ke fitur yang sering dipakai.',
                'steps' => [
                    'Lihat kartu ringkasan di atas untuk penjualan hari ini dan perbandingannya dengan sebelumnya.',
                    'Perhatikan daftar <b>Stok Menipis</b> agar barang segera dipesan ulang.',
                    'Gunakan <b>Quick Actions</b> untuk langsung membuka fitur yang sering dipakai, seperti Kasir dan Laporan.',
                    '<b>Super Admin:</b> jika ada pendaftar baru, pemberitahuannya tampil di bagian atas Dashboard.',
                ],
                'tips' => [],
            ],
        ],
        'Penjualan' => [
            [
                'id' => 'kasir', 'icon' => 'ni ni-money-coins', 'title' => 'Kasir (Transaksi Penjualan)', 'roles' => $all, 'route' => 'kasir.index',
                'intro' => 'Tempat mencatat penjualan: scan barang, terima pembayaran, lalu cetak struk atau invoice.',
                'steps' => [
                    'Jika toko mewajibkan shift, isi modal awal di bagian atas halaman Kasir lalu klik <b>Buka Shift</b>.',
                    'Scan barcode barang, atau ketik nama/SKU di kolom pencarian. Pilih saran dengan tombol panah <kbd>↑</kbd> <kbd>↓</kbd> lalu <kbd>Enter</kbd>.',
                    'Barang masuk ke <b>Keranjang Belanja</b>. Ubah jumlah dengan tombol +/− atau ketik langsung, dan hapus barang yang batal dibeli.',
                    'Isi <b>diskon</b> bila ada (opsional) dan <b>Nama Pelanggan</b> bila perlu dicantumkan di invoice.',
                    'Pilih <b>Metode Pembayaran</b>: Tunai, QRIS, Kartu, atau Transfer.',
                    'Untuk tunai, isi <b>Jumlah Bayar</b>. Kembalian dihitung otomatis. Untuk non-tunai, pastikan dana sudah diterima (EDC, QRIS, atau mutasi rekening).',
                    'Klik <b>Proses Pembayaran</b> (atau tekan Enter di kolom jumlah bayar). Pembayaran tunai langsung tersimpan; non-tunai ditanya dulu apakah uangnya sudah diterima. Struk bisa dicetak; invoice A4 tersedia dari struk atau riwayat transaksi.',
                ],
                'tips' => [
                    '<b>Tanpa mouse:</b> setelah barang terakhir, tekan <kbd>Enter</kbd> di kotak scan yang kosong, ketik uangnya, lalu <kbd>Enter</kbd> lagi. <kbd>Esc</kbd> di Jumlah Bayar kembali ke kotak scan.',
                    'Kasir hanya boleh memberi diskon sampai batas persen yang diatur Admin di Pengaturan Sistem. Admin tidak dibatasi.',
                    '<b>Internet putus?</b> Kasir tetap bisa berjualan. Transaksi disimpan di perangkat dan tampil sebagai "menunggu sinkron", lalu otomatis terkirim saat internet kembali. Jangan hapus data browser sebelum semua tersinkron.',
                    'Transaksi offline yang harganya berbeda dengan harga di sistem ditandai "perlu ditinjau" dan Admin mendapat notifikasi.',
                ],
            ],
            [
                'id' => 'shift', 'icon' => 'fas fa-user-clock', 'title' => 'Shift Kasir', 'roles' => $all, 'route' => 'shifts.index',
                'intro' => 'Mencatat uang di laci kasir dari awal sampai akhir tugas, supaya selisih kas mudah diketahui.',
                'steps' => [
                    'Saat mulai bertugas, hitung uang di laci, lalu isi jumlahnya di kotak <b>Buka Shift</b> di halaman Kasir (atau di menu Shift Kasir).',
                    'Halaman Kasir terkunci sampai shift dibuka. Setelah itu semua transaksi Anda otomatis masuk ke shift ini.',
                    'Saat selesai, hitung lagi uang tunai di laci lalu klik <b>Tutup Shift</b> dan isi jumlahnya.',
                    'Sistem membandingkan uang di laci dengan <b>modal awal + penjualan tunai</b>, lalu menampilkan selisihnya (lebih/kurang).',
                ],
                'tips' => [
                    '<b>Internet mati?</b> Shift tetap bisa dibuka di halaman Kasir dan dikirim otomatis saat internet kembali. Menutup shift perlu internet, supaya semua penjualan sudah terhitung.',
                    'Shift dicatat per akun. Sebaiknya satu laci dipegang satu kasir per shift, supaya hitungan kasnya tidak tercampur.',
                    'Superadmin bisa mematikan kewajiban buka shift di Pengaturan (<b>Wajib Buka Shift</b>).',
                    'Riwayat shift bisa dibuka untuk melihat rincian transaksi dan selisih kas setiap shift.',
                    'Refund atau pelunasan tunai untuk transaksi dari shift yang sudah ditutup dihitung di shift yang <b>sedang terbuka</b>, karena uangnya keluar atau masuk laci saat itu.',
                ],
            ],
            [
                'id' => 'riwayat', 'icon' => 'ni ni-bullet-list-67', 'title' => 'Riwayat Transaksi', 'roles' => $all, 'route' => 'transaction-history.index',
                'intro' => 'Daftar semua transaksi, lengkap dengan filter, detail, cetak ulang, dan export.',
                'steps' => [
                    'Gunakan <b>Filter & Pencarian</b>: rentang tanggal, status, metode bayar, atau kode transaksi.',
                    'Klik ikon mata untuk melihat detail. Dari detail Anda bisa <b>mencetak ulang struk</b> atau membuka <b>invoice</b>.',
                    'Klik <b>Export</b> untuk mengunduh daftar transaksi sesuai filter yang sedang aktif.',
                    '<b>Admin:</b> transaksi yang keliru bisa <b>dibatalkan</b> dengan alasan. Barangnya otomatis kembali ke stok, dan transaksi tidak dihitung di laporan.',
                ],
                'tips' => [
                    'Kasir hanya melihat transaksinya sendiri.',
                    'Menghapus transaksi hanya bisa dilakukan Super Admin dan <b>tidak dapat dibatalkan</b>. Untuk koreksi, lebih aman gunakan <b>Batalkan</b>.',
                    '<b>Hapus Semua</b> (Super Admin) hanya untuk membersihkan data percobaan sebelum toko mulai berjualan. Semua shift harus ditutup dulu, lalu ketik HAPUS SEMUA dan masukkan password.',
                ],
            ],
            [
                'id' => 'invoice', 'icon' => 'fas fa-file-invoice', 'title' => 'Invoice', 'roles' => $all, 'route' => null,
                'intro' => 'Tagihan resmi ukuran A4 untuk sebuah transaksi, dengan logo dan data toko.',
                'steps' => [
                    'Buka invoice dari halaman struk atau dari detail transaksi di Riwayat Transaksi.',
                    'Ketik <b>nama pelanggan</b> langsung di invoice bila belum diisi saat transaksi.',
                    'Atur status <b>Lunas / Belum Lunas</b> dan metode pembayaran bila perlu.',
                    'Klik <b>PDF</b> untuk mengunduh, atau <b>Cetak</b> untuk mencetak.',
                ],
                'tips' => ['Teks judul, pembuka, catatan pembayaran, dan penutup invoice diatur Super Admin di <b>Pengaturan Invoice</b>.'],
            ],
            [
                'id' => 'sales', 'icon' => 'ni ni-chart-bar-32', 'title' => 'Ringkasan Penjualan', 'roles' => $all, 'route' => 'sales.index',
                'intro' => 'Total penjualan, grafik per hari dan per kategori, serta barang terlaris untuk periode yang Anda pilih.',
                'steps' => [
                    'Buka <b>Riwayat Transaksi</b>, lalu pilih tab <b>Ringkasan</b>.',
                    'Isi tanggal awal dan akhir, lalu klik <b>Tampilkan</b>.',
                    'Klik <b>Lihat transaksinya</b> untuk membuka daftar transaksi di periode yang sama.',
                ],
                'tips' => [
                    'Kasir hanya melihat penjualannya sendiri; Admin dan Super Admin melihat semua kasir.',
                ],
            ],
        ],
        'Barang & Stok' => [
            [
                'id' => 'barang', 'icon' => 'ni ni-box-2', 'title' => 'Barang', 'roles' => $admins, 'route' => 'items.index',
                'intro' => auth()->user()->canViewCost()
                    ? 'Daftar semua barang yang dijual: nama, SKU, kategori, supplier, harga beli, harga jual, margin, dan stok.'
                    : 'Daftar semua barang yang dijual: nama, SKU, kategori, supplier, harga jual, dan stok. Harga beli dan margin hanya terlihat oleh Super Admin.',
                'steps' => [
                    'Klik <b>Tambah Barang</b>, isi nama, kategori, harga beli, harga jual, dan stok awal, lalu simpan. SKU dan barcode dibuat otomatis; scan barcode kemasannya kalau ada.',
                    'Setelah disimpan, klik <b>Cetak Label</b> untuk mencetak barcodenya atau <b>Tambah Barang Lagi</b>.',
                    'Untuk memasukkan banyak barang sekaligus, gunakan <b>Import</b> dari file Excel (.xlsx/.csv, maks. 10MB). Ikuti urutan kolom dan contoh template di halaman import.',
                    auth()->user()->canViewCost()
                        ? 'Klik ikon edit untuk mengubah data barang, termasuk harga beli. Untuk berhenti menjual barang, <b>nonaktifkan</b> lewat Edit.'
                        : 'Klik ikon edit untuk mengubah data barang. Harga beli tidak ada di form Edit: harga beli diperbarui otomatis dari <b>Stok Masuk</b>. Untuk berhenti menjual barang, <b>nonaktifkan</b> lewat Edit.',
                ],
                'tips' => [
                    '<b>Harga beli</b> penting: dipakai untuk menghitung HPP dan laba di laporan. Barang tanpa harga beli akan terlihat seolah untung penuh. Isi harga beli dengan benar saat menambah barang dan di setiap Stok Masuk.',
                    'Barang yang sudah punya riwayat transaksi/stok tidak bisa dihapus agar data lama tetap utuh. Nonaktifkan saja.',
                    'Stok sebaiknya diubah lewat <b>Stok Masuk</b> atau <b>Opname</b>, bukan diedit langsung, supaya tercatat di Kartu Stok.',
                ],
            ],
            [
                'id' => 'kategori', 'icon' => 'ni ni-tag', 'title' => 'Kategori & Supplier', 'roles' => $admins, 'route' => 'categories.index',
                'intro' => 'Kategori mengelompokkan barang (dipakai di laporan per kategori). Supplier adalah pemasok tempat Anda membeli barang.',
                'steps' => [
                    'Buka menu <b>Barang</b>, pilih tab <b>Kategori</b>, klik tombol tambah, isi nama (dan kode bila ada), lalu simpan.',
                    'Pilih tab <b>Supplier</b>, klik tombol tambah, isi nama, kontak, dan alamat pemasok.',
                    'Pilih kategori dan supplier saat menambah barang atau mencatat stok masuk.',
                ],
                'tips' => ['Kategori atau supplier yang masih dipakai barang tidak bisa dihapus. Supplier yang punya riwayat stok masuk juga tidak bisa dihapus.'],
            ],
            [
                'id' => 'stok-masuk', 'icon' => 'ni ni-cart', 'title' => 'Stok Masuk', 'roles' => $admins, 'route' => 'stock-in.index',
                'intro' => 'Mencatat barang yang diterima dari supplier. Stok bertambah otomatis di tempat yang Anda pilih.',
                'steps' => [
                    'Klik <b>Tambah Stok Masuk</b>, pilih supplier, lalu pilih <b>Masuk ke</b>: toko, online, atau gudang.',
                    'Scan barcode barang, atau ketik nama/SKU lalu tekan Enter. Barang yang discan dua kali jumlahnya bertambah satu.',
                    'Isi jumlah dan harga beli, lalu scan barang berikutnya. Enter memindahkan kursor ke kolom berikutnya.',
                    'Klik <b>Simpan Stok Masuk</b>, lalu <b>Cetak Label</b>. Jumlah label sudah terisi sesuai barang yang masuk dan bisa diubah.',
                ],
                'tips' => [
                    'Barcode belum terdaftar? Form <b>Barang baru</b> terbuka otomatis, dan setelah disimpan barangnya langsung masuk daftar. Untuk barang tanpa barcode, klik <b>Tambah barang baru</b> di atas kotak scan.',
                    'Salah input? Edit stok masuknya. Sistem hanya menambah atau mengurangi selisihnya.',
                ],
            ],
            [
                'id' => 'penyesuaian', 'icon' => 'fas fa-sliders-h', 'title' => 'Opname & Penyesuaian Stok', 'roles' => $admins, 'route' => 'stock-opname.create',
                'intro' => 'Mencocokkan stok dengan hitungan fisik, atau mencatat barang rusak, kedaluwarsa, hilang, dan ditemukan. Satu form untuk toko, online, dan gudang.',
                'steps' => [
                    'Buka <b>Stok</b>, pilih tab <b>Opname &amp; Penyesuaian</b>, lalu pilih lokasinya.',
                    'Untuk opname, biarkan pilihan <b>Hasil hitung (opname)</b>. Scan barang dan ketik jumlah fisiknya; selisihnya dihitung otomatis.',
                    'Untuk barang rusak, kedaluwarsa, hilang, atau ditemukan, pilih alasannya lalu ketik berapa yang berkurang atau bertambah.',
                    'Klik <b>Simpan Stok</b>. Beberapa barang bisa disimpan sekaligus.',
                ],
                'tips' => [
                    'Kalau ada barang yang terjual saat Anda menghitung, sistem meminta barang itu dihitung ulang supaya angkanya tidak salah.',
                ],
            ],
            [
                'id' => 'pindah-stok', 'icon' => 'fas fa-right-left', 'title' => 'Pindah Stok', 'roles' => $admins, 'route' => 'stock-transfers.create',
                'intro' => 'Memindahkan barang antar lokasi, misalnya dari gudang ke toko.',
                'steps' => [
                    'Buka <b>Stok</b>, pilih tab <b>Pindah Stok</b>, lalu pilih asal dan tujuannya.',
                    'Scan atau cari barang, isi jumlahnya, lalu klik <b>Simpan Pindah Stok</b>.',
                ],
                'tips' => [
                    'Salah pindah? Batalkan dari <b>Riwayat pindah stok</b>; stoknya kembali ke tempat asal.',
                ],
            ],
            [
                'id' => 'kartu-stok', 'icon' => 'fas fa-clipboard-list', 'title' => 'Riwayat Stok (Kartu Stok)', 'roles' => $admins, 'route' => 'stock-card.index',
                'intro' => 'Riwayat keluar-masuk setiap barang: stok awal, stok masuk, penjualan, pembatalan, dan penyesuaian.',
                'steps' => [
                    'Pilih barang dan periode tanggal.',
                    'Lihat <b>Saldo Awal Periode</b>, setiap pergerakan beserta referensi dan pengguna yang melakukannya, dan <b>Stok Sekarang</b>.',
                ],
                'tips' => ['Gunakan Kartu Stok untuk menelusuri penyebab stok yang tidak cocok dengan hitungan fisik.'],
            ],
            [
                'id' => 'barcode', 'icon' => 'ni ni-camera-compact', 'title' => 'Barcode & Label', 'roles' => $all, 'route' => 'barcodes.index',
                'intro' => 'Membuat barcode untuk barang dan mencetak label tempel.',
                'steps' => [
                    'Cari barang, atau scan barcode dari kemasan untuk mengecek barang apa itu.',
                    '<b>Admin:</b> klik <b>Buat Barcode untuk Semua</b> untuk membuat barcode semua barang yang belum punya (barang yang sudah punya tidak diubah), atau buat per barang lewat tombol di barisnya. Barcode yang salah bisa dihapus dengan tanda ×.',
                    'Untuk mencetak, centang barang di tabel, isi <b>Jumlah Label</b>, lalu klik <b>Cetak label</b>.',
                ],
                'tips' => ['Barang tanpa barcode tidak bisa dicentang untuk dicetak. Buat barcodenya terlebih dahulu.'],
            ],
        ],
        'Laporan' => [
            [
                'id' => 'laporan', 'icon' => 'ni ni-chart-pie-35', 'title' => 'Laporan', 'roles' => $super, 'route' => 'reports.index',
                'intro' => 'Laporan resmi dengan kop toko dan logo, siap dicetak atau diunduh sebagai PDF.',
                'steps' => [
                    'Cara tercepat: di panel <b>Laporan Penjualan Cepat</b>, pilih tanggal (Harian), bulan (Bulanan), atau tahun (Tahunan), lalu klik <b>Buat</b>.',
                    'Untuk laporan lain (Laba Kotor, Barang Terlaris, per Kategori, Performa Kasir, Stok, Stok Menipis), klik <b>Laporan Baru</b>, pilih jenis dan periodenya.',
                    'Di halaman hasil, gunakan <b>Download PDF</b>, <b>Cetak</b>, atau <b>Export CSV</b> (untuk diolah di Excel).',
                    'Laporan yang pernah dibuat tersimpan di daftar <b>Laporan Terbaru</b> dan bisa dibuka lagi.',
                ],
                'table' => [
                    'head' => ['Laporan', 'Isi'],
                    'rows' => [
                        ['Harian', 'Rincian setiap transaksi dalam satu hari, jam tersibuk, transaksi terbesar.'],
                        ['Bulanan', 'Rekap per tanggal (termasuk hari tanpa penjualan) dan hari penjualan tertinggi.'],
                        ['Tahunan', 'Rekap per bulan Januari–Desember dan bulan penjualan tertinggi.'],
                        ['Laba Kotor', 'Penjualan bersih dikurangi HPP per barang, lengkap dengan margin.'],
                    ],
                ],
                'tips' => [
                    'Laporan adalah <b>potret data saat dibuat</b>. Jika ada transaksi baru atau pembatalan setelahnya, buat laporan baru.',
                    'Penjualan Bersih = Penjualan Kotor − Diskon. Laba Kotor = Penjualan Bersih − HPP. Transaksi yang dibatalkan tidak dihitung.',
                ],
            ],
        ],
        'Pengaturan & Administrasi' => [
            [
                'id' => 'notifikasi', 'icon' => 'fas fa-bell', 'title' => 'Notifikasi', 'roles' => $all, 'route' => 'notifications.index',
                'intro' => 'Pemberitahuan penting muncul di ikon lonceng kanan atas.',
                'steps' => [
                    'Klik ikon lonceng untuk melihat notifikasi terbaru. Angka merah menunjukkan yang belum dibaca.',
                    'Klik notifikasi untuk membuka halaman terkait, atau <b>Tandai semua dibaca</b>.',
                ],
                'tips' => [
                    'Contoh notifikasi: stok menipis, pendaftaran pengguna baru, akun disetujui, dan transaksi offline yang perlu ditinjau.',
                    '<b>Admin:</b> selama ada barang habis atau di bawah stok minimum, peringatan <b>Stok Perlu Diisi</b> selalu tampil paling atas. Peringatan ini hilang sendiri setelah stok diisi lewat Stok Masuk atau Opname, jadi tidak bisa ditandai dibaca.',
                ],
            ],
            [
                'id' => 'profil', 'icon' => 'ni ni-single-02', 'title' => 'Profil Saya', 'roles' => $all, 'route' => 'profile',
                'intro' => 'Mengubah data akun Anda sendiri.',
                'steps' => ['Buka Profil Saya, lalu ubah nama atau email.', 'Untuk mengganti password, isi password lama, password baru, dan konfirmasinya, lalu simpan.'],
                'tips' => ['Gunakan password yang kuat dan jangan berbagi akun. Setiap tindakan tercatat atas nama akun Anda.'],
            ],
            [
                'id' => 'pengaturan', 'icon' => 'ni ni-settings-gear-65', 'title' => 'Pengaturan Sistem', 'roles' => $admins, 'route' => 'settings.index',
                'intro' => 'Pengaturan toko yang berlaku untuk seluruh aplikasi.',
                'steps' => [
                    '<b>Toko:</b> nama, alamat, telepon, dan Instagram. Tampil di struk, invoice, dan kop laporan.',
                    '<b>Struk:</b> teks header & footer, nama printer, dan cetak struk otomatis setelah transaksi.',
                    '<b>Kasir:</b> maksimal diskon kasir (%) dan wajib buka shift sebelum bertransaksi.',
                    '<b>Stok:</b> batas stok minimum dan notifikasi stok menipis.',
                    'Klik <b>Simpan</b> setelah mengubah pengaturan.',
                ],
                'tips' => ['Isi "Maksimal Diskon Kasir" dengan 0 bila kasir tidak boleh memberi diskon sama sekali.'],
            ],
            [
                'id' => 'pengaturan-invoice', 'icon' => 'fas fa-file-invoice', 'title' => 'Pengaturan Invoice', 'roles' => $super, 'route' => 'invoice-settings.index',
                'intro' => 'Mengubah teks yang tercetak di invoice.',
                'steps' => [
                    'Ubah judul invoice, awalan nomor invoice, kalimat pembuka, info pembayaran (mis. nomor rekening), catatan/syarat & ketentuan, teks tanda tangan, dan footer.',
                    'Atur juga apakah nama kasir ditampilkan di invoice. Kosongkan sebuah teks untuk menyembunyikan bagian tersebut.',
                    'Pratinjau di sebelah kanan berubah langsung saat Anda mengetik. Klik <b>Simpan</b> bila sudah sesuai.',
                ],
                'tips' => ['Data toko (nama, alamat, telepon) diambil dari Pengaturan Sistem, bukan dari halaman ini.'],
            ],
            [
                'id' => 'pengguna', 'icon' => 'fas fa-users-cog', 'title' => 'Manajemen User', 'roles' => $super, 'route' => 'user-management.index',
                'intro' => 'Mengelola akun pengguna dan hak aksesnya.',
                'steps' => [
                    'Pendaftar baru muncul dengan status <b>menunggu</b>. Klik <b>Setujui</b> atau <b>Tolak</b>. Pengguna mendapat notifikasi hasilnya.',
                    'Klik <b>Tambah User</b> untuk membuat akun langsung, lalu pilih perannya: Kasir, Admin, atau Super Admin.',
                    'Karyawan berhenti? <b>Nonaktifkan</b> akunnya agar tidak bisa login, tanpa menghapus riwayat transaksinya.',
                ],
                'tips' => ['Akun Super Admin dilindungi: tidak bisa dinonaktifkan atau dihapus.'],
            ],
            [
                'id' => 'audit', 'icon' => 'fas fa-user-shield', 'title' => 'Audit Log', 'roles' => $super, 'route' => 'audit-logs.index',
                'intro' => 'Catatan siapa mengubah apa dan kapan: data barang, harga, stok, pengaturan, pengguna, dan pembatalan transaksi.',
                'steps' => [
                    'Filter berdasarkan <b>Pengguna</b>, <b>Aksi</b>, atau <b>Data</b>.',
                    'Buka sebuah catatan untuk melihat nilai sebelum dan sesudah perubahan.',
                ],
                'tips' => ['Gunakan Audit Log saat ada perubahan harga atau stok yang tidak dikenali.'],
            ],
        ],
    ];

    // Only the guides for features this user can use
    $groups = collect($groups)
        ->map(fn ($guides) => collect($guides)->filter(fn ($g) => in_array($role, $g['roles'])))
        ->filter(fn ($guides) => $guides->isNotEmpty());
@endphp

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card mb-4 bg-gradient-dark">
                <div class="card-body p-4 d-flex flex-wrap align-items-center gap-3">
                    <img src="{{ asset('img/yourstudio.png') }}" alt="" style="width:64px;height:64px;object-fit:contain;background:#fff;border-radius:12px;padding:4px">
                    <div class="flex-grow-1">
                        <h4 class="text-white mb-1">Panduan Penggunaan</h4>
                        <p class="text-white opacity-8 mb-0 text-sm">
                            Cara memakai setiap fitur, langkah demi langkah. Panduan di bawah disesuaikan dengan peran Anda:
                            <span class="badge bg-white text-dark">{{ $roleNames[$role] ?? $role }}</span>
                        </p>
                    </div>
                    <div style="min-width:240px;flex:0 1 320px">
                        <input type="search" id="guideSearch" class="form-control" placeholder="Cari panduan, mis. diskon, shift, PDF..." aria-label="Cari panduan">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        {{-- Table of contents --}}
        <div class="col-lg-3 d-none d-lg-block">
            <div class="card position-sticky" style="top: 90px">
                <div class="card-body p-3">
                    <p class="text-xs text-uppercase font-weight-bolder opacity-7 mb-2">Daftar Isi</p>
                    @foreach($groups as $groupName => $guides)
                    <p class="text-xs font-weight-bold text-primary mb-1 mt-3">{{ $groupName }}</p>
                    <ul class="list-unstyled mb-0">
                        @foreach($guides as $g)
                        <li class="toc-item" data-target="{{ $g['id'] }}">
                            <a href="#{{ $g['id'] }}" class="text-sm text-dark d-block py-1">{{ $g['title'] }}</a>
                        </li>
                        @endforeach
                    </ul>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Guides --}}
        {{-- Positioned so the layout's absolute brown header background doesn't paint over the top of this column --}}
        <div class="col-lg-9 position-relative" style="z-index: 1">
            <div class="guide-toolbar mb-2">
                <div class="guide-hint">
                    <span class="guide-hint-icon"><i class="fas fa-hand-pointer"></i></span>
                    <div>
                        <div class="guide-hint-title">Pilih panduan yang ingin dibaca</div>
                        <div class="guide-hint-text">Klik judul untuk membuka penjelasan langkah demi langkah.</div>
                    </div>
                </div>
                <div class="guide-actions" role="group" aria-label="Buka atau tutup semua panduan">
                    <button type="button" id="expandAll"><i class="fas fa-angle-double-down"></i> Buka semua</button>
                    <button type="button" id="collapseAll"><i class="fas fa-angle-double-up"></i> Tutup semua</button>
                </div>
            </div>
            @foreach($groups as $groupName => $guides)
            <h6 class="text-uppercase text-xs font-weight-bolder opacity-7 mb-3 mt-4 guide-group">{{ $groupName }}</h6>
            @foreach($guides as $g)
            <div class="card mb-3 guide-card" id="{{ $g['id'] }}" style="scroll-margin-top: 90px">
                {{-- Header is the dropdown toggle; the explanation below stays hidden until it is clicked --}}
                <div class="card-header p-3 d-flex flex-wrap align-items-center gap-3 guide-toggle" role="button" tabindex="0"
                     aria-expanded="false" aria-controls="{{ $g['id'] }}-body">
                    <div class="icon icon-shape bg-gradient-primary shadow-primary text-center rounded-circle">
                        <i class="{{ $g['icon'] }} text-lg opacity-10 text-white" aria-hidden="true"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="mb-0">{{ $g['title'] }}</h6>
                        <div>
                            @foreach($g['roles'] as $r)
                            <span class="badge badge-sm bg-light text-dark">{{ $roleNames[$r] }}</span>
                            @endforeach
                        </div>
                    </div>
                    @if($g['route'] && Route::has($g['route']))
                    <a href="{{ route($g['route']) }}" class="btn btn-outline-primary btn-sm mb-0 guide-open">
                        Buka <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                    @endif
                    <i class="fas fa-chevron-down text-secondary guide-chevron" aria-hidden="true"></i>
                </div>
                <div class="card-body pt-0 guide-body" id="{{ $g['id'] }}-body" hidden>
                    <p class="text-sm mb-3">{{ $g['intro'] }}</p>

                    <p class="text-xs text-uppercase font-weight-bolder opacity-7 mb-2">Langkah-langkah</p>
                    <ol class="text-sm ps-3 mb-3 guide-steps">
                        @foreach($g['steps'] as $step)
                        <li class="mb-1">{!! $step !!}</li>
                        @endforeach
                    </ol>

                    @if(!empty($g['table']))
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0 text-sm">
                            <thead>
                                <tr>
                                    @foreach($g['table']['head'] as $h)
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">{{ $h }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($g['table']['rows'] as $row)
                                <tr>
                                    <td class="font-weight-bold text-nowrap">{{ $row[0] }}</td>
                                    <td style="white-space:normal">{{ $row[1] }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif

                    @if(!empty($g['tips']))
                    <div class="rounded-3 p-3 mb-0" style="background:#fff7ed;border-left:3px solid #f4645f">
                        <p class="text-xs text-uppercase font-weight-bolder mb-1" style="color:#f4645f"><i class="fas fa-lightbulb me-1"></i> Tips</p>
                        <ul class="text-sm ps-3 mb-0">
                            @foreach($g['tips'] as $tip)
                            <li class="mb-1">{!! $tip !!}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif
                </div>
            </div>
            @endforeach
            @endforeach

            <div class="card mb-4 d-none" id="guideEmpty">
                <div class="card-body text-center py-5 text-secondary">
                    <i class="fas fa-search fa-2x mb-2"></i>
                    <p class="mb-0">Tidak ada panduan yang cocok. Coba kata lain.</p>
                </div>
            </div>
        </div>
    </div>
</div>

@push('js')
<style>
    .guide-toggle { cursor: pointer; user-select: none; border-radius: 1rem; }
    .guide-toggle:hover h6 { color: #f4645f; }
    .guide-toggle:focus-visible { outline: 2px solid #f4645f; outline-offset: -2px; }
    .guide-chevron { transition: transform .2s; }
    .guide-card.open .guide-chevron { transform: rotate(180deg); }

    .guide-toolbar {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;
        background: #fff; border-radius: 1rem; padding: 14px 16px;
        box-shadow: 0 4px 16px rgba(0, 0, 0, .06);
        border-left: 4px solid #f4645f;
    }
    .guide-hint { display: flex; align-items: center; gap: 12px; }
    .guide-hint-icon {
        width: 40px; height: 40px; flex-shrink: 0; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        background: linear-gradient(135deg, #f4645f, #fb8c5a); color: #fff; font-size: 16px;
        box-shadow: 0 4px 10px rgba(244, 100, 95, .35);
        animation: guide-tap 2.4s ease-in-out infinite;
    }
    @keyframes guide-tap { 0%, 70%, 100% { transform: translateY(0); } 80% { transform: translateY(-3px); } 90% { transform: translateY(1px); } }
    .guide-hint-title { font-size: .875rem; font-weight: 700; color: #344767; line-height: 1.3; }
    .guide-hint-text { font-size: .8rem; color: #67748e; }
    .guide-actions { display: inline-flex; background: #f4f5f7; border-radius: 999px; padding: 4px; gap: 4px; }
    .guide-actions button {
        border: 0; background: transparent; color: #67748e; font-size: .78rem; font-weight: 600;
        padding: 7px 14px; border-radius: 999px; transition: background .15s, color .15s, box-shadow .15s; white-space: nowrap;
    }
    .guide-actions button:hover { background: #fff; color: #f4645f; box-shadow: 0 2px 6px rgba(0, 0, 0, .08); }
    .guide-actions button:focus-visible { outline: 2px solid #f4645f; outline-offset: 1px; }
    @media (prefers-reduced-motion: reduce) { .guide-hint-icon { animation: none; } }
    @media (max-width: 575px) { .guide-actions { width: 100%; } .guide-actions button { flex: 1; } }
</style>
@endpush

@push('js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('guideSearch');
    const cards = Array.from(document.querySelectorAll('.guide-card'));
    const groups = Array.from(document.querySelectorAll('.guide-group'));

    function setOpen(card, open) {
        card.classList.toggle('open', open);
        card.querySelector('.guide-body').hidden = !open;
        card.querySelector('.guide-toggle').setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    cards.forEach(function (card) {
        const toggle = card.querySelector('.guide-toggle');
        toggle.addEventListener('click', function (e) {
            if (e.target.closest('.guide-open')) return; // the "Buka" link goes to the feature, it doesn't toggle
            setOpen(card, !card.classList.contains('open'));
        });
        toggle.addEventListener('keydown', function (e) {
            if ((e.key === 'Enter' || e.key === ' ') && !e.target.closest('.guide-open')) {
                e.preventDefault();
                setOpen(card, !card.classList.contains('open'));
            }
        });
    });

    document.getElementById('expandAll').addEventListener('click', function () {
        cards.forEach(function (card) { if (!card.classList.contains('d-none')) setOpen(card, true); });
    });
    document.getElementById('collapseAll').addEventListener('click', function () {
        cards.forEach(function (card) { setOpen(card, false); });
    });

    // Table of contents and links to #id: open that guide
    function openFromHash() {
        const card = location.hash && document.getElementById(location.hash.slice(1));
        if (card && card.classList.contains('guide-card')) {
            setOpen(card, true);
            card.scrollIntoView({ block: 'start' });
        }
    }
    window.addEventListener('hashchange', openFromHash);
    openFromHash();
    // Clicking the same entry twice doesn't change the hash, so open it here too
    document.querySelectorAll('.toc-item a').forEach(function (link) {
        link.addEventListener('click', function () {
            setOpen(document.getElementById(link.closest('.toc-item').dataset.target), true);
        });
    });

    // Filter guides by any word in their text; hide group headings with no match left
    search.addEventListener('input', function () {
        const words = this.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        let shown = 0;
        cards.forEach(function (card) {
            const text = card.textContent.toLowerCase();
            const match = words.every(function (w) { return text.includes(w); });
            card.classList.toggle('d-none', !match);
            // While searching, show the explanation of every match; clearing the search closes them again
            setOpen(card, match && words.length > 0);
            document.querySelectorAll('.toc-item[data-target="' + card.id + '"]').forEach(function (li) { li.classList.toggle('d-none', !match); });
            if (match) shown++;
        });
        groups.forEach(function (heading) {
            let el = heading.nextElementSibling, any = false;
            while (el && el.classList.contains('guide-card')) {
                if (!el.classList.contains('d-none')) any = true;
                el = el.nextElementSibling;
            }
            heading.classList.toggle('d-none', !any);
        });
        document.getElementById('guideEmpty').classList.toggle('d-none', shown > 0);
    });
});
</script>
@endpush
@endsection
