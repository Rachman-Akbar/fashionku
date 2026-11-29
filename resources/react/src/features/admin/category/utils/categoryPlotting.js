// Utilitas "plotting" kategori: menyusun ulang hierarki (induk, level, urutan)
// murni di sisi klien sebelum dikirim ke API. Semua fungsi di sini bebas efek
// samping agar bisa diuji tanpa DOM maupun jaringan.

export const MAX_CATEGORY_LEVEL = 3;
export const CATEGORY_SORT_STEP = 10;

export function normalizeParentId(value) {
  if (value === null || value === undefined || value === "") return null;
  return String(value);
}

function sortOrderOf(row) {
  const value = Number(row?.sortOrder ?? 0);
  return Number.isFinite(value) ? value : 0;
}

export function sortCategorySiblings(list) {
  return [...list].sort((left, right) => {
    const orderDiff = sortOrderOf(left) - sortOrderOf(right);
    if (orderDiff !== 0) return orderDiff;
    return String(left?.name || "").localeCompare(String(right?.name || ""), "id");
  });
}

/**
 * Indeks kategori: peta id → baris, peta induk → anak (sudah terurut), dan
 * daftar baris apa adanya. Induk yang tidak ada di daftar (mis. karena filter)
 * dianggap root supaya baris tidak pernah hilang dari tampilan.
 */
export function buildCategoryIndex(rows) {
  const list = Array.isArray(rows) ? rows : [];
  const byId = new Map(list.map((row) => [String(row.id), row]));
  const childrenByParent = new Map();

  for (const row of list) {
    const parentId = normalizeParentId(row?.parentId);
    const key = parentId && parentId !== String(row.id) && byId.has(parentId) ? parentId : null;
    if (!childrenByParent.has(key)) childrenByParent.set(key, []);
    childrenByParent.get(key).push(row);
  }

  for (const [key, children] of childrenByParent) {
    childrenByParent.set(key, sortCategorySiblings(children));
  }

  return { rows: list, byId, childrenByParent };
}

export function computeLevelMap(rows) {
  const { byId } = buildCategoryIndex(rows);
  const levels = new Map();

  const resolve = (id, visiting = new Set()) => {
    if (levels.has(id)) return levels.get(id);
    if (visiting.has(id)) return 1;
    visiting.add(id);
    const row = byId.get(id);
    const parentId = normalizeParentId(row?.parentId);
    const parent = parentId ? byId.get(parentId) : null;
    const level = parent ? resolve(String(parent.id), visiting) + 1 : 1;
    levels.set(id, level);
    return level;
  };

  const list = Array.isArray(rows) ? rows : [];
  for (const row of list) resolve(String(row.id));
  return levels;
}

export function isDescendantOf(childrenByParent, ancestorId, candidateId) {
  const target = String(candidateId);
  const stack = [...(childrenByParent.get(String(ancestorId)) || [])];
  while (stack.length) {
    const current = stack.pop();
    if (String(current.id) === target) return true;
    stack.push(...(childrenByParent.get(String(current.id)) || []));
  }
  return false;
}

export function subtreeHeight(childrenByParent, id) {
  const children = childrenByParent.get(String(id)) || [];
  if (!children.length) return 1;
  return 1 + Math.max(...children.map((child) => subtreeHeight(childrenByParent, child.id)));
}

/**
 * Ratakan pohon menjadi daftar baris berurutan beserta kedalamannya, dipakai
 * oleh papan plotting untuk merender satu baris per kategori.
 */
export function flattenCategoryPlot(rows) {
  const { childrenByParent } = buildCategoryIndex(rows);
  const levels = computeLevelMap(rows);
  const flattened = [];

  const walk = (parentKey, depth) => {
    const children = childrenByParent.get(parentKey) || [];
    for (const row of children) {
      const id = String(row.id);
      const childCount = (childrenByParent.get(id) || []).length;
      flattened.push({
        category: row,
        depth,
        level: levels.get(id) || depth + 1,
        childCount,
        height: subtreeHeight(childrenByParent, id),
      });
      if (childCount) walk(id, depth + 1);
    }
  };

  walk(null, 0);
  return flattened;
}

