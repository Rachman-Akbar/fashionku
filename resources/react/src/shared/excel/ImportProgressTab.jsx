import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { downloadImportErrorFile, getExcelError, importExcel, previewExcelImport } from "@/shared/excel/excelService";

// Cache hasil import per runId (level modul). Jika komponen di-remount (mis.
// berpindah menu lalu kembali, atau StrictMode), hasil dipulihkan dari sini
// alih-alih menjalankan ulang proses import.
const importRunCache = new Map();

const STATUS_META = {
  preparing: { label: "Menyiapkan", tone: "text-slate-600 bg-slate-100" },
  uploading: { label: "Mengunggah", tone: "text-sky-700 bg-sky-50" },
  processing: { label: "Memproses", tone: "text-sky-700 bg-sky-50" },
  waiting_confirmation: { label: "Menunggu konfirmasi", tone: "text-amber-700 bg-amber-50" },
  completed: { label: "Selesai", tone: "text-emerald-700 bg-emerald-50" },
  error: { label: "Gagal", tone: "text-rose-700 bg-rose-50" },
  cancelled: { label: "Dibatalkan", tone: "text-slate-600 bg-slate-100" },
};

const EMPTY_STATS = { total: 0, success: 0, failed: 0, skipped: 0 };

function Stat({ label, value, tone = "text-slate-900", hint }) {
  return (
    <div className="rounded-[10px] border border-slate-200 px-3 py-2.5">
      <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400">{label}</p>
      <p className={`mt-1 text-xl font-black leading-none ${tone}`}>{value}</p>
      {hint ? <p className="mt-1 text-[11px] font-semibold text-slate-400">{hint}</p> : null}
    </div>
  );
}

