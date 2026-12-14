import { useCallback, useDeferredValue, useMemo, useState } from "react";
import { CrudDialog } from "@/shared/components/crud/CrudDialog";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
import { AsyncState } from "@/shared/components/feedback/AsyncState";
import { useFocusMode } from "@/shared/layout/FocusModeContext";
import { ModuleFrame } from "@/features/advanced/components/ModuleFrame";
import { useColumnVisibility, useTableSelection, useEntityEditor, useViewMode } from "@/shared/hooks";
import { useFormDirty } from "@/shared/hooks/useFormDirty";
import { useTabDirtyGuard } from "@/shared/hooks/useTabDirtyGuard";
import { useColumnFilterState } from "@/shared/hooks";
import { buildColumnFilterConfig } from "@/shared/utils/columnFilters";
import { ColumnFilterHeader } from "@/shared/components/crud/ColumnFilterHeader";
import { useHorizontalScroll } from "@/shared/hooks/useHorizontalScroll";
import { buildDatabaseColumns, formatTableValue, resolveTableValue } from "@/shared/utils/tableData";
import { TopScrollbar } from "@/shared/components/table/TopScrollbar";
import { ActionIconButton } from "@/shared/components/crud/ActionIconButton";
import { Input } from "@/shared/components/ui/Input";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { MultiImagePicker } from "@/shared/components/form/MultiImagePicker";
import { ExcelActionButtons } from "@/shared/excel";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";
import { toastError } from "@/shared/utils/userFeedback";
import { cn } from "@/shared/utils/utils";

import {
  downloadScheduleCalendarImage,
  getScheduleError,
  useCreateSchedule,
  useDeleteSchedule,
  useScheduleAssignees,
  useSchedules,
  useUpdateSchedule,
} from "@/features/admin/schedule/services/scheduleService";

// Tab tampilan cukup ikon; label tetap dipakai sebagai tooltip & aria-label.
const VIEW_OPTIONS = [
  { key: "kanban", icon: "view_kanban", label: "Kanban board" },
  { key: "list", icon: "view_list", label: "Tampilan list" },
  { key: "kalender", icon: "calendar_month", label: "Kalender" },
];

const VIEW_MODE_OPTIONS = [
  { key: "list", icon: "view_list", label: "List" },
  { key: "kanban", icon: "view_kanban", label: "Kanban" },
  { key: "kalender", icon: "calendar_month", label: "Kalender" },
];

const STATUS_COLUMNS = [
  { key: "todo", label: "To Do", color: "slate" },
  { key: "in_progress", label: "Proses", color: "amber" },
  { key: "done", label: "Selesai", color: "emerald" },
];

const TYPE_OPTIONS = ["Umum", "Stok", "Transaksi", "Laporan", "Produksi", "Meeting"];
const PRIORITY_OPTIONS = [
  { value: "low", label: "Rendah" },
  { value: "normal", label: "Normal" },
  { value: "high", label: "Tinggi" },
];

const RECURRENCE_OPTIONS = [
  { value: "none", label: "Tidak diulang" },
  { value: "daily", label: "Harian" },
  { value: "weekly", label: "Mingguan" },
  { value: "monthly", label: "Bulanan" },
  { value: "yearly", label: "Tahunan" },
];

function recurrenceLabel(item) {
  const value = item?.recurrence || "none";
  if (value === "none") return "Tidak diulang";
  const label = RECURRENCE_OPTIONS.find((option) => option.value === value)?.label || value;
  const interval = Number(item?.recurrenceInterval || 1);
  const until = item?.recurrenceUntil ? ` s.d. ${formatDate(item.recurrenceUntil)}` : "";
  return interval > 1 ? `${label} tiap ${interval} periode${until}` : `${label}${until}`;
}

function todayString() {
  const d = new Date();
  const m = String(d.getMonth() + 1).padStart(2, "0");
  const day = String(d.getDate()).padStart(2, "0");
  return `${d.getFullYear()}-${m}-${day}`;
}

function normalizeStatus(item) {
  if (item?.isCompleted || item?.status === "done" || item?.status === "completed") return "done";
  if (item?.status === "in_progress" || item?.status === "doing" || item?.status === "process") return "in_progress";
  return "todo";
}

function statusLabel(key) {
  return STATUS_COLUMNS.find((s) => s.key === key)?.label || "To Do";
}

function formatDate(value) {
  if (!value) return "-";
  try {
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value);
    return d.toLocaleDateString("id-ID", { day: "2-digit", month: "short", year: "numeric" });
  } catch {
    return String(value);
  }
}

