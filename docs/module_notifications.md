# Notifikasi WhatsApp dan Telegram

1. Daftarkan grup WhatsApp di **Grup WA**, atau chat pribadi/grup Telegram melalui **Telegram → Asisten Setup / Tujuan**. Hubungkan bot terlebih dahulu; master switch Telegram harus aktif.
2. Buka **Pusat Admin → Pengaturan Notifikasi** untuk mengaktifkan event, memilih ritme, interval, serta grup penerima WA/Telegram per event. Semua integrasi awalnya nonaktif. Maksimal 10 tujuan per event/kanal. Koneksi, token, dan status bot tetap dikelola di halaman WA atau Telegram.
3. **Self order / order online** baru dikirim otomatis oleh jadwal bot. Tidak perlu membuka kasir. Normalnya diperiksa tiap menit; banyaknya antrean dapat menambah waktu. Order lama sebelum aktivasi tidak dikirim. Mengganti tujuan / mengaktifkan ulang tidak menyiarkan ulang order lama.
4. **Pengajuan PO/SR divisi**: simpan pengajuan, lalu gunakan **Kirim WA / Kirim Telegram** di daftar atau detail. Penerima mengikuti pengaturan admin. Klik ulang untuk isi yang sama tidak menggandakan kiriman; revisi pengajuan dapat dibagikan kembali.
5. Periksa **Status 30 notifikasi terakhir** di pengaturan. *Menunggu* berarti belum terkirim; *Gagal* dapat dicoba kembali; *Belum pasti* perlu diperiksa di chat tujuan dan tidak dicoba ulang otomatis.

Notifikasi berisi ringkasan dan tautan aplikasi yang tetap membutuhkan login, bukan bukti pembayaran. Hak pengguna dan lisensi modul tetap berlaku. Mematikan integrasi tidak menarik pesan yang sudah terkirim.

Catatan PDF pengajuan PO/SR: kolom stok memakai pembacaan yang sama dengan PDF unduhan, termasuk saldo divisi/gudang dalam satuan isi dan catatan item. Jika sebelumnya menerima PDF yang salah menandai semua item “Tidak terkait bahan baku”, tekan **Kirim WA** lagi untuk versi perbaikan. Pesan/PDF lama tidak berubah otomatis; klik ulang versi baru tetap dilindungi dari kiriman ganda.

## Kirim PDF Daily Sales ke WhatsApp

1. Di **WA → Pengaturan → Notifikasi**, aktifkan **Daily Sales (PDF)**, centang grup penerima, lalu simpan. Pengaturan modul lainnya tidak perlu diubah.
2. Buka **POS → Laporan → Daily Sales**, pilih tanggal dan outlet, lalu klik **Tampilkan**.
3. Klik **Kirim WA (PDF)** dan konfirmasi. PDF mengikuti tanggal/outlet laporan yang ditampilkan (bukan filter yang baru diketik tetapi belum diterapkan).
4. Periksa **Status 30 notifikasi terakhir** di pengaturan WA. Pesan “masuk antrean” belum berarti sudah diterima; worker bot yang sudah ada akan mengirimkannya.

Ini pengiriman manual, bukan jadwal harian otomatis. Laporan dengan data sama tidak dikirim ganda. Bila data laporan berubah, tombol membuat snapshot PDF baru. PDF yang sudah dikirim tidak berubah mengikuti transaksi berikutnya. Bila hasil pengiriman belum pasti, periksa chat dahulu; jangan memaksa pengiriman ulang.

Tombol nonaktif berarti pengaturan/tujuan/lisensi atau tabel lampiran belum siap. Pembuatan PDF server memakai Google Chrome pada Linux dan penyimpanan lampiran WA yang sama dengan pengajuan divisi. Tidak ada SQL baru untuk Daily Sales; dukungan lampiran existing memerlukan `2026-09-23b_module_notification_pdf_attachment.sql` **sudah terpasang**. Jangan menjalankannya ulang tanpa memeriksa kolom karena SQL existing tersebut bukan replay-safe.

**Grup WA aktif/nonaktif:** status di menu Grup WA mengatur bot membalas chat masuk, bukan penerima notifikasi modul. Semua grup terdaftar ditampilkan pada checklist notifikasi; grup nonaktif tetap dapat menerima jika dicentang dan modul diaktifkan. Hapus centang atau matikan modul untuk menghentikan notifikasi. Grup tanpa ID valid tetap terlihat dengan keterangan perbaikan, tetapi belum bisa dipilih. Bot tetap harus menjadi anggota grup dan dapat mengirim pesan.

