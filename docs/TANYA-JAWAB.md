# FASHIONKU — NASKAH TANYA JAWAB
### Simulasi sesi klien & sidang dosen penguji + cara menjawabnya

Dokumen ini berisi pertanyaan yang **paling mungkin muncul** dari dua audiens, beserta jawaban yang
siap dibacakan. Setiap jawaban disusun dengan pola yang sama supaya mudah dihafal dan terdengar
meyakinkan tanpa terkesan menghafal.

---

## CARA MENJAWAB (BACA DULU — 3 MENIT)

Setiap jawaban memakai formula **4 langkah**:

| Langkah | Isi | Durasi |
|---------|-----|--------|
| 1. **Akui** | Ulangi inti pertanyaan dengan kalimat sendiri, tanda Anda paham | 5 detik |
| 2. **Inti** | Jawaban langsung: satu kalimat kesimpulan lebih dulu, baru alasannya | 20–30 detik |
| 3. **Bukti** | Sebut nama file/tabel/fitur nyata di project | 10 detik |
| 4. **Dampak** | Tutup dengan manfaat bisnis atau akademik | 5 detik |

**Kalimat pembuka yang aman:** *"Terima kasih, pertanyaannya menarik. Intinya begini…"*
**Kalimat penutup yang aman:** *"Kalau boleh saya tunjukkan di aplikasinya, ini bagiannya."*

**Tiga aturan emas:**
1. **Jangan berdebat.** Setuju dulu ("Betul, itu risikonya"), baru jelaskan mitigasinya.
2. **Jangan mengklaim lebih dari yang ada.** Lebih baik bilang "belum" + rencana, daripada
   dikoreksi di depan penguji.
3. **Selalu tahu angkanya.** Menyebut angka spesifik (62 tabel, 9 domain, 3 tipe order) membuat
   jawaban terasa dikuasai.

**Angka yang wajib hafal:**

| Fakta | Nilai |
|-------|-------|
| Domain backend | 9 |
| Tabel database | 62 |
| Endpoint API | ± 170 |
| File frontend | 404 |
| Tipe order | 3 (reguler, terjadwal, pre-order) |
| Role aktif | 2 (admin, buyer) |
| Lapisan arsitektur | 4 (Presentation, Application, Domain, Infrastructure) |
| Level kategori | 3 |
| Kombinasi import produk | 8 |
| Middleware auth | 4 lapis |

---

# BAGIAN A — PERTANYAAN KLIEN (PEMILIK TOKO / PENGGUNA BISNIS)

Bagian ini untuk sesi demo ke calon pengguna. Nada jawaban: **bahasa bisnis, minim istilah teknis.**

---

## A1. "Saya sudah jualan di marketplace besar. Kenapa saya butuh aplikasi sendiri?"

**Jawaban:**
"Betul, marketplace besar bagus untuk menjangkau pembeli baru. Tapi ada tiga hal yang tidak bisa Anda
kendalikan di sana: **data pelanggan**, **margin**, dan **aturan main**. Di aplikasi sendiri, data
pembeli sepenuhnya milik Anda, komisi tidak dipotong pihak lain, dan aturan promosi, ongkir, serta
harga Anda tentukan sendiri.

Yang paling penting: aplikasi ini bukan sekadar etalase. Di dalamnya ada **pencatatan HPP, stok, dan
keuangan** — hal yang tidak diberikan marketplace. Jadi Anda bisa tahu produk mana yang benar-benar
untung, bukan hanya mana yang laris."

**Penutup:** "Posisi aplikasi ini adalah kanal penjualan milik Anda sendiri, bukan pengganti marketplace —
keduanya bisa jalan bersamaan."

**Jangan katakan:** "Marketplace itu jelek." Klien Anda mungkin masih hidup dari sana.

---

## A2. "Masalah apa sebenarnya yang diselesaikan aplikasi ini?"

**Jawaban:**
"Ada empat masalah yang paling sering terjadi di toko fashion kecil-menengah:

1. **Harga pokok tidak diketahui pasti.** Banyak penjual menetapkan harga dengan menebak. Di sini HPP
   dihitung dari bahan baku dan resep produk, jadi harga jual saran keluar otomatis dari HPP + margin.
2. **Stok tidak sinkron.** Stok diingat-ingat, akhirnya oversold. Di sini setiap perubahan stok dicatat
   sebagai riwayat, bukan ditimpa angka, sehingga stok selalu bisa ditelusuri.
3. **Pesanan dan uang tercampur.** Ada pesanan yang sudah dibayar sebagian, ada yang belum. Di sini
   pembayaran bisa dicicil dan statusnya jelas: lunas atau belum.
4. **Data pelanggan hilang.** Di sini setiap pembeli punya catatan pelanggan yang bisa dipakai untuk
   menawarkan produk berikutnya."

---

## A3. "Apa bedanya dengan Tokopedia atau Shopee?"

**Jawaban:**
"Perbedaannya di **kontrol dan kedalaman pencatatan**.

| Aspek | Marketplace besar | Fashionku |
|-------|-------------------|-----------|
| Data pembeli | Milik platform | Milik Anda |
| Biaya per transaksi | Ada komisi | Tidak ada komisi pihak ketiga |
| HPP & BOM | Tidak ada | Ada, per produk dan per varian |
| Stok | Angka sederhana | Riwayat lengkap (ledger) |
| Keuangan | Tidak ada | Buku kas, cicilan, hutang-piutang |
| Tampilan toko | Template platform | Sepenuhnya Anda atur |

Jadi marketplace menjual **jangkauan**, aplikasi ini memberi **kendali dan pembukuan**."

---

## A4. "Fitur mana yang paling cepat menambah keuntungan saya?"

**Jawaban:**
"Tiga yang paling cepat terasa, biasanya dalam hitungan minggu:

1. **HPP + harga jual saran** — sering kali ada produk yang sebenarnya rugi tapi tidak disadari.
   Setelah HPP terlihat, harga bisa langsung dikoreksi.
2. **Voucher dan promo terkontrol** — diskon bisa dibatasi per produk, per minimum belanja, dan per
   kuota, jadi tidak bocor.
3. **Pre-order dan booking** — barang yang belum siap bisa tetap dijual, dan pembeli bisa memilih
   tanggal ambil di toko.

Ketiganya sudah ada di aplikasi ini tanpa perlu tambahan biaya."

---

## A5. "Biaya operasionalnya apa saja? Saya tidak mau dikejutkan biaya bulanan."

**Jawaban:**
"Yang wajib ada tiga: **domain**, **hosting/VPS**, dan **biaya transaksi payment gateway**. Payment
gateway di sini memakai Midtrans, yang memotong persentase per transaksi — kalau tidak ada transaksi,
tidak ada potongan.

Yang tidak wajib: server tambahan untuk realtime (bisa memakai server yang sama), layanan email pihak
ketiga (bisa memakai SMTP email toko sendiri), dan Firebase (opsional, hanya bila ingin login
Google/OTP).

Saya sengaja membangun sistemnya agar **tidak bergantung pada layanan berbayar tambahan** — antrean,
cache, dan sesi memakai database yang sama."

---

## A6. "Data pelanggan saya aman? Siapa yang bisa melihatnya?"

**Jawaban:**
"Data pelanggan hanya bisa diakses oleh akun **admin** yang sudah login dan punya izin. Tiga lapis
perlindungannya:

1. Setiap permintaan harus membawa token login yang sah.
2. Akun yang dinonaktifkan langsung kehilangan akses.
3. Setiap izin detail (lihat data, ubah, hapus) dicek **di server**, bukan hanya disembunyikan di
   tampilan.

Password disimpan dalam bentuk hash, tidak pernah dalam bentuk asli. Dan setiap login serta aksi
sensitif tercatat di log keamanan, jadi kalau ada akses janggal bisa ditelusuri."

---

## A7. "Bisa dipakai dari HP? Saya dan staf saya jarang di depan laptop."

**Jawaban:**
"Bisa. Tampilan menyesuaikan ukuran layar — dari HP, tablet, sampai desktop. Untuk panel admin, tabel
data tetap bisa digeser dan kolom bisa dipilih supaya nyaman di layar kecil. Aplikasinya berbasis web,
jadi tidak perlu install apa pun — cukup buka browser dan login."

---

## A8. "Kalau internet mati atau payment gateway gangguan, pesanan saya hilang?"

**Jawaban:**
"Tidak hilang, dan ini bagian yang saya rancang hati-hati:

- **Pesanan tersimpan hanya setelah semua langkah berhasil.** Kalau ada satu langkah gagal — misalnya
  stok tidak cukup — seluruh proses dibatalkan, jadi tidak ada pesanan setengah jadi.