/**
 * Rencanakan drop bebas seperti memindahkan folder pada file manager:
 *  - `afterId` = baris terakhir yang berada di atas garis drop (null = paling atas)
 *  - `depth`   = kedalaman hasil geser horizontal (0 = level 1)
 *
 * Kedalaman otomatis dirapikan (clamp) ke nilai yang valid di posisi tersebut
 * supaya drop tidak pernah ditolak hanya karena kurang satu tingkat. Yang
 * tetap ditolak hanya drop ke dalam turunannya sendiri.
 *
 * Mengembalikan `{ ok, updates, moved, level, parentId, afterId, depth }`
 * dengan `depth` hasil akhir setelah dirapikan (dipakai untuk indikator).
 */
export function planCategoryFreeDrop(rows, { dragId, afterId = null, depth = 0 }) {
  const drag = dragId === null || dragId === undefined ? "" : String(dragId);
  if (!drag) return { ...fail("Pilih kategori yang ingin dipindahkan."), depth: 0 };

  const after = afterId === null || afterId === undefined ? null : String(afterId);
  const { byId, childrenByParent } = buildCategoryIndex(rows);
  const dragged = byId.get(drag);
  if (!dragged) return { ...fail("Kategori yang dipindahkan tidak ditemukan."), depth: 0 };
  if (after && after === drag) return { ...fail("Kategori tidak bisa dipindahkan ke dirinya sendiri."), depth: 0 };

  // Turunan yang ikut berpindah tidak boleh dijadikan acuan posisi.
  const isInsideDragged = (id) => String(id) === drag || isDescendantOf(childrenByParent, drag, id);

  if (after && isInsideDragged(after)) {
    return { ...fail("Kategori tujuan masih turunan dari kategori yang dipindahkan."), depth: 0 };
  }

  const flat = flattenCategoryPlot(rows).filter((item) => !isInsideDragged(item.category.id));
  const insertAt = after ? flat.findIndex((item) => String(item.category.id) === after) + 1 : 0;
  if (insertAt < 0) return { ...fail("Kategori tujuan tidak ditemukan."), depth: 0 };

  // Batas kedalaman di titik drop: tidak boleh lebih dari satu tingkat di
  // bawah baris sebelumnya, dan seluruh subtree harus tetap muat.
  const previous = insertAt > 0 ? flat[insertAt - 1] : null;
  const maxDepth = Math.min(previous ? previous.depth + 1 : 0, MAX_CATEGORY_LEVEL - 1);
  let resolvedDepth = Math.max(0, Math.min(Math.round(Number(depth) || 0), maxDepth));

  // Turunkan lagi bila subtree terlalu dalam untuk level tersebut.
  const height = subtreeHeight(childrenByParent, drag);
  while (resolvedDepth > 0 && resolvedDepth + height > MAX_CATEGORY_LEVEL) {
    resolvedDepth -= 1;
  }

  // Induk = baris terdekat di atas titik drop yang kedalamannya satu tingkat
  // lebih tinggi. Kalau tidak ada, jadikan level 1.
  let parentId = null;
  if (resolvedDepth > 0) {
    for (let index = insertAt - 1; index >= 0; index -= 1) {
      if (flat[index].depth === resolvedDepth - 1) {
        parentId = String(flat[index].category.id);
        break;
      }
      if (flat[index].depth < resolvedDepth - 1) break;
    }
    if (parentId === null) resolvedDepth = 0;
  }

  const siblings = (childrenByParent.get(parentId) || []).filter((row) => !isInsideDragged(row.id));

  // Posisi di antara saudara: sesudah saudara terakhir yang muncul sebelum
  // titik drop.
  let insertIndex = siblings.length;
  if (after) {
    for (let index = insertAt - 1; index >= 0; index -= 1) {
      const siblingIndex = siblings.findIndex((row) => String(row.id) === String(flat[index].category.id));
      if (siblingIndex >= 0) {
        insertIndex = siblingIndex + 1;
        break;
      }
    }
  }
  if (after === null) insertIndex = 0;

  const ordered = [...siblings.slice(0, insertIndex), dragged, ...siblings.slice(insertIndex)];
  const updates = [];
  const currentParentId = normalizeParentId(dragged.parentId);

  ordered.forEach((row, index) => {
    const sortOrder = (index + 1) * CATEGORY_SORT_STEP;
    const isDragged = String(row.id) === drag;
    const parentChanged = isDragged && parentId !== currentParentId;

    if (parentChanged || sortOrder !== sortOrderOf(row)) {
      updates.push({ id: row.id, parentId, sortOrder });
    }
  });

  if (!updates.length) {
    return { ...fail("Posisi tidak berubah."), depth: resolvedDepth, level: resolvedDepth + 1, parentId, afterId: after };
  }

  return {
    ok: true,
    reason: "",
    updates,
    moved: { id: dragged.id, parentId, sortOrder: ordered.length * CATEGORY_SORT_STEP, level: resolvedDepth + 1 },
    level: resolvedDepth + 1,
    depth: resolvedDepth,
    parentId,
    afterId: after,
  };
}

