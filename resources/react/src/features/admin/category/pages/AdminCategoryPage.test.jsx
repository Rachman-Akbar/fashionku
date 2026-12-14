// @vitest-environment jsdom
import { afterEach, beforeAll, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import AdminCategoryPage from "./AdminCategoryPage";

// jsdom di lingkungan ini tidak menyediakan localStorage yang berfungsi.
beforeAll(() => {
  const store = new Map();
  Object.defineProperty(window, "localStorage", {
    configurable: true,
    value: {
      getItem: (key) => (store.has(key) ? store.get(key) : null),
      setItem: (key, value) => store.set(key, String(value)),
      removeItem: (key) => store.delete(key),
      clear: () => store.clear(),
    },
  });
});

const rows = [
  { id: 1, name: "Pria", parentId: null, sortOrder: 10, isActive: true, imageUrl: "/storage/pria.png", productsCount: 4, raw: {} },
  { id: 2, name: "Wanita", parentId: null, sortOrder: 20, isActive: true, imageUrl: "", productsCount: 2, raw: {} },
  { id: 3, name: "Atasan Pria", parentId: 1, sortOrder: 10, isActive: true, imageUrl: "/storage/atasan.png", productsCount: 1, raw: {} },
  { id: 4, name: "Kemeja", parentId: 3, sortOrder: 10, isActive: true, imageUrl: "/storage/kemeja.png", productsCount: 1, raw: {} },
];

vi.mock("@/features/admin/category/services/categoryService", () => ({
  useCategories: () => ({ data: rows, isLoading: false, isFetching: false, error: null, refetch: () => {} }),
  useCreateCategory: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useUpdateCategory: () => ({ isPending: false, variables: null, mutateAsync: async () => ({}) }),
  useDeleteCategory: () => ({ isPending: false, mutateAsync: async () => ({}) }),
}));

vi.mock("@/features/admin/notification/AdminActionTrackerContext", () => ({
  useAdminActionTrackerContext: () => ({
    startAction: () => "action-1",
    completeAction: () => {},
    failAction: () => {},
  }),
}));

vi.mock("@/shared/excel", () => ({ ExcelActionButtons: () => null }));

vi.mock("@/shared/notifications/NotificationCenterContext", () => ({
  useNotificationCenter: () => ({
    startTask: () => ({ id: "task-1" }),
    finishTask: () => {},
    push: () => {},
    openPanel: () => {},
  }),
}));

afterEach(() => cleanup());

function renderPage() {
  return render(
    <MemoryRouter>
      <AdminCategoryPage />
    </MemoryRouter>,
  );
}

describe("AdminCategoryPage", () => {
  it("mode kartu menampilkan container level 1 dengan carousel level 2 dan isi level 3", () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "grid");

    renderPage();

    expect(screen.getByText("Pria")).toBeTruthy();
    expect(screen.getByText("Atasan Pria")).toBeTruthy();
    expect(screen.getByText("Kemeja")).toBeTruthy();
    expect(screen.queryByRole("table")).toBeNull();
    // Grid menampilkan gambar semua level: L1 Pria, L2 Atasan Pria, L3 Kemeja.
    expect(document.querySelectorAll("img")).toHaveLength(3);
  });

  it("mode daftar tidak lagi punya kolom ikon", () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "list");

    renderPage();

    expect(screen.queryByText("Ikon")).toBeNull();
    expect(screen.getByRole("table")).toBeTruthy();
  });

  it("tabel daftar hanya menampilkan gambar kategori level 3", () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "list");

    renderPage();

    // Hanya Kemeja (level 3) yang punya thumbnail di kolom nama.
    expect(document.querySelectorAll("img")).toHaveLength(1);
  });

  it("pencarian menyaring baris di sisi klien", async () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "list");

    renderPage();
    const table = () => within(screen.getByRole("table"));
    expect(table().queryByText("Kemeja")).toBeTruthy();

    fireEvent.change(screen.getByPlaceholderText("Cari nama kategori"), { target: { value: "wanita" } });

    await waitFor(() => expect(table().queryByText("Kemeja")).toBeNull());
    expect(table().getAllByText("Wanita").length).toBeGreaterThan(0);
  });

  it("pencarian hanya menampilkan jalur level (induk + baris yang cocok)", async () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "list");

    renderPage();
    const table = () => within(screen.getByRole("table"));

    fireEvent.change(screen.getByPlaceholderText("Cari nama kategori"), { target: { value: "atasan" } });

    // "Atasan Pria" (level 2) cocok: hanya jalur Pria / Atasan Pria yang tampil,
    // anaknya (Kemeja) dan keluarga lain (Wanita) tidak ikut.
    await waitFor(() => expect(table().queryByText("Kemeja")).toBeNull());
    expect(table().queryByText("Wanita")).toBeNull();
    expect(table().getAllByText("Pria", { exact: true }).length).toBeGreaterThan(0);
    expect(table().getByText("Atasan Pria")).toBeTruthy();
  });

  it("pencarian pada level 3 menampilkan jalur lengkap level 1-3", async () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "list");

    renderPage();
    const table = () => within(screen.getByRole("table"));

    fireEvent.change(screen.getByPlaceholderText("Cari nama kategori"), { target: { value: "kemeja" } });

    // Keluarga "Pria" ikut terbawa utuh: L1 Pria, L2 Atasan Pria, L3 Kemeja.
    await waitFor(() => expect(table().queryByText("Wanita")).toBeNull());
    expect(table().getAllByText("Pria", { exact: true }).length).toBeGreaterThan(0);
    expect(table().getByText("Atasan Pria")).toBeTruthy();
    expect(table().getByText("Kemeja")).toBeTruthy();
  });

  it("mode tampilan lama 'plotting' kembali ke daftar", () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "plotting");

    renderPage();

    expect(screen.getByRole("table")).toBeTruthy();
  });
});
