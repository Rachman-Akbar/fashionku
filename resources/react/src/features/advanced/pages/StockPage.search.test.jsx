import { describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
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

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  useManageableProducts: () => ({ data: productsPayload, isLoading: false, isFetching: false, refetch: () => {} }),
  useRawMaterials: () => ({ data: materialsPayload, isLoading: false, isFetching: false, refetch: () => {} }),
  useRawMaterialCostImpacts: () => ({ data: { rows: [] }, isLoading: false, isFetching: false, refetch: () => {} }),
  useDeleteRawMaterial: () => ({ mutateAsync: async () => ({}) }),
}));

vi.mock("@/shared/excel", () => ({ ExcelActionButtons: () => null }));

vi.mock("chart.js", () => ({
  Chart: class { static register() {} constructor() {} destroy() {} },
  ArcElement: {}, Tooltip: {}, Legend: {}, CategoryScale: {}, LinearScale: {}, PointElement: {}, LineElement: {}, BarElement: {}, Title: {},
}));

vi.mock("react-chartjs-2", () => ({ Doughnut: () => null, Line: () => null, Bar: () => null }));

function renderPage() {
  render(
    <MemoryRouter initialEntries={["/admin/stock"]}>
      <PanelTabsProvider items={[{ href: "/admin/stock", label: "Stock", icon: "warehouse" }]}>
        <StockPage />
      </PanelTabsProvider>
    </MemoryRouter>,
  );
}

describe("search stok", () => {
  it("menyaring baris berdasarkan kata kunci", () => {
    renderPage();
    const inputs = screen.getAllByRole("textbox");
    console.log("INPUTS:", inputs.map((i) => `${i.placeholder} | ${i.type}`));
    const main = inputs.find((i) => i.placeholder === "Cari data");
    fireEvent.change(main, { target: { value: "Kain" } });
    console.log("rows after search:", screen.getAllByRole("row").map((r) => r.textContent.slice(0, 40)));
    expect(screen.queryByText(/Merah/)).toBeNull();
    cleanup();
  });
});