- **Kalau pembayaran gangguan**, pesanan tetap ada dengan status menunggu bayar, dan pembeli bisa
  mencoba lagi.
- **Stok yang sempat terkunci** untuk pesanan yang tidak jadi dibayar akan dikembalikan, dan setiap
  perubahan stok tercatat sehingga tidak ada stok yang "hilang" tanpa jejak.
- **Kalau koneksi putus di tengah proses**, sistem mengenali percobaan yang sama dan tidak menghitung
  dua kali."

---

## A9. "Berapa lama staf saya perlu belajar memakainya?"

**Jawaban:**
"Untuk tugas harian — memproses pesanan, menambah produk, melihat stok — sekitar **satu sampai dua
jam**. Alasannya: pola semua tabel admin dibuat sama (cari, filter, pilih kolom, aksi per baris),
sehingga setelah paham satu halaman, halaman lain terasa familiar.

Untuk fitur yang lebih dalam (HPP, keuangan, import Excel), saya sarankan sesi terpisah setengah hari,
karena di situ ada istilah akuntansi yang perlu disamakan dulu."

---

## A10. "Saya sudah punya 500 produk di Excel. Harus input satu-satu?"

**Jawaban:**
"Tidak. Ada fitur **import Excel**: unduh template, isi, unggah, lalu sistem menampilkan pratinjau
validasi sebelum data masuk. Progresnya terlihat — berapa baris berhasil, berapa yang gagal, beserta
alasannya, jadi baris yang gagal bisa diperbaiki lalu diulang.

Satu hal yang saya rancang khusus: pencocokan data memakai **kode produk/SKU**, bukan nama. Jadi kalau
Anda mengganti nama produk nanti, data lama tidak rusak dan tidak terduplikasi. Import juga bisa
menangani produk dengan atau tanpa varian, dengan atau tanpa stok, HPP, dan harga jual — semuanya
dalam satu format file."

---

## A11. "Saya tidak paham akuntansi. Fitur keuangannya rumit tidak?"

**Jawaban:**
"Yang dipakai hanya tiga hal sehari-hari: **uang masuk**, **uang keluar**, dan **siapa yang belum
bayar**. Itu saja sudah cukup untuk mengisi buku kas.

Fitur yang lebih dalam boleh dipakai nanti kalau perlu: pembayaran bertahap (misal supplier dibayar
dua kali), nomor referensi transfer untuk mencocokkan dengan mutasi bank, dan daftar hutang-piutang
berdasarkan umur tagihan. Kalau tidak dipakai pun, aplikasi tetap berjalan normal."

---

## A12. "Bagaimana saya yakin staf saya tidak mengubah data penjualan?"

**Jawaban:**
"Ini salah satu keputusan desain yang saya ambil sengaja: **pesanan yang masuk dari pembeli tidak
dapat diedit oleh admin**. Yang bisa dilakukan admin hanya mengubah statusnya — diproses, ditolak,
dibatalkan, atau selesai — dan setiap perubahan status mengirim kabar ke pembeli.

Selain itu, harga dan nama produk di pesanan disimpan sebagai salinan saat transaksi terjadi, jadi
mengubah produk hari ini tidak mengubah riwayat pesanan bulan lalu. Untuk audit, setiap aksi tercatat."

---

## A13. "Kalau nanti saya buka cabang atau titipkan ke reseller, bisa?"

**Jawaban:**
"Versi sekarang dirancang untuk **satu toko, satu pengelola** — itu keputusan sadar supaya alurnya
sederhana dan tidak membingungkan. Untuk multi-cabang, fondasinya sudah siap karena data sudah
dipisah per domain (produk, stok, keuangan), sehingga penambahan entitas cabang bisa dilakukan tanpa
membongkar inti.

Kalau kebutuhan Anda memang multi-cabang sejak awal, saya sarankan dibahas terpisah karena akan
menambah struktur data dan hak akses."

**Catatan penyampaian:** jawab jujur seperti ini, jangan mengklaim "bisa semua". Klien menghargai
kejelasan batas.

---

## A14. "Ongkir dihitung bagaimana? Bisa pakai JNE, J&T, SiCepat?"

**Jawaban:**
"Saat ini ongkir dihitung dari **pengaturan toko**: tarif tetap, tarif per kilometer dari titik toko
ke alamat pembeli (alamat dipilih lewat peta), atau gratis. Kurir dan layanan bisa Anda daftarkan
sendiri, dan pembeli memilih dari daftar itu.

Integrasi otomatis ke API ekspedisi (harga ongkir real-time per kurir) belum ada — kalau dibutuhkan,
itu pekerjaan tambahan yang terpisah karena bergantung pada kerja sama akun ekspedisi."

---

## A15. "Promosi itu saya yang atur, atau harus minta izin dulu?"

**Jawaban:**
"Anda yang atur penuh. Banner promosi yang disimpan **langsung tayang** — tidak ada proses persetujuan
dan tidak ada biaya tayang. Yang penting banner diarahkan ke tujuan yang benar: produk tertentu,
kategori tertentu, atau halaman lain.

Untuk diskon berupa potongan harga, ada fitur voucher dengan batas yang ketat: minimum belanja,
minimum jumlah barang, batas pemakaian total, batas per pembeli, dan bisa dibatasi hanya untuk produk
tertentu."

---

## A16. "Kalau barang terakhir habis saat dua orang checkout bersamaan?"

**Jawaban:**
"Pesanan pertama yang menyelesaikan checkout akan mengunci stoknya; pesanan kedua ditolak dengan pesan
stok tidak cukup, bukan dibiarkan lolos. Kuncinya ada di pencatatan stok yang memakai kunci unik per
perubahan, sehingga satu peristiwa tidak pernah dihitung dua kali meskipun sistem mencoba ulang.

Kalau pesanan tidak dibayar sampai batas waktu, kunciannya dilepas kembali dan barang bisa dijual ke
pembeli lain."

---

## A17. "Kalau ada pembeli komplain atau chat di jam malam, bagaimana?"

**Jawaban:**
"Ada dua jalur: **chat langsung** yang masuk real-time, dan **tiket bantuan** yang bisa diberi
prioritas serta ditugaskan ke staf tertentu. Keduanya tercatat, jadi tidak ada keluhan yang hilang di
percakapan pribadi.

Untuk notifikasi, panel admin saya bagi dua tab: **Antrean** (proses kerja admin — berhasil atau gagal)
dan **Marketplace** (kejadian dari pembeli — pesanan baru, pembayaran masuk, pesan, tiket). Jadi saat
pagi, Anda bisa melihat apa yang perlu ditindaklanjuti."

---

## A18. "Setelah aplikasi jadi, siapa yang merawat? Kalau rusak bagaimana?"

**Jawaban:**
"Perawatan rutinnya ringan: backup database harian, pembaruan keamanan berkala, dan pemantauan log.
Aplikasi juga punya pencatatan kesalahan sehingga kalau ada gangguan, penyebabnya bisa dilacak.

Yang saya sarankan disepakati sejak awal: siapa yang memegang akses server, jadwal backup, dan
prosedur kalau ada gangguan di luar jam kerja. Ini urusan operasional, bukan teknis, tapi paling
menentukan ketenangan Anda."

---

## A19. "Laporan apa yang bisa saya baca tiap pagi?"

**Jawaban:**
"Empat yang paling berguna:

1. **Dashboard** — ringkasan penjualan dan tren pesanan.
2. **Arus kas** — uang masuk dan keluar, bisa difilter per tanggal, bulan, atau tahun.
3. **Stok** — posisi stok dan pergerakannya, bisa dilihat per produk, per bahan baku, atau per tanggal.
4. **Laporan HPP dan penjualan** — produk mana yang untung dan mana yang perlu dikoreksi harganya.

Semua grafik mengikuti filter yang Anda pilih, jadi yang tampil adalah data yang benar-benar Anda
butuhkan, bukan angka global yang membingungkan."

---

## A20. "Apa yang belum ada di aplikasi ini?"

**Jawaban:**
"Saya sebutkan terus terang supaya tidak ada kejutan:

1. **Belum multi-cabang / multi-reseller** — saat ini satu toko.
2. **Belum ada aplikasi mobile native** — saat ini berbasis web yang tetap nyaman di HP.
3. **Belum integrasi API ekspedisi otomatis** — ongkir masih dari pengaturan toko.
4. **Laporan BEP dan target penjualan** masih dalam rencana.
5. **Ulasan belum bisa dibalas publik oleh toko** — baru bisa dimoderasi.

Semua ini punya jalur pengembangannya masing-masing, dan struktur domainnya sudah disiapkan supaya
penambahan tidak membongkar bagian lain."

**Catatan:** jawaban ini justru menambah kredibilitas. Penguji dan klien sama-sama menghargai orang
yang tahu batas karyanya.

