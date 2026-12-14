import {
  forwardRef,
  useCallback,
  useImperativeHandle,
  useRef,
  useState,
} from "react";
import { CloudflareTurnstile } from "./CloudflareTurnstile";
import type {
  CloudflareTurnstileHandle,
  TurnstileStatus,
} from "./CloudflareTurnstile";

/**
 * Pembungkus siap pakai untuk form OTP.
 *
 * `onTokenChange(token)` dipanggil setiap token baru didapat, dan `null`
 * ketika token gagal/kedaluwarsa. Tombol aksi di halaman WAJIB disabled
 * selama token belum ada. Verifikasi final tetap di backend.
 */

export interface CaptchaHandle {
  reset: () => void;
  getToken: () => string | null;
}

export interface CaptchaProps {
  onTokenChange: (token: string | null) => void;
  onStatusChange?: (status: TurnstileStatus) => void;
  action?: string;
  siteKey?: string;
  theme?: "light" | "dark" | "auto";
  size?: "normal" | "compact" | "flexible";
  appearance?: "always" | "execute" | "interaction-only";
  className?: string;
  disabled?: boolean;
  required?: boolean;
  showStatus?: boolean;
}

interface StatusMessage {
  text: string;
  tone: "muted" | "success" | "error";
  retryable?: boolean;
}

/**
 * Pesan ramah pengguna. Kode error Cloudflare hanya dipakai untuk memilih
 * pesan yang tepat — detail internalnya tidak ditampilkan ke pengguna.
 */
function describeWidgetError(errorCode?: string): StatusMessage {
  const code = String(errorCode || "");

  if (code.startsWith("script-load-failed")) {
    return {
      text: "Verifikasi keamanan gagal dimuat. Periksa koneksi atau nonaktifkan pemblokir iklan, lalu muat ulang halaman.",
      tone: "error",
    };
  }

  if (code.startsWith("1102")) {
    return {
      text: "Domain aplikasi ini belum terdaftar pada widget Cloudflare Turnstile. Hubungi admin aplikasi.",
      tone: "error",
    };
  }

  if (code.startsWith("4000")) {
    return {
      text: "Site key CAPTCHA tidak valid. Hubungi admin aplikasi.",
      tone: "error",
    };
  }

  if (code.startsWith("unsupported-browser")) {
    return {
      text: "Browser ini tidak mendukung verifikasi keamanan. Perbarui browser lalu coba lagi.",
      tone: "error",
    };
  }

  return {
    text: "Verifikasi CAPTCHA gagal. Silakan coba kembali.",
    tone: "error",
    retryable: true,
  };
}

const BASE_MESSAGE: Record<TurnstileStatus, StatusMessage | null> = {
  idle: null,
  loading: { text: "Memuat verifikasi keamanan...", tone: "muted" },
  verifying: { text: "Memverifikasi keamanan...", tone: "muted" },
  verified: { text: "Verifikasi keamanan berhasil.", tone: "success" },
  error: {
    text: "Verifikasi CAPTCHA gagal. Silakan coba kembali.",
    tone: "error",
    retryable: true,
  },
  expired: {
    text: "Verifikasi CAPTCHA telah kedaluwarsa. Silakan ulangi verifikasi.",
    tone: "error",
    retryable: true,
  },
};

export const Captcha = forwardRef<CaptchaHandle, CaptchaProps>(
  function Captcha(
    {
      onTokenChange,
      onStatusChange,
      action,
      siteKey,
      theme = "auto",
      size = "normal",
      appearance = "always",
      className = "",
      disabled = false,
      required = true,
      showStatus = true,
    },
    ref,
  ) {
    const widgetRef = useRef<CloudflareTurnstileHandle | null>(null);
    const [status, setStatus] = useState<TurnstileStatus>("idle");
    const [errorMessage, setErrorMessage] = useState<StatusMessage | null>(null);

    const handleStatus = useCallback(
      (next: TurnstileStatus) => {
        setStatus(next);
        onStatusChange?.(next);
      },
      [onStatusChange],
    );

    const handleSuccess = useCallback(
      (token: string) => {
        setErrorMessage(null);
        onTokenChange(token);
      },
      [onTokenChange],
    );

    const handleError = useCallback(
      (errorCode?: string) => {
        if (import.meta.env.DEV) {
          // Bantuan diagnosa saat development; tidak pernah berisi token.
          console.warn("[turnstile] widget error:", errorCode || "unknown");
        }

        setErrorMessage(describeWidgetError(errorCode));
        onTokenChange(null);
      },
      [onTokenChange],
    );

    const handleExpired = useCallback(() => {
      setErrorMessage(BASE_MESSAGE.expired);
      onTokenChange(null);
    }, [onTokenChange]);

    const reset = useCallback(() => {
      onTokenChange(null);
      setErrorMessage(null);
      handleStatus("idle");
      widgetRef.current?.reset();
    }, [handleStatus, onTokenChange]);

    useImperativeHandle(
      ref,
      () => ({
        reset,
        getToken: () => widgetRef.current?.getToken() ?? null,
      }),
      [reset],
    );

    const message = showStatus
      ? status === "error"
        ? errorMessage || BASE_MESSAGE.error
        : status === "expired"
          ? errorMessage || BASE_MESSAGE.expired
          : BASE_MESSAGE[status]
      : null;

    return (
      <div className={className}>
        <CloudflareTurnstile
          ref={widgetRef}
          siteKey={siteKey}
          action={action}
          theme={theme}
          size={size}
          appearance={appearance}
          disabled={disabled}
          onSuccess={handleSuccess}
          onError={handleError}
          onExpired={handleExpired}
          onTimeout={handleError}
          onStatusChange={handleStatus}
        />

        {message && required && (
          <div
            className={`mt-2 flex flex-wrap items-center gap-2 text-xs font-semibold ${
              message.tone === "error"
                ? "text-red-600 dark:text-red-400"
                : message.tone === "success"
                  ? "text-emerald-600 dark:text-emerald-400"
                  : "text-slate-500 dark:text-slate-400"
            }`}
            role={message.tone === "error" ? "alert" : "status"}
            aria-live="polite"
          >
            {message.tone === "muted" && (
              <span className="inline-block h-3 w-3 animate-spin rounded-full border-2 border-current border-t-transparent" />
            )}
            <span>{message.text}</span>
            {message.retryable && (
              <button
                type="button"
                onClick={reset}
                className="rounded-md border border-current px-2 py-0.5 text-[11px] font-black uppercase tracking-wide hover:bg-current/10"
              >
                Coba lagi
              </button>
            )}
          </div>
        )}
      </div>
    );
  },
);

export interface InvisibleCaptchaProps {
  onTokenChange: (token: string | null) => void;
  onStatusChange?: (status: TurnstileStatus) => void;
  action?: string;
  theme?: "light" | "dark" | "auto";
  className?: string;
  disabled?: boolean;
}

/** Varian tanpa UI sampai Cloudflare meminta interaksi. */
export const InvisibleCaptcha = forwardRef<CaptchaHandle, InvisibleCaptchaProps>(
  function InvisibleCaptcha(props, ref) {
    return (
      <Captcha
        ref={ref}
        {...props}
        appearance="interaction-only"
        showStatus={false}
      />
    );
  },
);