export function ImportProgressTab({
  module,
  label,
  file,
  importMode,
  createMissingRelations,
  onComplete,
  onError,
  onCancel,
  onClose,
  runId,
}) {
  const [progress, setProgress] = useState(0);
  const [status, setStatus] = useState("preparing");
  const [result, setResult] = useState(null);
  const [error, setError] = useState(null);
  const [stats, setStats] = useState(EMPTY_STATS);
  const [logs, setLogs] = useState([]);
  const [showLogs, setShowLogs] = useState(false);
  const [downloading, setDownloading] = useState(false);
  const startedRef = useRef(false);

  const addLog = useCallback((message, type = "info") => {
    setLogs((current) => [...current, { id: current.length + 1, message, type, time: new Date().toLocaleTimeString("id-ID") }]);
  }, []);

  const failureRows = useMemo(() => (Array.isArray(result?.errors) ? result.errors : []).filter((row) => row?.message), [result]);
  const errorFile = result?.errorFile || null;
  const finished = ["completed", "error", "cancelled"].includes(status);
  const running = !finished && status !== "waiting_confirmation";

  const executeImport = useCallback(async () => {
    if (!file) return;

    setStatus("uploading");
    setProgress(8);
    setStats(EMPTY_STATS);
    setLogs([]);
    setResult(null);
    setError(null);
    addLog("Mulai membaca file Excel.");

    try {
      const preview = await previewExcelImport(module, file, { importMode });
      addLog(`Preview terbaca: ${preview.total_rows || 0} baris.`);
      setProgress(25);

      const blocking = preview.blocking_relations || [];
      const missing = preview.missing_relations || [];

      if (blocking.length) {
        const details = blocking.slice(0, 5).map((item) => `${item.type}: ${item.name}`).join(", ");
        throw new Error(`Relasi wajib dibuat manual: ${details}${blocking.length > 5 ? ` dan ${blocking.length - 5} lainnya` : ""}`);
      }

      if (preview.requires_confirmation && missing.length && !createMissingRelations) {
        setStatus("waiting_confirmation");
        addLog(`Relasi belum tersedia: ${missing.slice(0, 6).map((item) => `${item.type}: ${item.name}`).join(", ")}`, "warning");
        const confirmEvent = runId ? `import-confirm:${runId}` : "import-confirm";
        const cancelEvent = runId ? `import-cancel:${runId}` : "import-cancel";
        const confirmed = await new Promise((resolve) => {
          const handleConfirm = () => {
            window.removeEventListener(confirmEvent, handleConfirm);
            window.removeEventListener(cancelEvent, handleCancel);
            resolve(true);
          };
          const handleCancel = () => {
            window.removeEventListener(confirmEvent, handleConfirm);
            window.removeEventListener(cancelEvent, handleCancel);
            resolve(false);
          };
          window.addEventListener(confirmEvent, handleConfirm);
          window.addEventListener(cancelEvent, handleCancel);
        });

        if (!confirmed) {
          setStatus("cancelled");
          addLog("Import dibatalkan sebelum dijalankan.", "warning");
          onCancel?.();
          return;
        }

        addLog("Relasi baru akan dibuat otomatis.");
      }

      setStatus("processing");
      setProgress(45);
      addLog("Menyimpan baris demi baris...");

      const imported = await importExcel(
        module,
        file,
        (event) => {
          if (event.total) {
            setProgress(45 + Math.round((event.loaded / event.total) * 20));
          }
        },
        { createMissingRelations: true, importMode },
      );

      const nextStats = {
        total: imported.totalRows || imported.successCount + imported.errorCount + imported.skippedCount,
        success: imported.successCount,
        failed: imported.errorCount,
        skipped: imported.skippedCount,
      };

      setStats(nextStats);
      setProgress(100);
      setResult(imported);
      setStatus("completed");

      addLog(`Selesai: ${nextStats.success} berhasil, ${nextStats.failed} gagal${nextStats.skipped ? `, ${nextStats.skipped} dilewati` : ""}.`, nextStats.failed ? "warning" : "success");

      (Array.isArray(imported.warnings) ? imported.warnings : []).slice(0, 10).forEach((warning) => {
        if (warning?.message) addLog(warning.message, "warning");
      });

      if (runId) {
        importRunCache.set(runId, { status: "completed", progress: 100, stats: nextStats, result: imported, logs: [], error: null });
      }

      onComplete?.(imported);
    } catch (err) {
      const message = getExcelError(err);
      setError(message);
      setStatus("error");
      setProgress(0);
      addLog(`Gagal: ${message}`, "error");
      if (runId) {
        importRunCache.set(runId, { status: "error", progress: 0, stats: EMPTY_STATS, result: null, logs: [], error: message });
      }
      onError?.(message);
    }
  }, [addLog, createMissingRelations, file, importMode, module, onCancel, onComplete, onError, runId]);

  useEffect(() => {
    if (!file) return undefined;
    // Tunda 1 tick: React StrictMode menjalankan mount -> cleanup -> mount lagi.
    // Timer instance pertama dibatalkan sebelum berjalan sehingga import hanya
    // dieksekusi sekali.
    const timer = setTimeout(() => {
      if (startedRef.current) return;
      startedRef.current = true;

      const cached = runId ? importRunCache.get(runId) : null;

      if (cached) {
        setStatus(cached.status);
        setProgress(cached.progress ?? 100);
        setStats(cached.stats || EMPTY_STATS);
        setResult(cached.result || null);
        setError(cached.error || null);
        return;
      }

      executeImport();
    }, 0);

    return () => clearTimeout(timer);
  }, [executeImport, file, runId]);

  const handleRetry = () => {
    startedRef.current = true;
    executeImport();
  };

  const handleDownloadErrors = async () => {
    if (!errorFile?.download_url || downloading) return;

    setDownloading(true);
    try {
      await downloadImportErrorFile(errorFile.download_url, errorFile.filename);
    } catch (err) {
      addLog(getExcelError(err), "error");
    } finally {
      setDownloading(false);
    }
  };

  const statusMeta = STATUS_META[status] || STATUS_META.preparing;
  const successRate = stats.total > 0 ? Math.round((stats.success / stats.total) * 100) : 0;

  return (
    <div className="flex h-full flex-col border border-slate-200 bg-white">
      <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-[10px] font-extrabold uppercase tracking-[0.16em] text-slate-400">Import Excel · {label}</span>
            <span className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold ${statusMeta.tone}`}>{statusMeta.label}</span>
          </div>
          <p className="mt-1 truncate text-sm font-bold text-slate-800">{file?.name || "Menunggu file..."}</p>
        </div>
        <button
          type="button"
          onClick={onClose}
          disabled={running}
          className="inline-flex h-9 items-center gap-1.5 rounded-[8px] border border-slate-200 px-3 text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
        >
          <span className="material-symbols-outlined text-[17px]">close</span>
          {running ? "Proses berjalan" : "Tutup"}
        </button>
      </header>

      <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
        <div>
          <div className="flex items-center justify-between text-xs font-bold text-slate-500">
            <span>{running ? "Memproses data..." : finished ? "Proses selesai" : "Menunggu konfirmasi"}</span>
            <span>{progress}%</span>
          </div>
          <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
            <div
              className={`h-full rounded-full transition-all duration-300 ${status === "error" ? "bg-rose-500" : status === "cancelled" ? "bg-slate-400" : "bg-emerald-500"}`}
              style={{ width: `${Math.max(progress, status === "error" ? 100 : 0)}%` }}
            />
          </div>
        </div>

        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
          <Stat label="Total baris" value={stats.total} />
          <Stat label="Berhasil" value={stats.success} tone="text-emerald-600" />
          <Stat label="Gagal" value={stats.failed} tone={stats.failed > 0 ? "text-rose-600" : "text-slate-400"} />
          <Stat label="Dilewati" value={stats.skipped} tone="text-slate-500" hint={stats.total ? `${successRate}% berhasil` : undefined} />
        </div>

        {status === "completed" ? (
          <div className={`flex flex-wrap items-center justify-between gap-3 rounded-[10px] border px-3.5 py-3 ${stats.failed > 0 ? "border-amber-200 bg-amber-50" : "border-emerald-200 bg-emerald-50"}`}>
            <p className={`text-xs font-bold ${stats.failed > 0 ? "text-amber-800" : "text-emerald-800"}`}>
              {stats.success} data berhasil diimport
              {stats.failed > 0 ? ` · ${stats.failed} data gagal (lihat daftar di bawah)` : " · tidak ada data gagal"}
              {stats.skipped > 0 ? ` · ${stats.skipped} dilewati` : ""}
            </p>
            {errorFile ? (
              <button
                type="button"
                onClick={handleDownloadErrors}
                disabled={downloading}
                className="inline-flex h-8 items-center gap-1.5 rounded-[8px] bg-white px-3 text-xs font-bold text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50 disabled:opacity-60"
              >
                <span className="material-symbols-outlined text-[16px]">download</span>
                {downloading ? "Mengunduh..." : "Unduh file error"}
              </button>
            ) : null}
          </div>
        ) : null}

        {status === "error" ? (
          <div className="rounded-[10px] border border-rose-200 bg-rose-50 px-3.5 py-3">
            <p className="text-xs font-extrabold text-rose-800">Import gagal dijalankan</p>
            <p className="mt-1 text-xs font-semibold text-rose-700">{error}</p>
            <button
              type="button"
              onClick={handleRetry}
              className="mt-2.5 inline-flex h-8 items-center gap-1.5 rounded-[8px] bg-rose-600 px-3 text-xs font-bold text-white hover:bg-rose-700"
            >
              <span className="material-symbols-outlined text-[16px]">refresh</span>
              Coba lagi
            </button>
          </div>
        ) : null}

        {status === "cancelled" ? (
          <div className="rounded-[10px] border border-slate-200 bg-slate-50 px-3.5 py-3 text-xs font-semibold text-slate-600">
            Import dibatalkan, tidak ada data yang disimpan.
          </div>
        ) : null}

        {status === "waiting_confirmation" ? (
          <div className="rounded-[10px] border border-amber-200 bg-amber-50 px-3.5 py-3">
            <p className="text-xs font-extrabold text-amber-800">Beberapa relasi belum tersedia</p>
            <p className="mt-1 text-xs font-semibold text-amber-700">Lanjutkan untuk membuat relasi tersebut otomatis, atau batalkan import.</p>
            <div className="mt-2.5 flex gap-2">
              <button
                type="button"
                onClick={() => window.dispatchEvent(new Event(runId ? `import-confirm:${runId}` : "import-confirm"))}
                className="inline-flex h-8 items-center gap-1.5 rounded-[8px] bg-amber-600 px-3 text-xs font-bold text-white hover:bg-amber-700"
              >
                <span className="material-symbols-outlined text-[16px]">check</span>
                Lanjutkan
              </button>
              <button
                type="button"
                onClick={() => window.dispatchEvent(new Event(runId ? `import-cancel:${runId}` : "import-cancel"))}
                className="inline-flex h-8 items-center gap-1.5 rounded-[8px] bg-white px-3 text-xs font-bold text-slate-600 ring-1 ring-inset ring-slate-300 hover:bg-slate-100"
              >
                Batalkan
              </button>
            </div>
          </div>
        ) : null}

        {failureRows.length ? (
          <div className="overflow-hidden rounded-[10px] border border-slate-200">
            <div className="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-3.5 py-2">
              <p className="text-[11px] font-extrabold uppercase tracking-[0.12em] text-slate-500">Data gagal ({failureRows.length})</p>
              {errorFile && status !== "completed" ? (
                <button type="button" onClick={handleDownloadErrors} disabled={downloading} className="text-[11px] font-bold text-slate-600 hover:underline">
                  Unduh file error
                </button>
              ) : null}
            </div>
            <div className="max-h-56 overflow-y-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-white text-[10px] font-extrabold uppercase tracking-wide text-slate-400">
                  <tr>
                    <th className="w-16 px-3 py-1.5">Baris</th>
                    <th className="px-3 py-1.5">Keterangan</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {failureRows.map((row, index) => (
                    <tr key={`${row.row ?? "x"}-${index}`}>
                      <td className="px-3 py-1.5 font-mono text-[11px] font-bold text-rose-600">{row.row ?? "-"}</td>
                      <td className="px-3 py-1.5 font-semibold text-slate-600">{row.message}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        ) : null}

        <div className="rounded-[10px] border border-slate-200">
          <button
            type="button"
            onClick={() => setShowLogs((current) => !current)}
            className="flex w-full items-center justify-between px-3.5 py-2 text-left text-[11px] font-extrabold uppercase tracking-[0.12em] text-slate-500 hover:bg-slate-50"
          >
            Riwayat proses ({logs.length})
            <span className="material-symbols-outlined text-[17px] text-slate-400">{showLogs ? "expand_less" : "expand_more"}</span>
          </button>
          {showLogs ? (
            <ul className="max-h-48 space-y-1 overflow-y-auto border-t border-slate-100 px-3.5 py-2 text-[11px] font-semibold text-slate-600">
              {logs.length === 0 ? <li className="py-2 text-slate-400">Belum ada aktivitas.</li> : null}
              {logs.map((log) => (
                <li key={log.id} className={`flex gap-2 ${log.type === "error" ? "text-rose-600" : log.type === "warning" ? "text-amber-600" : log.type === "success" ? "text-emerald-600" : "text-slate-600"}`}>
                  <span className="shrink-0 font-mono text-slate-400">{log.time}</span>
                  <span>{log.message}</span>
                </li>
              ))}
            </ul>
          ) : null}
        </div>
      </div>
    </div>
  );
}
