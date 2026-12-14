# FASHIONKU — Naskah Presentasi Project

**Marketplace fashion fullstack (Laravel + React, monolith)**
Dokumen ini disusun sebagai bahan presentasi: setiap bagian bisa dibacakan langsung.

---

## BAGIAN 0 — PEMBUKA

Selamat pagi/siang. Saya akan mempresentasikan **Fashionku**, sebuah aplikasi marketplace fashion
yang saya kembangkan sebagai **satu aplikasi penuh (monolith fullstack)**.

Ada tiga hal yang ingin saya sampaikan:

1. **Apa yang dibangun** — fitur untuk pembeli (buyer) dan untuk pengelola toko (admin/seller).
2. **Dengan apa dibangun** — framework, library, dan arsitektur yang dipakai.
3. **Bagaimana alurnya** — perjalanan data dari buyer melihat produk sampai laporan keuangan terbentuk.

Satu hal yang perlu dipahami sejak awal: aplikasi ini **bukan multi-vendor**. Model bisnisnya
**single store** — satu toko, satu pengelola. Karena itu role yang aktif di sistem hanya dua:
`admin` sebagai operator toko dan `buyer` sebagai pembeli. Seluruh menu `/seller/*` dilayani oleh
role `admin`, sehingga tidak ada dua panel terpisah yang harus dirawat.

**Angka kunci:**

| Item | Jumlah |
|------|--------|
| Domain backend (DDD) | 9 |
| Tabel database | 62 |
| File React (JSX/JS) | 404 |
| Endpoint API | ± 170 |
| Role aktif | 2 (admin, buyer) |

---

## BAGIAN 1 — FRAMEWORK & TEKNOLOGI

### 1.1 Backend

Backend dibangun dengan **Laravel 13 di atas PHP 8.3**. Laravel dipilih karena kebutuhan aplikasi ini
berat di sisi bisnis: transaksi database, antrean pekerjaan, event realtime, dan otorisasi berlapis —
semuanya sudah tersedia secara bawaan.

Paket yang dipakai beserta perannya:

| Paket | Versi | Peran |
|-------|-------|-------|
| `laravel/framework` | ^13.0 | Framework utama: routing, DI container, Eloquent, queue, event |
| `laravel/sanctum` | ^4.3 | Autentikasi token untuk seluruh endpoint `/api/v1` |
| `spatie/laravel-permission` | ^7.3 | Role & permission granular |
| `kreait/firebase-php` + `laravel-firebase` | ^8.2 / ^7.1 | Verifikasi Firebase ID token, login OTP, push notification |
| `laravel/reverb` | ^1.11 | WebSocket server untuk chat & notifikasi realtime |
| `midtrans/midtrans-php` | ^2.6 | Pembayaran: Snap token & verifikasi webhook |
| `maatwebsite/excel` + `phpoffice/phpspreadsheet` | ^4.0 / ^5.9 | Import, export, template, bulk delete master data |
| `staudenmeir/laravel-adjacency-list` | ^1.26 | Query kategori hierarkis 3 level |

Alat bantu pengembangan: **PHPUnit 12** (test), **Laravel Pint** (format kode), **Pail** (tail log),
**Debugbar** (profiler), **Faker** (data uji), **Mockery** (mock).

Infrastruktur lokal sengaja minim dependensi: queue, cache, dan session memakai driver `database`;
file upload ke disk `public`; broadcast lewat Reverb.

### 1.2 Frontend

Frontend adalah **Single Page Application React 18** memakai **JSX murni (tanpa TypeScript)**,
dibangun dengan **Vite 7** dan distyling **Tailwind CSS 4** (tanpa file `tailwind.config.js` lama,
memakai plugin `@tailwindcss/vite`).

| Paket | Fungsi |
|-------|--------|
| `react` / `react-dom` 18.3 | UI runtime |
| `vite` 7 + `laravel-vite-plugin` | Dev server, HMR, manifest ke Blade |
| `tailwindcss` 4 | Utility-first styling |
| `react-router-dom` 7 | Routing SPA + guard per role |
| `@tanstack/react-query` 5 | Server state, cache, mutation |
| `axios` | HTTP client + interceptor token |
| `radix-ui`, `cva`, `clsx`, `tailwind-merge` | Primitive headless & varian komponen (gaya shadcn) |
| `lucide-react` | Ikon |
| `chart.js` + `react-chartjs-2` | Grafik dashboard, keuangan, stok, laporan |
| `leaflet` | Peta alamat & ongkir berbasis jarak |
| `laravel-echo` + `pusher-js` | Klien WebSocket ke Reverb |
| `firebase` 11 | Login Google/OTP di sisi client |
| `sweetalert2` | Konfirmasi & alert sukses/gagal |
| `html2canvas` | Ekspor elemen jadi gambar (invoice/laporan) |
| `date-fns` | Manipulasi tanggal untuk filter |
| `vitest` + `testing-library` + `eslint` 9 | Test komponen & lint |

