import { useCallback, useEffect, useMemo, useRef, useState } from "react";

const DEFAULT_WIDTH = 160;
const MIN_WIDTH = 88;
const MAX_WIDTH = 720;
const EMPTY_ORDER = [];

function clamp(value, min = MIN_WIDTH, max = MAX_WIDTH) {
  return Math.min(max, Math.max(min, Math.round(Number(value) || DEFAULT_WIDTH)));
}

function storageId(key) {
  return `ziip.table-layout.${String(key || "default")}`;
}

function safeRead(key) {
  if (typeof window === "undefined") return null;
  try {
    const raw = window.localStorage.getItem(storageId(key));
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

function safeWrite(key, value) {
  if (typeof window === "undefined") return;
  try {
    window.localStorage.setItem(storageId(key), JSON.stringify(value));
  } catch {
    return;
  }
}

function normalizeColumns(columns) {
  return columns
    .filter((column) => column && column.key)
    .map((column) => ({
      ...column,
      key: String(column.key),
      width: clamp(column.width || DEFAULT_WIDTH, column.minWidth || MIN_WIDTH, column.maxWidth || MAX_WIDTH),
    }));
}

export function useTableColumnLayout({ storageKey, columns, preferredOrder = EMPTY_ORDER, onOrderChange }) {
  // Halaman biasanya mengirim `columns` sebagai array baru tiap render
  // (mis. `visibleColumns.map(...)`). Tanpa "sidik jari" ini, `normalizedColumns`
  // ikut baru tiap render, effect sinkronisasi di bawah jalan terus-menerus dan
  // menyetel state baru (array/objek baru) → render loop tak berujung yang
  // membekukan halaman (halaman tidak bisa ditinggalkan / dimasuki).
  const columnsSource = Array.isArray(columns) ? columns : [];
  const columnsSignature = columnsSource
    .filter((column) => column && column.key)
    .map((column) => `${column.key}:${column.width ?? ""}:${column.minWidth ?? ""}:${column.maxWidth ?? ""}`)
    .join("|");

  const normalizedColumns = useMemo(
    () => normalizeColumns(columnsSource),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [columnsSignature],
  );
  const columnMap = useMemo(() => new Map(normalizedColumns.map((column) => [column.key, column])), [normalizedColumns]);
  const validKeys = useMemo(() => normalizedColumns.map((column) => column.key), [normalizedColumns]);
  const initialRef = useRef(null);

  if (!initialRef.current) {
    const saved = safeRead(storageKey) || {};
    const savedOrder = Array.isArray(saved.order) ? saved.order.map(String) : [];
    const preferred = Array.isArray(preferredOrder) && preferredOrder.length ? preferredOrder.map(String) : savedOrder;
    const order = [...preferred.filter((key) => validKeys.includes(key)), ...validKeys.filter((key) => !preferred.includes(key))];
    const widths = {};
    normalizedColumns.forEach((column) => {
      widths[column.key] = clamp(saved.widths?.[column.key] ?? column.width, column.minWidth || MIN_WIDTH, column.maxWidth || MAX_WIDTH);
    });
    initialRef.current = { order, widths };
  }

  const [order, setOrder] = useState(initialRef.current.order);
  const [widths, setWidths] = useState(initialRef.current.widths);
  const [dragKeys, setDragKeys] = useState([]);
  const [dropKey, setDropKey] = useState("");
  const resizeRef = useRef(null);
  const rafRef = useRef(0);

  useEffect(() => {
    setOrder((current) => {
      const next = [...current.filter((key) => validKeys.includes(key)), ...validKeys.filter((key) => !current.includes(key))];
      const unchanged = next.length === current.length && next.every((key, index) => key === current[index]);
      return unchanged ? current : next;
    });
    setWidths((current) => {
      const next = {};
      normalizedColumns.forEach((column) => {
        next[column.key] = clamp(current[column.key] ?? column.width, column.minWidth || MIN_WIDTH, column.maxWidth || MAX_WIDTH);
      });
      const currentKeys = Object.keys(current);
      const nextKeys = Object.keys(next);
      const unchanged =
        currentKeys.length === nextKeys.length &&
        nextKeys.every((key) => current[key] === next[key]);
      return unchanged ? current : next;
    });
  }, [normalizedColumns, validKeys]);

  useEffect(() => {
    const timer = window.setTimeout(() => safeWrite(storageKey, { order, widths }), 160);
    return () => window.clearTimeout(timer);
  }, [order, storageKey, widths]);

  // Beritahu pemilik urutan (mis. useColumnVisibility) saat urutan diubah lewat
  // drag header, supaya dropdown "Pilih kolom" menampilkan urutan yang sama.
  const onOrderChangeRef = useRef(onOrderChange);
  const orderReadyRef = useRef(false);
  useEffect(() => {
    onOrderChangeRef.current = onOrderChange;
  }, [onOrderChange]);
  useEffect(() => {
    if (!orderReadyRef.current) {
      orderReadyRef.current = true;
      return;
    }
    onOrderChangeRef.current?.(order);
  }, [order]);

  useEffect(() => () => {
    if (rafRef.current) cancelAnimationFrame(rafRef.current);
  }, []);

  const orderedColumns = useMemo(
    () => order.map((key) => columnMap.get(key)).filter(Boolean),
    [columnMap, order],
  );

  const moveColumn = useCallback((sourceKeys, targetKey) => {
    const sources = Array.isArray(sourceKeys) ? sourceKeys.filter(String) : [sourceKeys].filter(String);
    if (!targetKey || !sources.length || sources.includes(targetKey)) return;
    setOrder((current) => {
      const next = [...current];
      // Hapus semua sumber dari urutan (dari belakang ke depan agar indeks tidak bergeser)
      const sortedSources = [...sources].sort((a, b) => current.indexOf(b) - current.indexOf(a));
      let removedAny = false;
      sortedSources.forEach((source) => {
        const idx = current.indexOf(source);
        if (idx >= 0) {
          next.splice(idx, 1);
          removedAny = true;
        }
      });
      if (!removedAny) return current;
      // Sisipkan semua sumber pada posisi target (urutannya dipertahankan)
      const targetIndex = next.indexOf(targetKey);
      if (targetIndex < 0) {
        next.push(...sources);
      } else {
        next.splice(targetIndex, 0, ...sources);
      }
      return next;
    });
  }, []);

  const applyOrder = useCallback((nextOrder = []) => {
    const requested = [...new Set((Array.isArray(nextOrder) ? nextOrder : []).map(String))].filter((key) => validKeys.includes(key));
    if (!requested.length) return;
    setOrder((current) => (current.length === requested.length && current.every((key, index) => key === requested[index]) ? current : requested));
  }, [validKeys]);

  // Urutan dari pemilik urutan (menu "Pilih Kolom") ikut diterapkan saat
  // berubah, bukan hanya saat pertama kali tabel dipasang. Tanpa ini, hasil
  // drag & drop di dropdown tidak terlihat di tabel sampai halaman dimuat ulang.
  const preferredSignature = Array.isArray(preferredOrder) ? preferredOrder.map(String).join("|") : "";
  useEffect(() => {
    if (!preferredSignature) return;
    applyOrder(preferredSignature.split("|"));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [preferredSignature, applyOrder]);

  const getHeaderProps = useCallback((key, isMulti = false) => ({
    draggable: true,
    onDragStart: (event) => {
      if (isMulti && (event.ctrlKey || event.metaKey)) {
        // Tambah ke daftar drag tanpa mengubah yang sudah dipilih
        setDragKeys((current) => current.includes(key) ? current : [...current, key]);
        setDropKey(key);
      } else {
        setDragKeys([key]);
        setDropKey(key);
      }
      event.dataTransfer.effectAllowed = "move";
      event.dataTransfer.setData("text/plain", JSON.stringify(dragKeys.includes(key) ? dragKeys : [key]));
    },
    onDragOver: (event) => {
      event.preventDefault();
      event.dataTransfer.dropEffect = "move";
      setDropKey(key);
    },
    onDrop: (event) => {
      event.preventDefault();
      const data = event.dataTransfer.getData("text/plain");
      let sources = [];
      try {
        sources = JSON.parse(data);
      } catch {
        sources = [dragKeys[0] || key];
      }
      if (!Array.isArray(sources) || !sources.length) sources = [key];
      moveColumn(sources, key);
      setDragKeys([]);
      setDropKey("");
    },
    onDragEnd: () => {
      setDragKeys([]);
      setDropKey("");
    },
  }), [dragKeys, moveColumn]);

  const startResize = useCallback((event, key) => {
    event.preventDefault();
    event.stopPropagation();
    const column = columnMap.get(key);
    if (!column) return;
    const startX = event.clientX;
    const startWidth = widths[key] || column.width || DEFAULT_WIDTH;
    resizeRef.current = { key, startX, startWidth, minWidth: column.minWidth || MIN_WIDTH, maxWidth: column.maxWidth || MAX_WIDTH };
    document.body.style.cursor = "col-resize";
    document.body.style.userSelect = "none";

    const onMove = (moveEvent) => {
      const state = resizeRef.current;
      if (!state) return;
      const nextWidth = clamp(state.startWidth + moveEvent.clientX - state.startX, state.minWidth, state.maxWidth);
      if (rafRef.current) cancelAnimationFrame(rafRef.current);
      rafRef.current = requestAnimationFrame(() => {
        setWidths((current) => current[state.key] === nextWidth ? current : { ...current, [state.key]: nextWidth });
      });
    };

    const onUp = () => {
      resizeRef.current = null;
      document.body.style.cursor = "";
      document.body.style.userSelect = "";
      window.removeEventListener("pointermove", onMove);
      window.removeEventListener("pointerup", onUp);
    };

    window.addEventListener("pointermove", onMove);
    window.addEventListener("pointerup", onUp, { once: true });
  }, [columnMap, widths]);

  const resetWidth = useCallback((key) => {
    const column = columnMap.get(key);
    if (!column) return;
    setWidths((current) => ({ ...current, [key]: column.width || DEFAULT_WIDTH }));
  }, [columnMap]);

  const resetLayout = useCallback(() => {
    setOrder(validKeys);
    const next = {};
    normalizedColumns.forEach((column) => {
      next[column.key] = column.width || DEFAULT_WIDTH;
    });
    setWidths(next);
  }, [normalizedColumns, validKeys]);

  const getColumnStyle = useCallback((key) => {
    const width = widths[key] || columnMap.get(key)?.width || DEFAULT_WIDTH;
    return { width, minWidth: width, maxWidth: width };
  }, [columnMap, widths]);

  const totalWidth = useMemo(
    () => orderedColumns.reduce((total, column) => total + (widths[column.key] || column.width || DEFAULT_WIDTH), 0),
    [orderedColumns, widths],
  );

  return {
    orderedColumns,
    widths,
    dragKeys,
    dropKey,
    getHeaderProps,
    getColumnStyle,
    startResize,
    resetWidth,
    resetLayout,
    applyOrder,
    totalWidth,
  };
}
