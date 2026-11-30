import { memo, useEffect, useMemo, useRef, useState } from "react";
import { cn } from "@/shared/utils/utils";
import { getMediaUploadError, uploadMarketplaceImage } from "@/shared/services/mediaUploadService";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";

export const ImageFilePicker = memo(function ImageFilePicker({
  value = "",
  onChange,
  scope = "general",
  label = "Pilih gambar",
  accept = "image/png,image/jpeg,image/webp",
  maxSizeMb = 5,
  aspectClassName = "aspect-[3/1]",
  disabled = false,
  variant = "default",
}) {
  const inputRef = useRef(null);
  const localPreviewRef = useRef("");
  const uploadedValueRef = useRef("");
  const [localPreview, setLocalPreview] = useState("");
  const [uploading, setUploading] = useState(false);
  const [error, setError] = useState("");
  const remotePreview = useMemo(() => resolveMediaUrl(value), [value]);
  const previewUrl = localPreview || remotePreview;

  const clearLocalPreview = () => {
    if (localPreviewRef.current) {
      URL.revokeObjectURL(localPreviewRef.current);
      localPreviewRef.current = "";
    }

    setLocalPreview("");
  };

  useEffect(() => () => {
    if (localPreviewRef.current) {
      URL.revokeObjectURL(localPreviewRef.current);
    }
  }, []);

  useEffect(() => {
    if (!localPreviewRef.current) return;
    if (value && value === uploadedValueRef.current) return;
    clearLocalPreview();
  }, [value]);

  const selectFile = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;

    if (file.size > maxSizeMb * 1024 * 1024) {
      setError(`Ukuran gambar maksimal ${maxSizeMb} MB.`);
      return;
    }

    clearLocalPreview();
    const objectUrl = URL.createObjectURL(file);
    localPreviewRef.current = objectUrl;
    setLocalPreview(objectUrl);
    setUploading(true);
    setError("");

    try {
      const uploaded = await uploadMarketplaceImage(file, scope);
      uploadedValueRef.current = uploaded.url;
      onChange?.(uploaded.url, uploaded);
    } catch (uploadError) {
      uploadedValueRef.current = "";
      clearLocalPreview();
      setError(getMediaUploadError(uploadError));
    } finally {
      setUploading(false);
    }
  };

  const removeImage = () => {
    uploadedValueRef.current = "";
    clearLocalPreview();
    onChange?.("", null);
  };

  // Varian avatar: pratinjau bulat kecil + tombol unggah/hapus inline, supaya
  // foto profil tidak memakan satu blok besar di dalam form.
  if (variant === "avatar") {
    return (
      <div className="flex items-center gap-2">
        <input ref={inputRef} type="file" accept={accept} onChange={selectFile} className="hidden" />
        <span className="relative flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-slate-100 ring-1 ring-slate-200">
          {previewUrl ? (
            <img
              src={previewUrl}
              alt="Preview"
              className="h-full w-full object-cover"
              onError={() => {
                if (!localPreview) {
                  setError("Preview gambar tidak dapat dimuat. Pastikan storage Laravel sudah terhubung.");
                }
              }}
            />
          ) : (
            <span className="material-symbols-outlined text-[22px] text-slate-400">person</span>
          )}
        </span>
        <div className="flex min-w-0 flex-col gap-1">
          <div className="flex items-center gap-1">
            <button
              type="button"
              disabled={disabled || uploading}
              onClick={() => inputRef.current?.click()}
              className="flex h-7 items-center gap-1 rounded-md border border-slate-200 bg-white px-2 text-[11px] font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
            >
              <span className="material-symbols-outlined text-[14px]">upload</span>
              {uploading ? "Mengunggah..." : label}
            </button>
            {previewUrl ? (
              <button
                type="button"
                onClick={removeImage}
                disabled={disabled || uploading}
                aria-label="Hapus gambar"
                className="flex h-7 w-7 items-center justify-center rounded-md border border-slate-200 bg-white text-red-600 hover:bg-red-50 disabled:opacity-60"
              >
                <span className="material-symbols-outlined text-[14px]">delete</span>
              </button>
            ) : null}
          </div>
          <p className="text-[10px] leading-tight text-slate-400">JPG, PNG, WEBP · maks {maxSizeMb} MB</p>
        </div>
        {error ? <p className="text-[10px] font-semibold text-red-600">{error}</p> : null}
      </div>
    );
  }

  return (
    <div className="space-y-2">
      <input ref={inputRef} type="file" accept={accept} onChange={selectFile} className="hidden" />
      <button
        type="button"
        disabled={disabled || uploading}
        onClick={() => inputRef.current?.click()}
        className="flex h-10 items-center gap-[5px] border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
      >
        <span className="material-symbols-outlined text-[18px]">upload</span>
        {label}
      </button>
      <div className={cn("relative overflow-hidden bg-slate-100", aspectClassName)}>
        {previewUrl ? (
          <img
            src={previewUrl}
            alt="Preview"
            className="h-full w-full object-cover"
            onError={() => {
              if (!localPreview) {
                setError("Preview gambar tidak dapat dimuat. Pastikan storage Laravel sudah terhubung.");
              }
            }}
          />
        ) : (
          <div className="flex h-full items-center justify-center text-slate-400"><span className="material-symbols-outlined text-4xl">image</span></div>
        )}
        {previewUrl ? (
          <button type="button" onClick={removeImage} className="absolute right-2 top-2 flex h-8 w-8 items-center justify-center bg-white/90 text-red-600" aria-label="Hapus gambar">
            <span className="material-symbols-outlined text-[18px]">delete</span>
          </button>
        ) : null}
      </div>
      {error ? <p className="text-xs font-semibold text-red-600">{error}</p> : null}
    </div>
  );
});