**Strategi bundling.** `vite.config.js` memecah bundle per vendor: `vendor-react`, `vendor-router`,
`vendor-firebase`, `vendor-query`, `vendor-radix`, `vendor-charts`, `vendor-leaflet`,
`vendor-realtime`, `vendor-canvas`. Tujuannya: halaman yang tidak memakai peta atau chart tidak ikut
mengunduh chunk besar.

### 1.3 Integrasi eksternal

| Layanan | Dipakai untuk |
|---------|---------------|
| **Midtrans Snap** | Pembayaran pesanan + webhook status |
| **Firebase (Auth/FCM)** | Login Google/OTP, push notification |
| **Laravel Reverb (self-hosted)** | Chat & notifikasi realtime |
| **SMTP** | Email OTP & notifikasi |
| **Leaflet + OpenStreetMap** | Peta alamat & perhitungan ongkir |

---

## BAGIAN 2 — ARSITEKTUR

### 2.1 Backend: Domain-Driven Design, empat lapis

Backend **tidak** memakai struktur MVC default. Controller dan model hidup di dalam domain
masing-masing, dengan empat lapisan yang konsisten:

| Lapisan | Isi | Tugas |
|---------|-----|-------|
| **Presentation** | Controller, FormRequest, Resource, Event | Menerjemahkan HTTP ⇄ use case. Tidak ada logika bisnis. |
| **Application** | UseCase, DTO, Query, Service, Policy, Excel | Mengorkestrasi aturan bisnis dan transaksi. |
| **Domain** | Entity, Value Object, interface Repository | Inti aturan bisnis, bebas dari framework. |
| **Infrastructure** | Model Eloquent, Repository implementasi, Mapper, Mail | Detail teknis: database, email, API eksternal. |

Peta domain:

```
app/Domains/
├─ Identity/        Auth (OTP, Firebase), User, Role
├─ Catalog/         Product, Category, Promotion, Media, Spreadsheet
├─ Order/           Cart, Addresses, Wishlist, Ordering, Voucher, Payment, Review
├─ Seller/          Inventory, Stock, Finance, Customers, Schedule, Settings
├─ Communication/   Chat realtime
├─ Support/         Tiket bantuan
├─ Admin/           Notifikasi
└─ Shared/          Codes, Excel, Media, Moderation, Settings
```

Contoh konkret di `Order/Ordering`:

```
Application/UseCases/
  CreateOrderUseCase          ← checkout buyer
  CreateManualOrderUseCase    ← order manual oleh admin
  CancelOrderUseCase          ← pembatalan + pengembalian stok
  UpdateOrderStatusUseCase    ← transisi status yang valid
  GetOrdersUseCase
  GetShippingOptionsUseCase
Domain/
  Entities/       Order, OrderItem, SubOrder
  Repositories/   OrderRepositoryInterface
  Services/       ShippingCostCalculator
Infrastructure/
  Persistence/    Model, Mapper, Repository
  Mail/  Services/
Presentation/Http/ Controller, Request, Resource
```

**Kenapa begini?** Use case bisa diuji tanpa HTTP, repository bisa diganti tanpa menyentuh controller,
dan tiap modul punya batas tanggung jawab jelas sehingga pekerjaan bisa diparalelkan per domain.

### 2.2 Routing API

Satu pintu masuk: `routes/api.php` hanya me-require `app/Domains/routes.php`, lalu semua route
dibungkus prefix `/api/v1`.

| Prefix | Domain |
|--------|--------|
| `/identity/*` | auth, OTP, user, role |
| `/catalog/*` | product, category, promotion, media, spreadsheet |
| `/order/*` | carts, addresses, wishlist, orderings, vouchers, payments, reviews |
| `/seller/*` | inventory, stock, finance, customers, schedules, settings |
| `/communication/*` | conversations, messages, announcements |
| `/support/*` | tiket bantuan |
| `/excel/{module}` | template, import, export, bulk delete |
| `/admin/notifications` | notifikasi admin |

Health check: `GET /api/` → `{"message":"UKOMP API is running.","version_prefix":"/api/v1"}`.

### 2.3 Autentikasi & otorisasi

Rantai middleware setiap request:

```
auth:sanctum  →  active.user  →  verified.email  →  active.role / permission
```

1. **auth:sanctum** — validasi Bearer token. Token disimpan per perangkat di `user_devices`,
   sehingga user bisa melihat dan mencabut sesi tertentu.
2. **active.user** — akun dengan `is_active = false` ditolak.
3. **verified.email** — wajib email terverifikasi.
4. **active.role / permission** — cek role aktif dan permission granular (Spatie).

