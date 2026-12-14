import { useState } from "react";
import { downloadExcelTemplate, downloadExcelExample, getExcelError } from "@/shared/excel/excelService";
import { toastErrorLocal } from "@/shared/utils/userFeedback";

const MODULE_LABELS = {
  product: "Produk",
  category: "Kategori",
  "raw-material": "Bahan Baku",
  customer: "Pelanggan",
  stock: "Stok Produk",
  sales: "Penjualan",
  finance: "Keuangan",
  user: "Pengguna",
  voucher: "Voucher",
  promotion: "Promosi",
  schedule: "Jadwal",
};

const MODULE_HELP = {
  product: { relation: "Data produk dibagi ke sheet data umum, stok, dan HPP yang dihubungkan oleh 'kode_sku_varian'. Baris dengan 'nama_produk' yang sama digabung menjadi satu produk; pakai SKU berbeda untuk tiap varian. HPP dapat diisi untuk produk (kosongkan SKU) atau untuk SKU tertentu. Kategori cukup ditulis di kolom 'kategori' dengan nama daun yang sudah ada. Atribut gunakan format nama:nilai, dipisahkan koma.", content: "Gambar bisa ditempel sebagai gambar Excel di sel kolom 'gambar' atau diisi URL/path gambar; gambar pertama menjadi thumbnail dan gambar tambahan masuk ke galeri. Hasil export produk juga bisa diimport ulang karena kolom gambar berisi URL. Stok awal dicatat seperti saat membuat produk manual. Pada sheet HPP, gunakan 'kode_bahan_hpp' dan 'qty_hpp' untuk resep tingkat produk; gunakan 'kode_bahan' dan 'qty_pakai' untuk resep per varian. Beberapa bahan dipisahkan titik koma (;) dengan urutan pasangan yang sama. Ulasan tidak diimpor karena bukan data produk saat pembuatan." },
  "raw-material": { relation: "Master bahan baku berdiri sendiri. Kode bahan opsional — jika dikosongkan sistem akan membuatkannya otomatis. Import mendukung create dan update (upsert) berdasarkan kode bahan.", content: "Kolom yang diimpor: kode_bahan (opsional, dibuat otomatis jika kosong), image (gambar disematkan di sel), nama, satuan, stok_awal, biaya_satuan, stok_minimum, aktif. Stok dan biaya disimpan saat import; perubahan biaya mencatat histori harga dan menghitung ulang HPP produk yang memakai bahan ini. Gambar bisa ditempel sebagai gambar Excel di sel kolom 'image' atau diisi URL/path gambar." },
  stock: { relation: "Gunakan SKU varian yang sudah tersedia. Import stok tidak membuat Produk atau Bahan Baku baru.", content: "Penambahan stok akan memakai bahan baku resep HPP otomatis jika resep tersedia." },
  customer: { relation: "Pelanggan dibuat sebagai User + seller_customers. Kode pelanggan unik per toko.", content: "Email digunakan untuk pencocokan pelanggan yang sudah ada." },
  sales: { relation: "Invoice merelasikan SKU produk, kode pelanggan, kode voucher, dan nama kasir.", content: "Kode pelanggan dicari dari seller_customers. Jika tidak ada, gunakan email/nama+telepon untuk pencocokan." },
  finance: { relation: "Satu sheet untuk dua jenis baris, dibedakan kolom 'jenis_data'. Kolom dikelompokkan: UMUM (jenis_data, bukti_gambar, kode_keuangan, tanggal, jumlah) dipakai keduanya; TRANSAKSI (kategori, tipe, judul, deskripsi, terbayar, status, jatuh_tempo, tanggal_terbayar, kode_referensi, pihak_ke, aktif) hanya untuk baris transaksi; PEMBAYARAN (metode, no_referensi, catatan) hanya untuk baris pembayaran. Kode keuangan menjadi kunci upsert; kode_referensi menghubungkan ke pesanan; pihak_ke dicocokkan dengan nama pengguna.", content: "Isi 'jenis_data' dengan 'transaksi' (atau kosongkan) untuk pemasukan/pengeluaran/hutang/piutang, dan 'pembayaran' untuk cicilan. Satu baris pembayaran = satu kali bayar, jadi transaksi yang sama boleh muncul beberapa kali sampai lunas. Nominal pembayaran tidak boleh melebihi sisa tagihan; baris dengan 'no_referensi' yang sudah tercatat dilewati saat import diulang. Bukti gambar bisa ditempel di sel 'bukti_gambar' untuk kedua jenis baris. Dua file contoh tersedia: 'Import Keuangan' (transaksi saja) dan 'Keuangan + Bayar' (transaksi + 3 kali angsuran dengan gambar bukti)." },
  user: { relation: "User dengan role. Email unik. Role dibuat otomatis jika tidak ada (lowercase).", content: "Avatar disematkan di sel Excel. Password tidak di-set via import." },
  voucher: { relation: "Voucher dengan kode unik. Target: product/shipping. Tipe: fixed/percentage.", content: "Produk terkait dipisah dengan titik koma (;). Minimal belanja, item, diskon max." },
  promotion: { relation: "Promosi banner/iklan. Jenis klik: none/product/category/url.", content: "Gambar desktop & mobile disematkan. Pembayaran promosi opsional (payment_number)." },
  schedule: { relation: "Jadwal memakai kode_jadwal sebagai kunci upsert. Penanggung jawab dicocokkan dengan email pengguna yang sudah terdaftar, dan pengulangan membuat baris kemunculan otomatis sampai ulangi_sampai.", content: "Gambar/agenda bisa ditempel sebagai gambar Excel di sel kolom 'image' atau diisi URL/path gambar. Format pengulangan: none/daily/weekly/monthly/yearly dengan interval_pengulangan 1-52. Jadwal yang diimpor ulang dengan kode sama akan diperbarui beserta kemunculannya." },
  category: { relation: "Kategori memakai 3 kolom: kategori_level_1, kategori_level_2, kategori_level_3. Import membuat level 1 lalu level 2 dan 3 dengan parent_id terikat ke baris yang sama.", content: "Nama disimpan apa adanya (spasi dirapikan). Level 3 hanya boleh diisi jika level 2 terisi. Gambar bisa ditempel di sel kolom image_url atau diisi URL/path, dan berlaku untuk semua level. Export berisi URL gambar sehingga bisa diimport ulang." },
};

