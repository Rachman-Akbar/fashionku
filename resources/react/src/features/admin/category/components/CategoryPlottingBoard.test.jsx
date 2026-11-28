import { describe, expect, it, vi } from "vitest";
import { act, fireEvent, render, screen } from "@testing-library/react";
import { CategoryPlottingBoard } from "./CategoryPlottingBoard";

const rows = [
  { id: 1, name: "Pria", parentId: null, sortOrder: 10, isActive: true, imageUrl: "" },
  { id: 2, name: "Wanita", parentId: null, sortOrder: 20, isActive: true, imageUrl: "" },
  { id: 3, name: "Atasan Pria", parentId: 1, sortOrder: 10, isActive: true, imageUrl: "" },
];

function rowElement(name) {
  return screen.getByText(name).closest("li");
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
    expect(screen.getByText("Pria")).toBeTruthy();
    expect(screen.getByText("Wanita")).toBeTruthy();
    expect(screen.getByText("Atasan Pria")).toBeTruthy();
    expect(screen.getByText("L2")).toBeTruthy();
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

  it("memindahkan kategori menjadi subkategori lewat drop di tengah baris", () => {
    const onApply = vi.fn();
    render(<CategoryPlottingBoard rows={rows} onApply={onApply} />);

    act(() => dragOnto("Wanita", "Pria", 50));

    expect(onApply).toHaveBeenCalledTimes(1);
    const plan = onApply.mock.calls[0][0];
    expect(plan.ok).toBe(true);
    expect(plan.moved).toMatchObject({ id: 2, parentId: "1", level: 2 });
  });

  it("mengurutkan ulang lewat drop di tepi atas baris", () => {
    const onApply = vi.fn();
    render(<CategoryPlottingBoard rows={rows} onApply={onApply} />);

    act(() => dragOnto("Wanita", "Pria", 5));

    expect(onApply).toHaveBeenCalledTimes(1);
    const plan = onApply.mock.calls[0][0];
    expect(plan.ok).toBe(true);
    expect(plan.moved).toMatchObject({ id: 2, parentId: null, level: 1 });
    expect(plan.updates[0]).toMatchObject({ id: 2, sortOrder: 10 });
  });

  it("tidak mengirim apa pun saat perpindahan tidak valid", () => {
    const onApply = vi.fn();
    render(<CategoryPlottingBoard rows={rows} onApply={onApply} />);

    // Induk dipindah ke dalam anaknya sendiri: melanggar aturan siklus.
    act(() => dragOnto("Pria", "Atasan Pria", 50));

    expect(onApply).not.toHaveBeenCalled();
  });
});