**Dual auth:** user bisa masuk lewat password + OTP email, atau lewat Firebase (Google/OTP).
Dua jalur berbeda menghasilkan token Sanctum yang sama, jadi sisa aplikasi tidak perlu tahu
cara login yang dipakai.

**Role switch:** user yang punya dua role bisa berpindah peran; token lama dicabut agar tidak ada
sesi ganda yang membingungkan.

**Audit:** `security_events` mencatat login, kegagalan, dan aksi sensitif.

### 2.4 Skema data

62 tabel dalam 9 kelompok:

1. **Identitas & keamanan (9)** — `users`, `roles`, `permissions`, `user_roles`,
   `role_permissions`, `otp_challenges`, `registration_challenges`, `user_devices`, `security_events`.
2. **Pengaturan toko & alamat (4)** — `app_settings`, `addresses`, `shipping_settings`,
   `seller_customers`.
3. **Katalog (8)** — `categories` (3 level), `products`, `product_variants`, `product_images`,
   `product_attributes`, `product_attribute_values`, `product_variant_values`, `product_categories`.
4. **Promosi & voucher (4)** — `promotions`, `vouchers`, `voucher_products`, `user_vouchers`.
5. **Belanja & pesanan (9)** — `carts`, `cart_items`, `wishlists`, `wishlist_items`, `orders`,
   `sub_orders`, `order_items`, `payments`, `product_reviews`.
6. **Inventori & HPP (8)** — `raw_materials`, `raw_material_stock_movements`,
   `raw_material_cost_histories`, `product_costings`, `product_materials`,
   `product_variant_materials`, `product_costing_impacts`, `stock_movements`.
7. **Keuangan (2)** — `financial_transactions`, `financial_payment_histories`.
8. **Komunikasi & dukungan (7)** — `conversations`, `conversation_participants`, `chat_messages`,
   `chat_message_reads`, `support_tickets`, `support_ticket_messages`, `admin_notifications`.
9. **Operasional & infrastruktur (11)** — `schedules`, `code_patterns`, `sessions`, `cache`,
   `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`, dll.

**Dua prinsip data yang penting:**

- Harga dan nama produk di `order_items` adalah **snapshot**, bukan referensi hidup. Invoice lama
  tidak berubah saat produk diedit.
- Stok dicatat sebagai **ledger** (`stock_movements`) dengan `movement_key` unik untuk idempotensi,
  bukan angka yang ditimpa.

### 2.5 Struktur frontend

```
resources/react/src/
├─ features/          per domain bisnis
│   ├─ catalog/       product, category, promotion, company
│   ├─ order/         cart, ordering, voucher, wishlist, review
│   ├─ seller/        dashboard, product, order, store, voucher, promotion
│   ├─ admin/         users, category, dashboard, order, notification, schedule
│   ├─ profile/       address, payments, help, chat, appearance, notifications
│   ├─ auth/          login, register, OTP, role switch
│   └─ advanced/      BahanBaku, Stock, Finance, Reviews
├─ shared/            layout, komponen, hooks, tabel data
├─ core/              apiClient, createCrudService, realtime
├─ App.jsx            root router
└─ main.jsx           entry Vite
```

Empat jenis state dibagi sesuai sifatnya:

| Jenis | Solusi |
|-------|--------|
| Server state | TanStack Query + factory `createCrudService` |
| Auth/sesi | React Context (`useAuth`: user, token, role, permission) |
| Form | State lokal + `useEntityEditor`, `useFormDirty` |
| UI | Context/hook: sidebar, modal, `useViewMode`, `useColumnVisibility` |
| Realtime | Echo + Context (chat, notifikasi) |

Blade (`app.blade.php`) hanya bertugas memuat bundle React. Semua navigasi ditangani React Router.
Alias import `@` → `resources/react/src`.

---

## BAGIAN 3 — FITUR BUYER

### 3.1 Katalog & penemuan produk

Buyer bisa masuk dari empat pintu — beranda, menu kategori, pencarian, atau banner promosi —
dan semuanya berujung ke halaman detail produk yang sama.

| Halaman | Endpoint | Kemampuan |
|---------|----------|-----------|
| Beranda `/` | `GET /catalog/products`, `GET /catalog/promotions` | Produk terbaru, banner aktif, pintasan kategori, profil toko |
| Pencarian `/search` | `GET /catalog/products?search=` | Filter kata kunci, harga, kategori |
| Kategori `/category/*` | `GET /catalog/categories/menu`, `GET /catalog/categories/path/{path}/products` | Telusuri 3 level lewat `full_slug`, breadcrumb otomatis |
| Detail produk `/products/:slug` | `GET /catalog/products/slug/{slug}`, `GET /catalog/products/{id}/variants`, `GET /order/products/{id}/reviews` | Galeri, pilih varian, sisa stok, harga normal/diskon, ulasan & rating |
| Promosi `/promotions` | `GET /catalog/promotions` | Banner dengan `click_action`: produk, kategori, atau URL |
| Toko kami `/toko-kami` | `GET /seller/settings/store` | Profil toko & pintu masuk chat |

