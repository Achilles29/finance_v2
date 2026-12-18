# Rekonsiliasi Mutasi Rekening

Menu: Keuangan > Rekonsiliasi Mutasi (`/finance-reports/mutation-reconciliation`).

## Screening

Filter default adalah hari ini dan semua rekening. Gunakan rentang tanggal, rekening, arah, sumber, pencarian nota/keterangan, dan status untuk mempersempit daftar. Ringkasan arus masuk/keluar berdasarkan mutasi yang lolos filter; kelompok menampilkan seluruh anggotanya walaupun sebagian berada di luar filter. Pilih hingga 250 baris per halaman untuk settlement besar.

Nilai riil awal sama dengan nilai sistem, tetapi belum berarti telah diperiksa. Simpan mencatat hasil screening melalui AJAX tanpa membuat mutasi. Nilai yang sama diberi status Sesuai; nilai berbeda diberi status Ada selisih. Baris yang tidak diperiksa boleh dibiarkan tanpa perubahan.

## Settlement gabungan

Centang mutasi dengan rekening dan arah sama, misalnya pencarian `GRAB FOOD` pada tanggal penjualan. Klik Kelompokkan, lalu isi total riil dari rekening koran. Rincian transaksi sumber tetap dapat dibuka. Tanggal posting dapat berbeda dari tanggal sumber, misalnya tanggal cair esok hari. Reset membatalkan screening yang belum diposting dan mengembalikan anggota ke daftar individual.

## Posting

Selisih adalah dampak terhadap kas: untuk mutasi masuk, riil dikurangi sistem; untuk mutasi keluar, sistem dikurangi riil. Contoh masuk Rp100.000 dan riil Rp90.000 berarti selisih -Rp10.000. Pengeluaran Rp100.000 dan riil Rp90.000 berarti selisih +Rp10.000.

Posting membuat mutasi baru sebesar selisih dengan kategori laporan yang sesuai. Transfer membentuk pasangan IN/OUT atomik; tidak menambah pendapatan atau biaya. Promo dan komisi platform memerlukan referensi settlement lengkap dan rincian biaya yang sesuai dari Kontrol Keuangan, termasuk persetujuan jika kebijakan mengharuskan. Dana belum cair bukan biaya. Jangan posting jika selisih yang sama sudah diselesaikan dari modul lain.

Mutasi sumber tidak ditimpa. Setiap sumber hanya boleh menjadi satu baris/kelompok rekonsiliasi. Posting ulang, periode tutup, kategori/arah tidak cocok, saldo sumber tidak cukup, dan sumber yang sudah dibalik ditolak. Hasil posting tidak dapat diubah melalui halaman ini. Pembalikan mutasi tertaut settlement menggunakan prosedur Kontrol Keuangan yang berlaku; halaman menandai jika posting telah dibalik.

## Implementasi

Migrasi `sql/2026-12-10a_finance_mutation_reconciliation.sql` menambah tabel header dan anggota, sidebar, serta izin awal berdasarkan Rekonsiliasi Kas. Hak akses selanjutnya dapat diatur melalui Role Matrix. Mutasi koreksi menggunakan klasifikasi `FINANCE_RECON`, transfer menggunakan `FINANCE_TRANSFER`, dan seluruh aksi tercatat di `aud_transaction_log` dengan aktor dan snapshot.
