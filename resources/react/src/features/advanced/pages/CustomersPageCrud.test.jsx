// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import CustomersPage from "@/features/advanced/pages/CustomersPage";
import { PanelTabsProvider } from "@/shared/layout/tabs";

const CUSTOMER_ROW = {
  id: 7,
  user_id: "u-9",
  code: "PLG-007",
  name: "Pelanggan Uji",
  email: "pelanggan.uji@test.local",
  avatar: null,
  is_active: true,
  is_email_verified: true,
  note: null,
  is_manual: true,
  orders_count: 0,
  total_spent: 0,
  last_order_at: null,
  registered_at: null,
};

const { createMutation, updateMutation, deleteMutation, swalFire } = vi.hoisted(() => ({
  createMutation: { mutate: vi.fn(), mutateAsync: vi.fn(() => Promise.resolve({})), isPending: false },
  updateMutation: { mutate: vi.fn(), mutateAsync: vi.fn(() => Promise.resolve({})), isPending: false },
  deleteMutation: { mutate: vi.fn(), mutateAsync: vi.fn(() => Promise.resolve({})), isPending: false },
  swalFire: vi.fn(() => Promise.resolve({ isConfirmed: false })),
}));

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  useCustomers: () => ({
    data: { rows: [CUSTOMER_ROW], meta: {} },
    isLoading: false,
    isPlaceholderData: false,
    hasNextPage: false,
    isFetchingNextPage: false,
    fetchNextPage: vi.fn(),
    refetch: vi.fn(),
  }),
  useCreateCustomer: () => createMutation,
  useUpdateCustomer: () => updateMutation,
  useDeleteCustomer: () => deleteMutation,
  advancedError: (error) => String(error?.message || "error"),
}));

vi.mock("@/shared/excel", () => ({ ExcelActionButtons: () => null }));

vi.mock("sweetalert2", () => {
  const mixin = () => ({ fire: swalFire });
  const mock = { fire: swalFire, mixin, close: vi.fn() };
  return { default: mock, ...mock };
});

function renderPage() {
  return render(
    <MemoryRouter initialEntries={["/admin/customers"]}>
      <PanelTabsProvider items={[{ label: "Pelanggan", href: "/admin/customers", icon: "groups" }]}>
        <CustomersPage />
      </PanelTabsProvider>
    </MemoryRouter>,
  );
}

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe("CRUD pelanggan", () => {
  it("menyimpan pelanggan baru lalu menutup tab editor", async () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pelanggan"));
    fireEvent.change(screen.getByLabelText(/Nama/), { target: { value: "Pelanggan Baru" } });
    fireEvent.change(screen.getByLabelText(/Email/), { target: { value: "baru@example.test" } });
    fireEvent.click(screen.getAllByRole("button", { name: /Simpan/ })[0]);

    await waitFor(() => expect(createMutation.mutateAsync).toHaveBeenCalledTimes(1));
    expect(createMutation.mutateAsync.mock.calls[0][0]).toMatchObject({
      name: "Pelanggan Baru",
      email: "baru@example.test",
      account: "auto",
    });

    // Sukses simpan menutup tab create sehingga daftar tampil kembali.
    await waitFor(() => expect(screen.queryByText("Informasi Pelanggan")).toBeNull());
  });

  it("tidak menyimpan saat email belum valid", async () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pelanggan"));
    fireEvent.change(screen.getByLabelText(/Nama/), { target: { value: "Tanpa Email" } });
    fireEvent.click(screen.getAllByRole("button", { name: /Simpan/ })[0]);

    expect(createMutation.mutateAsync).not.toHaveBeenCalled();
    // Alasan tombol Simpan nonaktif dijelaskan ke pengguna.
    expect(screen.getByText(/Isi Nama dan Email yang valid/i)).toBeTruthy();
  });

  it("meminta konfirmasi sebelum menghapus pelanggan", async () => {
    renderPage();

    fireEvent.click(screen.getByText("Pelanggan Uji").closest("tr"));
    const hapus = screen.getAllByRole("button", { name: /Hapus/ })[0];
    fireEvent.click(hapus);

    await waitFor(() => expect(swalFire).toHaveBeenCalled());
    expect(swalFire.mock.calls.at(-1)[0]).toMatchObject({ title: "Hapus Pelanggan" });
    // Belum ada penghapusan sebelum pengguna menekan konfirmasi.
    expect(deleteMutation.mutateAsync).not.toHaveBeenCalled();
  });
});