Detail produk menampilkan **varian** (warna, ukuran) dengan SKU unik dan stok per varian, termasuk
sinyal pre-order bila `allows_preorder` aktif. Ringkasan rating (`reviews/summary`) tampil sebelum
buyer memutuskan. Seluruh katalog bersifat **publik** — login baru diwajibkan saat masuk keranjang.

### 3.2 Keranjang, wishlist, voucher

**Keranjang** (`/order/carts`, `/order/carts/items`)
- Tambah, ubah qty, hapus item per varian; item unik per kombinasi keranjang + varian.
- Validasi stok & harga terkini dari server; total dihitung ulang backend saat checkout.

**Wishlist** (`/order/wishlist`)
- Wishlist bernama (bisa lebih dari satu koleksi), item unik per wishlist + produk.
- Bisa dipindahkan ke keranjang kapan saja.

**Voucher** (`/order/vouchers`, `/vouchers/mine`)
- Tipe **fixed** atau **percentage** (dengan `max_discount`).
- Syarat: minimum belanja, minimum item, minimum produk berbeda.
- Bisa dibatasi hanya untuk produk tertentu (`voucher_products`).
- Batas total pemakaian dan batas per user (`usage_limit`, `usage_limit_per_user`).
- Buyer mengklaim voucher ke akun, lalu memakainya saat checkout.

**Voucher dihitung di server.** `VoucherCheckoutService::evaluate()` memvalidasi kode, masa berlaku,
kuota, syarat belanja, dan produk yang diizinkan — lalu mengembalikan `discount` dan
`shipping_discount`. Angka dari browser tidak pernah dipercaya.

### 3.3 Checkout: tiga tipe order

Form checkout menyesuaikan tipe order, tetapi semuanya berakhir di `CreateOrderUseCase`
dalam satu transaksi database.

1. **Reguler** — order biasa, barang tersedia, dikirim setelah pembayaran terkonfirmasi.
2. **Terjadwal / Booking** — buyer memilih tanggal (`scheduled_at`) atau waktu ambil di toko
   (`pickup_at` + catatan).
3. **Pre-order** — barang belum tersedia, ditandai `is_preorder` dengan estimasi rilis; stok
   pre-order dipisah dari stok reguler (`stock_preorder`).

Isi form checkout, berurutan:

1. **Alamat** — pilih alamat tersimpan atau isi baru lewat peta Leaflet (menghasilkan koordinat
   yang dipakai menghitung ongkir).
2. **Kurir & layanan** — opsi ongkir dari `shipping_settings`: flat, per-km, atau gratis.
3. **Voucher** — diskon produk dan diskon ongkir dihitung terpisah.
4. **Metode bayar** — token Snap Midtrans dibuat di server.
5. **Order dibuat** — order, sub order, snapshot item, reservasi stok, notifikasi admin.

**Aturan penting:** alamat kosong berarti **ambil sendiri di toko** (ongkir 0). Subtotal, ongkir,
diskon, dan grand total dihitung ulang di server di dalam `DB::transaction`.

Rumus grand total: `(subtotal + ongkir) − diskon produk − diskon ongkir`.

### 3.4 Pembayaran

Pembayaran memakai **Midtrans Snap**, dan status tidak pernah "dipercaya" dari browser:

1. `CreateOrderUseCase` membangun order + grand total, lalu memanggil
   `MidtransService::createSnapToken()` (otomatis sandbox/production sesuai konfigurasi).
2. Buyer memilih channel pembayaran (transfer, e-wallet, QRIS) di popup Snap.
3. Midtrans mengirim webhook ke `POST /order/payments/midtrans/notification`.
4. `HandleMidtransWebhookUseCase` memverifikasi signature, lalu memperbarui `payments`,
   `payment_status`, status order, dan stok.

### 3.5 Siklus status pesanan

Status diubah oleh admin lewat kolom status di panel, dengan transisi yang divalidasi
`UpdateOrderStatusUseCase`:

```
pending → processing → selesai
             ├→ rejected  (ditolak)
             └→ cancelled (dibatalkan)
```

Setiap perubahan memberi kabar ke buyer:

- **Ditolak** → buyer menerima notifikasi penolakan.
- **Dibatalkan** → buyer menerima notifikasi pembatalan.
- **Selesai** → buyer menerima notifikasi pesanan selesai.

**Anti-rekayasa:** order yang masuk lewat marketplace **tidak dapat diedit** admin, sehingga
riwayat penjualan tetap utuh.

