# Metodologi dan Jejak Audit

Pendamping [Analisis Bisnis Oktober 2026](../2026-11-01_analisis_bisnis_oktober_2026.md).

## 1. Periode, Cakupan, dan Keamanan

- September: `2026-09-01 00:00:00` sampai sebelum `2026-10-01 00:00:00`.
- Oktober: `2026-10-01 00:00:00` sampai sebelum `2026-11-01 00:00:00`.
- Zona waktu aplikasi dan analisis: Asia/Jakarta. Snapshot utama `2026-11-01T06:27:57+07:00`; pemeriksaan lanjutan pada pagi yang sama. Laporan ini tidak otomatis mengikuti koreksi setelah waktu pengambilan.
- Pembacaan database dijalankan menggunakan `SET TRANSACTION READ ONLY` dan `START TRANSACTION WITH CONSISTENT SNAPSHOT`, diakhiri `ROLLBACK`. Beberapa ekstraksi menggunakan snapshot terpisah; rekonsiliasi lintas ekstraksi dilakukan sebelum publikasi.
- Tidak ada repair, posting, perubahan saldo, perubahan payroll, atau perubahan konfigurasi aplikasi dalam pekerjaan ini.
- File kerja mentah berada di direktori privat server. Lampiran docs hanya memuat agregat bisnis, bukan data kontak pelanggan, data gaji per nama, token, atau kredensial database.
- Cakupan adalah data yang tercatat pada instance finance ini. Tidak ada konfirmasi independen atas kelengkapan seluruh pesanan marketplace, rekening bank, stok fisik, atau invoice di luar aplikasi.

## 2. Sumber Aplikasi

| Keperluan | Implementasi yang dibaca | Tabel utama |
|---|---|---|
| Omzet dan HPP periode | `application/models/Pos_report_model.php`, `financial_profit_loss_basis()` | `pos_order`, `pos_order_line`, refund, extra, koreksi HPP |
| Produk dan bundle | `Pos_report_model::sales_detail_report()` | Order line, bundle children, alokasi diskon/refund/biaya |
| Pemeriksaan HPP nol/negatif | `Pos_report_model::sales_hpp_integrity_audit()` | Ringkasan HPP final per order |
| Alokasi omzet divisi | `application/libraries/Finance_division_revenue.php` | Snapshot divisi pada line dan product division scope |
| Efisiensi bahan/component | `application/models/Finance_inventory_analysis_model.php`, `report()` | Monthly stock, movement, pengadaan, alokasi omzet/HPP |
| Purchase langsung dan SR | `application/models/Procurement_report_model.php` | Receipt purchase, dokumen SR terpenuhi, material mapping |
| Overview PO | `Purchase_model::get_purchase_report_overview()` | PO dan PO line, seluruh status pada pembanding |
| Aliran bahan dan kehilangan | `application/models/Shrinkage_report_model.php`, `report()` | Ledger material/component dan reversal |
| Klasifikasi kehilangan | `application/libraries/Shrinkage_policy.php` | movement type, source module, ref table, adjustment category |
| Kuantitas/nilai snapshot | Query agregat read-only | `inv_division_monthly_stock`, `inv_component_monthly_stock`, `inv_warehouse_monthly_stock` |
| Produksi posted | Query agregat read-only | `inv_component_batch`, `inv_component_batch_input` |
| Koreksi HPP | Query agregat read-only | `inv_stock_deficit_cogs_adjustment`, `inv_stock_deficit`, tabel reversal |
| Payroll tambahan konteks | Query agregat per bulan, tanpa nama | `pay_payroll_period`, `pay_payroll_result` |

Pemanggilan laporan produk memuat **seluruh halaman**, bukan hanya limit pertama 200. Terdapat 204 baris top-level September dan 223 Oktober sebelum anak bundle diratakan. Setelah digabung berdasarkan product ID lintas bulan, ada 245 produk unik.

## 3. Definisi yang Dipakai

### Penjualan dan HPP

```text
Omzet bersih = billing - pajak tercatat - refund posted periode
HPP final = HPP sale yang dipulihkan ke nilai sebelum refund
            - HPP refund periode
            + koreksi defisit berdasarkan recognition_date
            - reversal koreksi periode
Margin kotor tercatat = omzet bersih - HPP final
```