**Tab pengaturan WA:** Notifikasi untuk penerima/modul/riwayat; Koneksi & QR untuk menyambungkan akun; Pengujian untuk cek koneksi; Teknis & pemulihan untuk admin mengelola proses bot. Tab yang terakhir dibuka dipertahankan setelah menyimpan.

**WA pribadi:** pengiriman pribadi masih dikunci oleh perlindungan akun yang sudah ada. Gunakan grup WA, atau chat pribadi/grup Telegram. Nomor WA dapat disimpan ketika integrasi nonaktif, tetapi belum dapat diaktifkan untuk kirim pribadi. Jangan melewati pengunci aplikasi/engine atau mengganti credential sendiri.

## Jika belum terkirim

- WA: pastikan grup dicentang dan modul notifikasi aktif; tidak perlu mengaktifkan balasan chat grup. Telegram: tujuan dan master switch harus aktif. Pastikan bot terhubung dan izin mengirim di grup sesuai.
- Lihat indikator *Jadwal bot terakhir berjalan*. Bila belum terdeteksi atau sudah lama, minta admin memeriksa worker WA / Telegram sesuai panduan kanal.
- Admin: integrasi memakai worker existing `php index.php whatsapp api_schedule_run` dan `php index.php telegram run_due`, biasanya tiap menit. Tidak perlu jadwal duplikat. Gunakan PHP dan akun layanan aplikasi yang benar.
- Jika panel menyebut migrasi belum terpasang, pastikan migrasi dasar `2026-09-23a_module_notifications.sql`, scan-state `2026-10-07c_module_notification_report_scan_state.sql`, dan delivery policy `2026-10-07d_notification_delivery_policy.sql` terpasang pada target instalasi yang tepat. Jangan mengimpor semua SQL, mereset data, atau mengulang clean installer.
- Jangan menyimpulkan pesan diterima hanya karena masuk antrean. Untuk hasil ambigu, periksa chat agar tidak mengirim duplikat.

## Katalog Laporan Otomatis

Setiap kejadian di bawah mempunyai sakelar dan daftar tujuan terpisah pada halaman Notifikasi WA maupun Telegram. Pengiriman tetap melalui worker kanal yang sudah berjalan; tidak menambah cron baru. Matikan toggle atau hilangkan grup untuk menghentikan pengiriman ke tujuan tersebut. Pengaturan baru tidak mengirim histori secara massal.

Untuk pemasangan lama, pastikan migrasi dasar notifikasi, `2026-10-07c_module_notification_report_scan_state.sql`, dan `2026-10-07d_notification_delivery_policy.sql` sudah diterapkan. Scan-state menjaga laporan berat tidak dihitung setiap menit; delivery policy menyimpan mode/interval dan jadwal antrean.

Laporan kondisi hanya dibuat ketika query menemukan data yang perlu ditindaklanjuti. Kondisi sehat/kosong tidak menghasilkan pesan “tidak ada masalah”; bila data sumber tidak tersedia, laporan terkait dilewati.

Halaman baru **Pusat Admin → Pengaturan Notifikasi** mengelola event, status aktif, tujuan grup, mode, dan interval per channel. **Real-time** berarti dikirim pada siklus worker berikutnya. **Berkala** menahan event transaksi ke batas interval berikutnya. Untuk event absensi/inventory, interval mengatur pemeriksaan/pengulangan; laporan Inventory Health memakai batas minimum 15 menit agar tidak membebani database. Perubahan pengaturan hanya berlaku untuk event baru, antrean yang sudah dibuat mempertahankan jadwalnya.

