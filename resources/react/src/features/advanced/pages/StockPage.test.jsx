import { beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import "@testing-library/jest-dom/vitest";
import { MemoryRouter } from "react-router-dom";
import { PanelTabsProvider } from "@/shared/layout/tabs";
import StockPage from "@/features/advanced/pages/StockPage";

const productsPayload = {
  rows: [
    {
      id: 7,
      name: "Kaos Polos",
      unit: "pcs",
      sku: "KP-1",
      variants: [
        { id: 71, name: "Merah", sku: "KP-MRH", stock: 12, min_stock: 5, stock_reserved: 5, stock_booked: 2, stock_preorder: 3, po_stock: 0, price: 100000 },
        { id: 72, name: "Biru", sku: "KP-BRU", stock: 0, min_stock: 3, stock_reserved: 0, stock_booked: 0, stock_preorder: 4, po_stock: 0, price: 100000 },
      ],
    },
  ],
  meta: { total: 1 },
};

const materialsPayload = {
  rows: [
    { id: 3, code: "RM-KATUN", name: "Kain Katun", unit: "meter", stock: 40, minimum_stock: 10, average_cost: 25000, is_active: true },
  ],
  meta: { total: 1 },
};

// Rekam parameter query supaya tes bisa memastikan kata kunci pencarian
// benar-benar dikirim ke server (produk & bahan baku), bukan hanya menyaring
// baris yang sudah dimuat.
const captured = { productParams: [], materialParams: [] };

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  useManageableProducts: (params = {}) => {
    captured.productParams.push(params);
    return { data: productsPayload, isLoading: false, isFetching: false, refetch: () => {} };
  },
  useRawMaterials: (params = {}) => {
    captured.materialParams.push(params);
    return { data: materialsPayload, isLoading: false, isFetching: false, refetch: () => {} };
  },
  useRawMaterialCostImpacts: () => ({ data: { rows: [] }, isLoading: false, isFetching: false, refetch: () => {} }),
  useAdjustStock: () => ({ mutateAsync: async () => ({}) }),
  useAdjustRawMaterial: () => ({ mutateAsync: async () => ({}) }),
  useDeleteRawMaterial: () => ({ mutateAsync: async () => ({}) }),
}));

vi.mock("@/shared/excel", () => ({
  ExcelActionButtons: () => null,
}));

// Mock chart.js agar tidak mencoba membuat canvas (tidak tersedia di jsdom).
vi.mock("chart.js", () => ({
  Chart: class {
    static register() {}
    constructor() {}
    destroy() {}
  },
  ArcElement: {},
  Tooltip: {},
  Legend: {},
  CategoryScale: {},
  LinearScale: {},
  PointElement: {},
  LineElement: {},
  BarElement: {},
  Title: {},
}));

// Mock react-chartjs-2 agar render elemen sederhana tanpa dependensi canvas.
vi.mock("react-chartjs-2", () => ({
  Doughnut: () => null,
  Line: () => null,
  Bar: () => null,
}));

function renderPage() {
  render(
    <MemoryRouter initialEntries={["/admin/stock"]}>
      <PanelTabsProvider items={[{ href: "/admin/stock", label: "Stock", icon: "warehouse" }]}>
        <StockPage />
      </PanelTabsProvider>
    </MemoryRouter>,
  );
}

function rowOf(text) {
  return screen.getAllByText(text)[0].closest("tr");
}

// Nilai sel dibaca per kolom (bukan per teks bebas) supaya angka yang sama
// pada kolom lain tidak ikut terambil.
function cellText(row, label) {
  const headers = screen.getAllByRole("columnheader");
  const index = headers.findIndex((header) => header.textContent.includes(label));
  const cells = row.querySelectorAll("td");
  return cells[index]?.textContent.trim() || "";
}