---

# BAGIAN B — PERTANYAAN DOSEN PENGUJI (SIDANG AKADEMIK)

Nada jawaban: **akademik, jujur, terstruktur**. Selalu mulai dari masalah, lalu keputusan, lalu bukti.

---

## B1. "Jelaskan latar belakang masalah penelitian/aplikasi ini."

**Jawaban:**
"Latar belakangnya adalah kesenjangan antara cara berjualan dan cara mencatat pada usaha fashion skala
kecil-menengah. Penjual umumnya sudah digital di sisi penjualan — lewat media sosial atau marketplace —
tetapi belum digital di sisi **pengendalian internal**: harga pokok tidak dihitung dari bahan, stok
tidak sinkron, dan arus kas tidak tercatat.

Akibatnya muncul tiga persoalan klasik: penetapan harga berbasis tebakan, kehilangan jejak stok, serta
ketidakmampuan mengevaluasi produk mana yang benar-benar menguntungkan. Aplikasi yang ada di pasar
umumnya berhenti pada fungsi transaksi (etalase dan checkout), bukan pada fungsi **kendali usaha**.

Karena itu saya membangun sistem yang menyatukan tiga hal dalam satu aplikasi: **kanal penjualan
(sisi pembeli), pengendalian operasional (produk, stok, HPP), dan pencatatan keuangan**."

**Bukti:** `docs/ARCHITECTURE.md` — skema data mencakup `raw_materials`, `product_costings`,
`stock_movements`, `financial_transactions`.

---

## B2. "Apa rumusan masalah dan tujuan yang Anda tetapkan?"

**Jawaban:**
"Rumusan masalahnya tiga:

1. Bagaimana merancang aplikasi yang dapat menangani transaksi penjualan daring **sekaligus** pencatatan
   harga pokok, stok, dan keuangan dalam satu kesatuan data.
2. Bagaimana menjaga konsistensi data ketika satu transaksi menyentuh banyak entitas — pesanan, stok,
   pembayaran — secara bersamaan.
3. Bagaimana merancang struktur perangkat lunak yang dapat dikembangkan per modul tanpa saling merusak.

Tujuannya: menghasilkan aplikasi marketplace fashion berbasis web yang **terintegrasi dengan
operasional toko**, dengan struktur modular dan integritas data terjaga."

---

## B3. "Batasan masalahnya apa saja?"

**Jawaban:**
"Lima batasan yang saya tetapkan secara sadar:

1. **Satu toko (single store)** — bukan multi-vendor; pelanggannya bukan penjual lain.
2. **Berbasis web** — tidak ada aplikasi native Android/iOS.
3. **Pembayaran memakai Midtrans** — tidak menangani settlement/refund keuangan secara internal.
4. **Ongkir berbasis pengaturan toko** — bukan integrasi API ekspedisi.
5. **Tidak mencakup akuntansi penuh** — pencatatan kas dan hutang-piutang, bukan laporan keuangan
   berstandar akuntansi (neraca/laba-rugi formal)."

**Catatan penyampaian:** batasan yang jelas menutup banyak pertanyaan lanjutan, dan menunjukkan Anda
memahami ruang lingkup karya sendiri.

---

## B4. "Metode pengembangan perangkat lunak yang Anda gunakan apa?"

**Jawaban:**
"Saya memakai pendekatan **iteratif-incremental** — kebutuhan diidentifikasi per modul, lalu tiap modul
dibangun, diuji, dan disempurnakan sebelum modul berikutnya. Praktiknya mirip siklus pendek: analisis
kebutuhan → perancangan → implementasi → pengujian → perbaikan.

Alasannya: kebutuhan aplikasi ini bertambah saat saya sendiri mencoba memakainya. Contoh konkret:
fitur import Excel awalnya hanya "upload dan simpan", lalu berkembang menjadi **pratinjau validasi** dan
**laporan progres** setelah terlihat bahwa kesalahan data sulit dilacak. Perubahan semacam ini sulit
ditampung oleh metode air terjun yang kaku.

Saya tidak mengklaim memakai Scrum secara formal — tidak ada sprint review terjadwal dengan tim, karena
pengembangan dilakukan sendiri. Yang saya pakai adalah prinsip iterasinya."

**Catatan:** jujur soal ini lebih aman. Jika penguji menanyakan artefak Scrum (backlog, burndown),
Anda tidak akan terpojok.

---

## B5. "Kenapa monolith, bukan microservices? Bukankah microservices lebih modern?"

**Jawaban:**
"Betul, microservices lebih modern — tetapi modern bukan kriteria utama, kesesuaian kebutuhan yang
utama. Saya memilih monolith modular dengan alasan terukur:

| Aspek | Microservices | Monolith modular (dipilih) |
|-------|---------------|----------------------------|
| Konsistensi data transaksi | Perlu saga/kompensasi lintas service | Satu transaksi database (ACID) |
| Kompleksitas operasional | Banyak service, service discovery, monitoring | Satu deploy, satu log |
| Kebutuhan tim | Beberapa tim paralel | Satu pengembang |
| Skala beban | Hemat bila beban per modul berbeda jauh | Cukup untuk skala toko |

Yang krusial: aplikasi ini **transaksional**. Satu checkout menyentuh pesanan, stok, voucher, dan
pembayaran sekaligus. Pada monolith, itu satu transaksi database yang bisa dibatalkan utuh. Pada
microservices, itu menjadi distributed transaction yang jauh lebih rawan.

Namun saya tidak membangun monolith "adonan". Batas modul tetap tegas lewat **Domain-Driven Design**
dengan lapisan dan kontrak repository. Jadi bila suatu saat modul perlu dipisah — misalnya layanan
notifikasi atau pembayaran — batasnya sudah ada."

**Bukti:** `app/Domains/*` memisahkan 9 domain; `app/Domains/routes.php` sebagai agregator.

---

## B6. "Kenapa memilih Laravel dan React? Kenapa tidak memakai CMS siap pakai seperti WooCommerce?"

**Jawaban:**
"Alasannya tiga, berurutan dari yang paling menentukan:

1. **Kebutuhan domain tidak standar.** CMS e-commerce menyediakan produk, keranjang, dan pesanan —
   tetapi tidak menyediakan **HPP dari resep bahan**, **riwayat pergerakan stok**, atau **buku kas
   dengan pembayaran bertahap**. Untuk menambahkannya ke CMS, saya harus memaksa konsep baru masuk ke
   struktur yang tidak dirancang untuk itu.
2. **Laravel menyediakan kebutuhan teknis yang tepat sasaran**: transaksi database, antrean pekerjaan,
   event/broadcast untuk realtime, orotisasi berbasis permission, dan ekosistem pengujian.
3. **React memisahkan antarmuka dari data.** Panel admin dan etalase pembeli punya kebutuhan berbeda,
   tetapi berbagi satu API. Pemisahan ini juga memaksa saya merancang API yang bersih, bukan sekadar
   merender halaman server-side.

Soal performa atau popularitas bukan alasan utama — yang utama adalah kecocokan antara kebutuhan
domain dan kemampuan framework."

---

## B7. "Kenapa memakai Domain-Driven Design? Apakah tidak berlebihan untuk skripsi/skala toko?"

**Jawaban:**
"Ini pertanyaan yang saya antisipasi, dan jawabannya: **DDD di sini dipakai pada level taktis, bukan
taktis-agresif**.

Awalnya kode saya memang MVC biasa. Masalah mulai muncul ketika aturan bisnis makin banyak: checkout
harus menghitung ongkir, memvalidasi voucher, mengurangi stok, membuat pembayaran, dan mengirim
notifikasi. Logika itu menyebar di controller dan model, sehingga sulit diuji dan sulit diubah.

Dengan DDD, saya hanya memindahkan logika ke **use case** dan mendefinisikan **kontrak repository** di
lapisan domain. Hasil nyatanya:

- Aturan bisnis bisa diuji tanpa memalsukan HTTP request.
- Controller kembali tipis: hanya menerjemahkan request ke use case.
- Penggantian detail teknis tidak merusak aturan bisnis.

Yang **tidak** saya lakukan: event sourcing, CQRS penuh, atau bounded context terpisah sebagai service —
itu yang akan berlebihan untuk skala ini."

**Bukti:** `Order/Ordering/Application/UseCases/CreateOrderUseCase.php` berisi seluruh orkestrasi
checkout; `Domain/Repositories/OrderRepositoryInterface.php` berisi kontrak.

---

## B8. "Tunjukkan rancangan basis data Anda. Bagaimana normalisasinya?"

**Jawaban:**
"Total **62 tabel**, saya kelompokkan menjadi 9 kelompok fungsional: identitas & keamanan, pengaturan
toko, katalog, promosi & voucher, belanja & pesanan, inventori & HPP, keuangan, komunikasi & dukungan,
serta operasional.