Basis utama memakai `paid_at` dan mengecualikan DRAFT, PENDING, VOID, PAID_PARTIAL sesuai fungsi laba-rugi aplikasi. Ini mengikuti definisi implementasi, bukan mengganti kebijakan akuntansi perusahaan. Refund mengikuti tanggal refund, koreksi mengikuti tanggal pengakuan; keduanya tidak selalu harus berada pada bulan penjualan asal.

Tagihan dipulihkan dari `paid_total` pada kasus refund yang mengubah remaining order. Nilai pajak tercatat pada agregat dua bulan ini nol; itu bukan penilaian kewajiban pajak perusahaan. Angka paid/billing juga tidak diperlakukan sebagai settlement marketplace atau kredit rekening bank.

Laporan produk mengikuti metode detail POS, termasuk alokasi anak bundle, diskon, refund, extra, dan koreksi yang tersedia pada laporan tersebut. Parent bundle tidak dijumlahkan lagi ketika children dipakai. Produk yang sama dalam penjualan langsung dan bundle digabung dengan ID yang sama.

Divisi produk pada CSV (`FOOD`, `BEVERAGE`, dan lainnya) adalah klasifikasi laporan produk. Divisi operasional pada tabel efisiensi (`KITCHEN`, `BAR`, `ROASTERY`) berasal dari alokasi divisi laporan, bukan penggantian label manual.

### Pembelian dan produksi

Penerimaan pembelian memakai `movement_date`, movement `PURCHASE_IN`, serta reversal dengan tanda kuantitas aslinya. Nilai = kuantitas isi bertanda x biaya per satuan isi. Vendor diperoleh dari receipt ke PO. Baris dikelompokkan per bulan, scope/lokasi/divisi, item/material, unit, profil, dan vendor.

Nilai PO status ALL tidak dipakai sebagai pembelian diterima. Pembelian gudang dan langsung divisi dihitung sebagai penerimaan eksternal; SR internal tidak ditambahkan lagi pada total perusahaan. Data berlabel BAHAN_BAKU dapat mencakup packaging/consumable yang diberi label tersebut di master.

Produksi dari dokumen batch dan `produced` dari movement adalah sumber berbeda. Misalnya Oktober, jumlah biaya batch posted sekitar Rp19.571.910,12 sedangkan movement component produced Rp19.723.595,70. Laporan utama konsisten memakai movement pada tabel aliran; perbedaannya belum disamakan atau ditafsirkan sebagai kerugian tanpa penelusuran dokumen.

### Perbandingan harga pembelian

Pencocokan menggunakan `(material_id, item_id, content_uom_id, brand, vendor_id)` yang muncul pada kedua bulan. `profile_key` tidak diwajibkan sama agar perubahan profil biaya tidak menghilangkan pembanding.

```text
Harga unit bulan = total nilai penerimaan bertanda / total kuantitas isi bertanda
Dampak harga pada keranjang Oktober
  = qty Oktober x (harga unit Oktober - harga unit September)
Persentase keranjang
  = total dampak / total(qty Oktober x harga unit September)
```

Harga ini belum merupakan inflasi murni: ukuran per PCS/EKOR, kualitas, diskon, ongkir yang teralokasi, dan konversi dapat berbeda. Karena itu kenaikan Lamb Chop harus diverifikasi, bukan langsung ditetapkan sebagai kesalahan pemasok.

### Penyusutan dan pemakaian

- `pos`: pemakaian yang dipetakan ke POS/stock commit.
- `production`: bahan/component yang dipakai memproduksi component berikutnya.
- `spoil` dan `waste`: kehilangan fisik sesuai klasifikasi yang dicatat; tetap perlu bukti operasional.
- `minus`: adjustment minus, bukan otomatis spoil/waste atau kehilangan karena pencurian.
- `process`: process loss; bisa susut normal, pemakaian yang salah klasifikasi, atau koreksi.
- `other_in`: adjustment positif atau jenis masuk lain; bukan pembelian dan bukan omzet.
- `transfer_in/out`: perpindahan stok, bukan konsumsi perusahaan.

