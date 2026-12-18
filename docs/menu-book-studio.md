# Buku Menu Studio

Menu admin: Katalog & Menu Book > Buku Menu Studio (`/menu-book/studio`). Buku menu publik/lama tidak diubah.

Migrasi `sql/2026-12-11a_manual_menu_book.sql` menambahkan halaman, hak akses, dan tabel penyimpanan desain. Inisialisasi satu kali mengelompokkan produk aktif dengan foto lokal berdasarkan divisi dan kategori, tiga produk per halaman. Halaman terakhir suatu kategori boleh berisi satu atau dua produk. Tidak ada pengisian silang kategori atau duplikasi foto untuk memaksa tiga produk. Seed tidak mengulang setelah halaman diubah atau dihapus.

Editor memiliki tiga tab: Halaman (judul, divisi, kategori, urutan, brand, subjudul, footer), Produk (pilih master, ganti foto dari master, tambah/hapus/urutkan hingga enam item, edit nama, harga, deskripsi), Desain (layout editorial/grid/gallery, palet, warna bebas, artwork background dan intensitas, font, ukuran teks, crop/contain, logo, harga, deskripsi). Perubahan ini merupakan snapshot buku menu, bukan perubahan master produk. Foto mengikuti file foto master yang dipilih; jika file hilang, renderer memakai placeholder. Halaman dapat diduplikasi atau dimulai kosong.

Preview AJAX dan PDF berasal dari renderer GD yang sama. PDF A4 portrait menggunakan gambar 2480 x 3508 (sekitar 300 DPI), dicetak satu halaman per file. Simpan sebelum mengunduh PDF. Hak akses view/create/edit/delete/export mengikuti Role Matrix. Penyimpanan memakai revisi optimistis untuk mencegah perubahan yang saling menimpa.
