# Panduan Pengajuan Integrasi GrabFood - Namua Coffee

Tanggal pemeriksaan: 14 Oktober 2026.

Tujuan: menerima pemberitahuan order GrabFood ke WA/Telegram dan membandingkan ketersediaan menu GrabFood dengan stok sistem Namua.

## 1. Yang perlu Anda lakukan terlebih dahulu

1. Siapkan identitas merchant dan daftar outlet pada bagian 2.
2. Hubungi account manager Grab Anda, bila ada. Jika belum ada, gunakan bantuan di aplikasi GrabMerchant atau [Pusat Bantuan GrabMerchant Indonesia](https://help.grab.com/merchant/id-id/).
3. Sampaikan bahwa Namua menggunakan POS buatan sendiri dan ingin mengajukan integrasi GrabFood Partner API. Contoh pesannya ada pada bagian 3.
4. Minta diarahkan ke tim integrasi POS/GrabFood API. Catat nomor tiket, kontak penanggung jawab, serta tanggal tindak lanjut yang mereka berikan.
5. Minta jawaban atas pertanyaan pada bagian 4 sebelum menyepakati aktivasi outlet.
6. Setelah memperoleh jawaban, lanjutkan persiapan teknis pada bagian 5 bersama pengelola aplikasi.

Nama menu bantuan dan jalur pengajuan dapat berbeda menurut akun. Panduan ini tidak mengasumsikan adanya tombol API khusus di GrabMerchant atau persetujuan otomatis untuk setiap merchant.

## 2. Informasi yang perlu disiapkan

| Informasi | Yang perlu Anda isi |
| --- | --- |
| Nama brand | Namua Coffee, sesuaikan dengan nama terdaftar |
| Nama badan usaha/pemilik | Sesuai akun merchant |
| Nama toko per outlet | Salin nama yang tampil di GrabMerchant |
| Grab Merchant ID per outlet | Minta bantuan Grab jika belum mengetahui letaknya |
| Alamat dan kota outlet | Sesuai data merchant |
| Email dan telepon penanggung jawab | Kontak yang dapat dihubungi tim Grab |
| Sistem yang digunakan | POS dan inventory internal Namua, dikembangkan sendiri |
| Alamat aplikasi | Tentukan bersama pengelola aplikasi server mana yang menerima integrasi |
| Kebutuhan awal | Notifikasi order dan pembacaan ketersediaan menu |
| Rencana uji coba | Mulai dari satu outlet yang disepakati |

Siapkan daftar produk POS, nama menu di Grab, serta varian seperti hot/ice atau ukuran. Pencocokan nantinya membutuhkan ID item dan outlet yang benar, tidak hanya kesamaan nama.

## 3. Contoh pesan untuk pihak Grab

Isi bagian dalam tanda kurung siku sebelum mengirim:

```text
Subjek: Pengajuan integrasi GrabFood Partner API untuk POS internal Namua Coffee

Halo Tim Grab,

Kami dari Namua Coffee, merchant GrabFood dengan data:
Nama toko/outlet: [nama sesuai GrabMerchant]
Merchant ID: [ID merchant, atau mohon bantuan pengecekan]
Kota: [kota]
Penanggung jawab: [nama]
Email/telepon: [kontak]

Kami memiliki aplikasi POS dan inventory yang dikembangkan sendiri.
Kami ingin mengajukan integrasi resmi GrabFood Partner API untuk:
1. Menerima pemberitahuan order baru dan perubahan status order.
2. Membaca daftar menu, ID item/varian, dan ketersediaan menu terkini.
3. Membandingkan ketersediaan menu GrabFood dengan stok sistem internal.
4. Mengirim pengingat operasional ke grup internal WA/Telegram kami.

Tahap awal berfokus pada pemantauan. Kami ingin mengetahui apakah
integrasi tersebut bisa dilakukan tanpa mengubah alur penerimaan order
dan pengelolaan menu yang sedang berjalan di aplikasi GrabMerchant.

Mohon informasi:
- Apakah POS internal merchant dapat memperoleh akses langsung?
- Bagaimana proses pendaftaran, persyaratan, biaya, dan estimasinya?
- Bagaimana memperoleh akses uji coba, Client ID/Client Secret,
  dokumentasi, serta persetujuan akses produksi untuk outlet kami?
- Apakah tersedia API/event untuk MEMBACA status menu terkini,
  termasuk perubahan manual di GrabMerchant, bukan hanya mengirim
  pembaruan menu dari POS ke Grab?
- Apakah tersedia jumlah stok, atau hanya status tersedia/habis?

Mohon diarahkan ke tim yang menangani integrasi POS/GrabFood API.
Terima kasih.
```

## 4. Hal yang harus dikonfirmasi ke Grab

Minta jawaban tertulis agar pengembangan mengikuti kemampuan akses yang benar-benar diberikan.

| Pertanyaan | Mengapa diperlukan |
| --- | --- |
| Apakah POS internal dapat mendapat akses langsung, atau perlu mitra integrator? | Menentukan jalur pengajuan yang dapat dipakai Namua |
| Apakah ada biaya, kontrak, pengujian, atau syarat jumlah outlet? | Mengetahui persyaratan sebelum aktivasi |
| Apakah tersedia lingkungan uji coba dan kredensial produksi terpisah? | Memisahkan pengujian dari order pelanggan |
| Bagaimana outlet memberikan izin dan dihubungkan ke integrasi? | Kredensial aplikasi saja belum memastikan akses ke outlet tertentu |
| Apakah ada pemberitahuan order baru, diterima, dibatalkan, selesai, dan order terjadwal? | Menentukan pemicu notifikasi dan membedakan order masuk dari waktunya disiapkan |
| Apakah pemantauan bisa berjalan sambil penerimaan order tetap dilakukan di GrabMerchant? | Mengetahui perubahan alur kerja kasir sebelum mengaktifkan integrasi |
| Apakah API dapat membaca status menu yang sedang berlaku di Grab? | Diperlukan untuk membandingkan kondisi nyata, bukan hanya data yang pernah dikirim POS |
| Apakah perubahan manual di GrabMerchant bisa terbaca atau menghasilkan pemberitahuan? | Menangkap perbedaan akibat perubahan langsung oleh kasir |
| Apakah data mencakup jumlah stok atau hanya tersedia/habis? | Menentukan apakah yang dibandingkan jumlah atau status |
| Bagaimana memperoleh ID menu dan varian? | Memetakan item Grab ke produk POS yang tepat |
| Apakah status yang terbaca mempertimbangkan jam menu, toko tutup, dan varian wajib? | Menu tidak dapat dipesan belum tentu disebabkan stok habis |
| Berapa batas frekuensi pengambilan data dan perkiraan keterlambatannya? | Menentukan jadwal pemeriksaan yang sesuai |
| Bagaimana autentikasi webhook, pengiriman ulang, dan pemulihan saat koneksi putus? | Memastikan pemberitahuan sah dan tidak dikirim berulang sebagai order baru |

Khusus kontrol stok: kemampuan **memperbarui menu** tidak membuktikan bahwa tersedia kemampuan **membaca kondisi menu terkini**. Jika Grab tidak menyediakan pembacaan tersebut untuk akun kita, perbandingan otomatis belum dapat dipastikan.

## 5. Setelah memperoleh jawaban atau persetujuan

1. Sampaikan ke pengelola aplikasi nomor tiket, kontak tim integrasi, dokumentasi yang diberikan, daftar outlet, dan fitur yang disetujui.
2. Bedakan Merchant ID, Client ID, dan Client Secret. Merchant ID mengidentifikasi outlet; Client ID dan Client Secret digunakan aplikasi untuk memperoleh token akses. [Dokumentasi autentikasi Grab](https://github.com/grab/grabfood-api-sdk-python/blob/main/docs/GrabOauthRequest.md)
3. Simpan Client Secret/token melalui penyimpanan rahasia yang disiapkan pengelola aplikasi. Jangan menuliskannya di dokumen ini atau memasukkannya ke Git.
4. Jika diminta URL webhook, minta pengelola aplikasi menyiapkan endpoint HTTPS yang benar terlebih dahulu. URL halaman audit bukan URL webhook; jangan mendaftarkan alamat contoh.
5. Minta pengelola aplikasi menguji akses outlet, penerimaan pemberitahuan, dan pembacaan status menu dengan akses uji coba yang diberikan.
6. Lakukan uji operasional pada satu outlet bersama kasir dan tim Grab sesuai prosedur mereka.
7. Setelah hasilnya cocok, sepakati waktu aktivasi dan outlet berikutnya.

GitHub menyediakan SDK/kode bantu, bukan kredensial merchant. Contoh resmi SDK tetap menggunakan token akses pada permintaan API. [SDK resmi GrabFood](https://github.com/grab/grabfood-api-sdk-python)

### Daftar pemeriksaan sebelum dipakai harian

- [ ] Outlet Grab terhubung ke outlet POS yang benar.
- [ ] Menu dan varian terpetakan ke produk yang sesuai.
- [ ] Order uji tampil dengan nomor, outlet, item, jumlah, dan status yang benar.
- [ ] Notifikasi masuk ke grup internal yang dipilih dan tidak berulang saat pemberitahuan yang sama dikirim ulang.
- [ ] Perubahan status tersedia/habis di Grab terbaca, bila kemampuan tersebut disediakan.
- [ ] Data lama, koneksi gagal, dan item belum dipetakan ditandai belum dapat dibandingkan.
- [ ] Kasir memahami apakah alur menerima order atau mengelola menu berubah setelah integrasi.

## 6. Yang sudah dapat digunakan sambil menunggu akses

Pada pemeriksaan kode tanggal 14 Oktober 2026, aplikasi sudah memiliki halaman **Audit Stok GrabFood** di `/pos/grabfood-stock` dengan input snapshot CSV. Snapshot berarti salinan kondisi menu pada saat pemeriksaan; halaman ini belum mengambil data Grab secara otomatis.

Urutan penggunaan halaman yang sudah ada:

1. Buka `/pos/grabfood-stock`. Jika menu belum terlihat atau halaman tidak dapat diakses, minta admin memeriksa hak akses halaman `pos.grabfood.stock.audit` dan penerapan migrasi `sql/2026-10-09a_grabfood_stock_audit.sql`.
2. Pada **Merchant dan outlet**, pilih **Outlet POS**, isi **Grab Merchant ID** dan **Nama toko di Grab**, lalu klik **Simpan outlet**.
3. Pilih merchant yang akan diperiksa melalui pilihan **Audit outlet**.
4. Pada **Pemetaan produk**, pilih **Produk POS**, isi **Grab Item ID** serta **Nama item Grab**, lalu klik **Simpan mapping**. Gunakan ID yang benar dari sumber resmi; jika belum tersedia, minta data menu/ID kepada Grab.
5. Periksa status menu di GrabMerchant, lalu susun CSV sesuai format di bawah. Format ini adalah format impor aplikasi Namua; bukan jaminan GrabMerchant menyediakan ekspor dengan format yang sama.
6. Pastikan data Stock Live POS untuk outlet tersebut sudah diperbarui. Halaman audit hanya menerima cache POS yang tidak menunggu pembaruan dan berumur maksimal 15 menit. Minta operator Stock Live memperbaruinya jika diperlukan.
7. Tempel CSV pada **Impor snapshot GrabMerchant**, lalu klik **Periksa snapshot**.
8. Baca **Hasil snapshot terakhir** dan tindak lanjuti selisih di aplikasi merchant setelah mengecek penyebabnya.

Contoh CSV, ganti ID dan nama contoh dengan data sebenarnya:

```csv
grab_item_id,status,grab_item_name
ID-CONTOH-001,AVAILABLE,Dirty Latte Ice
ID-CONTOH-002,OUT_OF_STOCK,Dirty Latte Hot
ID-CONTOH-003,UNKNOWN,Menu Belum Diperiksa
```

Status yang dipakai: `AVAILABLE` = tersedia, `OUT_OF_STOCK` = habis/tidak tersedia, dan `UNKNOWN` = belum diketahui. Jangan isi `OUT_OF_STOCK` hanya karena item belum sempat diperiksa. Gunakan koma sebagai pemisah; nama yang mengandung koma harus diapit tanda petik ganda. Maksimal 3.000 item dan 1 MB per impor; Item ID tidak boleh duplikat.

| Hasil | Tindakan |
| --- | --- |
| Sesuai | Status pada snapshot sejalan dengan status POS yang dibandingkan |
| SELISIH | Periksa bahan, varian, pengaturan menu, dan kondisi merchant sebelum mengubah ketersediaan |
| Belum dipetakan | Lengkapi pemetaan item ke produk POS lalu periksa kembali |
| Tidak dapat dibandingkan | Periksa status yang belum diketahui atau perbarui cache POS |

Angka **Estimasi stok POS** berasal dari sistem Namua; CSV saat ini hanya memasukkan status Grab. Karena itu hasil ini membandingkan status ketersediaan, bukan kesamaan jumlah stok Grab dan POS. Hanya item yang dimasukkan dalam CSV yang diperiksa. Status POS `LIMITED` saat ini diperlakukan sebagai tersedia; keterbatasan bahan pendukung tetap perlu diperiksa operator.

**Snapshot terakhir saat ini menampilkan waktu impor.** Periksa menu menjelang impor agar waktunya mendekati kondisi yang sebenarnya. Memuat ulang halaman tidak mengambil ulang status Grab maupun memperbarui hasil perbandingan snapshot lama; lakukan pemeriksaan dan impor baru untuk kondisi terbaru.

## 7. Mengaktifkan pengingat selisih WA/Telegram

1. Buka **Pusat Admin > Pengaturan Notifikasi**.
2. Cari kejadian **Selisih stok GrabFood** pada kanal WA atau Telegram.
3. Pilih grup/tujuan yang benar, aktifkan kejadian tersebut, sesuaikan jadwal pengiriman, lalu simpan.
4. Pastikan koneksi bot dan worker notifikasi berjalan. Panduan lebih lengkap ada di [dokumentasi notifikasi](module_notifications.md).
5. Pada impor berikutnya, item yang baru berubah menjadi selisih dapat masuk antrean notifikasi. Pengaturan bawaan kejadian ini berkala 60 menit; waktu kirim mengikuti pengaturan dan worker yang berjalan.

Pengingat ini bergantung pada impor snapshot. Mengaktifkannya tidak sekaligus mengaktifkan pengambilan data otomatis dari Grab. Halaman audit saat ini tidak mengubah menu GrabFood dan tidak mengoreksi jumlah persediaan sistem.

## 8. Catatan tindak lanjut Anda

| Catatan | Isi setelah mendapat jawaban |
| --- | --- |
| Tanggal menghubungi Grab | Belum diisi |
| Nomor tiket | Belum diisi |
| Kontak tim integrasi | Belum diisi |
| Akses langsung / melalui integrator | Belum dikonfirmasi |
| Pembacaan status menu terkini | Belum dikonfirmasi |
| Jumlah stok / hanya tersedia-habis | Belum dikonfirmasi |
| Pemberitahuan order | Belum dikonfirmasi |
| Dampak ke alur GrabMerchant | Belum dikonfirmasi |
| Biaya dan persyaratan | Belum dikonfirmasi |
| Outlet uji coba | Belum ditentukan |
| Jadwal tindak lanjut | Belum ditentukan |

## Referensi

- [Pusat Bantuan GrabMerchant Indonesia](https://help.grab.com/merchant/id-id/): titik awal meminta pengarahan pengajuan.
- [Grab Developer Portal](https://developer.grab.com/): portal pengembang. Halaman detail GrabFood tidak dapat diambil oleh alat penelusuran saat panduan ini dibuat; gunakan dokumentasi yang diberikan tim Grab untuk prosedur onboarding terkini.
- [SDK GrabFood resmi](https://github.com/grab/grabfood-api-sdk-python): contoh pemanggilan API dan model data.
- [Client ID dan Client Secret](https://github.com/grab/grabfood-api-sdk-python/blob/main/docs/GrabOauthRequest.md): struktur permintaan token.
- [Dokumentasi pembaruan menu](https://github.com/grab/grabfood-api-sdk-python/blob/main/docs/UpdateMenuRecordApi.md): menunjukkan operasi pembaruan; tidak membuktikan hak baca status menu terkini untuk akun Namua.

Persyaratan pengajuan, biaya, kelayakan POS internal, dan fitur produksi Namua belum dikonfirmasi oleh Grab. Bagian pengajuan di atas adalah daftar tindakan dan pertanyaan yang perlu Anda bawa, bukan pernyataan bahwa akses tersebut sudah disetujui.