function initialScheduleForm(schedule) {
  // Tanggal dari query (mis. klik tanggal di kalender) dipakai saat membuat
  // jadwal baru.
  const routeDate = new URLSearchParams(window.location.search).get("date");

  return {
    title: schedule?.title || "",
    description: schedule?.description || "",
    type: schedule?.type || "Umum",
    priority: schedule?.priority || "normal",
    date: schedule?.date ? String(schedule.date).slice(0, 10) : routeDate ? routeDate.slice(0, 10) : todayString(),
    start_time: schedule?.startTime || "",
    end_time: schedule?.endTime || "",
    is_all_day: Boolean(schedule?.isAllDay),
    is_active: schedule?.isActive !== false,
    status: normalizeStatus(schedule),
    is_completed: Boolean(schedule?.isCompleted || normalizeStatus(schedule) === "done"),
    assignee: schedule?.assignee || "",
    assigned_to: schedule?.assignedTo || "",
    image_url: schedule?.imageUrl || "",
    recurrence: schedule?.recurrence || "none",
    recurrence_interval: Number(schedule?.recurrenceInterval || 1),
    recurrence_until: schedule?.recurrenceUntil || "",
    color: schedule?.color || "#10B981",
  };
}

// Minimal ScheduleEditor with product design consistency
function ScheduleEditor({ open, schedule, onClose, onSave, saving, assignees = [] }) {
  // Extract date from route query when creating new schedule
  const [pristine] = useState(() => initialScheduleForm(schedule));
  const [form, setForm] = useState(pristine);
  const dirty = useFormDirty(pristine, form);
  // Tab yang belum disimpan diberi status kotor: tab menampilkan titik amber
  // dan penutupan tab memunculkan konfirmasi SweetAlert (sama seperti Product).
  useTabDirtyGuard(dirty);

  const set = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  return (
    <CrudDialog
      open={open}
      onClose={onClose}
      size="max-w-xl"
    >
      <form
        onSubmit={(event) => {
          event.preventDefault();
          onSave(form);
        }}
        className="space-y-4 p-6"
      >
        <div className="space-y-3">
          <label>
            <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Judul</span>
            <Input
              required
              value={form.title}
              onChange={(e) => set("title", e.target.value)}
              placeholder="Contoh: Cek stok gudang"
              disabled={saving}
              className="h-9 rounded-[8px] w-full"
            />
          </label>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Tanggal</span>
                <Input
                  required
                  type="date"
                  value={form.date}
                  onChange={(e) => set("date", e.target.value)}
                  disabled={saving}
                  className="h-9 rounded-[8px] w-full"
                />
              </label>
            </div>

            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Tipe</span>
                <SearchableSelect
                  value={form.type}
                  onChange={(next) => set("type", next)}
                  options={TYPE_OPTIONS.map((opt) => ({ value: opt, label: opt }))}
                  clearable={false}
                  disabled={saving}
                  buttonClassName="h-9 rounded-[8px]"
                />
              </label>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Mulai</span>
                <Input
                  type="time"
                  value={form.start_time || ""}
                  onChange={(e) => set("start_time", e.target.value)}
                  disabled={saving || form.is_all_day}
                  className="h-9 rounded-[8px] w-full"
                />
              </label>
            </div>

            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Selesai</span>
                <Input
                  type="time"
                  value={form.end_time || ""}
                  onChange={(e) => set("end_time", e.target.value)}
                  disabled={saving || form.is_all_day}
                  className="h-9 rounded-[8px] w-full"
                />
              </label>
            </div>
          </div>

          <div>
            <label>
              <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Status</span>
              <SearchableSelect
                value={form.status}
                onChange={(next) => {
                  set("status", next);
                  set("is_completed", next === "done");
                }}
                options={STATUS_COLUMNS.map((s) => ({ value: s.key, label: s.label }))}
                clearable={false}
                disabled={saving}
                buttonClassName="h-9 rounded-[8px]"
              />
            </label>
          </div>

          <div>
            <label>
              <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Prioritas</span>
              <SearchableSelect
                value={form.priority}
                onChange={(next) => set("priority", next)}
                options={PRIORITY_OPTIONS}
                clearable={false}
                disabled={saving}
                buttonClassName="h-9 rounded-[8px]"
              />
            </label>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Untuk Pengguna</span>
                <SearchableSelect
                  value={form.assigned_to}
                  onChange={(next) => set("assigned_to", next || "")}
                  options={assignees.map((user) => ({
                    value: user.id,
                    label: user.roles?.length ? `${user.name} · ${user.roles.join(", ")}` : user.name,
                  }))}
                  placeholder="Pilih marketing, kurir, atau pengguna lain"
                  clearable
                  disabled={saving}
                  buttonClassName="h-9 rounded-[8px]"
                />
              </label>
              <p className="text-[10px] font-semibold text-slate-400">Kosongkan jika jadwal hanya untuk Anda sendiri.</p>
            </div>

            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Gambar Jadwal</span>
              </label>
              {form.image_url ? (
                <div className="relative w-full max-w-xs overflow-hidden rounded-[8px] border border-slate-200 bg-slate-50">
                  <img src={resolveMediaUrl(form.image_url)} alt="Gambar jadwal" className="h-32 w-full object-cover" />
                  <button
                    type="button"
                    onClick={() => set("image_url", "")}
                    disabled={saving}
                    className="absolute right-1.5 top-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-white/90 text-red-600 shadow-sm transition hover:bg-red-50"
                    aria-label="Hapus gambar jadwal"
                  >
                    <span className="material-symbols-outlined text-[15px]">close</span>
                  </button>
                </div>
              ) : null}
              <MultiImagePicker
                key={form.image_url || "empty"}
                value={[]}
                onChange={(urls) => set("image_url", urls[urls.length - 1] || "")}
                scope="schedules"
                label="Unggah gambar agenda"
                maxFiles={1}
                maxSizeMb={5}
                disabled={saving}
              />
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Pengulangan</span>
                <SearchableSelect
                  value={form.recurrence}
                  onChange={(next) => set("recurrence", next || "none")}
                  options={RECURRENCE_OPTIONS}
                  clearable={false}
                  disabled={saving}
                  buttonClassName="h-9 rounded-[8px]"
                />
              </label>
            </div>

            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Setiap</span>
                <Input
                  type="number"
                  min="1"
                  max="52"
                  value={form.recurrence_interval}
                  onChange={(e) => set("recurrence_interval", Math.max(1, Number(e.target.value) || 1))}
                  disabled={saving || form.recurrence === "none"}
                  className="h-9 rounded-[8px] w-full"
                />
              </label>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Ulangi Sampai</span>
                <Input
                  type="date"
                  required={form.recurrence !== "none"}
                  value={form.recurrence_until || ""}
                  min={form.date || undefined}
                  onChange={(e) => set("recurrence_until", e.target.value)}
                  disabled={saving || form.recurrence === "none"}
                  className="h-9 rounded-[8px] w-full"
                />
              </label>
            </div>

            <div>
              <label>
                <span className="text-xs font-extrabold uppercase tracking-[0.1em] text-slate-500">Deskripsi</span>
                <textarea
                  value={form.description}
                  onChange={(e) => set("description", e.target.value)}
                  rows={3}
                  placeholder="Detail agenda atau catatan tambahan (opsional)"
                  className="w-full rounded-[8px] border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:opacity-60"
                  disabled={saving}
                />
              </label>
            </div>
          </div>

          <div className="flex items-center gap-3">
            <label className="flex items-center gap-2 text-sm font-bold text-slate-700">
              <input
                type="checkbox"
                checked={form.is_all_day}
                onChange={(e) => set("is_all_day", e.target.checked)}
                className="h-3.5 w-3.5 accent-emerald-600"
                disabled={saving}
              /> Seharian
            </label>
            <label className="flex items-center gap-2 text-sm font-bold text-slate-700">
              <input
                type="checkbox"
                checked={form.is_active}
                onChange={(e) => set("is_active", e.target.checked)}
                className="h-3.5 w-3.5 accent-emerald-600"
                disabled={saving}
              /> Aktif
            </label>
          </div>
        </div>

        <div className="mt-6 flex justify-end gap-3 border-t border-slate-100 pt-6">
          <button
            type="button"
            onClick={onClose}
            disabled={saving}
            className="h-9 rounded-[8px] border border-slate-200 px-4 text-sm font-extrabold text-slate-600 transition hover:bg-slate-50 disabled:opacity-60"
          >
            Batal
          </button>
          <button
            type="submit"
            disabled={saving}
            className="h-9 rounded-[8px] bg-emerald-600 px-4 text-sm font-extrabold text-white transition hover:bg-emerald-700 disabled:opacity-60"
          >
            {saving ? "Menyimpan..." : "Simpan"}
          </button>
        </div>
      </form>
    </CrudDialog>
  );
}

