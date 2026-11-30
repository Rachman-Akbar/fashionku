// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import AdminUsersPage from "@/features/admin/users/pages/AdminUsersPage";
import { PanelTabsProvider } from "@/shared/layout/tabs";

// Halaman upsert pengguna pernah blank: editor dirender tanpa prop `open` dan
// daftar disembunyikan, sehingga hanya tersisa area putih tanpa form.
const USER_ROW = {
  id: "u-1",
  name: "Budi Test",
  email: "budi@test.local",
  role: "buyer",
  status: "Aktif",
  createdAt: null,
  avatar: "",
  raw: { id: "u-1", name: "Budi Test", email: "budi@test.local", role: "buyer", is_active: true },
};

vi.mock("@/features/admin/users/services/usersService", () => ({
  useUsersPage: () => ({
    data: { rows: [USER_ROW], meta: { total: 1 } },
    isLoading: false,
    error: null,
    isFetching: false,
    refetch: vi.fn(),
  }),
  useCreateUser: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
  useUpdateUser: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
  useDeleteUser: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
  useCustomerOptions: () => ({ data: [], isLoading: false, error: null }),
}));

vi.mock("@/features/admin/notification/AdminActionTrackerContext", () => ({
  useAdminActionTrackerContext: () => ({
    startAction: () => "action-1",
    completeAction: vi.fn(),
    failAction: vi.fn(),
  }),
}));

vi.mock("@/shared/excel", () => ({
  ExcelActionButtons: () => null,
}));

function renderPage() {
  return render(
    <MemoryRouter initialEntries={["/admin/users"]}>
      <PanelTabsProvider items={[{ label: "Pengguna", href: "/admin/users", icon: "group" }]}>
        <AdminUsersPage />
      </PanelTabsProvider>
    </MemoryRouter>,
  );
}

afterEach(cleanup);

describe("AdminUsersPage upsert pengguna", () => {
  it("menampilkan form tambah pengguna setelah tombol tambah diklik", () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pengguna"));

    expect(screen.getByText("Informasi Pengguna")).toBeTruthy();
    expect(screen.getByLabelText(/Nama Lengkap/)).toBeTruthy();
    expect(screen.getByLabelText(/Email/)).toBeTruthy();
    expect(screen.getByText("Role")).toBeTruthy();
  });

  it("menampilkan dropdown pelanggan untuk role buyer default", () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pengguna"));

    expect(screen.getByText("Data Pelanggan")).toBeTruthy();
    // Pelanggan dipilih lewat dropdown (bukan input kode manual).
    expect(screen.getByText("Pelanggan")).toBeTruthy();
    expect(screen.queryByLabelText(/Kode Pelanggan/)).toBeNull();
    expect(screen.getByLabelText(/Catatan Pelanggan/)).toBeTruthy();
  });

  it("menampilkan form detail pengguna saat baris diklik", () => {
    renderPage();

    fireEvent.click(screen.getByText("Budi Test").closest("tr"));

    expect(screen.getByText("Informasi Pengguna")).toBeTruthy();
    expect(screen.getByDisplayValue("Budi Test")).toBeTruthy();
  });

  it("tidak menyisakan daftar kosong saat form aktif", () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pengguna"));

    expect(screen.queryByText("Pengguna belum tersedia.")).toBeNull();
    expect(screen.queryByText("Budi Test")).toBeNull();
  });
});