### 3.6 Setelah transaksi

- **Riwayat & ulasan** — daftar pesanan di `/cart?tab=order`; detail pesanan menampilkan item,
  ongkir, status, pembayaran. Buyer memberi rating 1–5 + media, satu ulasan per item pesanan,
  dan ulasan itu tampil di halaman produk.
- **Chat realtime** — `/chat` untuk percakapan langsung dengan toko, `/chat/groups` untuk ruang
  grup/pengumuman, lengkap dengan read receipt dan lampiran.
- **Bantuan** — buyer membuat tiket dengan prioritas & konteks, membalas, dan memantau status
  sampai selesai (`/support/tickets`).
- **Profil** — alamat (satu alamat utama), voucher yang diklaim, riwayat pembayaran, serta daftar
  perangkat aktif dengan opsi logout per perangkat atau semua perangkat (via OTP).

---

## BAGIAN 4 — FITUR SELLER / ADMIN

Panel operasional toko. Semua tabel admin memakai konvensi yang sama: **header sticky**,
**filter per kolom**, **pilih kolom**, **mode tabel/grid**, dan **aksi per baris tanpa duplikasi**.
Klik nama data untuk membuka detail; toggle aktif/nonaktif berefek optimistis (langsung berubah,
dan bila gagal muncul notifikasi); baris nonaktif ditampilkan meredup.

### 4.1 Master data

| Modul | Halaman | Endpoint | Kemampuan |
|-------|---------|----------|-----------|
| **Produk** | `/admin/products` | `/catalog/admin/products` | CRUD produk + gambar + atribut; varian dengan SKU unik, harga, harga promo, HPP, stok, minimum stok, batas order; kode produk sebagai acuan import |
| **Kategori** | `/admin/categories` | `/catalog/categories/manage` | Hierarki 3 level, plotting/pemindahan node antar level, quick-create dari form lain, gambar kategori, import/export Excel |
| **Bahan baku** | `/admin/bahan-baku` | `/seller/inventory/materials` | Master bahan + satuan + gambar; stok & minimum stok; harga rata-rata (`average_cost`); riwayat perubahan harga; mutasi bahan |
| **Pelanggan** | `/admin/customers` | `/seller/customers` | Pelanggan toko terhubung 1:1 ke `users` role buyer; kode pelanggan otomatis; catatan; tambah pelanggan = membuat user buyer |
| **Manajemen user** | `/admin/users` | `/identity/users` | CRUD user & role, aktivasi lewat toggle; menonaktifkan user mewajibkan pesan pelanggaran yang bisa dibaca buyer |
| **Promosi** | `/admin/promotions` | `/catalog/promotions/manage` | Banner langsung tayang (tanpa approval, tanpa biaya) |
| **Voucher** | `/admin/vouchers` | `/order/vouchers/manage/list` | Target diskon, syarat, kuota, produk terbatas |

Catatan penting pada produk: editor produk mendukung **atribut dan satuan yang bisa diketik**
(searchable dropdown yang sekaligus bisa menambah data baru), ribuan kombinasi varian, serta
perhitungan HPP yang benar (HPP + margin % = harga jual saran).

### 4.2 HPP — dari bahan ke harga jual

Harga pokok tidak diisi sebagai angka mati, tetapi disusun dari bahan baku yang dipakai:

1. **Bahan baku** — `raw_materials`: kode, satuan, harga rata-rata, stok.
2. **BOM / resep** — `product_materials` (level produk) dan `product_variant_materials`
   (level varian): qty × biaya bahan.
3. **Costing** — `product_costings`: material + tenaga kerja + overhead = HPP, lalu margin %
   menghasilkan **harga jual saran**.
4. **Dampak & riwayat** — `product_costing_impacts` mencatat efek perubahan harga bahan ke HPP;
   laporan tersedia di `/admin/hpp-report`.

Jadi saat harga bahan naik, admin bisa melihat produk mana yang HPP-nya terdampak, tanpa
menghitung ulang secara manual.

### 4.3 Stok sebagai ledger

Stok punya tiga dimensi:

- `stock` — stok tersedia, siap dijual.
- `stock_reserved` — sudah masuk checkout, belum dibayar.
- `stock_booked` / `stock_preorder` — untuk booking dan pre-order.

Setiap perubahan tercatat di `stock_movements`: `quantity_delta`, `balance_after`, dimensi stok,
referensi (order/adjustment), dan `movement_key` unik agar tidak dobel saat retry.

Aksi pada kolom stok:
1. **Restock / stock opname** — menambah stok dengan harga beli, atau menyesuaikan ke jumlah fisik.
2. **Ubah biaya bahan atau produk** — diarahkan ke form edit terkait.
3. **Riwayat** — menuju subtab stok, bisa difilter **per produk**, **per bahan baku**, atau
   **per tanggal**.