/** Cek apakah hasil drop hanya mengubah kedalaman, tanpa memindah urutan saudara. */
export function describeCategoryDrop(depth) {
  return `Level ${Math.max(1, Math.round(Number(depth) || 0) + 1)}`;
}

function fail(reason) {
  return { ok: false, reason, updates: [] };
}

/**
 * Rencanakan perpindahan satu kategori.
 *
 * position:
 *  - "before" | "after": jadikan sejajar dengan target, sebelum/sesudahnya.
 *  - "inside": jadikan anak terakhir dari target (naik satu level).
 *
 * Mengembalikan daftar `updates` ({ id, parentId, sortOrder }) yang hanya
 * berisi baris yang benar-benar berubah, sehingga pemanggil cukup mengirim
 * perubahan seperlunya.
 */
export function planCategoryMove(rows, { dragId, targetId, position }) {
  const drag = dragId === null || dragId === undefined ? "" : String(dragId);
  const target = targetId === null || targetId === undefined ? "" : String(targetId);
  if (!drag || !target) return fail("Pilih kategori tujuan terlebih dahulu.");
  if (drag === target) return fail("Kategori tidak bisa dipindahkan ke dirinya sendiri.");
  if (!["before", "after", "inside"].includes(position)) return fail("Posisi tujuan tidak dikenali.");

  const { byId, childrenByParent } = buildCategoryIndex(rows);
  const dragged = byId.get(drag);
  const targetRow = byId.get(target);
  if (!dragged) return fail("Kategori yang dipindahkan tidak ditemukan.");
  if (!targetRow) return fail("Kategori tujuan tidak ditemukan.");

  if (isDescendantOf(childrenByParent, drag, target)) {
    return fail("Kategori tujuan masih turunan dari kategori yang dipindahkan.");
  }

  const levels = computeLevelMap(rows);
  const targetLevel = levels.get(target) || 1;

  let newParentId;
  let newLevel;

  if (position === "inside") {
    if (targetLevel >= MAX_CATEGORY_LEVEL) {
      return fail(`Kategori level ${MAX_CATEGORY_LEVEL} tidak bisa memiliki subkategori.`);
    }
    newParentId = target;
    newLevel = targetLevel + 1;
  } else {
    const parentId = normalizeParentId(targetRow.parentId);
    newParentId = parentId && byId.has(parentId) ? parentId : null;
    newLevel = targetLevel;
  }

  const draggedHeight = subtreeHeight(childrenByParent, drag);
  if (newLevel + draggedHeight - 1 > MAX_CATEGORY_LEVEL) {
    return fail(
      draggedHeight > 1
        ? `Kategori ini punya subkategori; dipindah ke level ${newLevel} akan melewati batas level ${MAX_CATEGORY_LEVEL}.`
        : `Level kategori tidak boleh melebihi ${MAX_CATEGORY_LEVEL}.`,
    );
  }

  const currentParentId = normalizeParentId(dragged.parentId);
  const siblings = (childrenByParent.get(newParentId) || []).filter((row) => String(row.id) !== drag);

  let insertIndex;
  if (position === "inside") {
    insertIndex = siblings.length;
  } else {
    const targetIndex = siblings.findIndex((row) => String(row.id) === target);
    if (targetIndex < 0) return fail("Kategori tujuan tidak ditemukan pada tingkat yang sama.");
    insertIndex = position === "before" ? targetIndex : targetIndex + 1;
  }

  const ordered = [...siblings.slice(0, insertIndex), dragged, ...siblings.slice(insertIndex)];
  const updates = [];

  ordered.forEach((row, index) => {
    const sortOrder = (index + 1) * CATEGORY_SORT_STEP;
    const isDragged = String(row.id) === drag;
    const parentChanged = isDragged && newParentId !== currentParentId;

    if (parentChanged || sortOrder !== sortOrderOf(row)) {
      updates.push({ id: row.id, parentId: newParentId, sortOrder });
    }
  });

  const movedOrder = (insertIndex + 1) * CATEGORY_SORT_STEP;

  return {
    ok: true,
    reason: "",
    updates,
    moved: { id: dragged.id, parentId: newParentId, sortOrder: movedOrder, level: newLevel },
  };
}

