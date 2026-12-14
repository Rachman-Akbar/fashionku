// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import AdminUsersPage from "@/features/admin/users/pages/AdminUsersPage";
import { PanelTabsProvider } from "@/shared/layout/tabs";

const USER_ROW = {
  id: "u-1",
  name: "Budi Test",
  email: "budi@test.local",
  role: "buyer",
  status: "Aktif",
  createdAt: null,
  avatar: "",
  raw: { id: "u-1", name: "Budi Test", email: "budi@test.local", roles: [{ id: 2, name: "buyer" }], is_active: true },
};

const { createMutation, updateMutation, deleteMutation } = vi.hoisted(() => ({
  createMutation: { mutate: vi.fn(), mutateAsync: vi.fn(() => Promise.resolve({})), isPending: false },
  updateMutation: { mutate: vi.fn(), mutateAsync: vi.fn(() => Promise.resolve({})), isPending: false },
  deleteMutation: { mutate: vi.fn(), mutateAsync: vi.fn(() => Promise.resolve({})), isPending: false },
}));

vi.mock("@/features/admin/users/services/usersService", () => ({
  useUsersPage: () => ({
    data: { rows: [USER_ROW], meta: { total: 1 } },
    isLoading: false,
    error: null,
    isFetching: false,
    refetch: vi.fn(),
  }),
  useCreateUser: () => createMutation,
  useUpdateUser: () => updateMutation,
  useDeleteUser: () => deleteMutation,
  useCustomerOptions: () => ({ data: [], isLoading: false, error: null }),
}));

vi.mock("@/features/admin/notification/AdminActionTrackerContext", () => ({
  useAdminActionTrackerContext: () => ({
    startAction: () => "action-1",
    completeAction: vi.fn(),
    failAction: vi.fn(),
  }),
}));

vi.mock("@/shared/excel", () => ({ ExcelActionButtons: () => null }));

function renderPage() {
  return render(
    <MemoryRouter initialEntries={["/admin/users"]}>
      <PanelTabsProvider items={[{ label: "Pengguna", href: "/admin/users", icon: "group" }]}>
        <AdminUsersPage />
      </PanelTabsProvider>
    </MemoryRouter>,
  );
}

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe("CRUD pengguna", () => {
  it("menyimpan pengguna baru lalu menutup tab editor", async () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pengguna"));
    fireEvent.change(screen.getByLabelText(/Nama Lengkap/), { target: { value: "Pengguna Baru" } });
    fireEvent.change(screen.getByLabelText(/Email/), { target: { value: "pengguna.baru@example.test" } });

    const simpan = screen.getAllByRole("button", { name: /Simpan/ })[0];
    fireEvent.click(simpan);

    await waitFor(() => expect(createMutation.mutate).toHaveBeenCalledTimes(1));
    expect(createMutation.mutate.mock.calls[0][0]).toMatchObject({
      name: "Pengguna Baru",
      email: "pengguna.baru@example.test",
      role: "buyer",
      is_active: true,
    });

    // Callback sukses menutup tab editor.
    createMutation.mutate.mock.calls[0][1].onSuccess();
    await waitFor(() => expect(screen.queryByText("Informasi Pengguna")).toBeNull());
  });

  it("menjelaskan alasan tombol Simpan nonaktif", () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pengguna"));

    expect(screen.getByText(/Isi Nama dan Email yang valid/i)).toBeTruthy();
  });
});