**Kenapa ledger?** Stok bukan angka yang ditimpa. Dengan ledger, saldo selalu bisa direkonstruksi
dari riwayat, audit masuk-keluar akurat, dan kesalahan opname bisa dilacak.

### 4.4 Keuangan

- **Buku kas** (`financial_transactions`) — jenis pemasukan/pengeluaran, kategori, nominal.
  `paid_amount` vs `amount` menentukan status **open** atau **paid**; `due_date` untuk jatuh tempo.
  Kode transaksi otomatis pola `INV/PAY/YYYYMMDD/XXXX`.
- **Cicilan** (`financial_payment_histories`) — pembayaran bertahap, masing-masing menyimpan saldo
  sebelum & sesudah, nomor referensi/UTR untuk rekonsiliasi bank, serta bukti bayar bergambar.
- **Analisis** — `dashboard`, `cashflow`, `order-trend`, ringkasan hutang-piutang, dan **aging**
  per kelompok umur tagihan; bisa diekspor.

Halaman: `/admin/cashflow` untuk arus kas, `/admin/receivables-payables` untuk hutang-piutang.
Semua grafik memakai **Chart.js** dengan filter **tanggal, bulan, dan tahun** — yang ditampilkan
adalah data terfilter.

### 4.5 Pesanan, ulasan, planner

- **Pesanan** (`/order/orderings`) — daftar dengan filter status/tanggal/tipe order; ubah status
  langsung dari kolom; batalkan pesanan; kirim notifikasi ke buyer; buat order manual untuk
  penjualan di luar marketplace.
- **Ulasan** (`/order/reviews`) — melihat ulasan & media, moderasi, ringkasan rating per produk.
- **Planner** (`/seller/schedules`) — kalender & kanban tugas: penanggung jawab, kapasitas,
  prioritas, rekurensi, pengingat, dan bukti penyelesaian.

### 4.6 Chat, bantuan, pengaturan toko

- **Chat** — percakapan buyer, grup internal, pengumuman massal lewat Reverb.
- **Tiket bantuan** — menjawab tiket, ubah status, menugaskan ke staf, catatan internal.
- **Pengaturan toko** — satu menu tiga tab (dulu terpisah): **biodata toko**, **pengiriman &
  pembayaran**, dan **pola kode dokumen** (`code_patterns`).

### 4.7 Notifikasi admin: Antrean vs Marketplace

Notifikasi bukan sekadar toast — ia menjadi jejak proses. Dibagi dua tab:

**Tab Antrean (proses admin)**
- Aksi yang dilakukan admin: CRUD, bayar, restock, import.
- Berhasil → alert sukses muncul, lalu item hilang otomatis.
- Gagal → tetap tersimpan sebagai riwayat.
- Klik item gagal → kembali ke data yang gagal tadi, termasuk data baru yang tidak tersimpan.

**Tab Marketplace (hasil buyer)**
- Order baru, pembayaran masuk, pesan chat, tiket baru.
- Setelah ditangani → hilang dari daftar.
- Menjadi pemicu aksi cepat operator, dikirim realtime lewat WebSocket.

---

## BAGIAN 5 — FLOW

### 5.1 Flow end-to-end buyer

1. **Jelajah** — beranda / kategori / search → detail produk.
2. **Pilih varian** — warna, ukuran, qty, cek stok.
3. **Keranjang** — cart, wishlist opsional.
4. **Login** — password/OTP atau Firebase.
5. **Checkout** — alamat, kurir, voucher, metode bayar.
6. **Order tersimpan** — transaksi DB + reservasi stok + notifikasi admin.
7. **Bayar** — Snap Midtrans.
8. **Webhook** — status pembayaran & order ter-update.
9. **Diproses** — admin mengubah status, buyer dinotifikasi.
10. **Selesai** — buyer memberi rating & ulasan.

Yang dijaga di server: harga, stok, dan diskon dihitung ulang; order number unik dari
`code_patterns`; seluruh penulisan dalam satu transaksi.

Yang dijaga di client: React Query menyimpan cache katalog agar navigasi terasa instan, sementara
mutasi keranjang meng-invalidate cache terkait.

Titik gagal yang ditangani: stok habis di tengah checkout, voucher tidak valid, pembayaran
kedaluwarsa, dan order dibatalkan — masing-masing punya jalur pembatalan dan pengembalian stok.

### 5.2 Flow checkout & pembayaran (detail teknis)