Relasi intinya:
`users → carts → cart_items`, lalu `orders → sub_orders → order_items`, `orders → payments`,
`products → product_variants → stock_movements`, dan `raw_materials → product_materials →
product_costings`.

Untuk normalisasi, struktur utama sudah **3NF**: tidak ada kumpulan data berulang (item pesanan
dipisah ke tabel sendiri), dan atribut non-kunci bergantung penuh pada kunci primernya. Contoh: varian
produk dipisah dari produk karena harga, SKU, dan stok bergantung pada varian, bukan pada produk.

Namun ada **dua denormalisasi yang disengaja**, dan saya siap mempertanggungjawabkannya — saya jelaskan
di pertanyaan berikutnya."

---

## B9. "Anda menyimpan nama dan harga produk di tabel order_items. Bukankah itu melanggar normalisasi?"

**Jawaban:**
"Betul, secara formal itu denormalisasi — dan itu **keputusan sadar**, bukan kelalaian.

Alasannya: pesanan adalah **dokumen historis**, bukan tampilan data terkini. Kalau `order_items` hanya
menyimpan `product_id`, lalu besok harga produk naik atau nama produk diubah, maka invoice bulan lalu
ikut berubah. Itu kesalahan serius dalam pembukuan: nilai transaksi yang sudah terjadi tidak boleh
berubah karena perubahan master data.

Dengan menyimpan **snapshot** (`product_name`, `sku`, `price`, `quantity`, `thumbnail`), pesanan menjadi
catatan permanen yang sah pada saat transaksi. Prinsip ini sama dengan praktik akuntansi: dokumen
transaksi bersifat immutable.

Jadi ada trade-off yang saya ambil: **sedikit redundansi data ditukar dengan integritas historis** —
dan untuk domain transaksi, integritas historis lebih tinggi prioritasnya."

**Catatan:** ini pertanyaan favorit penguji. Jawab dengan yakin, sebut kata "immutable" dan
"trade-off", jangan defensif.

---

## B10. "Bagaimana Anda menjamin konsistensi data saat satu checkout menyentuh banyak tabel?"

**Jawaban:**
"Dua mekanisme:

1. **Transaksi database (ACID).** Seluruh pembuatan pesanan — header pesanan, sub-pesanan per
   pengiriman, item pesanan, reservasi stok, dan catatan pembayaran — dibungkus dalam satu transaksi.
   Jika satu langkah gagal, semuanya dibatalkan. Tidak ada kondisi "pesanan jadi tetapi stok tidak
   berkurang".
2. **Idempotensi pada mutasi stok.** Setiap mutasi stok memiliki `movement_key` unik yang merepresentasikan
   satu peristiwa. Jika proses diulang karena retry atau webhook ganda, mutasi yang sama tidak dicatat
   dua kali.

Keduanya menjawab dua jenis risiko berbeda: transaksi menjawab kegagalan di tengah proses, sedangkan
idempotensi menjawab pengulangan peristiwa."

**Bukti:** `CreateOrderUseCase` — `DB::transaction(...)`; `stock_movements.movement_key` unik.

---

## B11. "Bagaimana Anda mencegah overselling (stok terjual melebihi persediaan)?"

**Jawaban:**
"Ada tiga lapis:

1. **Reservasi saat checkout.** Stok yang masuk keranjang checkout langsung direservasi
   (`stock_reserved`), sehingga pembeli lain melihat sisa stok yang benar.
2. **Pemisahan dimensi stok.** Tersedia, direservasi, dan pre-order dipisah. Jadi stok pre-order tidak
   bisa dipakai memenuhi pesanan reguler.
3. **Pelepasan reservasi otomatis.** Pesanan yang dibatalkan atau kedaluwarsa mengembalikan stok ke
   dimensi tersedia, dan pengembalian itu tercatat sebagai mutasi baru — bukan penimpaan angka.

Poin pentingnya: stok tidak pernah diperlakukan sebagai angka tunggal yang ditimpa. Semua perubahan
adalah **entri ledger** dengan saldo setelah mutasi (`balance_after`), sehingga ketika ada selisih bisa
ditelusuri kapan dan oleh transaksi apa."

---

## B12. "Bagaimana aspek keamanan aplikasi Anda? Jelaskan terhadap ancaman umum."

**Jawaban:**
"Saya petakan ke ancaman yang paling relevan:

| Ancaman | Mitigasi |
|---------|----------|
| **SQL Injection** | Seluruh akses data lewat ORM/query builder dengan parameter binding; tidak ada query yang menyisipkan input mentah |
| **XSS** | React melakukan escaping otomatis pada nilai yang dirender; tidak memakai `dangerouslySetInnerHTML` untuk data pengguna |
| **CSRF** | API memakai token Bearer (bukan cookie-session untuk endpoint API), sehingga tidak ada sesi otomatis yang bisa disalahgunakan |
| **Broken access control** | Rantai middleware: token sah → akun aktif → email terverifikasi → role → permission granular |
| **Password** | Disimpan sebagai hash; tidak pernah dikembalikan di response API |
| **Data exposure** | Response API lewat *resource/DTO* yang memilih field, bukan melempar model mentah |
| **Pemalsuan pembayaran** | Status pembayaran hanya berubah dari webhook yang **signature-nya diverifikasi**; harga tidak pernah diterima dari browser |

Prinsip yang saya pegang: **semua keputusan otorisasi dan perhitungan nilai uang terjadi di server**.
Antarmuka hanya menampilkan, tidak memutuskan."

**Bukti:** `app/Domains/Identity/Auth/Infrastructure/Middleware/*`, `HandleMidtransWebhookUseCase`,
`core/utils/apiClient.js` (interceptor token).

---

## B13. "Jelaskan mekanisme autentikasi dan otorisasi Anda."

**Jawaban:**
"Autentikasi memakai dua jalur yang menghasilkan token yang sama:

- **Password + OTP email**, atau
- **Firebase** (login Google/OTP).

Otorisasi memakai **RBAC**: role (`admin`, `buyer`) dan permission granular yang dicek middleware pada
setiap route. Middleware dirangkai berlapis:

```
auth:sanctum → active.user → verified.email → active.role / permission
```

Setiap lapis menjawab pertanyaan berbeda: *apakah token sah*, *apakah akun masih aktif*, *apakah email
terverifikasi*, dan *apakah role/permission-nya mengizinkan*.

Saya juga menerapkan **token per perangkat**: user bisa melihat sesi aktifnya di daftar perangkat dan
mencabutnya satu per satu. Untuk perpindahan role, token lama dicabut agar tidak terjadi dua konteks
aktif sekaligus."

---

## B14. "Anda memakai satu role `admin` untuk fungsi penjual. Bukankah itu menyalahi analisis kebutuhan?"

**Jawaban:**
"Justru sebaliknya — itu hasil analisis kebutuhan. Pada awalnya saya memisahkan role `seller` dan
`admin`. Namun setelah model bisnis ditetapkan sebagai **single store**, pemisahan itu menimbulkan
masalah nyata: data ganda, dua panel dengan fungsi yang sama, dan kebingungan saat menentukan siapa
pemilik data.

Karena pemilik toko sekaligus pengelola sistem, keduanya saya lebur menjadi role `admin`, sementara
akun seller lama dimigrasikan. Route `/seller/*` tetap ada untuk menjaga struktur URL dan kompatibilitas,
tetapi dilayani role `admin`.

Yang tetap terpisah adalah **permission**: siapa boleh menghapus, siapa boleh mengubah keuangan, siapa
boleh mengelola user. Jadi prinsip *least privilege* tetap berlaku, tanpa menduplikasi role."

**Catatan:** jika penguji menganggap ini kelemahan, balikkan: "Ini penyederhanaan berbasis model bisnis,
bukan penghilangan kontrol akses."

---

## B15. "Kenapa memakai WebSocket (Reverb) untuk chat dan notifikasi? Kenapa tidak polling saja?"

**Jawaban:**
"Polling berarti klien bertanya berulang: 'ada pesan baru?' — itu membebani server dan membuat pesan
terlambat sampai interval berikutnya. WebSocket membalik arahnya: server yang memberi tahu klien saat
peristiwa terjadi.

Dampak praktisnya pada dua fitur:
- **Chat** terasa instan, dan status "sudah dibaca" bisa dikirim balik.
- **Notifikasi admin** muncul tanpa refresh, yang penting karena admin bekerja sambil memantau antrean.

Saya memilih **Laravel Reverb** karena self-hosted dan memakai protokol Pusher, sehingga kompatibel
dengan `laravel-echo` + `pusher-js` di frontend tanpa biaya layanan pihak ketiga.

