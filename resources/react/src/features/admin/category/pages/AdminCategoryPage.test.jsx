import { describe, expect, it, vi } from "vitest";
import { act, render, screen } from "@testing-library/react";
import AdminCategoryPage from "./AdminCategoryPage";

const rows = [
  { id: 1, name: "Pria", parentId: null, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 4, raw: {} },
  { id: 2, name: "Wanita", parentId: null, sortOrder: 20, isActive: true, imageUrl: "", productsCount: 2, raw: {} },
  { id: 3, name: "Atasan Pria", parentId: 1, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 1, raw: {} },
];

const updateCategory = vi.fn(async () => ({}));

vi.mock("@/features/admin/category/services/categoryService", () => ({
  useCategories: () => ({ data: rows, isLoading: false, isFetching: false, error: null, refetch: () => {} }),
  useCreateCategory: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  useUpdateCategory: () => ({ isPending: false, variables: null, mutateAsync: async () => ({}) }),
  useDeleteCategory: () => ({ isPending: false, mutateAsync: async () => ({}) }),
  updateCategory: (...args) => updateCategory(...args),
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

function dispatchDrag(element, type, clientY = 0) {
  const event = new MouseEvent(type, { bubbles: true, cancelable: true, clientY });
  Object.defineProperty(event, "dataTransfer", {
    value: { effectAllowed: "", dropEffect: "", setData: () => {} },
  });
  element.dispatchEvent(event);
}

describe("AdminCategoryPage — plotting", () => {
  it("menampilkan tab plotting dan menyimpan urutan baru lewat drag & drop", async () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "plotting");

    render(<AdminCategoryPage />);

    expect(screen.getByLabelText("Plotting kategori")).toBeTruthy();
    expect(screen.getByText("Pria")).toBeTruthy();

    const source = screen.getByText("Wanita").closest("li");
    const target = screen.getByText("Pria").closest("li");
    target.getBoundingClientRect = () => ({ top: 0, height: 100, bottom: 100, left: 0, right: 300, width: 300, x: 0, y: 0, toJSON: () => ({}) });

    await act(async () => {
      dispatchDrag(source, "dragstart");
      dispatchDrag(target, "dragover", 5);
      dispatchDrag(target, "drop", 5);
    });

    expect(updateCategory).toHaveBeenCalledWith(2, { parent_id: null, sort_order: 10 });
    expect(updateCategory).toHaveBeenCalledWith(1, { parent_id: null, sort_order: 20 });
  });

  it("merender mode kartu tanpa error", () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "grid");

    render(<AdminCategoryPage />);

    expect(screen.getAllByText("Level 1").length).toBeGreaterThan(0);
    expect(screen.queryByRole("table")).toBeNull();
  });

  it("tidak menampilkan kolom ikon lagi pada mode daftar", () => {
    window.localStorage.setItem("panel.viewMode.admin-categories", "list");

    render(<AdminCategoryPage />);

    expect(screen.queryByText("Ikon")).toBeNull();
    expect(screen.getByText("Gambar")).toBeTruthy();
  });
});