describe("halaman Stock (monitor persediaan)", () => {
  beforeEach(() => {
    window.localStorage.clear();
  });

  it("menampilkan stok fisik, minimum, dan satuan varian produk", () => {
    renderPage();
    const merah = rowOf("Merah");
    expect(cellText(merah, "Stok Fisik")).toContain("12");
    expect(cellText(merah, "Minimum")).toBe("5");
    expect(cellText(merah, "Satuan")).toBe("pcs");

    const biru = rowOf("Biru");
    expect(cellText(biru, "Stok Fisik")).toContain("0");
    expect(cellText(biru, "Minimum")).toBe("3");
    cleanup();
  });

  it("menampilkan stok PO, stok terjadwal, dan stok tersedia khusus produk", () => {
    renderPage();
    const merah = rowOf("Merah");
    expect(cellText(merah, "Stok PO")).toBe("0");
    expect(cellText(merah, "Stok Terjadwal")).toBe("2");
    // 12 fisik - 5 reserved - 2 booked = 5 tersedia
    expect(cellText(merah, "Stok Tersedia")).toBe("5");

    const biru = rowOf("Biru");
    expect(cellText(biru, "Stok Terjadwal")).toBe("0");
    expect(cellText(biru, "Stok Tersedia")).toBe("0");
    cleanup();
  });

  it("menampilkan stok, minimum, dan biaya bahan baku", () => {
    renderPage();
    const row = rowOf("Kain Katun");
    expect(cellText(row, "Stok Fisik")).toContain("40");
    expect(cellText(row, "Minimum")).toBe("10");
    expect(cellText(row, "Satuan")).toBe("meter");
    expect(cellText(row, "Biaya / HPP")).toMatch(/Rp\s?25\.000/);
    cleanup();
  });

  it("hanya menyediakan mode tampilan Daftar dan Grafik", () => {
    renderPage();
    const toggle = screen.getByRole("tablist", { name: "Mode tampilan data" });
    const labels = within(toggle).getAllByRole("tab").map((tab) => tab.getAttribute("aria-label"));
    expect(labels).toEqual(["Daftar", "Grafik"]);
    cleanup();
  });

  it("berpindah ke mode grafik tanpa menghilangkan header kolom (filter)", () => {
    renderPage();
    fireEvent.click(screen.getByRole("tab", { name: "Grafik" }));
    // Panel grafik baru: ringkasan kartu + judul seri produk.
    expect(screen.getByText("Stok Produk (Fisik / PO / Terjadwal)")).toBeInTheDocument();
    // Header kolom tetap dirender sebagai filter meski mode grafik aktif.
    const headers = screen.getAllByRole("columnheader").map((header) => header.textContent);
    expect(headers.some((text) => text.includes("Stok Fisik"))).toBe(true);
    expect(headers.some((text) => text.includes("Jenis"))).toBe(true);
    cleanup();
  });

  it("menyembunyikan dan menampilkan kembali kolom lewat menu pilih kolom", () => {
    renderPage();
    const variantsHeader = () => screen.queryByRole("columnheader", { name: /Varian/ });
    expect(variantsHeader()).not.toBeNull();

    fireEvent.click(screen.getByTitle("Pilih & atur kolom data"));
    fireEvent.click(screen.getByLabelText("Tampilkan Varian"));
    expect(variantsHeader()).toBeNull();

    fireEvent.click(screen.getByLabelText("Tampilkan Varian"));
    expect(variantsHeader()).not.toBeNull();
    cleanup();
  });

  it("membuka form upsert (bukan modal) dari kolom aksi", () => {
    renderPage();
    fireEvent.click(rowOf("Merah").querySelector('button[title="Upsert Stok"]'));
    expect(screen.getByText("Gambar (wajib)")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Kembali" })).toBeInTheDocument();
    cleanup();
  });

  it("mengarahkan klik baris ke form detail stok", () => {
    renderPage();
    fireEvent.click(rowOf("Merah"));
    expect(screen.getByText("Gambar (wajib)")).toBeInTheDocument();
    cleanup();
  });

  it("membuka konfirmasi hapus dari kolom aksi", () => {
    renderPage();
    fireEvent.click(rowOf("Merah").querySelector('button[title="Hapus"]'));
    expect(screen.getByText("Hapus Data Stok")).toBeInTheDocument();
    cleanup();
  });

  it("menyediakan pemilihan baris dan pengaturan kolom", () => {
    renderPage();
    fireEvent.click(screen.getByTitle("Pilih & atur kolom data"));
    expect(screen.getByText(/Tampilkan kolom/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Pilih data/ })).toBeInTheDocument();
    cleanup();
  });
});