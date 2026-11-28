import { describe, expect, it, vi } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import BahanBakuPage from "@/features/advanced/pages/BahanBakuPage";

const materialsPayload = {
  rows: [
    { id: 3, code: "RM-KATUN", name: "Kain Katun", unit: "meter", stock: 40, minimum_stock: 10, average_cost: 25000, is_active: true },
  ],
  meta: { total: 1 },
};

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  advancedError: (error) => String(error?.message || "error"),
  useRawMaterials: () => ({ data: materialsPayload, isLoading: false, refetch: () => {} }),
  useSaveRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useDeleteRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useAdjustRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
}));

vi.mock("@/shared/excel", () => ({
  ExcelActionButtons: () => null,
}));

vi.mock("@/features/advanced/components/MaterialStockHistory", () => ({
  MaterialStockHistory: ({ materialId }) => <p>{`riwayat-stok-${materialId}`}</p>,
}));

describe("deep link halaman Bahan Baku dari kolom aksi Stock", () => {
  it("membuka form Stock / Restock saat ?stock=<id>", () => {
    render(
      <MemoryRouter initialEntries={["/admin/bahan-baku?stock=3"]}>
        <BahanBakuPage />
      </MemoryRouter>,
    );
    expect(screen.getByText("Stock / Restock Bahan Baku")).toBeInTheDocument();
    cleanup();
  });

  it("membuka tab Riwayat Stok saat ?riwayat=<id>", () => {
    render(
      <MemoryRouter initialEntries={["/admin/bahan-baku?riwayat=3"]}>
        <BahanBakuPage />
      </MemoryRouter>,
    );
    expect(screen.getByText("Edit Bahan Baku")).toBeInTheDocument();
    expect(screen.getByText("riwayat-stok-3")).toBeInTheDocument();
    cleanup();
  });

  it("membuka form edit biaya saat ?biaya=<id>", () => {
    render(
      <MemoryRouter initialEntries={["/admin/bahan-baku?biaya=3"]}>
        <BahanBakuPage />
      </MemoryRouter>,
    );
    expect(screen.getByText("Edit Bahan Baku")).toBeInTheDocument();
    // Halaman ini sekarang menjadi tujuan tombol "Biaya" di menu Stock, jadi
    // field biaya harus bisa diubah (dulu disabled).
    expect(screen.getByLabelText(/Biaya Rata-rata/i)).not.toBeDisabled();
    cleanup();
  });
});