Untuk keandalan, pengiriman event memakai `ShouldBroadcastNow` agar tidak tertahan antrean. Dan setiap
channel punya aturan otorisasi — misalnya channel notifikasi hanya bisa dilanggan oleh admin pemilik id
tersebut."

---

## B16. "Bagaimana Anda menguji aplikasi ini?"

**Jawaban:**
"Saya memakai dua lapis pengujian:

1. **Pengujian otomatis** — PHPUnit untuk backend dan Vitest untuk frontend. Yang saya prioritaskan
   adalah **lapisan application dan domain**: use case checkout, validasi voucher, transisi status
   pesanan, dan perhitungan ongkir. Alasannya, di situlah aturan bisnis berada, sehingga kesalahan
   paling mahal ada di sana.
2. **Pengujian manual (black box)** — setiap alur dari sudut pandang pengguna: dari katalog, checkout,
   pembayaran, perubahan status, sampai ulasan.

Saya jujur menyampaikan bahwa **cakupan pengujian belum menyeluruh** — belum ada target persentase
tertentu dan belum ada pengujian beban. Yang sudah ada adalah fondasi: test runner terpasang, kasus uji
untuk alur kritis, dan struktur kode yang memisahkan logika dari HTTP sehingga mudah diuji."

**Catatan:** jangan mengklaim coverage 80% bila tidak bisa ditunjukkan. Penguji sering meminta bukti.

---

## B17. "Apakah Anda melakukan evaluasi usability?"

**Jawaban:**
"Belum secara formal dengan instrumen baku seperti SUS atau PIECES. Yang sudah saya lakukan adalah
evaluasi iteratif berbasis penggunaan sendiri dan perbaikan berulang — misalnya header tabel yang
dibuat menempel saat digulir, penghapusan tombol aksi yang duplikat, pemberian efek langsung pada
toggle aktif/nonaktif, serta penyeragaman pola tabel di semua halaman admin.

Untuk penelitian lanjutan, evaluasi formal bisa dilakukan dengan SUS (System Usability Scale) kepada
beberapa pengguna toko, atau PIECES untuk menilai performa, informasi, ekonomi, kontrol, efisiensi, dan
layanan. Itu saya tempatkan sebagai saran pengembangan, bukan klaim yang sudah dilakukan."

---

## B18. "Apa kontribusi/kebaruan aplikasi ini dibanding aplikasi sejenis?"

**Jawaban:**
"Saya tidak mengklaim menemukan algoritma baru. Kontribusi yang saya ajukan ada pada **integrasi dan
perancangan**:

1. **Integrasi lintas fungsi dalam satu model data** — penjualan, HPP berbasis resep, stok berbasis
   ledger, dan kas dalam satu kesatuan, bukan empat aplikasi terpisah.
2. **Model stok sebagai ledger dengan idempotensi** — pendekatan yang lebih lazim di sistem keuangan
   diterapkan pada persediaan toko kecil.
3. **Perancangan modular dengan Domain-Driven Design** pada skala aplikasi yang biasanya dibangun
   dengan MVC datar, sehingga aturan bisnis teruji dan dapat dikembangkan per modul.
4. **Import/export berbasis kode bisnis (SKU)** — mengatasi masalah nyata migrasi data dari Excel tanpa
   bergantung pada ID internal atau nama yang mudah berubah.

Dengan kata lain, kebaruan ada pada **cara merangkai dan menerapkan pola**, bukan pada penemuan
teknologi baru."

---

## B19. "Apa keterbatasan karya Anda, dan apa yang akan Anda ubah bila mulai dari nol?"

**Jawaban:**
"Keterbatasan yang saya akui:

1. Cakupan pengujian otomatis masih terbatas pada alur kritis.
2. Belum ada pengujian performa/beban dan belum ada evaluasi usability formal.
3. Belum multi-cabang; struktur data disiapkan, tetapi belum diimplementasikan.
4. Ongkir dan pengiriman belum terintegrasi API ekspedisi.
5. Realtime belum diuji pada kondisi jaringan buruk (reconnect berkepanjangan).

Bila mulai dari nol, dua hal yang akan saya ubah:

- **Menulis pengujian sejak awal per use case**, bukan setelah fitur selesai — biayanya jauh lebih
  murah dan refactor jadi lebih berani.
- **Menetapkan konvensi data dan penamaan kode lebih dulu** (pola penomoran dokumen, satuan, atribut),
  karena keputusan awal yang setengah matang menimbulkan migrasi tambahan di tengah jalan."

---

## B20. "Siapa aktor sistem dan bagaimana pemodelan use case-nya?"

**Jawaban:**
"Dua aktor utama:

**Buyer** — melihat katalog, mencari, memilih varian, mengelola keranjang dan wishlist, klaim voucher,
checkout, membayar, melihat riwayat, memberi ulasan, chat, dan mengajukan tiket bantuan.

**Admin** — dua kapasitas dalam satu aktor: sebagai **penjual** (produk, kategori, promosi, voucher,
pesanan, ulasan, pelanggan) dan sebagai **operator** (bahan baku, HPP, stok, keuangan, jadwal, user,
pengaturan toko, notifikasi).

Use case yang paling kompleks adalah **checkout**, karena memuat beberapa use case lain sebagai bagian:
perhitungan ongkir, validasi voucher, reservasi stok, pembuatan pembayaran, dan pengiriman notifikasi.
Karena itu ia saya jadikan satu use case tersendiri yang mengorkestrasi yang lain."

---

## B21. "Bagaimana Anda menangani perubahan harga bahan baku terhadap HPP produk yang sudah ada?"

**Jawaban:**
"Saya memperlakukannya sebagai **efek berantai yang dicatat**, bukan sekadar menimpa angka.

Alurnya: harga bahan diperbarui → harga rata-rata bahan (`average_cost`) berubah → HPP produk yang
memakai bahan tersebut dihitung ulang berdasarkan resep (BOM) → dampak perubahannya dicatat di
`product_costing_impacts` beserta riwayat harga bahan di `raw_material_cost_histories`.

Manfaatnya: ketika harga bahan naik, saya bisa menjawab pertanyaan manajerial *"produk mana yang HPP-nya
terdampak dan sebesar apa?"* — bukan hanya *"HPP sekarang berapa?"*. Ini yang membedakan pencatatan
biaya biasa dengan pengendalian biaya."

**Bukti:** tabel `raw_material_cost_histories`, `product_costing_impacts`, halaman `/admin/hpp-report`.

---

## B22. "Bagaimana strategi Anda untuk performa ketika data bertambah besar?"

**Jawaban:**
"Saya belum melakukan uji beban, jadi saya jelaskan **strategi** yang sudah diterapkan dan yang
direncanakan:

Sudah diterapkan:
- **Indeks pada kolom pencarian kunci** — slug produk, SKU varian, kode bahan, nomor pesanan.
- **Pagination pada semua daftar**, bukan mengambil seluruh tabel.
- **Pemisahan beban frontend** — bundel dipecah per vendor sehingga halaman yang tidak memuat peta atau
  grafik tidak mengunduhnya.
- **Caching di sisi klien** lewat React Query, sehingga navigasi tidak selalu memicu request baru.
- **Agregasi di database** untuk laporan (bukan menarik semua baris ke PHP).

Direncanakan bila volume meningkat: indeks komposit sesuai pola filter, cache hasil laporan yang mahal,
antrean untuk proses berat seperti import besar, serta pemisahan read replica untuk laporan.

Saya menyampaikan ini sebagai rencana, bukan hasil pengukuran — saya tidak ingin mengklaim angka yang
belum saya uji."

---

## B23. "Bagaimana aplikasi ini akan di-deploy dan dipelihara?"

**Jawaban:**
"Arsitekturnya sudah disiapkan untuk itu: satu aplikasi, satu database, dan proses terpisah untuk
antrean serta WebSocket. Build produksi menghasilkan aset terkompilasi di `public/build`, lalu
konfigurasi dan route di-cache dengan `php artisan optimize`.

Yang perlu disiapkan di server: PHP dengan ekstensi standar, MySQL, web server, dan supervisor untuk
menjaga proses antrean serta WebSocket tetap hidup. Variabel sensitif (kredensial database, kunci
Midtrans, konfigurasi Firebase) diletakkan di environment, tidak di kode.

Untuk pemeliharaan: backup database terjadwal, rotasi log, pembaruan dependensi keamanan, dan
pemantauan. Saya juga menyiapkan pencatatan kesalahan (error log) agar gangguan bisa dilacak."

---

## B24. "Bagaimana etika dan perlindungan data pribadi pengguna?"

**Jawaban:**
"Tiga prinsip yang saya terapkan:

1. **Minimalisasi data** — hanya menyimpan data yang diperlukan untuk transaksi dan pengiriman: identitas,
   kontak, dan alamat.
2. **Pembatasan akses** — data pelanggan hanya dapat diakses admin berizin; password di-hash; token dapat
   dicabut per perangkat.
3. **Transparansi & kontrol pengguna** — pengguna dapat melihat dan mengubah datanya, mencabut sesi
   perangkat, serta menghapus akun melalui verifikasi OTP.

Untuk penggunaan komersial, saya sadar masih diperlukan penyesuaian dengan UU PDP: kebijakan privasi
tertulis, persetujuan eksplisit, dan prosedur penghapusan data yang terdokumentasi. Itu bagian
kepatuhan, dan saya tempatkan sebagai pekerjaan lanjutan."

---

## B25. "Apa yang membuat Anda yakin aplikasi ini layak digunakan, bukan hanya selesai dibuat?"

**Jawaban:**
"Ukuran saya bukan 'semua fitur ada', tetapi apakah **keputusan-keputusan kecilnya masuk akal untuk
pemakaian harian**. Tiga contoh:

1. Pesanan dari pembeli tidak bisa diedit admin — karena kepercayaan pada laporan penjualan lebih penting
   daripada kenyamanan administratif.
2. Status pembayaran hanya berubah dari webhook bertanda tangan — karena nilai uang tidak boleh
   bergantung pada apa yang dikirim browser.
3. Notifikasi admin dibagi **Antrean** dan **Marketplace** — karena pekerjaan admin dan kejadian pembeli
   adalah dua hal berbeda yang tidak seharusnya tercampur di satu daftar.

Ketiganya bukan fitur yang dipamerkan di demo, tetapi justru itu yang menentukan apakah sistem dipakai
serius atau ditinggalkan setelah sebulan."

---

# BAGIAN C — PERTANYAAN TEKNIS SUSULAN (DEEP DIVE)

Biasanya muncul setelah penguji tertarik pada satu bagian. Jawab pendek, lalu tunjukkan kodenya.

---

## C1. "Coba jelaskan satu transaksi dari klik 'Checkout' sampai status selesai."

**Jawaban:**
"Alurnya enam langkah:

1. **Permintaan masuk** ke `POST /api/v1/order/orderings` dengan daftar item, alamat, kurir, voucher,
   dan metode bayar.
2. **Validasi** oleh FormRequest: kelengkapan data dan tipe order.
3. **`CreateOrderUseCase`** menjalankan orkestrasi: hitung ongkir (`GetShippingOptionsUseCase`), evaluasi
   voucher (`VoucherCheckoutService`), lalu masuk ke `DB::transaction`.
4. **Di dalam transaksi**: buat `orders` (nomor dari `code_patterns`), `sub_orders` per pengiriman,
   `order_items` sebagai snapshot, reservasi stok (`StockMovementService::reserveCheckout`), catat
   `payments`, minta token Midtrans, dan kirim notifikasi admin. Jika satu gagal, semuanya dibatalkan.
5. **Pembeli membayar** melalui Snap. Midtrans memanggil webhook.
6. **`HandleMidtransWebhookUseCase`** memverifikasi signature, memperbarui status pembayaran dan pesanan,
   lalu stok dikonversi dari reservasi menjadi pengurangan. Setelah itu admin memproses status sampai
   selesai, dan pembeli memberi ulasan."

**Bukti:** `Order/Ordering/Application/UseCases/CreateOrderUseCase.php`,
`Order/Payment/Application/UseCases/HandleMidtransWebhookUseCase.php`.

---

## C2. "Apa itu use case di kode Anda, dan kenapa tidak langsung di controller?"

**Jawaban:**
"Use case adalah kelas yang merepresentasikan **satu aksi bisnis yang utuh** — misalnya 'buat pesanan',
'batal pesanan', 'ubah status pesanan'. Ia menerima data masukan, memanggil repository dan service yang
dibutuhkan, dan mengembalikan hasil.

Controller saya tipis: hanya memvalidasi request, memanggil use case, lalu mengemas response. Alasannya:

- **Dapat diuji tanpa HTTP** — cukup memanggil use case dengan data.
- **Tidak terikat framework** — aturan bisnis tidak bergantung pada `Request` atau `Response`.
- **Dapat dipakai ulang** — checkout dari keranjang dan checkout langsung memakai use case yang sama.

Ini pemisahan tanggung jawab (Single Responsibility) pada level arsitektur."

---

## C3. "Kenapa ada interface repository di lapisan domain?"

**Jawaban:**
"Karena lapisan domain tidak boleh tahu bagaimana data disimpan. Domain hanya mendefinisikan kontrak:
'metode apa yang harus tersedia' — misalnya `findByNumber`, `save`, `paginate`.

Implementasi konkretnya (Eloquent) ada di lapisan infrastructure. Keuntungannya: aturan bisnis tidak
bergantung pada ORM tertentu, dan saat pengujian saya bisa memakai implementasi palsu tanpa database.

Ini penerapan **Dependency Inversion** — arah dependensi menuju abstraksi, bukan ke detail."

---

## C4. "Bagaimana middleware bekerja di Laravel, dan bagaimana Anda memakainya?"

**Jawaban:**
"Middleware adalah lapisan yang dijalankan sebelum/sesudah request mencapai controller: ia bisa
menerima, menolak, atau meneruskan request.

Saya memakainya untuk pertahanan berlapis: memastikan token sah, akun aktif, email terverifikasi, lalu
role dan permission sesuai. Bila salah satu gagal, response berhenti di lapisan itu dengan kode yang
tepat (401/403). Ini lebih aman daripada memeriksa izin di masing-masing controller, karena tidak bisa
terlupa di route baru."

---

## C5. "Bagaimana OTP diamankan?"

**Jawaban:**
"Empat hal yang saya jaga:

1. **Disimpan di tabel khusus** (`otp_challenges`) dengan masa berlaku, bukan disimpan di sesi atau
   dikirim balik ke klien untuk dipercaya.
2. **Diverifikasi di server** dengan pencocokan terhadap data yang tersimpan, bukan terhadap nilai dari
   klien.
3. **Sekali pakai** — setelah berhasil, OTP tidak bisa dipakai ulang.
4. **Dibatasi per kebutuhan** — ada jalur kirim ulang dengan batas, sehingga tidak bisa dijadikan alat
   brute force atau spam email.

Untuk login, token yang dihasilkan memakai Sanctum sehingga bisa dicabut per perangkat."

---

## C6. "Jelaskan cara kerja voucher di checkout. Bagaimana mencegah pemakaian ganda?"

**Jawaban:**
"Voucher dievaluasi **di server** oleh `VoucherCheckoutService::evaluate()`. Ia memeriksa: kode valid,
masa berlaku, kuota total (`usage_limit`), kuota per pengguna (`usage_limit_per_user`), syarat minimum
belanja, minimum jumlah item, minimum jenis produk, serta daftar produk yang diizinkan.

Bila lolos, ia mengembalikan dua nilai terpisah: `discount` (potongan harga barang) dan
`shipping_discount` (potongan ongkir). Pencegahan pemakaian ganda terjadi di dalam transaksi database:
penghitung pemakaian (`used_count`) dan status voucher pengguna diperbarui bersamaan dengan pembuatan
pesanan. Jadi dua request bersamaan tidak bisa sama-sama lolos, karena yang kedua membaca nilai terbaru."

---

## C7. "Apa itu ledger stok yang Anda sebut, dan kenapa memilihnya?"

**Jawaban:**
"Ledger adalah daftar mutasi: setiap perubahan dicatat sebagai baris dengan **delta**, **saldo setelah
mutasi**, **jenis mutasi**, **referensi**, dan **waktu**. Stok saat ini adalah hasil akumulasi, bukan
angka yang ditimpa.

Alasannya tiga:
1. **Audit** — bisa menjawab 'kenapa stok jadi 3?' dengan menunjuk riwayat.
2. **Idempotensi** — `movement_key` unik membuat satu peristiwa tidak dihitung dua kali.
3. **Rekonsiliasi** — saat opname, selisih bisa dijelaskan, bukan sekadar 'dikoreksi'.

Kelemahannya: butuh lebih banyak baris dan perlu agregasi untuk laporan. Itu trade-off yang saya ambil
karena persediaan adalah aset."

---

## C8. "Bagaimana HPP dihitung? Tunjukkan rumusnya."

**Jawaban:**
"Dua tahap:

**Tahap 1 — biaya bahan per produk/varian:**
`bahan_terpakai = Σ (qty_bahan × harga_rata_rata_bahan)`

**Tahap 2 — HPP dan harga jual saran:**
```
HPP         = biaya_bahan + tenaga_kerja + overhead
Harga_saran = HPP + (HPP × margin%)
```

