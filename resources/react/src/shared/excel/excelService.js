import { apiClient, getApiMessage } from "@/core/utils/apiClient";

const MIME_XLSX = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet";

function filenameFromHeaders(headers, fallback) {
  const disposition = headers?.["content-disposition"] || "";
  const encoded = disposition.match(/filename\*=UTF-8''([^;]+)/i)?.[1];
  const plain = disposition.match(/filename="?([^";]+)"?/i)?.[1];
  return decodeURIComponent(encoded || plain || fallback);
}

async function normalizeBlobError(error, fallback) {
  const blob = error?.response?.data;

  if (blob instanceof Blob) {
    try {
      const text = await blob.text();
      const payload = JSON.parse(text || "{}");
      const message = payload?.message || payload?.error || fallback;
      const normalized = new Error(message);
      normalized.cause = error;
      return normalized;
    } catch {
      return new Error(fallback);
    }
  }

  return error;
}

async function requestBlob(request, fallback) {
  try {
    return await request();
  } catch (error) {
    throw await normalizeBlobError(error, fallback);
  }
}

async function assertSpreadsheetResponse(response, fallback) {
  const contentType = String(response?.headers?.["content-type"] || "").toLowerCase();
  const blob = response?.data;

  if (contentType.includes("application/json") && blob instanceof Blob) {
    const text = await blob.text();
    const payload = JSON.parse(text || "{}");
    throw new Error(payload?.message || payload?.error || fallback);
  }

  if (!(blob instanceof Blob) || blob.size === 0) {
    throw new Error(fallback);
  }

  return response;
}

export function downloadBlob(blob, filename) {
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = filename;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export async function downloadExcelTemplate(module) {
  const response = await requestBlob(
    () => apiClient.get(`/api/v1/excel/${module}/template`, {
      responseType: "blob",
      params: { download: Date.now() },
      headers: {
        Accept: MIME_XLSX,
        "Cache-Control": "no-cache",
      },
    }),
    "Template Excel gagal dibuat oleh backend.",
  );
  await assertSpreadsheetResponse(response, "Template Excel kosong atau gagal dibuat oleh backend.");
  const filename = filenameFromHeaders(response.headers, `${module}-template.xlsx`);
  downloadBlob(new Blob([response.data], { type: MIME_XLSX }), filename);
  return filename;
}

export async function downloadExcelExample(module, caseName) {
  const response = await requestBlob(
    () => apiClient.get(`/api/v1/excel/${module}/examples/${caseName}`, {
      responseType: "blob",
      params: { download: Date.now() },
      headers: {
        Accept: MIME_XLSX,
        "Cache-Control": "no-cache",
      },
    }),
    "File contoh import gagal dibuat oleh backend.",
  );
  await assertSpreadsheetResponse(response, "File contoh import kosong atau gagal dibuat oleh backend.");
  const filename = filenameFromHeaders(response.headers, `${module}-contoh-${caseName}.xlsx`);
  downloadBlob(new Blob([response.data], { type: MIME_XLSX }), filename);
  return filename;
}

export async function exportExcel(module, ids = [], filters = {}) {
  const response = await requestBlob(
    () => apiClient.post(
      `/api/v1/excel/${module}/export`,
      { ids, filters },
      {
        responseType: "blob",
        headers: { Accept: MIME_XLSX },
      },
    ),
    "File export Excel gagal dibuat oleh backend.",
  );
  await assertSpreadsheetResponse(response, "File export Excel kosong atau gagal dibuat oleh backend.");
  const filename = filenameFromHeaders(response.headers, `${module}-export.xlsx`);
  downloadBlob(new Blob([response.data], { type: MIME_XLSX }), filename);
  return { filename, count: ids.length };
}

export async function previewExcelImport(module, file, options = {}) {
  const formData = new FormData();
  formData.append("file", file);
  formData.append("import_mode", options.importMode || "upsert");
  const response = await apiClient.post(`/api/v1/excel/${module}/import/preview`, formData);
  return response.data?.data || { total_rows: 0, requires_confirmation: false, can_continue: true, preview: [] };
}

export async function importExcel(module, file, onUploadProgress, options = {}) {
  const formData = new FormData();
  formData.append("file", file);
  formData.append("import_mode", options.importMode || "upsert");
  formData.append("create_missing_relations", options.createMissingRelations ? "1" : "0");

  let response;
  try {
    response = await apiClient.post(`/api/v1/excel/${module}/import`, formData, { onUploadProgress });
  } catch (error) {
    throw await normalizeBlobError(error, "Proses import Excel gagal.");
  }

  const payload = response.data || {};
  const data = payload.data || {};

  const successCount = Number(data.success_count || 0);
  const errorCount = Number(data.error_count || 0);
  const skippedCount = Number(data.skipped_count || 0);
  const totalRows = Number(data.total_rows || successCount + errorCount + skippedCount);

  return {
    totalRows,
    successCount,
    errorCount,
    skippedCount,
    message: payload.message || "Import selesai.",
    errors: Array.isArray(data.errors) ? data.errors : [],
    warnings: Array.isArray(data.warnings) ? data.warnings : [],
    errorFile: data.error_file || null,
  };
}

/**
 * Unduh file error import lewat tautan bertoken dari backend. Permintaan
 * memakai apiClient supaya ikut membawa token autentikasi.
 */
export async function downloadImportErrorFile(url, fallbackFilename = "import-errors.xlsx") {
  const response = await requestBlob(
    () => apiClient.get(url, { responseType: "blob", headers: { Accept: MIME_XLSX } }),
    "File error import gagal diunduh.",
  );
  await assertSpreadsheetResponse(response, "File error import kosong atau sudah kedaluwarsa.");
  const filename = filenameFromHeaders(response.headers, fallbackFilename);
  downloadBlob(new Blob([response.data], { type: MIME_XLSX }), filename);
  return filename;
}

export function getExcelError(error) {
  return getApiMessage(error, error?.message || "Proses Excel gagal.");
}