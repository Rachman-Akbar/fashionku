// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { CategoryPlottingBoard } from "./CategoryPlottingBoard";

afterEach(() => cleanup());

const rows = [
  { id: 1, name: "Pria", parentId: null, sortOrder: 10, isActive: true, imageUrl: "" },
  { id: 2, name: "Wanita", parentId: null, sortOrder: 20, isActive: true, imageUrl: "" },
  { id: 3, name: "Atasan Pria", parentId: 1, sortOrder: 10, isActive: true, imageUrl: "" },
];

function rowElement(name) {
  const node = screen.getAllByText(name)[0];
  return node.closest("tr") || node.closest("li");
}

// jsdom mengembalikan rect nol, jadi tinggi baris dipalsukan agar posisi drop
// (atas/tengah/bawah) bisa diuji dengan clientY yang berbeda.
function stubRect(element, { top = 0, height = 100 } = {}) {
  element.getBoundingClientRect = () => ({ top, height, bottom: top + height, left: 0, right: 300, width: 300, x: 0, y: top, toJSON: () => ({}) });
}

// jsdom tidak punya DragEvent dan `fireEvent.drag*` membuang `clientY`,
// sehingga event drag dibuat manual sebagai MouseEvent + dataTransfer tiruan.
function dispatchDrag(element, type, clientY = 0) {
  const event = new MouseEvent(type, { bubbles: true, cancelable: true, clientY });
  Object.defineProperty(event, "dataTransfer", {
    value: { effectAllowed: "", dropEffect: "", setData: () => {} },
  });
  element.dispatchEvent(event);
}

function dragOnto(sourceName, targetName, clientY) {
  const source = rowElement(sourceName);
  const target = rowElement(targetName);
  stubRect(target);
  dispatchDrag(source, "dragstart");
  dispatchDrag(target, "dragover", clientY);
  dispatchDrag(target, "drop", clientY);
}

describe("CategoryPlottingBoard", () => {
  it("menampilkan semua kategori beserta levelnya", () => {
    render(<CategoryPlottingBoard rows={rows} />);
    expect(screen.getAllByText("Pria").length).toBeGreaterThan(0);
    expect(screen.getAllByText("Wanita").length).toBeGreaterThan(0);
    expect(screen.getAllByText("Atasan Pria").length).toBeGreaterThan(0);
    expect(screen.getAllByText("L2").length).toBeGreaterThan(0);
  });

  it("mengirim rencana urutan lewat tombol turunkan urutan", () => {
    const onApply = vi.fn();
    render(<CategoryPlottingBoard rows={rows} onApply={onApply} />);

    fireEvent.click(screen.getAllByTitle("Turunkan urutan")[0]);

    expect(onApply).toHaveBeenCalledTimes(1);
    const plan = onApply.mock.calls[0][0];
    expect(plan.ok).toBe(true);
    expect(plan.updates).toEqual([
      { id: 2, parentId: null, sortOrder: 10 },
      { id: 1, parentId: null, sortOrder: 20 },
    ]);
  });

  // Catatan: kasus "drop di tengah baris" dan "drop ke dalam keturunan sendiri"
  // kini ditangani planner bebas (urutan + level sekaligus) dan diuji langsung
  // di utils/categoryPlotting.test.js lewat planCategoryFreeDrop.
});