Karena itu margin 0% harus menghasilkan harga jual sama dengan HPP. Saya sempat menemukan bug yang
membuat harga saran tidak konsisten dengan margin — dan itu menjadi contoh pentingnya pengujian pada
rumus, bukan hanya pada tampilan."

**Bukti:** `Catalog/Product/Costing/*`, tabel `product_costings`, `product_materials`,
`product_variant_materials`.

---

## C9. "Bagaimana notifikasi realtime sampai ke browser?"

**Jawaban:**
"Rantainya: aksi terjadi di server → service menyimpan notifikasi ke tabel `admin_notifications` →
event `AdminNotificationCreated` di-broadcast ke channel privat `admin.{userId}.notifications` →
Laravel Echo di browser yang berlangganan channel tersebut menerima payload → panel memperbarui badge
dan menampilkan item.

Otorisasi channel ada di `routes/channels.php`: hanya admin dengan id tersebut yang boleh berlangganan.
Jadi realtime tidak membuka celah kebocoran data, karena langganan pun diverifikasi."

---

## C10. "Bagaimana Anda menangani kategori tiga level?"

**Jawaban:**
"Dengan pola adjacency list: setiap baris kategori menyimpan `parent_id`. Untuk memudahkan pencarian
dan navigasi, saya menambahkan `full_slug` yang merepresentasikan jalur lengkap, serta `level` yang
menyatakan kedalaman.

Efeknya: pencarian produk berdasarkan jalur kategori menjadi satu query, bukan rekursi berulang.
Untuk operasi hierarki (ambil leluhur, ambil keturunan, pindahkan node) saya memakai paket
`staudenmeir/laravel-adjacency-list` yang memang dirancang untuk pola ini."

---

## C11. "Kenapa import memakai kode, bukan ID database atau nama?"

**Jawaban:**
"Tiga alasan:

1. **ID tidak bermakna bagi pengguna** — pengguna tidak melihat ID di aplikasi, jadi tidak mungkin
   memasukkannya ke Excel.
2. **Nama mudah berubah** — mengganti nama produk akan memutus pencocokan dan berpotensi membuat data
   ganda.
3. **Kode adalah identitas bisnis** — SKU dan kode bahan memang dibuat untuk mengidentifikasi barang.

Alurnya: kode ditemukan → **update**; kode tidak ditemukan → **create**. Semuanya dalam transaksi per
batch, dengan pratinjau validasi sebelum eksekusi, sehingga kesalahan bisa dicegah lebih awal."

---

## C12. "Bagaimana Anda menangani order yang dibatalkan? Stok dan uangnya bagaimana?"

**Jawaban:**
"Untuk stok: reservasi dilepas kembali ke dimensi tersedia, dan pelepasan itu dicatat sebagai mutasi
baru — bukan menghapus mutasi lama. Jadi jejaknya tetap ada.

Untuk uang: bila pembayaran sudah diterima, pembatalan tidak menghapus catatan pembayaran. Yang berubah
adalah status pesanan, dan pengembalian dana dinyatakan sebagai proses terpisah. Ini keputusan sadar:
riwayat keuangan tidak boleh dihapus, karena bertentangan dengan prinsip audit."

---

## C13. "Bagaimana Anda memastikan frontend tidak bisa memanipulasi harga atau status?"

**Jawaban:**
"Dengan tidak mempercayainya sama sekali. Frontend hanya mengirim **niat**: produk mana, varian mana,
berapa jumlahnya, alamat mana, voucher apa. Harga, diskon, ongkir, dan total dihitung ulang di server
dari sumber data sebenarnya.

Hal yang sama berlaku untuk status pembayaran: nilai status tidak pernah diterima dari klien, hanya dari
webhook yang signature-nya diverifikasi. Dengan kata lain, **setiap angka yang bernilai uang berasal
dari server**."

---

## C14. "Bagaimana struktur state di frontend Anda? Kenapa React Query?"

**Jawaban:**
"Saya membagi state sesuai sifatnya:

| Jenis state | Solusi | Contoh |
|-------------|--------|--------|
| Server state | TanStack Query | daftar produk, pesanan, voucher |
| Auth/sesi | React Context | user, token, role, permission |
| Form | state lokal + hook | form produk, checkout |
| UI | Context/hook lokal | sidebar, modal, mode tampilan, kolom terpilih |
| Realtime | Echo + Context | chat, notifikasi |

React Query saya pilih karena masalah utama data server bukan 'menyimpan', tetapi **kesegaran**:
cache, refetch, invalidasi setelah mutasi, dan status loading/error yang konsisten. Menulis itu sendiri
dari nol berarti mengulang pekerjaan yang sudah mapan."

---

## C15. "Apa satu bagian kode yang paling Anda banggakan, dan kenapa?"

**Jawaban:**
"`CreateOrderUseCase`. Bukan karena paling panjang, tetapi karena di situ semua keputusan desain bertemu:
pemisahan tanggung jawab (memanggil service yang tepat), konsistensi transaksi, idempotensi stok,
keamanan nilai uang, dan pencatatan riwayat.

Kalau ada satu bagian yang harus saya pertanggungjawabkan di depan penguji, itu bagian ini — karena bila
satu transaksi saja salah di sini, seluruh laporan keuangan toko ikut salah."

---

# BAGIAN D — PERTANYAAN JEBAKAN & CARA MENGHADAPINYA

---

## D1. "Kalau produknya satu juta, aplikasi Anda masih jalan?"

**Jawaban:**
"Untuk daftar produk, iya — karena semua daftar memakai pagination dan pencarian memakai indeks, jadi
yang diambil hanya halaman yang diminta. Yang perlu perhatian pada skala itu adalah **laporan agregat**
dan **import massal**: keduanya perlu antrean dan cache.

Saya tidak mengklaim sudah menguji skala tersebut. Yang bisa saya pastikan secara rancangan: tidak ada
bagian yang menarik seluruh tabel ke memori pada alur normal."

---

## D2. "Ini kan cuma CRUD. Apa bedanya dengan tugas biasa?"

**Jawaban:**
"Bagian CRUD memang ada dan itu wajar — master data butuh CRUD. Yang membedakan ada di tiga hal:

1. **Logika lintas entitas** — checkout menyentuh pesanan, stok, voucher, pembayaran, dan notifikasi
   dalam satu transaksi.
2. **Model domain yang tidak sederhana** — HPP berbasis resep bahan, stok berbasis ledger, keuangan
   dengan pembayaran bertahap dan umur tagihan.
3. **Konsekuensi kesalahan** — kesalahan di sini bukan sekadar tampilan, tetapi stok dan laporan keuangan.

CRUD adalah bagian permukaan; yang saya bangun adalah aturan di baliknya."

---

## D3. "Kenapa tidak pakai Firebase untuk semuanya, tanpa backend sendiri?"

**Jawaban:**
"Firebase kuat untuk autentikasi dan sinkronisasi data realtime, tetapi aplikasi ini butuh **aturan bisnis
yang ketat di server**: reservasi stok, kalkulasi HPP, validasi voucher, dan verifikasi webhook
pembayaran. Logika tersebut harus berada di tempat yang tidak bisa disentuh klien.

Selain itu, laporan dan agregasi lintas tabel jauh lebih matang di database relasional. Karena itu
Firebase saya pakai hanya untuk kebutuhan yang memang cocok: autentikasi dan push notification."

---

## D4. "Kalau server mati, data pesanan hilang?"

**Jawaban:**
"Tidak, dengan syarat praktik operasional dijalankan: **backup database terjadwal** dan penyimpanan
backup di lokasi berbeda. Data transaksi sudah tersimpan permanen dengan mekanisme ACID, jadi selama
proses selesai, data tidak setengah jadi.

Yang jujur perlu saya sampaikan: ketersediaan (uptime) bukan bagian yang saya uji. Itu masuk wilayah
operasional dan infrastruktur, bukan perancangan aplikasi."

---

## D5. "Apakah aplikasi ini sudah diuji oleh pengguna nyata?"

**Jawaban:**
"Belum secara formal. Yang sudah dilakukan adalah pengujian fungsional dan evaluasi iteratif oleh saya
sendiri sebagai pengguna pertama, ditambah perbaikan berdasarkan kasus nyata yang muncul saat dipakai
(misalnya bug perhitungan margin, duplikasi tombol aksi, dan tabel yang tidak bisa digeser).

Untuk klaim akademik, saya menempatkannya sebagai **keterbatasan**, dan evaluasi pengguna formal dengan
instrumen (SUS/PIECES) saya cantumkan sebagai saran pengembangan."

---

## D6. "Kenapa tidak dibuat aplikasi mobile sekalian?"