```
Buyer (React)
  └─ POST /order/orderings
       └─ CreateOrderUseCase
            ├─ validasi alamat (atau pickup di toko)
            ├─ GetShippingOptionsUseCase → opsi kurir
            ├─ VoucherCheckoutService::evaluate() → diskon produk & ongkir
            ├─ DB::transaction:
            │    ├─ buat orders (order_number dari code_patterns)
            │    ├─ buat sub_orders (per pengiriman)
            │    ├─ buat order_items (snapshot nama, SKU, harga, qty)
            │    ├─ StockMovementService::reserveCheckout()
            │    └─ Payment record + Midtrans Snap token
            └─ AdminNotificationService (event order baru)

Midtrans ──webhook──> POST /order/payments/midtrans/notification
       └─ verifikasi signature
            └─ HandleMidtransWebhookUseCase
                 ├─ update payments
                 ├─ update payment_status & status order
                 └─ commit / release stok
```

### 5.3 Flow operasional: bahan → HPP → stok → kas

1. **Beli bahan** — restock bahan baku + catat harga satuan baru.
2. **Harga rata-rata** — `average_cost` diperbarui; riwayat masuk `raw_material_cost_histories`.
3. **Dampak HPP** — BOM produk/varian dihitung ulang → `product_costing_impacts`.
4. **Harga jual saran** — HPP + margin % → rekomendasi harga di editor produk.
5. **Laporan** — HPP report, stok, dan arus kas (Chart.js, filter tanggal/bulan/tahun).

**Stok keluar:** checkout → `reserveCheckout()` menambah `stock_reserved`; dibayar → reservasi
dikonversi menjadi pengurangan `stock`; batal → reservasi dilepas kembali.

**Stok masuk:** restock menambah stok dengan harga beli; stock opname menyesuaikan ke jumlah fisik.
Keduanya tercatat sebagai mutasi, bukan penimpaan angka.

**Uang:** order yang dibayar tercatat sebagai pemasukan; pembelian bahan sebagai pengeluaran;
hutang/piutang dipantau lewat aging.

### 5.4 Flow realtime

**Chat**
1. `POST /communication/conversations/{id}/messages`.
2. Simpan ke `chat_messages` + peserta terkait.
3. Broadcast event `MessageSent` ke channel `conversation.{id}`.
4. Echo di browser penerima menambah pesan tanpa refresh; read receipt lewat `PATCH …/read`.

**Otorisasi channel** (`routes/channels.php`):

| Channel | Aturan |
|---------|--------|
| `App.Models.User.{id}` | Hanya pemilik user id |
| `admin.{userId}.notifications` | Hanya admin/super_admin dengan id tersebut |
| `conversation.{id}` | Hanya peserta percakapan |

Event memakai `ShouldBroadcastNow` agar langsung dikirim tanpa menunggu worker queue.

**Notifikasi admin**
1. Aksi admin atau event buyer terjadi.
2. `AdminNotificationService` menyimpan baris ke `admin_notifications` (module, type, url, meta).
3. `AdminNotificationCreated` di-broadcast ke channel privat.
4. Panel menerima event: badge bertambah, panel hover-open.
5. Admin menandai dibaca atau membuka data terkait.

### 5.5 Flow import & export

Alur import:
1. Unduh **template** modul (kolom standar).
2. Upload file → **preview** validasi baris.
3. Konfirmasi → proses bertahap.
4. **Progress bar** menampilkan jumlah berhasil/gagal sampai 100%.
5. Baris gagal bisa diperbaiki lalu diulang.

Endpoint: `/excel/{module}/template`, `/excel/{module}/import/preview`, `/excel/{module}/import`,
`/excel/{module}/export`, `/excel/{module}/bulk-delete`, serta `/catalog/spreadsheets/*`.

**Kunci pencocokan bukan nama, bukan ID database** — tapi kode bisnis:

| Entitas | Kunci |
|---------|-------|
| Produk | `code` / `sku` varian |
| Bahan baku | `code` |
| Kategori | `full_slug` / path |
| Keuangan | `kode_keuangan` |

Ada → **update**. Tidak ada → **create**. Semua dalam transaksi per batch agar bisa dibatalkan
bila gagal. Konsekuensinya: mengganti nama produk **tidak** merusak data lama, dan user tidak perlu
tahu ID database.

**Delapan kombinasi import produk** didukung dalam satu format file:
1. Produk umum
2. Produk umum + stok
3. Produk umum + stok + HPP
4. Produk umum + stok + HPP + harga jual
5. Produk + varian
6. Produk + varian + stok
7. Produk + varian + stok + HPP
8. Produk + varian + stok + HPP + harga jual

**Export** langsung mengunduh file — tanpa membuka tab baru atau memunculkan notifikasi.

---

## BAGIAN 6 — KEAMANAN

1. **Server sumber kebenaran** — harga, stok, diskon, dan status pembayaran selalu dihitung ulang
   di server; UI hanya menampilkan.
2. **Otorisasi berlapis** — token, status aktif, verifikasi email, role, dan permission dicek di
   server, bukan hanya disembunyikan di UI.
