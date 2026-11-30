import { describe, expect, it, vi, beforeEach } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { FinanceEditor } from "@/features/advanced/finance/FinanceEditor";

const recordPayment = vi.fn();

let historyRows = [];

const refetchHistory = vi.fn(() => {
  historyRows = [
    {
      id: 11,
      amount: 400000,
      balance_after: 600000,
      paid_at: "2024-11-20T10:00:00Z",
      payment_method: "transfer",
      reference_number: "TRX-CICILAN-1",
      notes: "cicilan pertama",
      proof_images: [],
    },
  ];
});

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  advancedError: (error) => String(error?.message || "error"),
  useSaveFinance: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useRecordFinancePayment: () => ({ isPending: false, mutateAsync: recordPayment }),
  useFinancePaymentHistory: (id, enabled) => ({ data: enabled ? historyRows : [], isLoading: false, refetch: refetchHistory }),
}));

vi.mock("@/features/auth/context/AuthContext", () => ({ useAuth: () => ({ activeRole: "admin" }) }));

vi.mock("@/features/admin/order/services/orderManagementService", () => ({
  useAdminOrders: () => ({ rows: [] }),
  useSellerOrders: () => ({ rows: [] }),
}));

vi.mock("@/shared/hooks/useTabDirtyGuard", () => ({ useTabDirtyGuard: () => {} }));

vi.mock("@/shared/utils/sweetAlert", () => ({
  showLoading: () => ({}),
  closeLoading: () => {},
  showSuccess: () => {},
  showError: () => {},
}));

vi.mock("@/shared/components/form/FormattedNumberInput", () => ({
  FormattedNumberInput: ({ value = "", onChange }) => (
    <input aria-label="angka" value={String(value ?? "")} onChange={(event) => onChange(event.target.value)} />
  ),
}));

vi.mock("@/shared/components/form/SearchableSelect", () => ({
  SearchableSelect: ({ value = "", onChange, options = [] }) => (
    <select aria-label="pilihan" value={String(value ?? "")} onChange={(event) => onChange(event.target.value)}>
      {options.map((option) => (
        <option key={option.value} value={option.value}>{option.label}</option>
      ))}
    </select>
  ),
}));

vi.mock("@/shared/components/form", () => ({ MultiImagePicker: () => <div data-testid="proof-picker" /> }));

const payable = {
  id: 7,
  type: "payable",
  title: "Hutang Supplier Kain",
  description: "",
  amount: 1000000,
  paid_amount: 0,
  outstanding_amount: 1000000,
  status: "open",
  occurred_at: "2024-11-15T00:00:00Z",
  due_date: "2024-12-01",
  reference_number: "PAY-1",
  order_id: null,
  proof_images: [],
};

const allowedTypes = ["income", "expense", "receivable", "payable"];

function renderEditor(overrides = {}) {
  return render(
    <FinanceEditor
      open
      entity={payable}
      presetType={null}
      initialSection="detail"
      allowedTypes={allowedTypes}
      onClose={() => {}}
      onDelete={() => {}}
      onSaved={() => {}}
      onPaymentRecorded={() => {}}
      {...overrides}
    />,
  );
}

describe("editor keuangan (halaman penuh seperti Product)", () => {
  beforeEach(() => {
    cleanup();
    historyRows = [];
    recordPayment.mockReset();
  });

  it("hanya menampilkan subtab dan form tanpa header dialog", () => {
    renderEditor();

    expect(screen.getByRole("button", { name: /Detail/ })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Pembayaran/ })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Riwayat Bayar/ })).toBeInTheDocument();
    // Header dialog (judul + tombol tutup) tidak boleh ada lagi.
    expect(screen.queryByLabelText("Tutup halaman data")).not.toBeInTheDocument();
    expect(screen.queryByText("Edit Hutang")).not.toBeInTheDocument();
    // Kontrol status sudah dihapus dari formulir.
    expect(screen.queryByText("Status")).not.toBeInTheDocument();
  });

  it("transaksi non hutang/piutang tidak menampilkan subtab pembayaran", () => {
    renderEditor({ entity: { ...payable, id: 9, type: "expense", outstanding_amount: 0 } });

    expect(screen.getByRole("button", { name: /Detail/ })).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Pembayaran/ })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Riwayat Bayar/ })).not.toBeInTheDocument();
  });

  it("menekan Bayar pada detail membuka subtab Pembayaran", () => {
    renderEditor();

    fireEvent.click(within(screen.getByLabelText("Aksi")).getByRole("button", { name: /Bayar/ }));

    expect(screen.getByText("Ringkasan Tagihan")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Catat Pembayaran/ })).toBeInTheDocument();
    expect(screen.getByLabelText("angka")).toBeInTheDocument();
    // Isian detail transaksi tidak lagi tampil saat berada di subtab pembayaran.
    expect(screen.queryByText("Informasi Transaksi")).not.toBeInTheDocument();
  });

  it("tombol Bayar tidak tersedia untuk pemasukan/pengeluaran", () => {
    renderEditor({ entity: { ...payable, id: 9, type: "expense", outstanding_amount: 0 } });

    expect(within(screen.getByLabelText("Aksi")).queryByRole("button", { name: /Bayar/ })).not.toBeInTheDocument();
  });

  it("mencatat pembayaran hutang lalu menampilkannya di riwayat bayar", async () => {
    recordPayment.mockImplementation(async ({ amount }) => ({
      ...payable,
      paid_amount: amount,
      outstanding_amount: payable.amount - amount,
      status: "partial",
    }));

    renderEditor({ initialSection: "payment" });

    fireEvent.change(screen.getByLabelText("angka"), { target: { value: "400000" } });
    fireEvent.click(screen.getByRole("button", { name: /Catat Pembayaran/ }));

    await waitFor(() => expect(recordPayment).toHaveBeenCalledTimes(1));
    expect(recordPayment).toHaveBeenCalledWith(expect.objectContaining({ id: 7, amount: 400000, payment_method: "transfer" }));

    // Setelah tersimpan, halaman berpindah ke Riwayat Bayar (bentuk tabel).
    await waitFor(() => expect(refetchHistory).toHaveBeenCalled());
    expect(await screen.findByText("TRX-CICILAN-1")).toBeInTheDocument();
    expect(screen.getByText(/cicilan pertama/)).toBeInTheDocument();
    expect(screen.getByRole("table")).toBeInTheDocument();
    expect(screen.getByRole("columnheader", { name: "Nominal" })).toBeInTheDocument();
    expect(screen.getByRole("columnheader", { name: "Sisa Setelah Bayar" })).toBeInTheDocument();
  });

  it("menolak pembayaran tanpa nominal", async () => {
    renderEditor({ initialSection: "payment" });

    fireEvent.click(screen.getByRole("button", { name: /Catat Pembayaran/ }));

    await waitFor(() => expect(recordPayment).not.toHaveBeenCalled());
  });
});
