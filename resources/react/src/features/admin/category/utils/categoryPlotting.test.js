import { describe, expect, it } from "vitest";
import {
  buildCategoryIndex,
  computeLevelMap,
  flattenCategoryPlot,
  planCategoryIndent,
  planCategoryMove,
  planCategoryOutdent,
  planCategoryReorder,
} from "./categoryPlotting";

function row(id, parentId = null, sortOrder = 0, name = `Kategori ${id}`) {
  return { id, parentId, sortOrder, name, isActive: true };
}

const rows = [
  row(1, null, 10, "Pria"),
  row(2, null, 20, "Wanita"),
  row(3, 1, 10, "Atasan Pria"),
  row(4, 1, 20, "Bawahan Pria"),
  row(5, 3, 10, "Kemeja"),
  row(6, 2, 10, "Dress"),
];

describe("categoryPlotting", () => {
  it("menghitung level tiap kategori", () => {
    const levels = computeLevelMap(rows);
    expect(levels.get("1")).toBe(1);
    expect(levels.get("3")).toBe(2);
    expect(levels.get("5")).toBe(3);
  });

  it("meratakan pohon sesuai urutan induk", () => {
    const flat = flattenCategoryPlot(rows);
    expect(flat.map((item) => String(item.category.id))).toEqual(["1", "3", "5", "4", "2", "6"]);
    expect(flat.map((item) => item.depth)).toEqual([0, 1, 2, 1, 0, 1]);
  });

  it("mengurutkan ulang antar saudara sekandung", () => {
    const plan = planCategoryMove(rows, { dragId: 2, targetId: 1, position: "before" });
    expect(plan.ok).toBe(true);
    expect(plan.updates).toEqual([
      { id: 2, parentId: null, sortOrder: 10 },
      { id: 1, parentId: null, sortOrder: 20 },
    ]);
  });

  it("memindahkan kategori menjadi anak (naik level)", () => {
    const plan = planCategoryMove(rows, { dragId: 4, targetId: 2, position: "inside" });
    expect(plan.ok).toBe(true);
    expect(plan.moved).toMatchObject({ id: 4, parentId: "2", level: 2 });
    expect(plan.updates).toContainEqual({ id: 4, parentId: "2", sortOrder: 20 });
  });

  it("menolak perpindahan ke turunannya sendiri", () => {
    const plan = planCategoryMove(rows, { dragId: 1, targetId: 5, position: "inside" });
    expect(plan.ok).toBe(false);
    expect(plan.reason).toMatch(/turunan/i);
  });

  it("menolak membuat level melebihi 3", () => {
    const plan = planCategoryMove(rows, { dragId: 2, targetId: 5, position: "inside" });
    expect(plan.ok).toBe(false);
    expect(plan.reason).toMatch(/level/i);
  });

  it("menolak memindah induk berisi anak ke level 3", () => {
    // Kategori 4 (level 2) ke dalam kategori 5 (level 3) -> ditolak lebih dulu
    // karena target sudah level 3; kategori 3 punya anak sehingga juga ditolak.
    const plan = planCategoryMove(rows, { dragId: 3, targetId: 6, position: "inside" });
    expect(plan.ok).toBe(false);
    expect(plan.reason).toMatch(/level/i);
  });

  it("menolak menaruh kategori ke dirinya sendiri", () => {
    expect(planCategoryMove(rows, { dragId: 1, targetId: 1, position: "inside" }).ok).toBe(false);
  });

  it("mendukung geser naik, turun, indentasi, dan outdent", () => {
    expect(planCategoryReorder(rows, 2, "up").ok).toBe(true);
    expect(planCategoryReorder(rows, 1, "up").ok).toBe(false);

    const indent = planCategoryIndent(rows, 4);
    expect(indent.ok).toBe(true);
    expect(indent.moved).toMatchObject({ parentId: "3", level: 3 });

    const outdent = planCategoryOutdent(rows, 3);
    expect(outdent.ok).toBe(true);
    expect(outdent.moved).toMatchObject({ parentId: null, level: 1 });
    expect(planCategoryOutdent(rows, 1).ok).toBe(false);
  });

  it("menganggap induk yang tidak ada di daftar sebagai root", () => {
    const index = buildCategoryIndex([row(9, 404, 10, "Yatim")]);
    expect(index.childrenByParent.get(null).map((item) => item.id)).toEqual([9]);
  });
});

describe("plotting drop zone", () => {
  it("memindahkan kategori ke level 1 pada urutan terakhir", async () => {
    const { planCategoryRootDrop } = await import("./categoryPlotting");
    const plan = planCategoryRootDrop(rows, 5);
    expect(plan.ok).toBe(true);
    expect(plan.moved).toMatchObject({ id: 5, parentId: null, level: 1 });
    expect(plan.updates).toContainEqual({ id: 5, parentId: null, sortOrder: 30 });
  });

  it("menolak bila baris sudah level 1 paling akhir", async () => {
    const { planCategoryRootDrop } = await import("./categoryPlotting");
    const plan = planCategoryRootDrop(rows, 2);
    expect(plan.ok).toBe(false);
  });
});

describe("free drop (geser + level sekaligus)", () => {
  it("memindahkan kategori ke induk lain sekaligus mengubah urutan", async () => {
    const { planCategoryFreeDrop } = await import("./categoryPlotting");
    const plan = planCategoryFreeDrop(rows, { dragId: 6, afterId: 4, depth: 1 });
    expect(plan.ok).toBe(true);
    expect(plan.level).toBe(2);
    expect(plan.updates).toEqual([{ id: 6, parentId: "1", sortOrder: 30 }]);
  });

  it("menjadi level 1 saat dilepas paling atas", async () => {
    const { planCategoryFreeDrop } = await import("./categoryPlotting");
    const plan = planCategoryFreeDrop(rows, { dragId: 4, afterId: null, depth: 5 });
    expect(plan.ok).toBe(true);
    expect(plan.depth).toBe(0);
    expect(plan.updates).toContainEqual({ id: 4, parentId: null, sortOrder: 10 });
  });

  it("tidak membatasi drop ke turunan sendiri", async () => {
    const { planCategoryFreeDrop } = await import("./categoryPlotting");
    const plan = planCategoryFreeDrop(rows, { dragId: 1, afterId: 5, depth: 0 });
    expect(plan.ok).toBe(false);
    expect(plan.reason).toMatch(/turunan/i);
  });

  it("merapikan kedalaman yang melebihi batas level", async () => {
    const { planCategoryFreeDrop } = await import("./categoryPlotting");
    const plan = planCategoryFreeDrop(rows, { dragId: 2, afterId: null, depth: 2 });
    expect(plan.ok).toBe(true);
    expect(plan.depth).toBe(0);
  });
});