// Modul yang punya beberapa file contoh kasus (satu file per kasus).
const MODULE_EXAMPLE_CASES = {
  finance: [
    { case: "keuangan", label: "Import Keuangan", hint: "Baris transaksi saja: pemasukan, pengeluaran, hutang, piutang." },
    { case: "keuangan-bayar", label: "Keuangan + Bayar", hint: "Transaksi + 3 kali pembayaran (angsuran) lengkap dengan gambar bukti." },
  ],
};

const IMPORT_MODES = [
  { value: "create", label: "Buat Baru", desc: "Hanya membuat data baru. Kode yang sudah ada ditolak.", icon: "add_box", tone: "emerald" },
  { value: "update", label: "Update", desc: "Hanya memperbarui data lama. Kode wajib sudah ada.", icon: "edit_note", tone: "blue" },
  { value: "upsert", label: "Upsert (Default)", desc: "Buat baru bila belum ada, perbarui bila sudah ada.", icon: "sync", tone: "amber" },
];

function Step({ number, title, children }) {
  return (
    <div className="flex gap-4 border-b border-slate-100 py-5 last:border-b-0">
      <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-900 text-xs font-black text-white">{number}</div>
      <div className="min-w-0 flex-1">
        <h3 className="text-sm font-extrabold text-slate-900">{title}</h3>
        <div className="mt-2 text-sm leading-6 text-slate-600">{children}</div>
      </div>
    </div>
  );
}

