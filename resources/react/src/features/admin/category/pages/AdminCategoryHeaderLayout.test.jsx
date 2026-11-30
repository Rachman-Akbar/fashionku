// @vitest-environment jsdom
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import AdminCategoryPage from "./AdminCategoryPage";

const rows = [
  { id: 1, name: "Pria", parentId: null, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 4, raw: {} },
  { id: 2, name: "Wanita", parentId: null, sortOrder: 20, isActive: true, imageUrl: "", productsCount: 2, raw: {} },
];

vi.mock("@/shared/layout/tabs", () => ({ usePanelTabs: () => undefined }));

vi.mock("@/features/admin/category/services/categoryService", () => ({
  useCategories: () => ({ data: rows, isLoading: false, isFetching: false, error: null, refetch: () => {} }),
  useCreateCategory: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useUpdateCategory: () => ({ isPending: false, variables: null, mutateAsync: async () => ({}) }),
  useDeleteCategory: () => ({ isPending: false, mutateAsync: async () => ({}) }),
}));

vi.mock("@/features/admin/notification/AdminActionTrackerContext", () => ({
  useAdminActionTrackerContext: () => ({ startAction: () => "a", completeAction: () => {}, failAction: () => {} }),
}));

vi.mock("@/shared/excel", () => ({ ExcelActionButtons: () => null }));

vi.mock("@/shared/notifications/NotificationCenterContext", () => ({
  useNotificationCenter: () => ({ startTask: () => ({ id: "t" }), finishTask: () => {}, push: () => {}, openPanel: () => {} }),
}));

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

beforeEach(() => {
  window.localStorage.setItem("panel.viewMode.admin-categories", "list");
});

afterEach(() => cleanup());

function headerLabels() {
  const table = screen.getByRole("table");
  const firstRow = table.querySelector("thead tr");
  return [...firstRow.querySelectorAll("th")].map((th) => th.textContent.trim()).filter(Boolean);
}

describe("Header kolom kategori", () => {
  it("header bisa di-drag untuk mengubah urutan kolom", async () => {
    render(
      <MemoryRouter>
        <AdminCategoryPage />
      </MemoryRouter>,
    );

    const before = headerLabels();
    const headers = [...screen.getByRole("table").querySelectorAll("thead th")];
    const nama = headers.find((th) => th.textContent.includes("Nama"));
    const urutan = headers.find((th) => th.textContent.includes("Urutan"));

    expect(nama.draggable).toBe(true);
    expect(urutan.draggable).toBe(true);

    fireEvent.dragStart(urutan, { dataTransfer: { setData: () => {}, getData: () => '["sortOrder"]', effectAllowed: "", dropEffect: "" } });
    fireEvent.dragOver(nama, { dataTransfer: { setData: () => {}, getData: () => '["sortOrder"]', effectAllowed: "", dropEffect: "" } });
    fireEvent.drop(nama, { dataTransfer: { setData: () => {}, getData: () => '["sortOrder"]', effectAllowed: "", dropEffect: "" } });

    expect(headerLabels()).not.toEqual(before);
  });

  it("menyeret pegangan kanan mengubah lebar kolom", async () => {
    render(
      <MemoryRouter>
        <AdminCategoryPage />
      </MemoryRouter>,
    );

    const colWidth = () => {
      const cols = [...screen.getByRole("table").querySelectorAll("colgroup col")];
      return cols.map((col) => col.style.width);
    };

    const before = colWidth();
    const handle = screen.getByLabelText("Ubah lebar kolom Urutan");

    fireEvent.pointerDown(handle, { clientX: 400, pointerId: 1 });
    fireEvent.pointerMove(window, { clientX: 520, pointerId: 1 });
    fireEvent.pointerUp(window, { pointerId: 1 });

    await new Promise((resolve) => setTimeout(resolve, 60));

    expect(colWidth()).not.toEqual(before);
  });

  it("klik header membuka panel filter kolom", async () => {
    render(
      <MemoryRouter>
        <AdminCategoryPage />
      </MemoryRouter>,
    );

    const header = [...screen.getByRole("table").querySelectorAll("thead th")].find((th) => th.textContent.includes("Nama"));
    const labelButton = header.querySelector("button[aria-expanded]");
    expect(labelButton).toBeTruthy();

    fireEvent.click(labelButton);

    expect(await screen.findByText("Terapkan")).toBeTruthy();
  });

  it("jumlah <col> sama dengan jumlah <th> agar header sejajar dengan isi", () => {
    render(
      <MemoryRouter>
        <AdminCategoryPage />
      </MemoryRouter>,
    );

    const table = screen.getByRole("table");
    const headCells = table.querySelectorAll("thead tr th").length;
    const cols = table.querySelectorAll("colgroup col").length;

    expect(cols).toBe(headCells);
    // Lebar kolom pendahulu (tombol buka/tutup) harus ada, bukan 0.
    expect([...table.querySelectorAll("colgroup col")][0].style.width).toBe("40px");
  });

  it("header punya pegangan ubah lebar", () => {
    render(
      <MemoryRouter>
        <AdminCategoryPage />
      </MemoryRouter>,
    );

    expect(screen.getByLabelText("Ubah lebar kolom Nama")).toBeTruthy();
    expect(screen.getByLabelText("Ubah lebar kolom Urutan")).toBeTruthy();
  });
});
