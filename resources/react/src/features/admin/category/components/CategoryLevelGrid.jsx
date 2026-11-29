import { useMemo, useRef } from "react";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";
import { cn } from "@/shared/utils/utils";

function sortRows(list) {
  return [...list].sort((left, right) => {
    const order = Number(left.sortOrder ?? 0) - Number(right.sortOrder ?? 0);
    if (order !== 0) return order;
    return String(left.name || "").localeCompare(String(right.name || ""), "id");
  });
}

function parentKeyOf(row) {
  return row?.parentId === null || row?.parentId === undefined || row?.parentId === "" ? null : String(row.parentId);
}

/**
 * Tampilan kartu kategori per level:
 *  - setiap kategori level 1 menjadi satu container/section,
 *  - kategori level 2 ditampilkan sebagai carousel (geser horizontal),
 *  - kategori level 3 tampil di dalam container level 2-nya.
 */
export function CategoryLevelGrid({
  rows = [],
  selectedIds,
  selectionEnabled = false,
  onToggleRow,
  onEdit,
  emptyText = "Kategori belum tersedia.",
}) {
  const carouselRefs = useRef(new Map());

  const { roots, childrenByParent } = useMemo(() => {
    const byId = new Map(rows.map((row) => [String(row.id), row]));
    const map = new Map();
    const level1 = [];

    for (const row of rows) {
      const parentId = parentKeyOf(row);
      if (parentId && byId.has(parentId)) {
        if (!map.has(parentId)) map.set(parentId, []);
        map.get(parentId).push(row);
      } else {
        level1.push(row);
      }
    }

    for (const [key, children] of map) {
      map.set(key, sortRows(children));
    }

    return { roots: sortRows(level1), childrenByParent: map };
  }, [rows]);

  if (!roots.length) {
    return (
      <div className="border border-slate-200 bg-white p-8 text-center text-sm font-semibold text-slate-500">
        {emptyText}
      </div>
    );
  }

  const isSelected = (id) => (selectedIds instanceof Set ? selectedIds.has(String(id)) : false);

  const handleClick = (row) => {
    if (selectionEnabled) onToggleRow?.(row.id);
    else onEdit?.(row);
  };

  const scrollCarousel = (id, direction) => {
    const node = carouselRefs.current.get(String(id));
    if (!node) return;
    node.scrollBy({ left: direction * Math.max(280, node.clientWidth * 0.8), behavior: "smooth" });
  };

  return (
    <div className="space-y-4">
      {roots.map((root) => {
        const level2 = childrenByParent.get(String(root.id)) || [];

        return (
          <section key={root.id} className="rounded-[10px] border border-slate-200 bg-white">
            <header className="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-slate-50/70 px-4 py-3">
              <span className="flex h-6 items-center rounded bg-emerald-50 px-1.5 text-[10px] font-extrabold uppercase tracking-wide text-emerald-700 ring-1 ring-inset ring-emerald-100">
                Level 1
              </span>
              {root.imageUrl ? (
                <span className="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded bg-slate-100 ring-1 ring-inset ring-slate-200">
                  <img src={resolveMediaUrl(root.imageUrl)} alt="" loading="lazy" className="h-full w-full object-cover" />
                </span>
              ) : null}
              <button
                type="button"
                onClick={() => handleClick(root)}
                className={cn(
                  "min-w-0 flex-1 truncate text-left text-sm font-extrabold text-slate-900 hover:text-emerald-700",
                  isSelected(root.id) && "text-emerald-700",
                )}
              >
                {root.name}
              </button>
              {root.isActive === false ? (
                <span className="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-inset ring-amber-100">Nonaktif</span>
              ) : null}
              <span className="rounded bg-white px-1.5 py-0.5 text-[10px] font-bold text-slate-500 ring-1 ring-inset ring-slate-200">
                {level2.length} subkategori
              </span>
              {level2.length > 1 ? (
                <div className="flex items-center gap-1">
                  <button
                    type="button"
                    aria-label={`Geser subkategori ${root.name} ke kiri`}
                    onClick={() => scrollCarousel(root.id, -1)}
                    className="flex h-7 w-7 items-center justify-center rounded-[6px] text-slate-500 ring-1 ring-inset ring-slate-200 hover:bg-white hover:text-slate-900"
                  >
                    <span className="material-symbols-outlined text-[16px] leading-none">chevron_left</span>
                  </button>
                  <button
                    type="button"
                    aria-label={`Geser subkategori ${root.name} ke kanan`}
                    onClick={() => scrollCarousel(root.id, 1)}
                    className="flex h-7 w-7 items-center justify-center rounded-[6px] text-slate-500 ring-1 ring-inset ring-slate-200 hover:bg-white hover:text-slate-900"
                  >
                    <span className="material-symbols-outlined text-[16px] leading-none">chevron_right</span>
                  </button>
                </div>
              ) : null}
            </header>

            {level2.length ? (
              <div
                ref={(node) => {
                  if (node) carouselRefs.current.set(String(root.id), node);
                  else carouselRefs.current.delete(String(root.id));
                }}
                className="flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 py-3"
              >
                {level2.map((level2Row) => {
                  const level3 = childrenByParent.get(String(level2Row.id)) || [];

                  return (
                    <article
                      key={level2Row.id}
                      className={cn(
                        "flex min-w-[260px] max-w-[340px] shrink-0 snap-start flex-col rounded-[10px] border border-slate-200 bg-white",
                        isSelected(level2Row.id) && "ring-2 ring-emerald-300",
                      )}
                    >
                      <div className="flex items-center gap-2 border-b border-slate-100 px-3 py-2">
                        <span className="flex h-5 items-center rounded bg-sky-50 px-1.5 text-[10px] font-extrabold uppercase tracking-wide text-sky-700 ring-1 ring-inset ring-sky-100">
                          L2
                        </span>
                        {level2Row.imageUrl ? (
                          <span className="flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded bg-slate-100 ring-1 ring-inset ring-slate-200">
                            <img src={resolveMediaUrl(level2Row.imageUrl)} alt="" loading="lazy" className="h-full w-full object-cover" />
                          </span>
                        ) : null}
                        <button
                          type="button"
                          onClick={() => handleClick(level2Row)}
                          className="min-w-0 flex-1 truncate text-left text-sm font-extrabold text-slate-800 hover:text-emerald-700"
                        >
                          {level2Row.name}
                        </button>
                        {level2Row.isActive === false ? (
                          <span className="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-inset ring-amber-100">Nonaktif</span>
                        ) : null}
                        <span className="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">
                          {level3.length}
                        </span>
                      </div>

                      {level3.length ? (
                        <ul className="flex-1 divide-y divide-slate-100">
                          {level3.map((level3Row) => (
                            <li key={level3Row.id}>
                              <button
                                type="button"
                                onClick={() => handleClick(level3Row)}
                                className={cn(
                                  "flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50",
                                  isSelected(level3Row.id) && "bg-emerald-50/60",
                                )}
                              >
                                <span className="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded bg-slate-100">
                                  {level3Row.imageUrl ? (
                                    <img
                                      src={resolveMediaUrl(level3Row.imageUrl)}
                                      alt={level3Row.name}
                                      loading="lazy"
                                      className="h-full w-full object-cover"
                                    />
                                  ) : (
                                    <span className="material-symbols-outlined text-[16px] text-slate-300">category</span>
                                  )}
                                </span>
                                <span className="min-w-0 flex-1">
                                  <span className="block truncate text-xs font-bold text-slate-800">{level3Row.name}</span>
                                  <span className="block text-[10px] font-semibold text-slate-400">
                                    {Number(level3Row.productsCount || 0)} produk · urutan {level3Row.sortOrder ?? 0}
                                  </span>
                                </span>
                                {level3Row.isActive === false ? (
                                  <span className="shrink-0 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-inset ring-amber-100">
                                    Nonaktif
                                  </span>
                                ) : (
                                  <span className="material-symbols-outlined text-[16px] text-slate-300">open_in_new</span>
                                )}
                              </button>
                            </li>
                          ))}
                        </ul>
                      ) : (
                        <p className="px-3 py-4 text-[11px] font-semibold text-slate-400">Belum ada kategori level 3.</p>
                      )}
                    </article>
                  );
                })}
              </div>
            ) : (
              <p className="px-4 py-4 text-xs font-semibold text-slate-400">
                Belum ada subkategori. Tambahkan kategori level 2 lewat tombol tambah.
              </p>
            )}
          </section>
        );
      })}
    </div>
  );
}

export default CategoryLevelGrid;