3. **Webhook bertanda tangan** — status pembayaran hanya berubah dari callback Midtrans yang
   signature-nya valid.
4. **Anti-manipulasi order** — order marketplace tidak dapat diedit admin.
5. **Idempotensi stok** — `movement_key` mencegah mutasi ganda saat retry.
6. **Audit** — `security_events`, `user_devices`, `admin_notifications` menyimpan jejak aksi.
7. **Nonaktif akun** — status hanya `is_active`; konsep banned dihapus. Menonaktifkan user
   mewajibkan pesan pelanggaran yang bisa dibaca buyer.

---

## BAGIAN 7 — CATATAN TEKNIS & RENCANA

### 7.1 Keputusan desain yang sudah final

- **Single store** — bukan multi-vendor; role seller dilebur ke admin.
- **Promosi langsung tayang** — tanpa approval, tanpa pembayaran.
- **Status akun hanya aktif/nonaktif** — kolom banned & violation dihapus.
- **Order marketplace tidak bisa diedit admin** — menjaga integritas laporan penjualan.
- **Harga order adalah snapshot** — invoice historis tidak berubah.

### 7.2 Rencana pengembangan

- Laporan read-only: **rate**, **HPP**, dan **BEP**.
- Fitur **target penjualan** dan **titik impas (BEP)**.
- Penyempurnaan tabel admin: header sticky, filter kolom, penghapusan aksi duplikat.
- Switch mode tabel ⇄ grafik di halaman operasional.
- Perapian panel notifikasi dan modul import.

### 7.3 Operasional development

```bash
composer setup          # install + .env + key + migrate + npm install + build
composer dev            # serve + reverb + queue + vite sekaligus
npm run build           # build produksi ke public/build
php artisan optimize    # cache config/route/view
composer test           # PHPUnit
npm test                # Vitest
```

| Proses | Port |
|--------|------|
| Laravel HTTP | 8000 |
| Reverb WebSocket | 8080 |
| Vite dev server | 5173 |

Proxy Vite: `/api` dan `/storage` → `127.0.0.1:8000`, `/app` → `127.0.0.1:8080` (WebSocket).

---

## BAGIAN 8 — PENUTUP

Fashionku menggabungkan dua sisi bisnis dalam **satu codebase**:

- **Buyer** mendapat pengalaman belanja lengkap: katalog hierarkis, varian, keranjang, wishlist,
  voucher, checkout tiga tipe order, pembayaran Midtrans yang aman, riwayat, ulasan, chat realtime,
  dan tiket bantuan.
- **Admin** mendapat kendali penuh: produk & varian, kategori, bahan baku, HPP dari BOM, stok
  berbasis ledger, keuangan dengan cicilan dan aging, pesanan, ulasan, voucher, promosi, planner,
  chat, pengaturan toko, serta import/export massal berbasis kode.

Tiga kekuatan utamanya:

1. **Bisnis & akuntansi nyata** — HPP dari BOM, ledger stok, buku kas dengan cicilan; bukan
   sekadar CRUD.
2. **Struktur yang tumbuh** — domain terpisah dengan use case, siap menambah modul (BEP, target,
   laporan) tanpa membongkar inti.
3. **Integritas data** — server sebagai sumber kebenaran untuk harga, stok, diskon, dan status
   pembayaran.

Terima kasih.

---

## LAMPIRAN — RINGKASAN SATU HALAMAN

| Aspek | Ringkasan |
|-------|-----------|
| Nama | Fashionku — fashion marketplace fullstack |
| Tipe | Monolith (Laravel API + React SPA) |
| Backend | Laravel 13.40, PHP 8.3, arsitektur DDD (4 layer/domain) |
| Frontend | React 18 (JSX), Vite 7, Tailwind 4, React Router 7, TanStack Query 5 |
| Auth | Sanctum token + Firebase; OTP email; role & permission Spatie |
| Realtime | Laravel Reverb + Echo |
| Pembayaran | Midtrans Snap + webhook bertanda tangan |
| Database | MySQL, 62 tabel, ledger stok & buku kas |
| Import/Export | Excel, acuan SKU/kode (bukan nama/ID) |
| Role | `admin` (operator toko) & `buyer` |
| Buyer | Katalog, cart, wishlist, voucher, checkout 3 tipe order, bayar, riwayat, ulasan, chat, bantuan |
| Admin | Produk/varian, kategori, bahan baku, HPP/BOM, stok ledger, keuangan, pesanan, ulasan, voucher, promosi, planner, chat, pengaturan, import/export, notifikasi |
| Flow inti | Katalog → cart → checkout → Midtrans → webhook → status → ulasan |
| Flow ops | Bahan → harga rata-rata → dampak HPP → stok → kas → laporan |
