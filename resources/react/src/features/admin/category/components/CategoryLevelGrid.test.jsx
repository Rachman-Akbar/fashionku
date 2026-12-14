// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { CategoryLevelGrid } from "./CategoryLevelGrid";

afterEach(() => cleanup());

const rows = [
  { id: 1, name: "Gaya Hidup", parentId: null, sortOrder: 10, isActive: true, imageUrl: "/storage/gaya.png", productsCount: 0 },
  { id: 2, name: "Aksesori", parentId: 1, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 0 },
  { id: 3, name: "Emas", parentId: 2, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 2 },
  { id: 4, name: "Perak", parentId: 2, sortOrder: 20, isActive: true, imageUrl: "", productsCount: 1 },
  { id: 5, name: "Elektronik", parentId: null, sortOrder: 20, isActive: true, imageUrl: "", productsCount: 0 },
  { id: 6, name: "Gadget", parentId: 5, sortOrder: 10, isActive: true, imageUrl: "", productsCount: 0 },
];

describe("CategoryLevelGrid", () => {
  it("menampilkan container level 1, kartu level 2, dan isi level 3", () => {
    render(<CategoryLevelGrid rows={rows} />);

    expect(screen.getByText("Gaya Hidup")).toBeTruthy();
    expect(screen.getByText("Aksesori")).toBeTruthy();
    expect(screen.getByText("Emas")).toBeTruthy();
  });

  it("panah pada container level 1 menutup dan membuka isinya", () => {
    render(<CategoryLevelGrid rows={rows} />);

    fireEvent.click(screen.getByLabelText("Tutup container Gaya Hidup"));
    expect(screen.queryByText("Aksesori")).toBeNull();
    // Container lain tidak ikut tertutup.
    expect(screen.getByText("Gadget")).toBeTruthy();

    fireEvent.click(screen.getByLabelText("Buka container Gaya Hidup"));
    expect(screen.getByText("Aksesori")).toBeTruthy();
  });

  it("panah pada kartu level 2 menutup isi level 3 kartu tersebut", () => {
    render(<CategoryLevelGrid rows={rows} />);

    fireEvent.click(screen.getByLabelText("Tutup kartu Aksesori"));
    expect(screen.queryByText("Emas")).toBeNull();
    expect(screen.queryByText("Perak")).toBeNull();
    // Kartu level 2 lain tetap terbuka.
    expect(screen.getByText("Gadget")).toBeTruthy();

    fireEvent.click(screen.getByLabelText("Buka kartu Aksesori"));
    expect(screen.getByText("Emas")).toBeTruthy();
  });

  it("dua ikon mata membuka dan menutup semua kartu level 2 sekaligus", () => {
    render(<CategoryLevelGrid rows={rows} />);

    fireEvent.click(screen.getByRole("button", { name: "Tutup semua kartu level 2" }));
    expect(screen.queryByText("Emas")).toBeNull();
    expect(screen.queryByText("Perak")).toBeNull();
    // Header level 1 dan kartu level 2 tetap terlihat.
    expect(screen.getByText("Gaya Hidup")).toBeTruthy();
    expect(screen.getByText("Aksesori")).toBeTruthy();
    expect(screen.getByText("Gadget")).toBeTruthy();

    fireEvent.click(screen.getByRole("button", { name: "Buka semua kartu level 2" }));
    expect(screen.getByText("Emas")).toBeTruthy();
    expect(screen.getByText("Gadget")).toBeTruthy();
  });

  it("ikon panah carousel (< >) sudah tidak ada", () => {
    render(<CategoryLevelGrid rows={rows} />);

    const icons = [...document.querySelectorAll(".material-symbols-outlined")].map((node) => node.textContent.trim());
    expect(icons).not.toContain("chevron_left");
    expect(icons).not.toContain("chevron_right");
    expect(screen.queryByLabelText(/Geser subkategori/)).toBeNull();
  });
});