Agregat aliran memakai source ID, divisi, lokasi, dan unit, menggabungkan profil dengan dasar item yang sama. Kuantitas satuan berbeda tidak dijumlahkan menjadi KPI. Nilai bahan yang masuk produksi dan nilai component hasilnya tidak dijumlahkan sebagai biaya final karena merupakan tahapan aset yang sama.

Rasio spoil/produksi atau spoil/penerimaan di laporan utama adalah indikator pembanding aktivitas, bukan rekonsiliasi seluruh barang tersedia. Stok awal, transfer, adjustment, dan perubahan biaya tetap memengaruhi keseimbangan.

### Saldo dan kandidat stok lambat

Kandidat dipilih dari snapshot Oktober dengan `closing > 0` dan `outgoing_qty = 0`, per profil/unit/lokasi. Tidak dilakukan klaim umur lot atau tanggal kedaluwarsa. Profil lain pada bahan yang sama mungkin masih bergerak, sehingga angka ini tidak boleh menjadi keputusan penghentian pembelian otomatis.

Residual rekonsiliasi nilai berasal dari modul efisiensi. Status `usage_reliable` yang benar tidak selalu berarti seluruh costing bisnis valid: contoh event dapat seimbang secara snapshot tetapi masih memiliki HPP nol atau pengeluaran salah klasifikasi. Sebaliknya, nol mismatch kuantitas tidak membuktikan historis biaya sudah benar.

`Finance_inventory_analysis_model` mengembalikan nilai uang tertentu dalam **integer sen**. Nilai group dikonversi `/100` untuk tabel/CSV. Sumber POS, shrinkage, dan SQL movement sudah berupa rupiah; tidak dibagi 100 lagi.

## 4. Rekonsiliasi yang Dilakukan

| Pemeriksaan | Hasil |
|---|---|
| Jumlah omzet seluruh divisi/lokasi vs basis laba-rugi | Sama: September Rp79.101.000; Oktober Rp71.682.950 |
| Jumlah omzet produk, parent bundle tidak dihitung ganda | September sama; Oktober selisih pembulatan Rp0,01 |
| Jumlah HPP produk vs laporan detail | Sama |
| HPP produk vs basis laba-rugi Oktober | Sama: Rp29.272.482,44 |
| HPP produk vs basis laba-rugi September | Selisih Rp806 terdokumentasi, bukan gagal tes yang diabaikan |
| Kanal sebelum refund vs billing dikurangi pajak | Sama kedua bulan |
| Agregasi ulang aliran POS, produksi, spoil, waste, minus, process | Sama dengan total modul per bulan/domain |
| Spoil + waste seluruh domain | September Rp2.574.162,0542; Oktober Rp1.940.741,3048 |

Order selisih September: ID 5337, `POS-20260926-0025`, status CONFIRMED, `paid_at = NULL`, `confirmed_at = 2026-09-26 19:30:30`, tagihan/pembayaran nol, HPP line Rp806. Laporan umum memilih `COALESCE(paid_at, confirmed_at, ordered_at)` sedangkan basis laba-rugi memakai `paid_at`.

Verifikasi otomatis membolehkan toleransi maksimum Rp0,10 pada agregat untuk pembulatan alokasi. Selisih Rp806 diuji sebagai pengecualian yang diketahui, bukan dimasukkan ke toleransi.

## 5. Dokumen Prioritas untuk Audit Lanjutan