/** Geser naik/turun di antara saudara sekandung. */
export function planCategoryReorder(rows, id, direction) {
  const key = String(id);
  const { byId, childrenByParent } = buildCategoryIndex(rows);
  const row = byId.get(key);
  if (!row) return fail("Kategori tidak ditemukan.");

  const parentId = normalizeParentId(row.parentId);
  const siblings = childrenByParent.get(parentId && byId.has(parentId) ? parentId : null) || [];
  const index = siblings.findIndex((item) => String(item.id) === key);
  if (index < 0) return fail("Kategori tidak ditemukan pada tingkat yang sama.");

  if (direction === "up") {
    if (index === 0) return fail("Kategori sudah berada di urutan teratas.");
    return planCategoryMove(rows, { dragId: key, targetId: siblings[index - 1].id, position: "before" });
  }

  if (index === siblings.length - 1) return fail("Kategori sudah berada di urutan terbawah.");
  return planCategoryMove(rows, { dragId: key, targetId: siblings[index + 1].id, position: "after" });
}

/** Turunkan satu level: jadikan anak dari saudara tepat di atasnya. */
export function planCategoryIndent(rows, id) {
  const key = String(id);
  const { byId, childrenByParent } = buildCategoryIndex(rows);
  const row = byId.get(key);
  if (!row) return fail("Kategori tidak ditemukan.");

  const parentId = normalizeParentId(row.parentId);
  const siblings = childrenByParent.get(parentId && byId.has(parentId) ? parentId : null) || [];
  const index = siblings.findIndex((item) => String(item.id) === key);
  if (index <= 0) return fail("Butuh kategori di atasnya untuk dijadikan induk.");

  const candidate = siblings[index - 1];
  const levels = computeLevelMap(rows);
  if ((levels.get(String(candidate.id)) || 1) >= MAX_CATEGORY_LEVEL) {
    return fail(`Kategori di atasnya sudah level ${MAX_CATEGORY_LEVEL}.`);
  }

  return planCategoryMove(rows, { dragId: key, targetId: candidate.id, position: "inside" });
}

/** Naikkan satu level: pindah menjadi saudara dari induknya. */
export function planCategoryOutdent(rows, id) {
  const key = String(id);
  const { byId } = buildCategoryIndex(rows);
  const row = byId.get(key);
  if (!row) return fail("Kategori tidak ditemukan.");

  const parentId = normalizeParentId(row.parentId);
  const parent = parentId ? byId.get(parentId) : null;
  if (!parent) return fail("Kategori ini sudah berada di level 1.");

  return planCategoryMove(rows, { dragId: key, targetId: parent.id, position: "after" });
}

/**
 * Lepas ke area "kategori utama": jadikan baris berlevel 1 dan tempatkan di
 * urutan paling akhir. Dipakai drop zone di bawah papan plotting supaya
 * kategori bisa dikeluarkan dari container induknya tanpa memakai ikon.
 */
export function planCategoryRootDrop(rows, dragId) {
  const drag = dragId === null || dragId === undefined ? "" : String(dragId);
  if (!drag) return fail("Pilih kategori yang ingin dipindahkan.");

  const { byId, childrenByParent } = buildCategoryIndex(rows);
  const dragged = byId.get(drag);
  if (!dragged) return fail("Kategori yang dipindahkan tidak ditemukan.");

  const currentParentId = normalizeParentId(dragged.parentId);
  const hasParent = Boolean(currentParentId && byId.has(currentParentId));
  const roots = childrenByParent.get(null) || [];
  if (!hasParent && roots.length && String(roots[roots.length - 1].id) === drag) {
    return fail("Kategori ini sudah berada di level 1 pada urutan paling akhir.");
  }

  const siblings = roots.filter((row) => String(row.id) !== drag);
  const ordered = [...siblings, dragged];
  const updates = [];

  ordered.forEach((row, index) => {
    const sortOrder = (index + 1) * CATEGORY_SORT_STEP;
    const isDragged = String(row.id) === drag;
    if ((isDragged && hasParent) || sortOrder !== sortOrderOf(row)) {
      updates.push({ id: row.id, parentId: null, sortOrder });
    }
  });

  if (!updates.length) return fail("Posisi tidak berubah.");

  return {
    ok: true,
    reason: "",
    updates,
    moved: { id: dragged.id, parentId: null, sortOrder: ordered.length * CATEGORY_SORT_STEP, level: 1 },
  };
}
