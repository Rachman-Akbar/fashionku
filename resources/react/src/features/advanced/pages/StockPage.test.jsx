import { describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { MemoryRouter, Route, Routes, useLocation } from "react-router-dom";
import StockPage from "@/features/advanced/pages/StockPage";

const productsPayload = {
  rows: [
    {
      id: 7,
      name: "Kaos Polos",
      unit: "pcs",
      sku: "KP-1",
      variants: [
        { id: 71, name: "Merah", sku: "KP-MRH", stock: 12, min_stock: 5, stock_reserved: 5, stock_booked: 2, stock_preorder: 3, price: 100000 },
        { id: 72, name: "Biru", sku: "KP-BRU", stock: 0, min_stock: 3, stock_reserved: 0, stock_booked: 0, stock_preorder: 4, price: 100000 },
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

vi.mock("@/features/auth/context/AuthContext", () => ({
  useAuth: () => ({ activeRole: "admin" }),
}));

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  advancedError: (error) => String(error?.message || "error"),
  useManageableProducts: () => ({ data: productsPayload, isLoading: false, refetch: () => {} }),
  useRawMaterials: () => ({ data: materialsPayload, isLoading: false, refetch: () => {} }),
  useRawMaterialCostImpacts: () => ({ data: { rows: [] }, isLoading: false, refetch: () => {} }),
  useSaveRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useDeleteRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
}));

vi.mock("@/shared/excel", () => ({
  ExcelActionButtons: () => null,
}));

function LocationProbe() {
  const location = useLocation();
  return (
    <span data-testid="location">
      {location.pathname}
      {location.search}
      {"|"}
      {location.state?.initialSection || ""}
    </span>
  );
}

function renderPage() {
  render(
    <MemoryRouter initialEntries={["/admin/stock"]}>
      <Routes>
        <Route path="/admin/stock" element={<StockPage />} />
        <Route path="/admin/bahan-baku" element={<LocationProbe />} />
        <Route path="/admin/products" element={<LocationProbe />} />
      </Routes>
    </MemoryRouter>,
  );
}

function rowOf(text) {
  return screen.getByText(text).closest("tr");
}

// Nilai sel dibaca per kolom (bukan per teks bebas) supaya angka yang sama
// pada kolom lain tidak ikut terambil.
function cellText(row, label) {
  const headers = screen.getAllByRole("columnheader");
  const index = headers.findIndex((header) => header.textContent.includes(label));
  const cells = row.querySelectorAll("td");
  return cells[index]?.textContent.trim() || "";
}

describe("halaman Stock", () => {
  it("menampilkan stok dan minimum varian produk (bukan kosong/-)", () => {
    renderPage();
    const merah = rowOf("Merah");
    expect(cellText(merah, "Stok")).toContain("12");
    expect(cellText(merah, "Minimum")).toBe("5");
    expect(cellText(merah, "Satuan")).toBe("pcs");

    const biru = rowOf("Biru");
    expect(cellText(biru, "Stok")).toContain("0");
    expect(cellText(biru, "Minimum")).toBe("3");
    cleanup();
  });

  it("menampilkan stok, minimum, dan biaya bahan baku", () => {
    renderPage();
    const row = rowOf("Kain Katun");
    expect(cellText(row, "Stok")).toContain("40");
    expect(cellText(row, "Minimum")).toBe("10");
    expect(cellText(row, "Satuan")).toBe("meter");
    expect(cellText(row, "Biaya / HPP")).toMatch(/Rp\s?25\.000/);
    cleanup();
  });

  it("menampilkan jumlah order reguler, terjadwal, dan preorder pada stok produk", () => {
    renderPage();
    const merah = rowOf("Merah");
    expect(cellText(merah, "Order Reguler")).toBe("3");
    expect(cellText(merah, "Order Terjadwal")).toBe("2");
    expect(cellText(merah, "Order Preorder")).toBe("3");

    const biru = rowOf("Biru");
    expect(cellText(biru, "Order Preorder")).toBe("4");
    cleanup();
  });

  it("hanya menyediakan mode tampilan Daftar dan Grafik", () => {
    renderPage();
    const toggle = screen.getByRole("tablist", { name: "Mode tampilan data" });
    const labels = within(toggle).getAllByRole("tab").map((tab) => tab.getAttribute("aria-label"));
    expect(labels).toEqual(["Daftar", "Grafik"]);
    cleanup();
  });

  it("memindahkan mode tampilan ke grafik saat tombol Grafik diklik", () => {
    renderPage();
    fireEvent.click(screen.getByRole("tab", { name: "Grafik" }));
    expect(screen.getByText("Grafik Stok")).toBeInTheDocument();
    cleanup();
  });

  it("mengarahkan Restock bahan baku ke form stok halaman Bahan Baku", () => {
    renderPage();
    fireEvent.click(within(rowOf("Kain Katun")).getByText("Restock"));
    expect(screen.getByTestId("location").textContent).toBe("/admin/bahan-baku?stock=3|");
    cleanup();
  });

  it("mengarahkan Biaya bahan baku ke form biaya halaman Bahan Baku", () => {
    renderPage();
    fireEvent.click(within(rowOf("Kain Katun")).getByText("Biaya"));
    expect(screen.getByTestId("location").textContent).toBe("/admin/bahan-baku?biaya=3|");
    cleanup();
  });

  it("mengarahkan Riwayat bahan baku ke tab riwayat stok", () => {
    renderPage();
    fireEvent.click(within(rowOf("Kain Katun")).getByText("Riwayat"));
    expect(screen.getByTestId("location").textContent).toBe("/admin/bahan-baku?riwayat=3|");
    cleanup();
  });

  it("mengarahkan aksi produk ke halaman Product pada tab yang tepat", () => {
    renderPage();
    fireEvent.click(within(rowOf("Merah")).getByText("Restock"));
    expect(screen.getByTestId("location").textContent).toBe("/admin/products|stock");
    cleanup();

    renderPage();
    fireEvent.click(within(rowOf("Merah")).getByText("Biaya"));
    expect(screen.getByTestId("location").textContent).toBe("/admin/products|costing");
    cleanup();
  });
});
