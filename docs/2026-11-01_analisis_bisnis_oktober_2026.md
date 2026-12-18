# Analisis Bisnis Oktober 2026

## Penjualan, Produk, Pembelian, Pemakaian Bahan, HPP, dan Penyusutan

**Pembanding:** 1-30 September 2026 versus 1-31 Oktober 2026, zona waktu Asia/Jakarta.  
**Snapshot utama:** 1 November 2026 pukul 06:27 WIB; penelusuran lanjutan pada pagi yang sama.  
**Sifat dokumen:** analisis manajemen dari data aplikasi, bukan laporan keuangan audit. Nilai rupiah dalam tabel dibulatkan; lampiran menyimpan presisi lebih tinggi.  
**Kerahasiaan:** internal manajemen. Tidak memuat identitas pelanggan, kredensial, atau rincian gaji per pegawai.

> **Keputusan utama:** jangan merespons penurunan omzet dengan memotong seluruh belanja atau memberi diskon merata. Bisnis reguler tumbuh, event turun tajam, dan sebagian penurunan margin tercampur kesalahan satuan/HPP. Benahi dasar biaya, kurangi produksi yang terbuang, lalu arahkan penjualan ke produk yang memberi kontribusi rupiah sehat.

### Navigasi

1. [Ringkasan keputusan](#1-ringkasan-keputusan)
2. [KPI dan kualitas angka](#2-kpi-dan-kualitas-angka)
3. [Penjualan dan kanal](#3-penjualan-dan-kanal)
4. [Produk dan arah penjualan](#4-produk-dan-arah-penjualan)
5. [Pembelian dan harga pemasok](#5-pembelian-dan-harga-pemasok)
6. [Stok, pemakaian, dan efisiensi divisi](#6-stok-pemakaian-dan-efisiensi-divisi)
7. [Penyusutan dan produksi](#7-penyusutan-dan-produksi)
8. [Temuan audit HPP dan data](#8-temuan-audit-hpp-dan-data)
9. [Strategi dan kebijakan](#9-strategi-dan-kebijakan)
10. [Rencana 30-60-90 hari](#10-rencana-30-60-90-hari)
11. [Metode dan lampiran](#11-metode-dan-lampiran)

## 1. Ringkasan Keputusan

| Temuan | Makna bisnis | Arah tindakan |
|---|---|---|
| Omzet bersih turun 9,38%, dari Rp79,10 juta ke Rp71,68 juta | Bukan semua divisi melemah | Pisahkan target reguler dan event |
| Omzet reguler naik 4,59%; setelah normalisasi jumlah hari naik 1,21% | Pertumbuhan dasar ada, tetapi tipis | Pertahankan produk unggulan; jangan menganggap pertumbuhan bulanan sebagai lonjakan permintaan |
| Event turun Rp10,49 juta; reguler naik Rp3,07 juta | Hilangnya penjualan event menjelaskan penurunan total Rp7,42 juta | Bangun pipeline event dengan costing yang benar, bukan sekadar mengejar omzet |
| HPP POS tercatat naik 20,23%; margin reguler turun 3,32 poin persentase | Tekanan biaya/mix ada, tetapi besarannya belum bersih dari anomali | Audit satuan dan HPP sebelum keputusan kenaikan harga menyeluruh |
| Bar: omzet turun 4,51%, pengadaan naik 20,88%, stok bahan akhir naik 28,83% | Pasokan tidak mengikuti arah penjualan | Kendalikan pembelian per bahan, bukan persentase global |
| Spoil/waste fisik tercatat turun 24,61%, menjadi Rp1,94 juta | Perbaikan total tidak merata | Fokus ke nasi, base tea, ice cream, fresh milk, dan roasted coffee |
| Base tea terbuang 65,3 liter; produksi 124 liter | Terbuang setara 52,66% produksi bulan itu | Uji batch lebih kecil dan tambah produksi berdasarkan kebutuhan |
| 74 profil bersaldo positif tidak memiliki pengeluaran pada snapshot Oktober | Ada kandidat modal tertahan, bukan otomatis kedaluwarsa | Verifikasi profil, umur lot, resep, dan fisik sebelum upsell atau penghentian beli |

**Prioritas:** (1) benahi keandalan biaya, (2) kurangi overproduction, (3) pulihkan penjualan reguler yang bermargin baik, (4) kembangkan event dan online dengan batas kontribusi yang jelas.

## 2. KPI dan Kualitas Angka

### 2.1 Angka utama

Basis omzet dan HPP utama memakai perhitungan laba-rugi POS untuk transaksi berstatus yang memenuhi syarat, bukan sekadar total pembayaran atau seluruh order yang dibuat.

| Indikator | September | Oktober | Perubahan |
|---|---:|---:|---:|
| Tagihan sebelum refund | Rp79.583.000 | Rp71.775.950 | -9,81% |
| Refund | Rp482.000 | Rp93.000 | -80,71% |
| **Omzet bersih** | **Rp79.101.000** | **Rp71.682.950** | **-9,38%** |
| Order dalam basis laba-rugi | 794 | 721 | -9,19% |
| Rata-rata omzet bersih per order | Rp99.623 | Rp99.422 | -0,20% |
| Omzet bersih per hari kalender | Rp2.636.700 | Rp2.312.353 | -12,30% |
| HPP POS setelah refund dan koreksi | Rp24.347.939 | Rp29.272.482 | +20,23% |
| **Margin kotor rupiah tercatat** | **Rp54.753.061** | **Rp42.410.468** | **-22,54%** |
| Margin kotor persentase tercatat | 69,22% | 59,16% | -10,06 poin |
| Penerimaan pembelian berlabel BAHAN_BAKU, gudang + divisi | Rp33.863.558 | Rp30.600.183 | -9,64% |
| Spoil + waste bahan dan component | Rp2.574.162 | Rp1.940.741 | -24,61% |

**Margin di atas belum laba bersih.** Belum menjadi rekonsiliasi lengkap gaji, sewa, listrik, fee platform, pajak, biaya bank, penyusutan aset, dan pengeluaran operasional lainnya. Juga belum boleh diperlakukan sebagai margin ekonomis final sebelum temuan Bab 8 dituntaskan.

### 2.2 Mengapa angka perlu dibaca hati-hati

| Kelompok angka | Tingkat penggunaan | Batasan utama |
|---|---|---|
| Omzet POS, pembagian reguler/event, kanal | Layak untuk analisis penjualan tercatat | Bukan settlement bank; kanal sebelum refund dilabeli tersendiri |
| HPP produk dan margin POS | Sementara untuk prioritas audit/menu | Ada satuan salah, koreksi besar, dan HPP nol |
| Nilai masuk pembelian | Layak untuk pola pengadaan tercatat | Tanggal penerimaan; bukan tanggal bayar; label BAHAN_BAKU mencakup sebagian packaging |
| Nilai stok akhir | Snapshot pembukuan | Bukan bukti opname fisik; historis nilai beberapa profil tidak konsisten |
| Pemakaian Bar/Kitchen | Indikatif, bukan KPI final untuk sanksi/bonus | Rekonsiliasi nilai belum bersih |
| Spoil/waste | Minimum kerugian bernilai yang tercatat | Ada transaksi tanpa biaya; klasifikasi perlu verifikasi |

September pada ringkasan POS biasa menampilkan 795 order, sedangkan basis laba-rugi 794. Selisih HPP Rp806 terlacak ke order `POS-20260926-0025` (ID 5337), status CONFIRMED, tagihan nol, HPP Rp806, dan `paid_at` kosong. Laporan umum memasukkannya melalui tanggal konfirmasi, sedangkan basis laba-rugi mensyaratkan tanggal pembayaran. Laporan produk mengikuti laporan detail POS; total HPP September Rp24.348.745,47, sedangkan KPI utama mengikuti basis laba-rugi Rp24.347.939,47. Selisih ini **tidak disembunyikan atau dipaksakan sama**.

## 3. Penjualan dan Kanal

### 3.1 Event menjelaskan penurunan total

![Perbandingan omzet reguler dan event](analisis_oktober_2026/omzet_reguler_event.svg)

| Segmen | September | Oktober | Selisih | Perubahan |
|---|---:|---:|---:|---:|
| Reguler | Rp66.947.000 | Rp70.017.950 | +Rp3.070.950 | +4,59% |
| Event | Rp12.154.000 | Rp1.665.000 | -Rp10.489.000 | -86,30% |
| Total | Rp79.101.000 | Rp71.682.950 | -Rp7.418.050 | -9,38% |

September memiliki NASI BOX dan SNACK BOX dengan omzet gabungan Rp12.154.000. Keduanya tidak terjual pada Oktober; Oktober mencatat BUFFET 45K Rp1.665.000. Ini perubahan komposisi pesanan, bukan bukti seluruh pelanggan reguler meninggalkan outlet.

Margin September juga tampak terlalu baik karena HPP POS NASI BOX/SNACK BOX tercatat nol. Setelah event dipisahkan, rasio HPP reguler berubah dari **36,37% menjadi 39,69%**. Penurunan margin reguler 3,32 poin lebih relevan untuk pengendalian operasional daripada penurunan total 10,06 poin, meskipun masih mengandung anomali biaya Oktober.

### 3.2 Per divisi reguler

| Divisi | Omzet September | Omzet Oktober | Perubahan | HPP/omzet September | HPP/omzet Oktober |
|---|---:|---:|---:|---:|---:|
| BAR | Rp24.566.190 | Rp23.458.870 | -4,51% | 28,37% | 31,35% |
| KITCHEN | Rp38.005.810 | Rp39.664.080 | +4,36% | 39,09% | 42,19% |
| ROASTERY | Rp4.375.000 | Rp6.895.000 | +57,60% | 57,64% | 53,71% |

Kitchen membawa pertumbuhan rupiah, tetapi lebih banyak omzet belum otomatis menghasilkan margin lebih baik. Roastery tumbuh kuat dari basis lebih kecil dan memakai stok yang sudah tersedia. Bar membutuhkan pemulihan penjualan sekaligus pengendalian pasokan.

### 3.3 Kanal penjualan

**Tabel ini sebelum refund dan sebelum fee platform.** Seluruh order dalam ekstraksi ini memiliki outlet tercatat NAMUA COFFEE N EATERY. Event dibedakan dari alokasi produk/lokasi, bukan diasumsikan sebagai outlet NJAJANFEST. Karena itu tabel ini tidak membuktikan tidak ada aktivitas event di lokasi lain.

| Kanal | Order Sep | Order Okt | Nilai Sep | Nilai Okt |
|---|---:|---:|---:|---:|
| Walk In | 694 | 579 | Rp71.934.000 | Rp60.210.950 |
| GrabFood | 52 | 91 | Rp4.017.500 | Rp7.353.500 |
| ShopeeFood | 15 | 23 | Rp1.377.500 | Rp1.549.000 |
| GoFood | 9 | 2 | Rp628.500 | Rp89.000 |
| Take Away | 11 | 17 | Rp827.000 | Rp1.599.000 |
| SELF_ORDER | 13 | 8 | Rp798.500 | Rp854.500 |
| Online Food | 0 | 1 | Rp0 | Rp120.000 |

Gabungan tiga marketplace naik dari Rp6.023.500 menjadi Rp8.991.500, atau **49,27%**. Porsinya terhadap tagihan sebelum refund naik dari **7,57% ke 12,53%**. GrabFood menjadi penggerak utama. Penurunan Walk In masih bercampur hilangnya event; jangan seluruhnya dianggap penurunan kunjungan reguler.

**Kebijakan kanal:** ukur kontribusi setelah fee, promo merchant, packaging, dan HPP per order. Pertumbuhan omzet marketplace belum membuktikan pertumbuhan laba. Jangan menerapkan potongan tunggal dari percakapan atau konfigurasi lama ke seluruh transaksi tanpa settlement aktual.

### 3.4 Waktu penjualan

Sabtu Oktober menghasilkan tagihan Rp20.356.450, sekitar 28,36% total sebelum refund. Terdapat lima Sabtu, sehingga rata-ratanya Rp4.071.290 per Sabtu; September empat Sabtu dengan rata-rata Rp4.220.375. Total Sabtu naik, tetapi rata-rata per Sabtu justru sedikit turun.

Pembayaran pukul 19.00-20.59 Oktober menyumbang Rp21.431.000 atau 29,86% tagihan bulanan. Gunakan sebagai sinyal penjadwalan dan persiapan sore, **bukan kesimpulan pasti jam pesanan masuk**, karena sumber waktunya `paid_at`. Dua bulan belum cukup untuk menyimpulkan pola musiman tahunan.

## 4. Produk dan Arah Penjualan

Angka berikut menggabungkan penjualan produk langsung dan alokasi anak bundle. Margin adalah kontribusi setelah HPP POS saja, belum fee/opex. HPP per unit merupakan biaya historis penjualan, **bukan HPP live hari ini**.

| Produk | Qty Sep | Qty Okt | Omzet Okt | Margin kotor Okt | Margin % | Arah |
|---|---:|---:|---:|---:|---:|---|
| BEBEK SONGKEM | 30 | 69 | Rp3.040.205 | Rp1.395.806 | 45,91% | Jaga ketersediaan; kontrol porsi dan biaya |
| MIX PLATTER NAMUA | 61 | 53 | Rp1.862.000 | Rp1.221.325 | 65,59% | Prioritas rekomendasi kasir/table sharing |
| BLACK TEA ICE | 167 | 150 | Rp1.515.000 | Rp1.167.544 | 77,07% | Attach ke makanan; produksi base jangan berlebihan |
| SUP IGA REMPAH | 33 | 42 | Rp2.000.226 | Rp1.009.090 | 50,45% | Pertahankan, timbang standar porsi |
| GOLDEN CHICKEN BOWL | 61 | 68 | Rp1.496.000 | Rp1.008.159 | 67,39% | Potensial, audit kenaikan HPP/unit |
| KOPI SUSU GULA AREN | 103 | 65 | Rp1.242.500 | Rp891.680 | 71,76% | Pulihkan permintaan, cek perpindahan ke SKU lain |
| DRY-RUB PAPPER STEAK | 16 | 22 | Rp1.442.000 | Rp880.249 | 61,04% | Dorong selektif sesuai stok bahan utama |
| NASI CAMPUR BALI | 48 | 26 | Rp734.000 | Rp499.552 | 68,06% | Uji penempatan menu/upsell, bukan diskon otomatis |
| MILK LIFE | 26 | 53 | Rp1.219.000 | Rp177.565 | 14,57% | Cek apakah retail atau mapping resep; ruang diskon sempit |
| BUFFET 45K | 0 | 37 | Rp1.665.000 | Rp185.000 | 11,11% | Jangan skalakan sebelum costing event lengkap |

### Interpretasi produk

- **Bebek Songkem bukan produk buruk hanya karena margin persentasenya lebih kecil.** Kontribusi rupiahnya terbesar dalam daftar produk Oktober. Jaga pertumbuhan sambil mengecek yield bebek dan biaya lauk pendamping.
- **Golden Chicken Bowl:** HPP rata-rata per unit naik dari Rp6.002 menjadi Rp7.174, sekitar 19,54%. Telusuri komponen resep dan biaya lot sebelum menyesuaikan harga; kenaikan ini belum otomatis kenaikan harga ayam.
- **Kopi Susu Gula Aren:** SKU utama turun 38 unit. Namun JF KOPSU AREN muncul 36 unit dengan omzet Rp540.000. Ada kemungkinan perpindahan SKU; perlu cocokkan resep, ukuran, dan kanal sebelum menyimpulkan keluarga produk kopsu anjlok.
- **Nasi Campur Bali dan Mix Platter:** margin tercatat relatif kuat, volume turun. Uji rekomendasi kasir dan bundling berbayar dengan minuman, bukan potongan seragam.
- **Buffet:** Rp45.000 harga per pax dengan HPP tercatat Rp40.000 menyisakan Rp5.000 per pax sebelum biaya lain. Catering sebaiknya diberi costing acara tersendiri, termasuk bahan, tenaga tambahan, kemasan, transport, dan sisa.
- **Tahu Cabe Garam:** jangan membaca kenaikan HPP rata-rata sebagai pemborosan langsung. Satu penjualan Rp18.000 memiliki HPP Rp187.190,08; terkait prioritas audit satuan pada Bab 8.

Seluruh **245 produk** yang muncul pada salah satu bulan tersedia dalam [lampiran produk](analisis_oktober_2026/produk_september_vs_oktober.csv). Nama produk dipertahankan sesuai master agar mudah dicari di aplikasi.

## 5. Pembelian dan Harga Pemasok

### 5.1 Pembelian bukan pemakaian

| Penerimaan berdasarkan movement pembelian | September | Oktober |
|---|---:|---:|
| BAHAN_BAKU langsung divisi | Rp30.333.842 | Rp25.693.271 |
| BAHAN_BAKU masuk gudang | Rp3.529.716 | Rp4.906.912 |
| **Total BAHAN_BAKU dari pemasok** | **Rp33.863.558** | **Rp30.600.183** |
| OPERASIONAL masuk gudang/divisi | Rp654.000 | Rp412.000 |
| Total seluruh penerimaan pada cakupan ini | Rp34.517.558 | Rp31.012.183 |

SR dari gudang ke divisi **bukan pembelian eksternal baru**. Menambahkan SR ke total pembelian seluruh perusahaan akan menghitung sebagian nilai dua kali. Tetapi di level divisi, purchase langsung + SR memang diperlukan untuk melihat pasokan divisi.

Sebagai pembanding saja, overview PO seluruh status menunjukkan Rp58.108.208 pada September dan Rp46.342.029 pada Oktober. Nilai ini berbeda karena tanggal dokumen, status, jenis kebutuhan, dan penerimaan. **Jangan menyebut nilai PO sebagai kas keluar aktual atau HPP.**

Pemisahan pembelian, persediaan, dan biaya saat penjualan selaras dengan prinsip konseptual pengakuan persediaan pada [IFRS Foundation, IAS 2](https://www.ifrs.org/issued-standards/list-of-standards/ias-2-inventories/). Rujukan ini dipakai untuk metode analisis, bukan penetapan standar akuntansi wajib perusahaan.

### 5.2 Harga beli yang perlu ditindaklanjuti

Pembanding dibuat per material/item, merk, pemasok, dan satuan isi yang sama; harga rata-rata tertimbang penerimaan, melintasi perubahan `profile_key`. Mencocokkan hash profil saja dapat melewatkan perubahan harga. Spesifikasi ukuran, kualitas, diskon, dan konversi tetap perlu diperiksa pada faktur.

| Bahan / pemasok | Harga unit Sep | Harga unit Okt | Perubahan | Dampak pada kuantitas beli Oktober |
|---|---:|---:|---:|---:|
| LAMB CHOP / AVISTA, PCS | Rp33.250 | Rp55.100 | +65,71% | +Rp393.300 |
| CABAI RAWIT MERAH / WAULA, GR | Rp73,56 | Rp87,00 | +18,28% | +Rp53.778 |
| SELADA / BU YUN, GR | Rp31,18 | Rp40,00 | +28,30% | +Rp48.529 |
| MIE RAMEN / KANTAN, PCS | Rp5.750 | Rp6.775 | +17,83% | +Rp41.000 |
| SELADA / WAULA, GR | Rp28,57 | Rp37,75 | +32,13% | +Rp36.714 |
| AYAM UTUH / JAPFA, EKOR | Rp34.019 | Rp32.575 | -4,24% | -Rp34.654 |

Untuk **146 kelompok yang bisa dipadankan**, nilai pembelian Oktober Rp22.396.330 dibanding keranjang kuantitas sama memakai harga September Rp21.823.154: selisih **+Rp573.176 atau +2,63%**. Ini sekitar 73,19% penerimaan BAHAN_BAKU Oktober, bukan indeks seluruh pemasok. Sekitar Rp393.300 selisih berasal dari Lamb Chop; cek ukuran/spesifikasi PCS sebelum menyebutnya inflasi murni.

**Implikasi:** ada kenaikan harga tertentu, tetapi bukti ini belum mendukung klaim bahwa seluruh kenaikan HPP POS 20,23% disebabkan inflasi bahan. Mix penjualan, resep, yield, koreksi, dan kesalahan satuan juga berperan.

## 6. Stok, Pemakaian, dan Efisiensi Divisi

### 6.1 Bahan baku reguler Oktober dalam satu tampilan

| Divisi | Nilai awal bahan | Purchase langsung | SR | Nilai sisa bahan | Pemakaian report* | HPP POS | Omzet |
|---|---:|---:|---:|---:|---:|---:|---:|
| BAR | Rp4.376.350 | Rp6.121.808 | Rp3.016.854 | Rp5.638.146 | Rp7.490.135 | Rp7.355.291 | Rp23.458.870 |
| KITCHEN | Rp6.035.097 | Rp18.267.463 | Rp866.847 | Rp5.990.579 | Rp18.713.119 | Rp16.734.040 | Rp39.664.080 |
| ROASTERY | Rp7.664.895 | Rp600.000 | Rp0 | Rp5.338.515 | Rp2.926.380 | Rp3.703.152 | Rp6.895.000 |

*Pemakaian report mengikuti definisi modul efisiensi, bukan hasil sederhana awal + pembelian - akhir. BAR dan KITCHEN ditandai **belum andal** oleh rekonsiliasi nilai. Kolom ini tidak boleh dijadikan selisih kerugian terhadap HPP secara langsung. Tabel nilai lengkap dengan masuk/keluar, adjustment dan residual ada di [efisiensi divisi](analisis_oktober_2026/efisiensi_divisi.csv).

### 6.2 Component dan gudang

| Persediaan | Nilai akhir September / awal Oktober | Nilai akhir Oktober |
|---|---:|---:|
| Component BAR | Rp231.128 | Rp282.635 |
| Component KITCHEN | Rp3.810.864 | Rp3.117.198 |
| Component ROASTERY | Rp3.230.913 | Rp2.605.798 |
| Gudang, seluruh profil pada snapshot | Rp10.160.486 | Rp11.124.348 |

Saldo gudang naik Rp963.861 atau 9,49%, sementara nilai bahan divisi dan component secara total turun. Ini menunjukkan perpindahan komposisi persediaan; bukan otomatis kelebihan stok seluruh perusahaan.

Angka component akhir Oktober berasal dari snapshot bulanan. Tidak ditemukan opname formal akhir Oktober yang dapat dijadikan konfirmasi fisik dalam hasil modul analisis ini. **Snapshot/carry-forward bukan pengganti opname fisik.**

### 6.3 Arus bahan dan component

| Arus nilai tercatat | September | Oktober |
|---|---:|---:|
| Bahan langsung digunakan POS | Rp10.189.109 | Rp11.900.578 |
| Bahan digunakan produksi component | Rp13.613.282 | Rp17.229.057 |
| Component dihasilkan, basis movement | Rp17.052.653 | Rp19.723.596 |
| Component digunakan POS | Rp13.857.486 | Rp16.233.756 |
| Component digunakan produksi berikutnya | Rp2.194.874 | Rp2.876.040 |

**Jangan menjumlahkan semua baris sebagai HPP.** Bahan yang menjadi component akan muncul kembali saat component dipakai. Nilai bahan langsung ke POS + component ke POS Oktober sekitar Rp28,13 juta juga belum sama dengan HPP POS Rp29,27 juta; ada perbedaan sumber biaya, koreksi, dan waktu pencatatan yang perlu direkonsiliasi, bukan disamakan dengan adjustment paksa.

### 6.4 Penilaian per divisi

**BAR:** pasokan purchase + SR naik dari Rp7.560.375 menjadi Rp9.138.662, ketika omzet turun. Bahan akhir meningkat Rp1.261.796. Kurangi pembelian item yang sudah cukup, bukan memotong bahan terlaris. Fresh milk dan base tea perlu pengendalian produksi/penyimpanan tersendiri.

**KITCHEN:** pengadaan reguler hanya naik 1,83%, tetapi pemakaian report naik jauh lebih cepat. Salah satu penyebab nyata adalah MINYAK IKAN berbiaya tidak wajar. Jangan menuduh pemborosan atau mengubah bonus chef berdasarkan rasio ini sebelum koreksi ter-audit. Pertumbuhan bebek dan ayam songkem juga mengubah komposisi biaya.

**ROASTERY:** omzet naik 57,60%, pembelian langsung hanya Rp600.000, bahan akhir turun Rp2.326.380. Ini penggunaan stok lama, bukan bukti biaya produksi hampir nol. Pastikan stok pengganti untuk bahan yang benar-benar berputar sambil menghentikan pembelian varian lambat.

### 6.5 Kandidat stok lambat

| Contoh profil | Saldo akhir Oktober | Nilai | Catatan |
|---|---:|---:|---|
| GB IJEN NATURAL ARABIKA | 3.500 GR | Rp588.000 | Tidak ada pengeluaran profil Oktober |
| LAMB CHOP | 9 PCS | Rp513.000 | Profil ini baru menerima barang; harga beli juga perlu diperiksa |
| GB GAYO FULLWASH ARABIKA | 3.000 GR | Rp510.000 | Verifikasi rotasi lot dan permintaan |
| GB AR CIWIDEY SEMIWASH | 2.998,5 GR | Rp470.765 | Calon penawaran terarah jika kualitas masih sesuai |
| NORI | 405 GR | Rp325.000 | Pastikan resep tidak memakai profil lain |
| OATMILK | 9.600 ML | Rp210.000 | Cek stok fisik dan mapping penjualan |

Total 74 profil bernilai sekitar **Rp6,57 juta**: bahan Roastery Rp3,03 juta, bahan Kitchen Rp1,55 juta, bahan Bar Rp1,48 juta, dan component sekitar Rp0,51 juta. Ini **indikator tidak ada pengeluaran pada profil**, bukan umur stok, bukan seluruh produk tidak laku, dan bukan nilai kerugian. Jangan menghabiskan bahan yang tidak layak hanya demi upsell.

## 7. Penyusutan dan Produksi

### 7.1 Pisahkan jenis kehilangan

| Jenis | September | Oktober | Interpretasi |
|---|---:|---:|---|
| Spoil + waste bahan | Rp1.807.866 | Rp830.610 | Turun, termasuk perubahan aktivitas event |
| Spoil + waste component | Rp766.296 | Rp1.110.132 | Naik 44,87%; butuh perhatian produksi |
| **Total spoil + waste** | **Rp2.574.162** | **Rp1.940.741** | **Turun 24,61%; setara 3,25% menjadi 2,71% omzet** |
| Adjustment minus bahan | Rp680.524 | Rp56.850 | Selisih/koreksi, bukan otomatis barang terbuang |
| Adjustment minus component | Rp1.236.674 | Rp1.197.968 | Hampir tetap; Oktober terkonsentrasi Kitchen |
| Process loss bahan | Rp10.269.797 | Rp4.355.845 | Wajib pisahkan susut normal, pemakaian event, dan koreksi |

Penurunan spoil/waste total tidak membuktikan semua divisi lebih efisien. Spoil/waste component Kitchen naik dari Rp541.731 menjadi Rp602.493. Roastery mencatat waste Rp341.776 pada Oktober, sedangkan September kerugian Roastery lebih terlihat sebagai adjustment minus Rp745.060. **Perubahan label dapat mengubah kesan tren.**

### 7.2 Sasaran pengendalian konkret

| Item/lokasi Oktober | Produksi atau penerimaan | Pemakaian | Spoil/waste | Makna dan tindakan |
|---|---|---|---|---|
| BASE TEA / BAR | Produksi 124 L | POS 55,55 L; produksi lanjutan 0,85 L | 65,30 L; Rp163.363 | Terbuang setara 52,66% produksi; uji batch kecil dan refill sesuai kebutuhan |
| NASI PUTIH / KITCHEN | Produksi 75,20 KG | POS 54,739 KG; produksi lanjutan 2,111 KG | 20,20 KG; Rp316.236 | Setara 26,86% produksi; tambah 12,209 KG adjustment minus yang harus ditelusuri terpisah |
| FRESH MILK / BAR | Beli langsung 63 L + transfer 60 L | POS 101,123 L; produksi 0,225 L | 9,017 L; Rp174.428 | Spoil setara 7,33% penerimaan; ada tambahan minus 1,605 L, bukan spoil |
| ICE CREAM VANILLA / BAR | Lihat lampiran aliran | Lihat lampiran aliran | 10,68 KG; Rp186.900 | Periksa pencatatan timbang, penyimpanan, dan ukuran batch/order |
| ICE CREAM COKLAT / BAR | Lihat lampiran aliran | Lihat lampiran aliran | 5,342 KG; Rp93.485 | Gabungan ice cream Rp280.385; ukur alasan kehilangan |
| ROAST MEDIUM FINE ROBUSTA TEMANGGUNG | Basis component | Basis component | 2,50 KG; Rp212.500 | Bedakan reject, kalibrasi, dan susut roasting yang sudah masuk yield |
| ROAST MEDIUM WINE PRAU | Basis component | Basis component | 0,54 KG; Rp129.276 | Cegah pengakuan susut normal dua kali |

Rasio menggunakan produksi/penerimaan bulan yang sama sebagai indikator, **bukan persentase kehilangan dari seluruh barang tersedia** karena stok awal juga berperan. Khusus NASI PUTIH, besarnya output beras mentah dan output nasi yang sama-sama 75,2 kg mengharuskan pemeriksaan satuan/yield sebelum memakai rasio sebagai target fisik presisi.

QUARTER CHICKEN FRIED pada Oktober tercatat produksi 110 porsi, pemakaian POS 96 porsi, produksi lanjutan 1 porsi, serta spoil/waste/minus nol pada agregat bulanan. Ini lebih informatif daripada mengambil satu tanggal matrix, tetapi **bukan pengujian ulang seluruh mapping resep per transaksi**.

### 7.3 Process loss bukan satu keranjang kerugian

Contoh Oktober: MINYAK GORENG memiliki process loss sekitar Rp689.344, TELUR Rp526.043, dan Kitchen event Rp630.000. September Kitchen event mencatat process loss Rp5.011.593, dengan pemakaian POS event dari ledger bahan nol meskipun ada omzet event. Ini indikasi klasifikasi/pemetaan pemakaian yang perlu ditelusuri, bukan bukti seluruh bahan acara dibuang.

Setiap pencatatan kehilangan sebaiknya memiliki bahan/component, kuantitas, unit, alasan, tahap kejadian, dan nilai biaya. Pengukuran jumlah, jenis, dan sumber limbah merupakan dasar metode [EPA, Resources for Assessing Wasted Food](https://www.epa.gov/sustainable-management-food/resources-assessing-wasted-food). Pembelian dan persiapan kemudian disesuaikan dengan pesanan aktual, sebagaimana pendekatan [EPA, Source Reduction](https://www.epa.gov/sustainable-management-food/prevent-wasted-food-through-source-reduction). Ini rujukan metode, bukan benchmark persentase waste restoran Indonesia.

## 8. Temuan Audit HPP dan Data

### 8.1 Prioritas kritis: MINYAK IKAN salah konversi

**Bukti langsung:** receipt `RCV202610120009`, ID 2945, line 4629, tanggal 12 Oktober: pembelian 1 BTL dengan harga Rp46.000, tetapi isi diterima 1 ML dan faktor konversi 1. Biaya menjadi **Rp46.000/ML**.

Pada 17 Oktober, adjustment `IAD20261017-6101` dan `IAD20261017-8160` menambah total 580 ML dengan biaya tersebut, menghasilkan penambahan nilai **Rp26.680.000**. Terdapat tujuh movement pemakaian berbiaya Rp46.000/ML, total 59 ML atau Rp2.714.000. Movement lain menggunakan sekitar Rp74,19/ML. Perbedaan biaya tidak terselesaikan hanya dengan membuat kuantitas stok cocok.

Contoh dampak: pada order `POS-20261019-0023`, TAHU CABE GARAM dijual Rp18.000 dengan HPP Rp187.190,08. Nilai pemakaian minyak ikan 4 ML pada biaya salah saja sudah Rp184.000. Order ini tercatat bermargin negatif.

**Kesimpulan:** kesalahan konversi penerimaan terbukti; dampaknya menjalar ke lot, pemakaian, batch, dan HPP. Ukuran botol yang benar tetap harus dikonfirmasi dari master/faktur/kemasan. Jangan langsung mengalikan atau membagi seluruh sejarah tanpa memeriksa dokumen sumber dan transaksi turunannya.

**Tindakan yang disarankan, belum dieksekusi dalam analisis ini:** lakukan koreksi ter-audit berantai, simpan before/after, hitung ulang dampak POS serta component, lalu rekonsiliasi nilai awal + arus = nilai akhir. Jangan menambah/mengurangi stok fisik hanya demi menghapus selisih nilai.

### 8.2 Koreksi HPP Oktober sangat besar, bukan penghematan riil

| Rekonsiliasi HPP Oktober | Nilai |
|---|---:|
| HPP penjualan sebelum refund/koreksi | Rp45.239.237,89 |
| Pengurang HPP refund | -Rp32.678,18 |
| Koreksi HPP defisit bersih | -Rp15.934.077,27 |
| **HPP POS final tercatat** | **Rp29.272.482,44** |

MAGIC POWDER SHORT RIBS menyumbang koreksi -Rp16.017.923,89 melalui empat adjustment. Dua di antaranya, ID 1007 dan 1009 untuk order 6863 tanggal 28 Oktober, menggunakan provisional cost Rp228.881/GR sebelum diselesaikan dengan biaya aktual sekitar Rp64,438/GR. Batch `ICB202610280006` menghasilkan 420 GR dengan total biaya Rp27.063,98.

Koreksi ini sudah masuk angka HPP final. **Jangan menguranginya sekali lagi**, jangan menyebutnya pendapatan, dan jangan menilai kinerja dari HPP Rp45,24 juta sebelum koreksi. Penyebab aplikasi yang menghasilkan provisional cost salah belum dibuktikan dalam analisis ini.

### 8.3 Nilai awal September component tidak dapat dipercaya sebagai baseline

Snapshot KITCHEN component September memiliki nilai awal total **minus Rp1.415.436.570,93**. Penyumbang utama SAUCE BANGKOK: stok awal 855 GR tetapi nilainya **minus Rp1.416.005.411,46**. CHICKEN CUBE 40, QUARTER CHICKEN FRIED, dan CHICKEN SLICE SUSHI juga memiliki nilai awal negatif.

Karena itu, rumus HPP September `nilai awal + masuk - akhir` tidak layak dipakai tanpa restatement historis. Ini bukan bukti persediaan fisik minus miliaran atau kerugian riil sebesar angka tersebut.

### 8.4 Residual nilai Oktober dan biaya kosong

- Residual rekonsiliasi bahan BAR: **-Rp295.972,89**; bahan KITCHEN: **+Rp22.849.726,04**. Component KITCHEN: **-Rp137.075,21**. Ini residual metode rekonsiliasi nilai pada modul, bukan selisih kas atau langsung nilai barang hilang.
- Audit line produk positif dengan `cogs_amount = 0`: September 55 line, nilai line Rp13.240.000; Oktober 32 line, nilai line Rp767.000. Nilai ini merupakan line mentah sebelum seluruh alokasi/koreksi/extra; **bukan otomatis seluruhnya HPP yang hilang**.
- Audit tingkat order menemukan 14 order HPP nol pada September dan 3 pada Oktober. Tiga Oktober beromzet gabungan Rp265.000. Tingkat order dan line memiliki cakupan berbeda.
- Modul shrinkage menandai movement tanpa biaya: bahan/component masing-masing 12/18 pada September dan 14/45 pada Oktober. Tidak semua merupakan kerugian, tetapi menurunkan kepastian nilai pemakaian dan waste.
- Reversal yang belum terpetakan pada laporan shrinkage tercatat nol. Ini pemeriksaan terbatas, bukan bukti seluruh ledger sudah sempurna.

### 8.5 Event belum layak dibandingkan sebagai profit center penuh

September: omzet event Rp12.154.000 dengan HPP POS nol, sementara ada pengadaan dan pengeluaran process loss event. Oktober: BUFFET 45K memiliki HPP Rp1.480.000 sekaligus terdapat process loss bahan event Rp630.000. Perlu telusuri apakah Rp630.000 sudah tercermin dalam costing buffet atau merupakan biaya tambahan. **Jangan langsung menjumlahkan keduanya sebagai biaya acara, dan jangan mengabaikannya.**

## 9. Strategi dan Kebijakan

### 9.1 Arah kebijakan yang disarankan

1. **Keandalan biaya menjadi syarat sebelum evaluasi margin.** Buat antrian harian HPP nol, biaya unit berubah ekstrem, konversi beli-isi tidak wajar, dan margin order negatif. Pisahkan koreksi pembukuan dari kerugian fisik.
2. **Pengadaan mengikuti kebutuhan bersih.** Rumus kerja: kebutuhan sampai pengiriman berikutnya + safety stock yang disetujui - stok layak pakai - pesanan yang akan datang. Terapkan per profil/unit; jangan berdasarkan omzet total saja.
3. **Produksi bertahap, bukan batch kebiasaan.** Mulai dari base tea dan nasi. Catat produksi, sisa layak, spoil, dan kehabisan per shift; kecilkan batch uji, lalu sesuaikan dengan permintaan aktual.
4. **Upsell berdasarkan kontribusi dan stok layak.** Utamakan bahan utama yang benar-benar menumpuk, produk bermargin positif setelah biaya kanal, dan bahan yang masih aman/berkualitas. Jangan memilih menu hanya karena persentase margin atau umur lot tertinggi.
5. **Event memiliki laporan biaya sendiri.** Setiap penawaran harus mempunyai costing, target kontribusi, dokumentasi bahan masuk/pakai/sisa, serta evaluasi setelah acara. Hindari HPP nol atau konsumsi acara dimasukkan seluruhnya sebagai process loss.
6. **Marketplace dievaluasi dari dana bersih kontribusi.** Cocokkan order, refund, fee, promo merchant, packaging, dan settlement. Scale GrabFood hanya jika kontribusi setelah biaya kanal sehat, bukan karena omzetnya tumbuh paling cepat.
7. **Tutup bulan memakai kuantitas dan nilai.** Periksa saldo lot, movement, snapshot, biaya unit, dan nilai persediaan. Stok yang sudah tidak mismatch kuantitas tetap dapat mempunyai histori nilai yang salah.

### 9.2 Kebijakan pembelian dan harga

Untuk Bar, hentikan sementara pembelian ulang **hanya pada profil yang stoknya cukup dan mapping-nya valid**. Untuk Roastery, prioritaskan pengadaan bahan yang berputar; uji penawaran varian lambat tanpa menurunkan mutu. Untuk Kitchen, negosiasikan komoditas yang naik dan periksa spesifikasi Lamb Chop sebelum memindah pemasok.

Harga jual tidak dinaikkan merata. Review dimulai dari menu dengan HPP tervalidasi yang naik, kontribusi per unit rendah, atau biaya kanal tinggi. Gunakan:

```text
Kontribusi/order = penjualan bersih
                  - HPP valid
                  - packaging yang belum masuk HPP
                  - fee kanal
                  - promo yang ditanggung merchant
                  - biaya variabel lain yang relevan
```

Jangan mengurangkan diskon/refund dua kali jika sudah termasuk penjualan bersih. Besarnya target kontribusi harus disetujui pemilik berdasarkan kapasitas dan biaya tetap, bukan benchmark yang tidak diverifikasi.

### 9.3 Besaran peluang, bukan janji keuntungan

| Skenario uji | Perhitungan | Besaran indikatif | Batasan |
|---|---|---:|---|
| Kurangi separuh spoil/waste base tea + nasi + dua ice cream + fresh milk | 50% x sekitar Rp934.412 | Rp467.206/bulan | Tidak boleh mengorbankan ketersediaan/keamanan; belum biaya implementasi |
| Kendalikan stok bahan BAR mendekati saldo awal | Rp5.638.146 - Rp4.376.350 | Rp1.261.796 modal kerja | Bukan laba; hanya relevan jika stok benar-benar berlebih dan layak dipakai |
| Pulihkan event sebagian dengan costing lengkap | Contoh Rp5 juta omzet tambahan x kontribusi 30% | Rp1,5 juta kontribusi | Asumsi skenario internal, bukan forecast atau margin historis tervalidasi |

Ketiga angka **tidak dijumlahkan** menjadi janji penghematan karena satu berupa modal kerja, satu pengurangan kehilangan, dan satu skenario pertumbuhan.

Sebagai konteks biaya tetap, payroll gross hasil generate naik dari Rp21.247.692 menjadi Rp22.127.077. Rasionya terhadap omzet total naik dari 26,86% menjadi 30,87%. Ini belum seluruh beban tenaga kerja perusahaan dan belum memasukkan seluruh benefit/biaya tambahan. Gunakan untuk meninjau produktivitas dan penjadwalan, bukan langsung menyimpulkan kelebihan pegawai; hilangnya event memengaruhi pembaginya.

## 10. Rencana 30-60-90 Hari

Seluruh target berikut **usulan internal untuk disetujui**, bukan standar industri atau pekerjaan yang sudah diterapkan.

| Waktu | Pemilik pekerjaan | Tindakan | Ukuran selesai |
|---|---|---|---|
| Hari 1-3 | Finance + Inventory + admin aplikasi | Audit receipt MINYAK IKAN, adjustment, batch, dan POS turunannya | Konversi disetujui dari bukti; daftar dampak before/after lengkap |
| Hari 1-7 | Finance + admin aplikasi | Audit MAGIC POWDER, HPP nol, dan saldo awal component negatif | Akar sumber biaya diketahui; koreksi historis mendapat persetujuan; tidak ada adjustment fisik fiktif |
| Hari 1-7 | Head Bar + Head Kitchen | Log produksi/sisa base tea, nasi, fresh milk, ice cream | Kuantitas, unit, alasan, dan shift tercatat setiap hari; baseline tervalidasi |
| Hari 1-14 | Purchasing + masing-masing divisi | Cek fisik 74 profil tanpa pengeluaran dan bandingkan stok versus kebutuhan | Daftar buy/hold/use-up dengan penanggung jawab dan alasan |
| Hari 7-30 | Operasional + kasir | Uji upsell Mix Platter, Nasi Campur Bali, minuman pendamping; cek keluarga SKU kopsu | Ukur unit, kontribusi/order, dan waste; bukan omzet saja |
| Hari 7-30 | Marketing/event + Finance | Costing acara baru dan evaluasi event lama | Semua penawaran baru memiliki biaya dan target kontribusi; tidak memakai HPP nol |
| Hari 7-30 | Finance | Rekonsiliasi marketplace dan closing nilai Oktober | Settlement terhubung; selisih kuantitas/nilai diberi status terpisah |
| Hari 31-60 | Operasional | Evaluasi batch kecil dan reorder per item | Target awal waste item prioritas turun 25% dari baseline valid tanpa lonjakan stockout |
| Hari 31-60 | Purchasing | Negosiasi harga komoditas prioritas, validasi ukuran/unit | Perbandingan setara per unit dan kualitas; penghematan diukur dari invoice |
| Hari 61-90 | Pemilik + Finance | Review harga/menu, event, dan alokasi modal kerja | Keputusan berdasarkan tiga bulan data bersih, kontribusi kanal, dan rotasi fisik |

### Dashboard rapat mingguan yang disarankan

| Indikator | Pemisahan wajib | Respons jika bermasalah |
|---|---|---|
| Omzet bersih dan order | Reguler/event, divisi, kanal; per hari kalender | Cek volume, mix, harga, dan pembatalan |
| HPP/omzet dan kontribusi rupiah | HPP valid versus provisional; sebelum/sesudah fee | Audit biaya sebelum keputusan harga |
| Pembelian, SR, dan stok sisa | Gudang/divisi; pembelian eksternal versus transfer | Sesuaikan reorder, jangan hitung SR dua kali |
| Spoil/waste per item | Fisik, process loss, adjustment minus terpisah | Perbaiki prep, penyimpanan, mapping, atau pencatatan sesuai sebab |
| Stok tanpa pergerakan | Profil, umur lot, status fisik | Hold pembelian atau upsell layak, bukan hapus saldo otomatis |
| Anomali biaya | Unit conversion, HPP nol, margin negatif, residual nilai | Antrian audit dengan PIC dan tenggat |

## 11. Metode dan Lampiran

### 11.1 Apa yang diperiksa

Data diambil dengan transaksi database **read-only**, mencakup seluruh tanggal September dan Oktober, seluruh produk pada laporan detail, seluruh profil yang masuk cakupan modul bahan/component, penerimaan pembelian, pengadaan divisi, produksi, penyusutan, koreksi HPP, dan snapshot persediaan. Tidak ada transaksi bisnis atau saldo yang diubah dalam pekerjaan ini.

Penelusuran menggabungkan fungsi laporan aplikasi dengan query agregat independen dan pemeriksaan dokumen sumber. Detail metode, cakupan, rekonsiliasi, dan keterbatasan ada di [metodologi dan jejak audit](analisis_oktober_2026/METODOLOGI.md).

### 11.2 Lampiran data

| Berkas | Isi |
|---|---|
| [KPI bulanan](analisis_oktober_2026/kpi_bulanan.csv) | Omzet, segmen, HPP tercatat, margin, dan spoil/waste |
| [Produk September vs Oktober](analisis_oktober_2026/produk_september_vs_oktober.csv) | 245 produk; qty, omzet, HPP, margin, perubahan |
| [Harga beli pembanding](analisis_oktober_2026/harga_beli_pembanding.csv) | 146 kelompok bahan/merk/vendor/unit yang muncul dua bulan |
| [Penerimaan pembelian](analisis_oktober_2026/penerimaan_pembelian.csv) | 670 agregat profil/vendor/bulan/scope, termasuk signed reversal |
| [Aliran bahan dan component](analisis_oktober_2026/aliran_bahan_component.csv) | 747 agregat item/divisi/lokasi/bulan, kuantitas dan rupiah terpisah |
| [Efisiensi divisi](analisis_oktober_2026/efisiensi_divisi.csv) | 10 kombinasi bulan/divisi/lokasi, saldo dan residual nilai |
| [Saldo profil bulanan](analisis_oktober_2026/saldo_profil_bulanan.csv) | 1.242 baris material divisi dan component, bukan saldo gudang |
| [Kandidat tanpa pengeluaran](analisis_oktober_2026/kandidat_profil_tanpa_pengeluaran_oktober.csv) | 74 profil dengan saldo positif dan out_qty nol pada snapshot Oktober |
| [Penjualan kanal](analisis_oktober_2026/penjualan_kanal_sebelum_refund.csv) | Order dan tagihan sebelum refund, bukan settlement |
| [Penjualan harian](analisis_oktober_2026/penjualan_harian_sebelum_refund.csv) | 61 hari; basis paid_at, sebelum refund |
| [Hasil verifikasi](analisis_oktober_2026/verifikasi.json) | Jumlah baris dan rekonsiliasi otomatis |

CSV memakai koma sebagai delimiter, titik desimal, dan UTF-8 BOM untuk kemudahan impor spreadsheet. Jangan menjumlahkan kuantitas berbeda unit atau menjumlahkan seluruh tahapan produksi sebagai biaya akhir.

**Kesimpulan akhir:** bisnis reguler tidak sedang jatuh secara menyeluruh. Prioritas paling masuk akal adalah membenahi biaya yang salah, mengendalikan produksi yang terbuang, memulihkan produk bermargin sehat, dan membangun kembali event dengan costing lengkap. Keputusan margin dan efisiensi yang lebih agresif menunggu nilai persediaan serta HPP historis direkonsiliasi.
