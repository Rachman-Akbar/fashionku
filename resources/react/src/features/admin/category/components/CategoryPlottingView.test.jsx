// @vitest-environment jsdom
import { afterEach, beforeAll, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { CategoryPlottingView } from "./CategoryPlottingView";

const rows = [
  { id: 1, name: "Pria", parentId: null, sortOrder: 10, isActive: true, productsCount: 3, raw: {} },
  { id: 2, name: "Wanita", parentId: null, sortOrder: 20, isActive: true, productsCount: 1, raw: {} },
  { id: 3, name: "Atasan Pria", parentId: 1, sortOrder: 10, isActive: true, productsCount: 1, raw: {} },
];

const fakeTabs = {
  setTabDirty: vi.fn(),
  closeTab: vi.fn(),
  markListDirty: vi.fn(),
};

vi.mock("@/shared/layout/tabs", () => ({ usePanelTabs: () => fakeTabs }));

vi.mock("@/features/admin/category/services/categoryService", () => ({
  useCategories: () => ({ data: rows, isLoading: false, error: null, refetch: vi.fn() }),
  updateCategory: vi.fn(),
}));

vi.mock("@/shared/utils/userFeedback", () => ({
  confirmDiscardChanges: vi.fn(async () => ({ isConfirmed: true })),
  toastError: vi.fn(),
  toastSuccess: vi.fn(),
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

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const tab = { id: "panel:category-plotting:default", parentId: "panel", type: "category-plotting" };

describe("CategoryPlottingView (isi tab plotting)", () => {
  it("menampilkan baris kategori dan tombol Simpan nonaktif saat belum ada perubahan", () => {
    render(<CategoryPlottingView tab={tab} />);

    expect(screen.getByLabelText("Plotting kategori")).toBeTruthy();
    expect(screen.getByText("Wanita")).toBeTruthy();
    expect(screen.getByText("Atasan Pria")).toBeTruthy();
    expect(screen.getByText("Belum ada perubahan")).toBeTruthy();

    const save = screen.getByRole("button", { name: /Simpan/ });
    expect(save.disabled).toBe(true);
  });

  it("Batal menutup tab tanpa menyimpan", () => {
    render(<CategoryPlottingView tab={tab} />);

    fireEvent.click(screen.getByRole("button", { name: /Batal/ }));

    return Promise.resolve().then(() => {
      expect(fakeTabs.closeTab).toHaveBeenCalledWith(tab.id, { force: true });
    });
  });

  it("mengubah urutan menandai tab kotor dan mengaktifkan Simpan", () => {
    render(<CategoryPlottingView tab={tab} />);

    const row = screen.getByText("Wanita").closest("tr");
    fireEvent.click(within(row).getByTitle("Naikkan urutan"));

    expect(screen.getByText(/perubahan$/)).toBeTruthy();
    expect(screen.getByRole("button", { name: /Simpan/ }).disabled).toBe(false);
    expect(fakeTabs.setTabDirty).toHaveBeenCalledWith(tab.id, true);
  });
});