function ScheduleCard({ item, onEdit, onDelete, onMove, compact = false }) {
  const status = normalizeStatus(item);
  return (
    <div
      className={cn(
        "rounded-[8px] border border-slate-200 bg-white p-3 transition hover:border-emerald-200 hover:shadow-sm",
        compact ? "" : "min-h-[80px]"
      )}
      onClick={() => onEdit(item)}
      style={{ cursor: "pointer" }}
    >
      <div className="flex items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="truncate text-sm font-extrabold text-slate-900" title={item.title}>
            {item.title}
          </p>
          <p className="mt-1 flex items-center gap-1 text-xs font-semibold text-slate-500">
            <span className="material-symbols-outlined text-[12px] leading-none text-slate-400">schedule</span>
            {formatDate(item.date)}{item.startTime ? ` · ${item.startTime}${item.endTime ? `-${item.endTime}` : ""}` : item.isAllDay ? " · Seharian" : ""}
          </p>
          {item.assignedToName ? (
            <p className="mt-1 flex items-center gap-1 text-xs font-semibold text-slate-500">
              <span className="material-symbols-outlined text-[12px] leading-none text-slate-400">person</span>
              {item.assignedToName}
            </p>
          ) : null}
        </div>
        <span className="shrink-0 rounded-full bg-slate-50 px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wide text-slate-600 ring-1 ring-inset ring-slate-200">
          {item.type || "Umum"}
        </span>
      </div>
      {item.imageUrl ? (
        <img
          src={resolveMediaUrl(item.imageUrl)}
          alt={item.title || "Gambar jadwal"}
          className="mt-2 h-20 w-full rounded-[6px] border border-slate-100 object-cover"
          loading="lazy"
        />
      ) : null}
      {item.description ? <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-slate-600">{item.description}</p> : null}
      <div className="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2">
        <div className="flex items-center gap-1">
          {STATUS_COLUMNS.filter((s) => s.key !== status).slice(0, 2).map((s) => (
            <button
              key={s.key}
              type="button"
              onClick={() => onMove(item, s.key)}
              className="rounded-[5px] bg-slate-100 px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wide text-slate-600 transition hover:bg-emerald-50 hover:text-emerald-700"
              title={`Pindah ke ${s.label}`}
            >
              {s.label}
            </button>
          ))}
        </div>
        <div className="flex items-center gap-1">
          {/* Edit and delete buttons removed - cards are now fully clickable for detail navigation */}
        </div>
      </div>
    </div>
  );
}

function KanbanView({ rows, onEdit, onDelete, onMove }) {
  const grouped = useMemo(() => {
    const map = { todo: [], in_progress: [], done: [] };
    rows.forEach((item) => {
      const key = normalizeStatus(item);
      (map[key] || map.todo).push(item);
    });
    return map;
  }, [rows]);

  return (
    <div className="grid gap-3 md:grid-cols-3">
      {STATUS_COLUMNS.map((col) => (
        <div
          key={col.key}
          className="flex min-h-[360px] flex-col rounded-[8px] border border-slate-200 bg-slate-50/70"
        >
          <div className="flex items-center justify-between border-b border-slate-200 px-3 py-2">
            <div className="flex items-center gap-1">
              <span
                className={cn(
                  "h-1.5 w-1.5 rounded-full",
                  col.key === "done"
                    ? "bg-emerald-500"
                    : col.key === "in_progress"
                      ? "bg-amber-500"
                      : "bg-slate-400"
                )}
              />
              <h3 className="text-xs font-extrabold uppercase tracking-wide text-slate-500">{col.label}</h3>
            </div>
            <span className="rounded-full bg-white px-1.5 py-0.5 text-[8px] font-extrabold tabular-nums text-slate-600 ring-1 ring-inset ring-slate-200">
              {grouped[col.key]?.length || 0}
            </span>
          </div>
          <div className="flex-1 space-y-1 overflow-auto p-2">
            {(grouped[col.key] || []).length ? grouped[col.key].map((item) => (
              <ScheduleCard
                key={item.id}
                item={item}
                onEdit={onEdit}
                onDelete={onDelete}
                onMove={onMove}
              />
            )) : (
              <div className="rounded-[8px] border border-dashed border-slate-300 bg-white/60 p-3 text-center text-xs font-semibold text-slate-400">Belum ada jadwal.</div>
            )}
          </div>
        </div>
      ))}
    </div>
  );
}

function CalendarView({ rows, onEdit }) {
  const [monthOffset, setMonthOffset] = useState(0);
  const [exporting, setExporting] = useState(false);
  const base = useMemo(() => {
    const d = new Date();
    return new Date(d.getFullYear(), d.getMonth() + monthOffset, 1);
  }, [monthOffset]);

  const year = base.getFullYear();
  const month = base.getMonth();
  const firstDay = new Date(year, month, 1);
  const startWeekday = (firstDay.getDay() + 6) % 7; // Monday-start
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const cells = [];
  for (let i = 0; i < startWeekday; i += 1) cells.push(null);
  for (let d = 1; d <= daysInMonth; d += 1) cells.push(d);

  const byDate = useMemo(() => {
    const map = {};
    rows.forEach((item) => {
      const key = String(item.date || "").slice(0, 10);
      if (!key) return;
      if (!map[key]) map[key] = [];
      map[key].push(item);
    });
    Object.values(map).forEach((list) =>
      list.sort((a, b) => String(a.startTime || "").localeCompare(String(b.startTime || "")))
    );
    return map;
  }, [rows]);

  const monthLabel = base.toLocaleDateString("id-ID", { month: "long", year: "numeric" });
  const weekDays = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"];

  const exportCalendarImage = async () => {
    setExporting(true);
    try {
      await downloadScheduleCalendarImage(`${year}-${String(month + 1).padStart(2, "0")}`);
    } catch (error) {
      toastError("Jadwal", error?.message || "Gagal mengunduh gambar kalender.");
    } finally {
      setExporting(false);
    }
  };

  return (
    <div className="rounded-[8px] border border-slate-200 bg-white">
      <div className="flex items-center justify-between border-b border-slate-200 px-3 py-2">
        <div className="flex items-center gap-1">
          <button
            type="button"
            onClick={() => setMonthOffset((v) => v - 1)}
            className="flex h-8 w-8 items-center justify-center rounded-[6px] border border-slate-200 text-slate-600 transition hover:bg-slate-50"
            aria-label="Bulan sebelumnya"
          >
            <span className="material-symbols-outlined text-[16px]">chevron_left</span>
          </button>
          <button
            type="button"
            onClick={() => setMonthOffset(0)}
            className="h-8 rounded-[6px] border border-slate-200 px-2 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50"
          >
            Hari ini
          </button>
          <button
            type="button"
            onClick={() => setMonthOffset((v) => v + 1)}
            className="flex h-8 w-8 items-center justify-center rounded-[6px] border border-slate-200 text-slate-600 transition hover:bg-slate-50"
            aria-label="Bulan berikutnya"
          >
            <span className="material-symbols-outlined text-[16px]">chevron_right</span>
          </button>
        </div>
        <h3 className="text-xs font-extrabold capitalize text-slate-900">{monthLabel}</h3>
        <button
          type="button"
          onClick={exportCalendarImage}
          disabled={exporting}
          className="inline-flex h-8 items-center justify-center gap-1 rounded-[6px] border border-slate-200 px-2 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
          title="Unduh kalender bulan ini sebagai gambar PNG"
        >
          <span className="material-symbols-outlined text-[15px]">image</span>
          {exporting ? "Menyiapkan..." : "Unduh Gambar"}
        </button>
      </div>
      <div className="grid grid-cols-7 border-b border-slate-200 bg-slate-100">
        {weekDays.map((d) => (
          <div key={d} className="px-1 py-1 text-center text-[9px] font-extrabold uppercase tracking-wide text-slate-500">{d}</div>
        ))}
      </div>
      <div className="grid grid-cols-7">
        {cells.map((day, idx) => {
          if (!day) return <div key={`e-${idx}`} className="min-h-[80px] border-b border-r border-slate-100 bg-slate-50/40" />;
          const key = `${year}-${String(month + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
          const items = byDate[key] || [];
          const isToday = key === todayString();
          return (
            <div
              key={key}
              className="min-h-[80px] border-b border-r border-slate-100 p-1"
              onClick={() => onEdit({ title: "", date: key })}
            >
              <div className="mb-0.5 flex items-center justify-between">
                <span
                  className={cn(
                    "flex h-5 w-5 items-center justify-center rounded-full text-xs font-extrabold",
                    isToday ? "bg-emerald-600 text-white" : "text-slate-700"
                  )}
                >
                  {day}
                </span>
                {items.length ? <span className="text-[8px] font-extrabold tabular-nums text-slate-400">{items.length}</span> : null}
              </div>
              <div className="space-y-0.5">
                {items.slice(0, 3).map((item) => (
                  <button
                    key={item.id}
                    type="button"
                    onClick={(event) => { event.stopPropagation(); onEdit(item); }}
                    className="block w-full truncate rounded-[5px] px-1 py-0.5 text-left text-[8px] font-extrabold text-white transition hover:opacity-90"
                    style={{ backgroundColor: item.color || "#10B981" }}
                    title={`${item.title}${item.startTime ? ` (${item.startTime})` : ""}`}
                  >
                    {item.startTime ? `${item.startTime} ` : ""}{item.title}
                  </button>
                ))}
                {items.length > 3 ? (
                  <div className="px-1 text-[8px] font-extrabold text-slate-500">+{items.length - 3} lainnya</div>
                ) : null}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}

export default function SchedulePage() {
  const { isFocus, toggle: toggleFocus } = useFocusMode();
  const [viewMode, setViewMode] = useViewMode("schedule");
  const [query, setQuery] = useState("");
  const [deleteTarget, setDeleteTarget] = useState(null);
  // Tab per entitas: tambah/edit jadwal mendapat tab sendiri di samping tab
  // daftar (hijau), jadi daftar tidak tertimpa lapisan editor.
  const editor = useEntityEditor({ getEditLabel: (row) => row.title || "Jadwal" });
  const deferredQuery = useDeferredValue(query.trim().toLowerCase());
  const schedulesQuery = useSchedules({ per_page: 200 });
  const createMutation = useCreateSchedule();
  const updateMutation = useUpdateSchedule();
  const deleteMutation = useDeleteSchedule();
  const assigneesQuery = useScheduleAssignees();
  const assignees = assigneesQuery.data || [];
  const allRows = schedulesQuery.data?.rows || [];
  const rows = useMemo(() => {
    if (!deferredQuery) return allRows;
    return allRows.filter((item) => {
      const hay = `${item.title} ${item.description || ""} ${item.type || ""} ${item.date || ""}`.toLowerCase();
      return hay.includes(deferredQuery);
    });
  }, [allRows, deferredQuery]);

  const columns = useMemo(() => (
    [
      { key: "title", label: "Judul" },
      { key: "date", label: "Tanggal" },
      { key: "time", label: "Waktu" },
      { key: "type", label: "Tipe" },
      { key: "status", label: "Status" },
      { key: "assignedToName", label: "Penanggung Jawab" },
      { key: "recurrenceLabel", label: "Pengulangan" },
      { key: "isActive", label: "Aktif" },
      // Sisa kolom database jadwal tampil otomatis (kecuali kolom ID).
      ...buildDatabaseColumns(allRows, {
        omit: [
          "id",
          "user_id",
          "title",
          "date",
          "type",
          "status",
          "is_active",
          "start_time",
          "end_time",
          "assigned_to",
          "assigned_to_name",
          "assignee",
          "image_url",
          "code",
          "recurrence",
          "recurrence_interval",
          "recurrence_until",
          "recurrence_parent_id",
        ],
        labels: {
          description: "Deskripsi",
          priority: "Prioritas",
          color: "Warna",
          is_all_day: "Seharian",
          is_completed: "Selesai",
          capacity: "Kapasitas",
          assignee: "Penanggung Jawab",
          label: "Label",
          position: "Posisi",
          recurrence: "Pengulangan",
          metadata: "Metadata",
          user_name: "Pengguna",
          created_by_name: "Dibuat Oleh",
          updated_by_name: "Diubah Oleh",
          created_at: "Dibuat",
          updated_at: "Diubah",
          deleted_at: "Dihapus",
        },
      }),
    ]
  ), [allRows]);

  const columnVisibility = useColumnVisibility(columns, "admin-schedules");
  const visibleColumns = useMemo(() => {
    const byKey = new Map(columns.map((column) => [column.key, column]));
    const ordered = columnVisibility.visibleKeys.map((key) => byKey.get(key)).filter(Boolean);
    return ordered.length ? ordered : columns.filter((c) => columnVisibility.visibleSet.has(c.key));
  }, [columnVisibility.visibleKeys, columnVisibility.visibleSet, columns]);

  // ── Filter per kolom ────────────────────────────────────────────────────
  const scheduleFilterValue = useCallback((row, key) => {
    const columnKey = String(key);
    if (columnKey.startsWith("raw:")) return row?.raw?.[columnKey.slice(4)];
    if (columnKey === "title") return row.title;
    if (columnKey === "date") return row.date ? formatDate(row.date) : "";
    if (columnKey === "time") return row.isAllDay ? "Seharian" : [row.startTime, row.endTime].filter(Boolean).join(" - ");
    if (columnKey === "type") return row.type;
    if (columnKey === "status") return statusLabel(normalizeStatus(row));
    if (columnKey === "assignedToName") return row.assignedToName || "";
    if (columnKey === "recurrenceLabel") return recurrenceLabel(row);
    if (columnKey === "isActive") return Boolean(row.isActive);
    return resolveTableValue(row, columnKey);
  }, []);

  const filterConfig = useMemo(
    () => buildColumnFilterConfig(columnVisibility.allColumns, allRows, scheduleFilterValue),
    [columnVisibility.allColumns, allRows, scheduleFilterValue]
  );
  const filterTypes = useMemo(() => ({
    ...filterConfig.types,
    title: "text",
    date: "text",
    time: "text",
    type: "select",
    status: "select",
    assignedToName: "select",
    recurrenceLabel: "select",
    isActive: "select",
  }), [filterConfig.types]);
  const filterOptions = useMemo(() => ({
    ...filterConfig.options,
    type: TYPE_OPTIONS.map((value) => ({ value, label: value })),
    status: STATUS_COLUMNS.map((item) => ({ value: item.label, label: item.label })),
    isActive: [{ value: "true", label: "Aktif" }, { value: "false", label: "Nonaktif" }],
  }), [filterConfig.options]);
  const filterState = useColumnFilterState({ rows, getValue: scheduleFilterValue, filterTypes });
  const filteredRows = filterState.rows;
  const selection = useTableSelection(filteredRows);
  const hScroll = useHorizontalScroll();

  const saving = createMutation.isPending || updateMutation.isPending;

  const openCreate = () => editor.create();
  const openEdit = (schedule) => editor.edit(schedule);
  const closeEditor = () => editor.close();

  const handleSave = async (form) => {
    const payload = {
      title: String(form.title || "").trim(),
      description: form.description || null,
      type: form.type || "Umum",
      priority: form.priority || "normal",
      date: form.date,
      start_time: form.is_all_day ? null : (form.start_time || null),
      end_time: form.is_all_day ? null : (form.end_time || null),
      is_all_day: Boolean(form.is_all_day),
      is_active: Boolean(form.is_active),
      status: form.status || "todo",
      is_completed: form.status === "done" || Boolean(form.is_completed),
      assignee: form.assignee || null,
      assigned_to: form.assigned_to || null,
      image_url: form.image_url || null,
      recurrence: form.recurrence || "none",
      recurrence_interval: form.recurrence === "none" ? 1 : Math.max(1, Number(form.recurrence_interval) || 1),
      recurrence_until: form.recurrence === "none" ? null : (form.recurrence_until || null),
      color: form.color || "#10B981",
    };
    try {
      if (editor.entity?.id) {
        await updateMutation.mutateAsync({ id: editor.entity.id, values: payload });
      } else {
        await createMutation.mutateAsync(payload);
      }
      editor.completeSave();
      schedulesQuery.refetch();
    } catch {
      // handled by mutation hooks
    }
  };

  const handleMoveStatus = async (item, status) => {
    try {
      await updateMutation.mutateAsync({
        id: item.id,
        values: { status, is_completed: status === "done" },
      });
      schedulesQuery.refetch();
    } catch {
      // handled by mutation hook
    }
  };

  const remove = async () => {
    if (!deleteTarget) return;
    try {
      await deleteMutation.mutateAsync(deleteTarget.id);
      setDeleteTarget(null);
      if (editor.entity && String(editor.entity.id) === String(deleteTarget.id)) editor.close({ force: true });
      schedulesQuery.refetch();
    } catch {
      // handled by mutation hook
    }
  };

  const totalCount = schedulesQuery.data?.meta?.total ?? rows.length;

return (
  <>
    {!editor.open ? (
    <ModuleFrame
      title="Jadwal"
      subtitle="Kelola jadwal, agenda, dan tugas."
      query={query}
      onQueryChange={setQuery}
      liveSearch
      onRefresh={() => schedulesQuery.refetch()}
      refreshing={schedulesQuery.isFetching}
      selectionEnabled={selection.enabled}
      selectedCount={selection.selectedCount}
      onToggleSelection={selection.toggleEnabled}
      bulkActions={[]}
      totalCount={totalCount}
      totalLabel="Total Jadwal"
      totalTitle="Total jadwal di database"
      onCreate={() => openEdit({ title: "", date: todayString() })}
      createLabel="Tambah Jadwal"
      columns={columnVisibility.allColumns}
      visibleColumns={columnVisibility.visibleKeys}
      onToggleColumn={columnVisibility.toggleColumn}
      onShowAllColumns={columnVisibility.showAll}
      onResetColumns={columnVisibility.reset}
      onApplyDefaultColumns={columnVisibility.applyAsDefault}
      onMoveColumn={columnVisibility.moveColumn}
      viewMode={viewMode}
      onChangeViewMode={setViewMode}
      viewModeOptions={VIEW_MODE_OPTIONS}
    >
      <div>
          <AsyncState
            loading={schedulesQuery.isLoading}
            error={schedulesQuery.error ? getScheduleError(schedulesQuery.error, "Gagal memuat jadwal.") : ""}
            empty={!schedulesQuery.isLoading && !schedulesQuery.error && !rows.length}
            emptyText="Jadwal belum tersedia."
          />
          {!schedulesQuery.isLoading && !schedulesQuery.error ? (
            <>
              {viewMode === "kanban" ? (
                <KanbanView rows={filteredRows} onEdit={openEdit} onDelete={setDeleteTarget} onMove={handleMoveStatus} />
              ) : null}
              {viewMode === "list" ? (
                <div>
                  <TopScrollbar {...hScroll} visible={hScroll.hasOverflow} width={hScroll.metrics.scrollWidth} />
                  <div ref={hScroll.scrollRef} onScroll={hScroll.handleTableScroll} className="w-full min-w-0 max-w-full overflow-x-auto overscroll-x-contain [overflow-y:clip] bg-white ring-1 ring-slate-200">
                    <table className="w-full min-w-[600px] border-collapse text-left text-sm">
                      <thead className="sticky top-0 z-10 bg-slate-100">
                        <tr className="bg-slate-100">
                          {visibleColumns.map((column) => (
                            <ColumnFilterHeader
                              key={column.key}
                              column={column}
                              filterType={filterTypes[column.key] || "text"}
                              filterValue={filterState.columnFilters[column.key]}
                              options={filterOptions[column.key] || []}
                              onFilterChange={(value) => filterState.changeFilter(column.key, value)}
                              onClearAllFilters={filterState.resetFilters}
                              onResetSort={filterState.resetSort}
                              className="bg-slate-100 px-3 py-2 text-xs font-extrabold text-slate-600 shadow-[inset_0_-1px_0_0_#e2e8f0]"
                            />
                          ))}
                          <th className="w-16 bg-slate-100 px-3 py-2 text-xs font-extrabold text-slate-600 shadow-[inset_0_-1px_0_0_#e2e8f0]">Aksi</th>
                        </tr>
                      </thead>
                      <tbody>
                        {filteredRows.map((item) => {
                          const st = normalizeStatus(item);
                          return (
                            <tr key={item.id} className="border-b border-slate-100 hover:bg-slate-50" onClick={() => editor.edit(item)}>
                              {visibleColumns.map((column) => {
                                if (column.key === "title") return <td key={column.key} className="px-3 py-3 font-extrabold text-slate-900">{item.title || "-"}</td>;
                                if (column.key === "date") return <td key={column.key} className="px-3 py-3 text-slate-600">{formatDate(item.date)}</td>;
                                if (column.key === "time") return <td key={column.key} className="px-3 py-3 text-slate-600">{item.isAllDay ? "Seharian" : [item.startTime, item.endTime].filter(Boolean).join(" - ") || "-"}</td>;
                                if (column.key === "type") return <td key={column.key} className="px-3 py-3 text-slate-600">{item.type || "-"}</td>;
                                if (column.key === "status") return (
                                  <td key={column.key} className="px-3 py-3">
                                    <span className={cn("inline-flex items-center rounded-full px-1.5 py-0.5 text-[8px] font-extrabold uppercase tracking-wide ring-1 ring-inset", st === "done" ? "bg-emerald-50 text-emerald-700 ring-emerald-200" : st === "in_progress" ? "bg-amber-50 text-amber-700 ring-amber-200" : "bg-slate-100 text-slate-700 ring-slate-200")}>
                                      {statusLabel(st)}
                                    </span>
                                  </td>
                                );
                                if (column.key === "assignedToName") return <td key={column.key} className="px-3 py-3 text-slate-600">{item.assignedToName || "-"}</td>;
                                if (column.key === "recurrenceLabel") return <td key={column.key} className="px-3 py-3 text-slate-600">{recurrenceLabel(item)}</td>;
                                if (column.key === "isActive") return (
                                  <td key={column.key} className="px-3 py-3">
                                    <span className={cn("inline-flex items-center rounded-full px-1.5 py-0.5 text-[8px] font-extrabold uppercase tracking-wide ring-1 ring-inset", item.isActive ? "bg-emerald-50 text-emerald-700 ring-emerald-200" : "bg-slate-100 text-slate-600 ring-slate-200")}>
                                      {item.isActive ? "Aktif" : "Nonaktif"}
                                    </span>
                                  </td>
                                );
                                return <td key={column.key} className="px-3 py-3 text-slate-600">{formatTableValue(resolveTableValue(item, column.key))}</td>;
                              })}
                              <td className="px-3 py-3">
                                <div className="flex items-center gap-1">
                                  {/* Aksi sudah dihapus - baris klikable untuk detail */}
                                </div>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                </div>
              ) : null}
              {viewMode === "kalender" ? (
                <CalendarView rows={filteredRows} onEdit={openEdit} onDelete={setDeleteTarget} />
              ) : null}
            </>
          ) : null}
          {!schedulesQuery.isLoading && !schedulesQuery.error && !rows.length ? (
            <>
              {viewMode === "kanban" ? <KanbanView rows={[]} onEdit={openEdit} onDelete={setDeleteTarget} onMove={handleMoveStatus} /> : null}
              {viewMode === "list" ? null : null}
              {viewMode === "kalender" ? <CalendarView rows={[]} onEdit={openEdit} onDelete={setDeleteTarget} /> : null}
            </>
          ) : null}
        </div>
    </ModuleFrame>
    ) : null}

      {/* Form editor tanpa header - langsung muncul form */}
      {editor.open && (
        <ScheduleEditor
          open={editor.open}
          key={editor.activeTab?.id || "new"}
          schedule={editor.entity}
          assignees={assignees}
          onClose={closeEditor}
          onSave={handleSave}
          saving={saving}
        />
      )}

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Hapus Jadwal"
        message={`Jadwal "${deleteTarget?.title || ""}" akan dihapus.`}
        pending={deleteMutation.isPending}
        onClose={() => setDeleteTarget(null)}
        onConfirm={remove}
      />
    </>
  );
}