function ImportPanel({ module, label, onStart }) {
  const [file, setFile] = useState(null);
  const [templatePending, setTemplatePending] = useState(false);
  const [examplePending, setExamplePending] = useState(false);
  const [importMode, setImportMode] = useState("upsert");
  const help = MODULE_HELP[module] || null;

  const downloadTemplate = async () => {
    setTemplatePending(true);
    try {
      await downloadExcelTemplate(module);
    } catch (error) {
      toastErrorLocal(`Template ${label}`, getExcelError(error));
    } finally {
      setTemplatePending(false);
    }
  };

  const downloadExample = async (caseName, caseLabel) => {
    setExamplePending(true);
    try {
      await downloadExcelExample(module, caseName);
    } catch (error) {
      toastErrorLocal(`Contoh ${caseLabel}`, getExcelError(error));
    } finally {
      setExamplePending(false);
    }
  };

  const startImport = () => {
    if (!file) return;
    onStart?.({ file, importMode });
  };

  return (
    <div className="min-h-[65vh] overflow-hidden border border-slate-200 bg-white">
      <div className="grid gap-0 lg:grid-cols-[1fr_320px]">
        <div className="px-5 py-1 sm:px-7">
          <Step number="1" title="Unduh template resmi">
            {module === "product"
              ? "Template berisi sheet kosong untuk data produk umum, stok, HPP, dan penjelasan kolom. Semua sheet dihubungkan oleh kode_sku_varian; baris dengan nama_produk sama menjadi 1 produk. Satu file contoh import memuat berbagai kasus dalam beberapa sheet."
              : "Template hanya berisi sheet kosong dan penjelasan kolom. Contoh kasus tersedia di unduhan terpisah."}
            {help?.relation ? <p className="mt-2 text-xs text-slate-500">{help.relation}</p> : null}
            <div className="mt-3 flex flex-wrap items-center gap-2">
              <button type="button" onClick={downloadTemplate} disabled={templatePending} className="inline-flex h-10 items-center justify-center gap-[5px] whitespace-nowrap rounded-[10px] bg-slate-900 px-4 text-sm font-extrabold text-white hover:bg-slate-800 disabled:opacity-60">
                <span className="material-symbols-outlined text-[18px]">download</span>
                Download Template
              </button>
              {module === "product" && (
                <button type="button" onClick={() => downloadExample("semua", "Import")} disabled={examplePending} className="inline-flex h-10 items-center justify-center gap-[5px] whitespace-nowrap rounded-[10px] border border-slate-200 bg-slate-100 px-4 text-sm font-extrabold text-slate-700 hover:bg-slate-200 disabled:opacity-50">
                  <span className="material-symbols-outlined text-[18px]">description</span>
                  Download Contoh Import
                </button>
              )}
              {module !== "product" && !MODULE_EXAMPLE_CASES[module] && (
                <button type="button" onClick={() => downloadExample("default", label)} disabled={examplePending} className="inline-flex h-10 items-center justify-center gap-[5px] whitespace-nowrap rounded-[10px] border border-slate-200 bg-slate-100 px-4 text-sm font-extrabold text-slate-700 hover:bg-slate-200 disabled:opacity-50">
                  <span className="material-symbols-outlined text-[18px]">description</span>
                  Contoh Kasus
                </button>
              )}
              {(MODULE_EXAMPLE_CASES[module] || []).map((item) => (
                <button
                  key={item.case}
                  type="button"
                  title={item.hint}
                  onClick={() => downloadExample(item.case, item.label)}
                  disabled={examplePending}
                  className="inline-flex h-10 items-center justify-center gap-[5px] whitespace-nowrap rounded-[10px] border border-slate-200 bg-slate-100 px-4 text-sm font-extrabold text-slate-700 hover:bg-slate-200 disabled:opacity-50"
                >
                  <span className="material-symbols-outlined text-[18px]">description</span>
                  Contoh: {item.label}
                </button>
              ))}
            </div>
          </Step>
          <Step number="2" title="Unggah file Excel">
            <label className="mt-1 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center hover:border-emerald-500 hover:bg-emerald-50/40">
              <span className="material-symbols-outlined text-4xl text-emerald-600">upload_file</span>
              <span className="mt-2 text-sm font-extrabold text-slate-800">{file?.name || "Pilih file .xlsx atau .xls"}</span>
              <span className="mt-1 text-xs text-slate-500">Maksimum 20 MB. Gambar disematkan di dalam sel.</span>
              <input type="file" accept=".xlsx,.xls" className="hidden" onChange={(event) => setFile(event.target.files?.[0] || null)} />
            </label>
            {help?.content ? <p className="mt-2 text-xs text-slate-500">{help.content}</p> : null}
          </Step>
        </div>
        <aside className="border-t border-slate-200 bg-slate-50 p-5 lg:border-l lg:border-t-0">
          <h3 className="text-sm font-black text-slate-900">Mode Import</h3>
          <div className="mt-3 grid gap-2">
            {IMPORT_MODES.map((mode) => {
              const active = importMode === mode.value;
              return (
                <button
                  key={mode.value}
                  type="button"
                  onClick={() => setImportMode(mode.value)}
                  className={`rounded-[10px] border p-2.5 text-left transition ${active ? `border-${mode.tone}-600 bg-${mode.tone}-50 ring-1 ring-${mode.tone}-600` : "border-slate-200 bg-white hover:border-slate-300"}`}
                >
                  <span className="flex items-center gap-[5px] text-xs font-black text-slate-900">
                    <span className={`material-symbols-outlined text-[17px] text-${mode.tone}-700`}>{mode.icon}</span>
                    {mode.label}
                  </span>
                  <span className="mt-0.5 block text-[11px] leading-4 text-slate-500">{mode.desc}</span>
                </button>
              );
            })}
          </div>
          <button type="button" onClick={startImport} disabled={!file} className="mt-5 inline-flex h-11 w-full items-center justify-center gap-[5px] rounded-[10px] bg-emerald-600 px-4 text-sm font-black text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-45">
            <span className="material-symbols-outlined text-[19px]">play_arrow</span>
            Mulai Import
          </button>
          <p className="mt-2 text-center text-[11px] text-slate-500">Proses import akan ditampilkan di tab ini.</p>
        </aside>
      </div>
    </div>
  );
}

export function ExcelImportPage({ module, label, onStart }) {
  const moduleLabel = label || MODULE_LABELS[module] || module;
  return <ImportPanel module={module} label={moduleLabel} onStart={onStart} />;
}