| Laporan | Pemicu / isi | Ritme dan catatan |
| --- | --- | --- |
| Absensi masuk belum tercatat | Pegawai aktif (`org_employee.is_active=1`) dengan jadwal sejak awal bulan berjalan yang sudah melewati batas toleransi dan belum memiliki `checkin_at`. | Hari berjalan diingatkan berkala sampai jam pulang, dan tetap mendapat satu alert jika baru terdeteksi setelah shift berakhir. Jadwal sebelumnya di bulan yang sama dirangkum paling banyak sekali sehari; koreksi isi dapat memicu revisi pada hari yang sama. Shift tanpa jadwal tidak dianggap bolong. |
| Absensi pulang belum tercatat | Pegawai aktif (`org_employee.is_active=1`) dengan jadwal sejak awal bulan berjalan yang sudah berakhir tetapi `checkout_at` belum tercatat. | Hari berjalan diperiksa mulai jam pulang dan dapat diingatkan berkala. Jadwal sebelumnya di bulan yang sama dirangkum paling banyak sekali sehari. Shift lintas tengah malam tetap memakai tanggal jadwalnya. |
| Pengajuan absensi menunggu verifikasi | Jumlah `att_pending_request` berstatus PENDING. | Default 60 menit; mode real-time melaporkan saat jumlah/ID pengajuan berubah. Detail tetap dibuka di aplikasi. |
| Mismatch saldo stok dan lot | Selisih quantity/value saldo dengan lot FIFO dari Inventory Health, bahan baku dan component. | Default harian; interval minimum 15 menit. Ini indikator audit, bukan instruksi menjalankan repair otomatis. |
| Defisit stok aktif | Defisit OPEN dengan `qty_remaining` positif. | Default setiap 60 menit, berisi jumlah baris, total sisa quantity/nilai, serta rincian nama barang, domain, divisi/lokasi, qty tersisa, tanggal, catatan dan referensi sumber (dibatasi agar muat di pesan). |
| Produk POS habis / terbatas | Availability cache POS berstatus OUT atau LIMITED, tidak dirty, dan master produk masih aktif (`mst_product.is_active=1`). | Default setiap 60 menit; pesan merinci produk, kode, outlet, estimasi qty, dan kendala utama. Jika tidak ada produk aktif dalam status tersebut, pesan tidak dikirim. |
| Selisih ketersediaan GrabFood | Snapshot GrabFood yang diimpor menunjukkan status item berbeda dengan availability POS yang masih segar dan tidak dirty. | Default setiap 60 menit; hanya transisi mismatch baru yang dikirim. Item tidak terpetakan atau cache POS stale/dirty ditandai untuk audit, bukan dianggap cocok/berbeda. Tahap awal memakai impor CSV dan bersifat audit-only; tidak mengubah menu GrabFood. |
| Stok lot mengendap | Lot OPEN dengan saldo positif, umur penerimaan minimal 30 hari. | Ringkasan memuat jumlah lot, nilai tercatat, serta rincian maksimal 8 lot terbesar: nama/kode barang, lot, lokasi/divisi, qty, umur, dan nilai. Ambang 30 hari adalah definisi awal, belum konfigurabel. |
| Stok mendekati kedaluwarsa | Lot OPEN bersaldo positif yang expiry date-nya hari ini sampai 7 hari ke depan. | Ringkasan harian dengan rincian maksimal 10 lot: item, lokasi/divisi, qty, tanggal kedaluwarsa dan nilai; lot tanpa tanggal kedaluwarsa tidak dihitung. |
| Adjustment stok diposting | Adjustment bahan baku dan component berstatus POSTED pada tanggal hari ini. | Default setiap 60 menit; berisi dokumen, lokasi, pelaku, item, snapshot sistem/fisik, perubahan qty, alasan, dan catatan. Isi yang sama tidak dikirim berulang; perubahan data menghasilkan revisi pesan. Jika hari ini kosong, tidak ada pesan. |
| Self order / order online | Order baru yang memenuhi status kirim. | Diperiksa worker, bukan laporan ringkasan; order lama tidak dikirim saat aktivasi. |
| Transaksi POS masuk | Order kasir berstatus CONFIRMED, PAID_PARTIAL, PAID, IN_KITCHEN, READY, atau SERVED. | Hanya order CASHIER baru setelah notifikasi diaktifkan; bukan konfirmasi pembayaran/refund. |
| Pengajuan PO/SR divisi | Pengajuan terkirim/terverifikasi. | Dikirim manual dari tombol pada detail/daftar, bukan broadcast otomatis. |
| Pengajuan pengadaan tertunda | Request divisi atau store request berstatus SUBMITTED lebih dari 2 jam. | Ringkasan periodik dengan nomor dokumen, divisi/lokasi dan waktu pengajuan (maksimal 8 per tipe). |
| Sesi kasir terlalu lama terbuka | Sesi OPEN lebih dari 16 jam. | Peringatan untuk diperiksa manual, tidak menutup sesi otomatis. |
| Daily Sales PDF (WA) | Snapshot laporan Daily Sales yang dipilih. | Manual; Telegram tidak menerima jenis lampiran ini saat ini. |
| Gangguan availability POS | Queue FAILED/terlambat, cache dirty atau OUT/LIMITED lama, serta mismatch probe 24 jam. | Mismatch cache/live hanya bisa diketahui setelah probe dijalankan; link menuju availability queue. |
| Kegagalan stock commit POS | Runtime job/snapshot gagal dalam 24 jam atau job tertahan lebih dari 10 menit. | Tidak menjalankan retry/repair otomatis; link menuju audit commit. |
| Saldo stok negatif | Closing bulanan bahan baku/component bulan berjalan bernilai minus. | Ringkasan berkala memisahkan jumlah profil bahan baku/component dan merinci item, divisi/lokasi, qty minus dan nilai (maksimal 8 per domain). |
| Nilai pemakaian/HPP melonjak | Nilai OUT bulan berjalan dibandingkan rerata harian tiga bulan sebelumnya. | Memerlukan data historis; memicu jika nilai berjalan minimal Rp100.000 dan lebih dari 150% baseline prorata. Ini HPP issue ledger, bukan HPP penjualan POS. |
| Waste melonjak | Waste, spoilage, dan process loss bahan/component dibandingkan baseline harian tiga bulan sebelumnya. | Ambang minimum Rp100.000 dan 150% baseline prorata. |
| Konsumsi tanpa issue cocok | Commit POS 24 jam terakhir memiliki committed quantity tetapi referensi movement tidak tersedia. | Rincian hingga 10 order/commit terbaru, outlet, sumber material/component/divisi dan qty. Ini indikator audit recipe/issue, bukan repair otomatis. |
| Periode opname/rekonsiliasi tertunda | `inv_stock_period` bulan sebelumnya belum CLOSED. | Ini memakai status periode sebagai proksi; tidak menganggap tidak adanya baris opname sebagai bukti pasti opname tertunda. |
| Hutang jatuh tempo | Payable terbuka/parsial yang jatuh tempo dalam 7 hari atau sudah lewat. | Berisi jumlah dokumen, jumlah terlambat, dan total sisa. |
| Selisih rekonsiliasi rekening | Rekonsiliasi berumur lebih dari sehari belum selesai dan masih memiliki selisih/baris terbuka. | Minta pemeriksaan manual; tidak membuat mutasi koreksi otomatis. |