| Masalah | Identitas sumber | Fakta yang sudah dibuktikan | Yang belum boleh diasumsikan |
|---|---|---|---|
| MINYAK IKAN | Receipt 2945, line 4629, movement 108711, `RCV202610120009` | 1 BTL diterima sebagai 1 ML, harga Rp46.000 | Ukuran botol fisik benar tanpa invoice/kemasan |
| Penambahan nilai minyak ikan | Adjustment 4159/4161, movement 112131/112133 | Tambah 1 + 579 ML pada biaya Rp46.000/ML | Seluruh nilai tambahan adalah barang baru atau keuntungan |
| Dampak ke batch | Batch 2907, `ICB202610170009` | Ada input minyak ikan dengan biaya unit salah | Seluruh component turunannya sudah dibetulkan |
| Margin order negatif | Order 6467, `POS-20261019-0023` | Tahu Cabe Garam Rp18.000, HPP Rp187.190,08 | Menu memang merugi secara ekonomis sebesar snapshot salah |
| Koreksi MAGIC POWDER | Adjustment 1003, 1005, 1007, 1009; order 6849/6863 | Koreksi gabungan -Rp16.017.923,89 | Penyebab teknis pembentukan provisional cost sudah diketahui |
| Biaya aktual MAGIC POWDER | Batch 3175, `ICB202610280006` | 420 GR, biaya Rp27.063,98, unit cost Rp64,438048 | Semua transaksi lain terkait pasti sudah tepat |
| Opening September negatif | Component 17 SAUCE BANGKOK, KITCHEN | 855 GR bernilai -Rp1.416.005.411,46 | Stok fisik atau uang benar-benar hilang sebesar nilai negatif |
| Event | NASI BOX, SNACK BOX, BUFFET 45K dan movement event | HPP nol September; cost POS dan process loss perlu pemetaan Oktober | Semua process loss adalah sampah atau seluruhnya biaya tambahan |

Jejak lengkap query agregat awal dan snapshot JSON disimpan privat; dokumentasi ini cukup untuk menemukan dokumen sumber tanpa mempublikasikan dump database.

## 6. Keterbatasan dan Hal yang Belum Dikerjakan

1. Tidak mengubah atau mengulang seluruh costing historis. Angka margin tetap angka tercatat, bukan restatement tersertifikasi.
2. Tidak melakukan stock opname fisik, inspeksi kualitas, pengukuran yield lapangan, atau konfirmasi ukuran kemasan pemasok.
3. Tidak merekonsiliasi seluruh jurnal/biaya operasional, settlement bank, pajak, piutang, dan hutang; karena itu tidak memberikan angka laba bersih perusahaan.
4. Tidak menguji setiap jalur resep/BOM per transaksi. Sampel minyak ikan, MAGIC POWDER, dan order anomali ditelusuri; item lain tetap menjadi prioritas audit berikutnya.
5. Tidak menggunakan margin industri tanpa sumber yang sesuai. Target perbaikan di laporan adalah usulan internal, bukan norma universal.
6. Perbandingan dua bulan belum mengendalikan cuaca, kalender event, perubahan harga, promo, kapasitas, dan musim secara kausal. Normalisasi hari kalender hanya mengoreksi panjang bulan.
7. Rekomendasi promo/upsell tidak berarti mengolah bahan rusak atau menunda pembuangan bahan yang tidak layak.

## 7. Membangun Ulang Lampiran

`build_appendices.mjs` hanya membaca file JSON snapshot, menjalankan pemeriksaan aritmetika, lalu menulis CSV, grafik SVG, dan `verifikasi.json` di folder dokumen ini. Script **tidak terhubung ke database**.

```bash
node docs/analisis_oktober_2026/build_appendices.mjs /var/lib/finance-secrets/repairs
```

File input privat yang diperlukan:

- `analysis-october-2026-source.json`
- `analysis-october-derived.json`
- `analysis-october-raw-aggregates.json`
- `analysis-october-flows.json`
- `analysis-october-price-matched.json`

Menjalankan ulang terhadap snapshot yang sama tidak memperbarui keadaan bisnis ke data terkini. Untuk analisis setelah repair, ambil snapshot baru dan buat versi laporan berbeda; jangan mengganti sejarah temuan ini diam-diam.

## 8. Referensi Metode Eksternal

- [IFRS Foundation: IAS 2 Inventories](https://www.ifrs.org/issued-standards/list-of-standards/ias-2-inventories/): dasar konseptual pemisahan aset persediaan dan biaya saat penjualan.
- [US EPA: Resources for Assessing Wasted Food](https://www.epa.gov/sustainable-management-food/resources-assessing-wasted-food): pencatatan kuantitas, jenis, dan sumber waste.
- [US EPA: Prevent Wasted Food Through Source Reduction](https://www.epa.gov/sustainable-management-food/prevent-wasted-food-through-source-reduction): mengaitkan pembelian/persiapan dengan kebutuhan, audit waste, dan evaluasi praktik produksi.

Rujukan diakses dalam pekerjaan ini pada 1 November 2026. Seluruh angka bisnis berasal dari aplikasi internal, bukan dari sumber eksternal tersebut.
