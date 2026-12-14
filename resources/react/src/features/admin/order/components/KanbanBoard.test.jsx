// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import KanbanBoard from "./KanbanBoard";

afterEach(() => cleanup());

const rows = [
  { id: 1, orderNumber: "ORD-1", subOrderNumber: "ORD-1", customerName: "Ani", total: 150000, status: "pending", items: [{ productName: "Kaos" }] },
  { id: 2, orderNumber: "ORD-2", customerName: "Budi", total: 90000, status: "pending", items: [] },
  { id: 3, orderNumber: "ORD-3", customerName: "Citra", total: 210000, status: "completed", items: [] },
];

describe("KanbanBoard", () => {
  it("menampilkan semua kolom status dengan jumlah pesanan", () => {
    render(<KanbanBoard data={rows} />);

    expect(screen.getByRole("heading", { name: "Pending" })).toBeTruthy();
    expect(screen.getByRole("heading", { name: "Dikirim" })).toBeTruthy();
    expect(screen.getByRole("heading", { name: "Dibatalkan" })).toBeTruthy();
    // Lane pending berisi 2 pesanan.
    expect(screen.getByText("ORD-1")).toBeTruthy();
    expect(screen.getByText("ORD-2")).toBeTruthy();
  });

  it("tidak menampilkan judul/penjelasan dan tanpa tombol panah", () => {
    render(<KanbanBoard data={rows} />);

    expect(screen.queryByText("Papan Pesanan")).toBeNull();
    expect(screen.queryByText(/Klik status tujuan/i)).toBeNull();
    expect(screen.queryByLabelText(/Geser status ke/i)).toBeNull();
  });

  it("memanggil onStatusChange saat tombol transisi diklik", () => {
    const onStatusChange = vi.fn();
    render(<KanbanBoard data={rows} onStatusChange={onStatusChange} />);

    fireEvent.click(screen.getAllByRole("button", { name: "Diterima" })[0]);

    expect(onStatusChange).toHaveBeenCalledWith(rows[0], "processing");
  });

  it("satu papan utuh: 7 lane tanpa scroll internal, header status sticky", () => {
    const { container } = render(<KanbanBoard data={rows} />);

    const lanes = container.querySelectorAll("[data-kanban-lane]");
    expect(lanes.length).toBe(7);
    lanes.forEach((lane) => {
      // Tidak ada batas tinggi / scroll per kolom lagi.
      expect(lane.querySelector(".overflow-y-auto")).toBeNull();
      const header = lane.querySelector("header");
      expect(header.className).toContain("sticky");
    });
  });

  it("tidak membuka detail pesanan setelah papan digeser", () => {
    const onCardClick = vi.fn();
    const { container } = render(<KanbanBoard data={rows} onCardClick={onCardClick} />);
    const viewport = container.querySelector("section > div");

    fireEvent.pointerDown(viewport, { pointerId: 1, clientX: 400, clientY: 100, button: 0 });
    fireEvent.pointerMove(viewport, { pointerId: 1, clientX: 300, clientY: 100 });
    fireEvent.pointerUp(viewport, { pointerId: 1, clientX: 300, clientY: 100 });
    fireEvent.click(screen.getByText("ORD-1"));

    expect(onCardClick).not.toHaveBeenCalled();
  });
});