**Jawaban:**
"Karena prioritasnya **cakupan fungsi lebih dulu, baru kanal**. Dengan aplikasi web, satu basis kode
melayani desktop dan ponsel sekaligus, dan pembaruan langsung berlaku tanpa proses rilis ke app store.
Untuk operasional toko yang banyak dikerjakan di laptop, web sudah mencukupi.

Bila nanti kebutuhan mobile makin besar, jalurnya ada dua: PWA untuk pemakaian seperti aplikasi, atau
membungkus API yang sudah ada menjadi aplikasi native. API-nya sudah siap dipakai karena memang berbasis
REST."

---

## D7. "Bagian mana yang Anda kerjakan sendiri?"

**Jawaban (jujur, sesuai kondisi Anda):**
"Perancangan sistem, keputusan arsitektur, pemodelan data, alur bisnis, serta validasi setiap bagian
adalah tanggung jawab saya. Saya menggunakan perkakas bantu termasuk asisten kode untuk mempercepat
penulisan; namun setiap bagian saya uji, saya sesuaikan, dan saya harus bisa menjelaskan alasannya —
seperti yang sedang saya lakukan sekarang.

Saya memandangnya setara dengan memakai framework, library, atau generator kode: alat mempercepat
pekerjaan, tetapi keputusan dan tanggung jawab tetap milik perancang."

**Catatan:** sampaikan sesuai kondisi sebenarnya. Penguji menghargai kejujuran yang disertai penguasaan;
yang diuji adalah pemahaman Anda, bukan siapa yang mengetik.

---

## D8. "Kalau Anda diberi waktu dua minggu lagi, apa yang Anda kerjakan lebih dulu?"

**Jawaban:**
"Tiga, berurutan:

1. **Menutup celah pengujian pada alur uang** — checkout, pembayaran, pembatalan, dan pengembalian stok.
   Di situlah risiko tertinggi.
2. **Laporan BEP dan target penjualan** — karena langsung menjawab kebutuhan manajerial yang sudah
   disebut pemilik toko.
3. **Evaluasi usability singkat** dengan beberapa pengguna toko nyata, lalu memperbaiki temuan paling
   sering.

Saya memilih urutan itu berdasarkan risiko, bukan berdasarkan yang paling menarik dikerjakan."

---

## D9. "Apa risiko terbesar aplikasi ini bila dipakai besok?"

**Jawaban:**
"Bukan pada fitur, tetapi pada **disiplin operasional**: bila data bahan tidak diperbarui, HPP akan
menyesatkan; bila opname stok tidak rutin, ledger akan menyimpang dari kenyataan.

Karena itu saya menyarankan tiga kebiasaan: opname berkala, pencatatan pembelian bahan setiap kali
terjadi, dan backup harian. Teknologi hanya menjaga konsistensi bila datanya diisi dengan benar."

---

## D10. "Coba sebutkan satu kesalahan dalam rancangan Anda."

**Jawaban:**
"Awalnya saya memisahkan role `seller` dan `admin` berdasarkan asumsi pasar multi-vendor, padahal model
bisnisnya single store. Akibatnya ada duplikasi kewenangan dan data yang tidak perlu, dan saya harus
melakukan migrasi untuk meleburnya.

Pelajaran yang saya ambil: **model bisnis harus dikunci sebelum struktur role dan data dirancang.**
Kesalahan itu sekarang justru menjadi bukti bahwa keputusan arsitektur harus mengikuti kebutuhan bisnis,
bukan tren."

---

# BAGIAN E — CARA MENJAWAB DENGAN BAIK (PANDUAN PRAKTIS)

---

## E1. Tiga hal yang membuat jawaban terdengar meyakinkan

1. **Kesimpulan dulu, alasan kemudian.** "Bukan karena tren, tetapi karena transaksi butuh ACID."
   Penguji menilai kejelasan berpikir, bukan panjang jawaban.
2. **Sebut nama nyata.** Tabel, file, endpoint, atau fitur. Ini membedakan yang memahami dari yang
   menghafal.
3. **Akui batas dengan rencana.** "Belum saya uji; yang sudah saya siapkan adalah…" lebih kuat daripada
   jawaban mengambang.

## E2. Saat tidak tahu jawabannya

Jangan mengarang. Gunakan pola ini:

> "Untuk bagian itu saya belum melakukan pengujian lanjutan, jadi saya tidak ingin memberi angka.
> Yang bisa saya jelaskan adalah rancangannya: …. Kalau diizinkan, saya catat sebagai masukan untuk
> perbaikan berikutnya."

Penguji jauh lebih menghargai ini daripada jawaban percaya diri yang salah.

## E3. Saat pertanyaan terasa menyerang

1. **Terima dulu:** "Kritik itu tepat."
2. **Pisahkan:** "Ada dua hal di situ — keputusan desain dan keterbatasan."
3. **Jawab satu per satu**, dan tutup dengan mitigasi.

Jangan membalas dengan "tapi di aplikasi lain juga begitu". Perbandingan bukan pembelaan.

## E4. Yang tidak boleh Anda klaim (bila belum terbukti)

- Persentase *code coverage* pengujian — kecuali bisa ditunjukkan.
- Angka performa (misalnya "muat 100 ms") — kecuali sudah diukur.
- "Sudah diuji pengguna" — bila belum ada evaluasi formal.
- "Siap produksi penuh" — bila belum ada uji beban, monitoring, dan prosedur operasional.
- Fitur yang masih rencana disebut sebagai fitur yang sudah ada.

## E5. Struktur sesi presentasi yang aman (15 menit)

| Menit | Isi |
|-------|-----|
| 0–2 | Masalah & alasan aplikasi ini ada (bukan fitur) |
| 2–4 | Ruang lingkup: siapa aktornya, apa yang dikerjakan |
| 4–8 | Demo alur inti: katalog → checkout → pembayaran → status |
| 8–11 | Keunikan: HPP dari resep, stok ledger, keuangan, import berbasis kode |
| 11–13 | Arsitektur & alasan keputusan (DDD, monolith, keamanan) |
| 13–15 | Keterbatasan & rencana pengembangan |

**Kalimat pembuka presentasi:**
> "Aplikasi ini berangkat dari satu masalah sederhana: penjual fashion sering tahu barangnya laku,
> tetapi tidak tahu untungnya berapa. Karena itu saya membangun satu sistem yang menyatukan penjualan,
> harga pokok, stok, dan keuangan — bukan hanya etalase."

**Kalimat penutup:**
> "Kesimpulan saya: yang menentukan kualitas aplikasi transaksi bukan banyaknya fitur, tetapi seberapa
> konsisten ia menjaga data ketika banyak hal terjadi bersamaan. Di situlah saya menempatkan sebagian
> besar usaha perancangan."

## E6. Latihan 10 menit sebelum sidang

1. Baca ulang **angka kunci** di bagian awal dokumen ini (9 domain, 62 tabel, 3 tipe order, 4 lapis).
2. Ucapkan tiga jawaban terpanjang dengan suara keras: **B1 (latar belakang)**, **B5 (monolith)**,
   **C1 (alur checkout)**.
3. Siapkan demo 3 menit yang pasti berhasil: satu produk → keranjang → checkout → status pesanan.
   Jangan mendemokan fitur yang belum stabil.
4. Siapkan satu kalimat untuk setiap keterbatasan yang Anda akui, agar tidak terdengar gugup.
5. Siapkan pertanyaan balik bila waktu tersisa: *"Apakah ada bagian yang perlu saya jelaskan lebih dalam,
   terutama pada pengujian atau arsitektur?"*

---

## E7. Satu halaman ringkasan untuk dibaca 5 menit sebelum maju

| Jika ditanya… | Jawab dengan inti ini |
|---------------|----------------------|
| Alasan project ada | Penjual tahu barangnya laku, tapi tidak tahu untungnya berapa |
| Masalah utama | HPP tak terukur, stok tidak sinkron, kas tidak tercatat |
| Solusi | Satu sistem: penjualan + HPP + stok ledger + keuangan |
| Kenapa monolith | Transaksi butuh ACID; tim satu orang; modul tetap dipisah |
| Kenapa DDD | Aturan bisnis teruji & modular, dipakai pada level taktis saja |
| Kenapa Laravel + React | Kebutuhan domain (transaksi, event, permission) + API bersih |
| Bukti integritas | Transaksi DB, idempotensi `movement_key`, snapshot pesanan |
| Bukti keamanan | 4 lapis middleware, permission di server, signature webhook |
| Keunikan | HPP berbasis resep, stok sebagai ledger, import berbasis SKU |
| Keterbatasan | Coverage test terbatas, belum uji beban, belum evaluasi usability formal |
| Rencana | Test alur uang, laporan BEP & target, evaluasi pengguna |
