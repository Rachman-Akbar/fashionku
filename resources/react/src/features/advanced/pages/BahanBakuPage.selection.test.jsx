import { describe, expect, it, vi } from "vitest";
import { cleanup, render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter } from "react-router-dom";
import BahanBakuPage from "@/features/advanced/pages/BahanBakuPage";

const materialsPayload = {
  rows: [
    { id: 3, code: "RM-KATUN", name: "Kain Katun", unit: "meter", stock: 40, minimum_stock: 10, average_cost: 25000, is_active: true },
    { id: 4, code: "RM-BENANG", name: "Benang", unit: "rol", stock: 5, minimum_stock: 20, average_cost: 15000, is_active: true },
  ],
  meta: { total: 2 },
};

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  advancedError: (error) => String(error?.message || "error"),
  useRawMaterials: () => ({ data: materialsPayload, isLoading: false, refetch: () => {} }),
  useSaveRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useDeleteRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useAdjustRawMaterial: () => ({ isPending: false, mutateAsync: async () => ({}) }),
}));

vi.mock("@/shared/excel", () => ({ ExcelActionButtons: () => null }));

vi.mock("@/features/advanced/components/MaterialStockHistory", () => ({
  MaterialStockHistory: () => <p>riwayat</p>,
}));

function renderPage() {
  return render(
    <MemoryRouter initialEntries={["/admin/bahan-baku"]}>
      <BahanBakuPage />
    </MemoryRouter>,
  );
}

async function openColumnMenu(user) {
  await user.click(screen.getByTitle("Pilih & atur kolom data"));
  return within(document.body).getByText("Tampilkan kolom").closest("div.fixed");
}

describe("Bahan Baku — pemilihan baris (seperti Product)", () => {
  it("membuka mode pemilihan tanpa menyeleksi semua, lalu header toggle select-all tanpa menutup mode", async () => {
    const user = userEvent.setup();
    renderPage();

    // Sebelum mode pemilihan aktif, tidak ada checkbox baris.
    expect(screen.queryByLabelText("Pilih semua data")).not.toBeInTheDocument();

    // Buka menu kolom lalu aktifkan "Pilih data".
    const menu = await openColumnMenu(user);
    await user.click(within(menu).getByRole("button", { name: /Pilih data/ }));

    // Mode pemilihan aktif: checkbox header muncul, tetapi belum ada yang terpilih.
    const selectAll = screen.getByLabelText("Pilih semua data");
    expect(selectAll).toBeInTheDocument();
    expect(selectAll).not.toBeChecked();
    const rowCheckboxes = screen.getAllByLabelText(/Pilih data 3|Pilih data 4/);
    rowCheckboxes.forEach((box) => expect(box).not.toBeChecked());

    // Klik header: semua terpilih.
    await user.click(selectAll);
    expect(screen.getByLabelText("Pilih semua data")).toBeChecked();

    // Klik header lagi: tidak ada yang terpilih, tetapi mode tetap aktif.
    await user.click(screen.getByLabelText("Pilih semua data"));
    expect(screen.getByLabelText("Pilih semua data")).not.toBeChecked();
    expect(screen.getByLabelText("Pilih semua data")).toBeInTheDocument();
    cleanup();
  });
});

describe("Bahan Baku — pilih kolom (seperti Product)", () => {
  it("menyembunyikan dan menampilkan kolom lewat menu Pilih Kolom", async () => {
    const user = userEvent.setup();
    renderPage();

    const menu = await openColumnMenu(user);
    // Kolom "Kode" ada di daftar.
    const kodeLabel = within(menu).getByText("Kode");
    const kodeRow = kodeLabel.closest("div");
    const kodeToggle = within(kodeRow).getByRole("checkbox", { name: "Tampilkan Kode" });

    // Sembunyikan kolom Kode.
    await user.click(kodeToggle);
    expect(kodeToggle).not.toBeChecked();

    // Tampilkan kembali.
    await user.click(kodeToggle);
    expect(kodeToggle).toBeChecked();
    cleanup();
  });
});