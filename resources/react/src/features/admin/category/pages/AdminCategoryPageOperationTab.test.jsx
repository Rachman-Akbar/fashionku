// @vitest-environment jsdom
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import AdminCategoryPage from "./AdminCategoryPage";

const tabState = vi.hoisted(() => ({ type: "list" }));

const rows = [
  { id: 1, name: "Pria", parentId: null, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 4, raw: {} },
  { id: 2, name: "Atasan Pria", parentId: 1, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 1, raw: {} },
];

vi.mock("@/shared/layout/tabs", () => ({
  usePanelTabs: () => ({
    activeTab: { id: "tab-aktif", type: tabState.type },
    allTabs: [{ id: "tab-aktif", type: tabState.type }],
    listRevision: 0,
    setTabDirty: () => {},
    closeTab: () => {},
    markListDirty: () => {},
    openOperationTab: () => {},
  }),
}));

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

function renderPage() {
  return render(
    <MemoryRouter>
      <AdminCategoryPage />
    </MemoryRouter>,
  );
}

describe("AdminCategoryPage — tab operasi", () => {
  it("menyembunyikan daftar saat tab Import aktif agar halaman import tidak tertutup", () => {
    tabState.type = "excel-import";

    renderPage();

    const body = document.querySelector("[data-category-page-body]");
    expect(body).toBeTruthy();
    expect(body.className).toContain("hidden");
  });

  it("daftar tetap tampil saat tab daftar aktif", () => {
    tabState.type = "list";

    renderPage();

    const body = document.querySelector("[data-category-page-body]");
    expect(body.className).not.toContain("hidden");
    expect(screen.getByRole("table")).toBeTruthy();
  });
});
