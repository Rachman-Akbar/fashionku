import { memo } from "react";
import { cn } from "@/shared/utils/utils";

export const InteractiveTableHeader = memo(function InteractiveTableHeader({
  columnKey,
  children,
  headerProps,
  style,
  onResizeStart,
  onResetWidth,
  dragging = false,
  dropTarget = false,
  className,
  align = "left",
  onClick,
  onKeyDown,
  tabIndex,
  title = "Tarik header untuk mengubah urutan kolom. Tarik garis kanan untuk mengubah lebar.",
}) {
  return (
    <th
      {...headerProps}
      style={style}
      onClick={onClick}
      onKeyDown={onKeyDown}
      tabIndex={tabIndex}
      role={onClick ? "button" : undefined}
      aria-label={onClick ? `${typeof children === "string" ? children : columnKey}. Klik untuk membuka atau menutup semua baris` : undefined}
      className={cn(
        "group relative select-none whitespace-nowrap bg-slate-100 px-4 py-3 font-extrabold",
        align === "right" && "text-right",
        align === "center" && "text-center",
        onClick && "cursor-pointer",
        dragging && "opacity-45",
        dropTarget && !dragging && "bg-emerald-50",
        className,
      )}
      title={title}
    >
      <div className={cn("flex min-w-0 items-center gap-1.5", align === "right" && "justify-end", align === "center" && "justify-center")}>
        <div className="min-w-0 flex-1 truncate">{children}</div>
      </div>
      <button
        type="button"
        aria-label={`Ubah lebar kolom ${columnKey}`}
        onPointerDown={(event) => onResizeStart?.(event, columnKey)}
        onClick={(event) => event.stopPropagation()}
        onDoubleClick={(event) => {
          event.preventDefault();
          event.stopPropagation();
          onResetWidth?.(columnKey);
        }}
        draggable={false}
        className="absolute right-0 top-0 h-full w-2 cursor-col-resize touch-none border-0 bg-transparent p-0 outline-none before:absolute before:right-[3px] before:top-[18%] before:h-[64%] before:w-px before:bg-slate-300 before:opacity-0 before:transition-opacity hover:before:opacity-100 group-hover:before:opacity-100"
      />
    </th>
  );
});

export function InteractiveColGroup({ columns, getColumnStyle, leadingWidth = 0, leadingWidths = null, trailingWidth = 0 }) {
  // leadingWidths dipakai tabel dengan lebih dari satu kolom pendahulu (mis.
  // kolom checkbox seleksi + kolom tombol buka/tutup). Satu <col> per kolom
  // wajib ada, kalau tidak lebar kolom bergeser satu posisi dan header tidak
  // lagi sejajar dengan isinya.
  const leadCols = (Array.isArray(leadingWidths) ? leadingWidths : leadingWidth ? [leadingWidth] : [])
    .map((width) => Number(width) || 0)
    .filter((width) => width > 0);

  return (
    <colgroup>
      {leadCols.map((width, index) => (
        <col key={`lead-${index}`} style={{ width, minWidth: width, maxWidth: width }} />
      ))}
      {columns.map((column) => <col key={column.key} style={getColumnStyle(column.key)} />)}
      {trailingWidth ? <col style={{ width: trailingWidth, minWidth: trailingWidth, maxWidth: trailingWidth }} /> : null}
    </colgroup>
  );
}