### Aturan Absensi dan batasan

Pemeriksaan memakai jadwal bulan berjalan sampai tanggal hari ini, hanya pegawai aktif (`is_active=1`), toleransi `grace_late_minute`, dan timestamp attendance. Pegawai tanpa jadwal pada tanggal tersebut tidak masuk laporan. Untuk hari berjalan, bucket interval mencegah kiriman berulang setiap menit dan pegawai yang sudah melengkapi timestamp otomatis hilang. Jadwal sebelumnya di bulan yang sama yang masih bolong digabung dalam ringkasan; jadwal yang sudah diperbaiki otomatis hilang dari laporan berikutnya. Shift overnight mengikuti waktu akhir pada hari berikutnya.

Laporan inventory memakai data operasional yang ada dan tidak mengubah stok. Mismatch memakai Inventory Health untuk bulan berjalan; laporan ini hanya meminta pemeriksaan, tidak menjalankan repair. Defisit tidak sama dengan produk POS habis: defisit adalah catatan pemakaian/issue yang belum tertutup, sedangkan OUT/LIMITED adalah ketersediaan produk jual di cache POS. Nilai lot mengendap/kedaluwarsa adalah estimasi `qty_balance × unit_cost`, bukan nilai akuntansi final. Pesan laporan dibangun dengan URL aplikasi kanonis; worker CLI juga menormalkan tautan localhost pada antrean berstatus PENDING sebelum pengiriman. Pesan SENT/UNKNOWN tidak ditulis ulang atau dikirim ulang otomatis.

### Kandidat pengembangan berikutnya

Kategori berikut belum mempunyai pemicu notifikasi otomatis:

- Absensi terlambat, pulang terlalu awal, lembur belum disetujui, pola alpha berulang, dan jadwal tanpa data absensi.
- Selisih kas shift, setoran terlambat, refund/void besar, transaksi POS tanpa pembayaran cocok, dan pembayaran online tertunda.
- Penerimaan parsial PO yang lama dan perubahan harga beli di luar toleransi.
- Payroll belum lengkap/berbeda dari estimasi, kontrak atau dokumen pegawai akan kedaluwarsa, serta anomali overtime.
- Backup gagal dan worker WA/Telegram berhenti. Worker hanya dapat memperingatkan jika masih aktif, jadi deteksi worker mati perlu heartbeat dari monitor eksternal.
- Receipt discrepancy memerlukan aturan toleransi per item/vendor; jumlah diterima yang berbeda dari sisa PO tidak otomatis berarti masalah karena penerimaan parsial memang valid.

Kategori-kategori ini sengaja belum dinyalakan otomatis: beberapa memerlukan aturan materialitas, kalender kerja, sumber data final, dan kebijakan privasi agar tidak menghasilkan alarm palsu atau membuka informasi gaji ke grup. Hindari mengirim nominal gaji atau data pribadi sensitif ke grup umum.
