import {
  forwardRef,
  useCallback,
  useEffect,
  useImperativeHandle,
  useRef,
  useState,
} from "react";

/**
 * Widget resmi Cloudflare Turnstile (mode Managed).
 *
 * Komponen hanya bertugas menghasilkan token. Token TIDAK memicu pengiriman
 * OTP: backend tetap wajib memverifikasi token ke Siteverify sebelum OTP
 * dikirim. Token tidak pernah disimpan permanen (hanya di memori komponen).
 */

export type TurnstileStatus =
  | "idle"
  | "loading"
  | "verifying"
  | "verified"
  | "error"
  | "expired";

export interface CloudflareTurnstileHandle {
  reset: () => void;
  execute: () => void;
  getToken: () => string | null;
  isReady: () => boolean;
}

export interface CloudflareTurnstileProps {
  siteKey?: string;
  action?: string;
  theme?: "light" | "dark" | "auto";
  size?: "normal" | "compact" | "flexible";
  appearance?: "always" | "execute" | "interaction-only";
  language?: string;
  disabled?: boolean;
  className?: string;
  verifyTimeoutMs?: number;
  onSuccess?: (token: string) => void;
  onError?: (errorCode?: string) => void;
  onExpired?: () => void;
  onTimeout?: () => void;
  onStatusChange?: (status: TurnstileStatus) => void;
}

const SCRIPT_SELECTOR =
  'script[src*="challenges.cloudflare.com/turnstile/v0/api.js"]';
const SCRIPT_SRC =
  "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";

let scriptPromise: Promise<void> | null = null;

function waitForApi(timeoutMs = 8000): Promise<void> {
  return new Promise((resolve, reject) => {
    const startedAt = Date.now();

    const poll = () => {
      if (typeof window !== "undefined" && window.turnstile?.render) {
        resolve();
        return;
      }

      if (Date.now() - startedAt > timeoutMs) {
        reject(new Error("Cloudflare Turnstile API tidak tersedia."));
        return;
      }

      window.setTimeout(poll, 100);
    };

    poll();
  });
}

/** Satu loader untuk semua widget: script hanya dimuat sekali. */
export function loadTurnstile(): Promise<void> {
  if (typeof window === "undefined") {
    return Promise.reject(new Error("Turnstile hanya tersedia di browser."));
  }

  if (window.turnstile?.render) {
    return Promise.resolve();
  }

  if (scriptPromise) {
    return scriptPromise;
  }

  scriptPromise = new Promise<void>((resolve, reject) => {
    const existing = document.querySelector<HTMLScriptElement>(SCRIPT_SELECTOR);

    if (existing) {
      if (existing.dataset.turnstileLoaded === "true") {
        waitForApi().then(resolve).catch(reject);
        return;
      }

      existing.addEventListener("load", () => {
        existing.dataset.turnstileLoaded = "true";
        waitForApi().then(resolve).catch(reject);
      });
      existing.addEventListener("error", () =>
        reject(new Error("Gagal memuat Cloudflare Turnstile.")),
      );
      return;
    }

    const script = document.createElement("script");
    script.src = SCRIPT_SRC;
    script.async = true;
    script.defer = true;
    script.dataset.turnstileLoaded = "false";
    script.addEventListener("load", () => {
      script.dataset.turnstileLoaded = "true";
      waitForApi().then(resolve).catch(reject);
    });
    script.addEventListener("error", () => {
      scriptPromise = null;
      reject(new Error("Gagal memuat Cloudflare Turnstile."));
    });
    document.head.appendChild(script);
  });

  return scriptPromise;
}

function envSiteKey(): string {
  const key = import.meta.env?.VITE_TURNSTILE_SITE_KEY as string | undefined;

  return typeof key === "string" ? key.trim() : "";
}

export const CloudflareTurnstile = forwardRef<
  CloudflareTurnstileHandle,
  CloudflareTurnstileProps
>(function CloudflareTurnstile(
  {
    siteKey,
    action,
    theme = "auto",
    size = "normal",
    appearance = "always",
    language = "id",
    disabled = false,
    className = "",
    verifyTimeoutMs = 20000,
    onSuccess,
    onError,
    onExpired,
    onTimeout,
    onStatusChange,
  },
  ref,
) {
  const containerRef = useRef<HTMLDivElement | null>(null);
  const widgetIdRef = useRef<string | number | null>(null);
  const tokenRef = useRef<string | null>(null);
  const timeoutRef = useRef<number | null>(null);
  const [ready, setReady] = useState<boolean>(() =>
    typeof window !== "undefined" && Boolean(window.turnstile?.render),
  );
  const [loadFailed, setLoadFailed] = useState(false);

  const resolvedSiteKey = (siteKey || envSiteKey()).trim();

  // Callback disimpan di ref agar perubahan identitas fungsi dari parent
  // tidak memicu render ulang widget (yang akan membuang token aktif).
  const callbacksRef = useRef({
    onSuccess,
    onError,
    onExpired,
    onTimeout,
    onStatusChange,
  });

  useEffect(() => {
    callbacksRef.current = {
      onSuccess,
      onError,
      onExpired,
      onTimeout,
      onStatusChange,
    };
  }, [onSuccess, onError, onExpired, onTimeout, onStatusChange]);

  const setStatus = useCallback((status: TurnstileStatus) => {
    callbacksRef.current.onStatusChange?.(status);
  }, []);

  const clearVerifyTimer = useCallback(() => {
    if (timeoutRef.current !== null) {
      window.clearTimeout(timeoutRef.current);
      timeoutRef.current = null;
    }
  }, []);

  const handleReset = useCallback(() => {
    tokenRef.current = null;
    clearVerifyTimer();

    if (widgetIdRef.current !== null && window.turnstile?.reset) {
      try {
        window.turnstile.reset(widgetIdRef.current);
      } catch {
        // Widget mungkin sudah dilepas; abaikan.
      }
    }
  }, [clearVerifyTimer]);

  const execute = useCallback(() => {
    if (widgetIdRef.current !== null && window.turnstile?.execute) {
      try {
        window.turnstile.execute(widgetIdRef.current);
      } catch {
        // abaikan
      }
    }
  }, []);

  useImperativeHandle(
    ref,
    () => ({
      reset: handleReset,
      execute,
      getToken: () => tokenRef.current,
      isReady: () => widgetIdRef.current !== null,
    }),
    [handleReset, execute],
  );

  // Muat script Cloudflare hanya bila site key tersedia.
  useEffect(() => {
    if (!resolvedSiteKey || ready) {
      return;
    }

    let cancelled = false;
    setStatus("loading");

    loadTurnstile()
      .then(() => {
        if (!cancelled) {
          setReady(true);
          setLoadFailed(false);
        }
      })
      .catch(() => {
        if (!cancelled) {
          setReady(false);
          setLoadFailed(true);
          tokenRef.current = null;
          setStatus("error");
          callbacksRef.current.onError?.("script-load-failed");
        }
      });

    return () => {
      cancelled = true;
    };
  }, [resolvedSiteKey, ready, setStatus]);

  // Render widget.
  useEffect(() => {
    if (!ready || !resolvedSiteKey || !containerRef.current || !window.turnstile) {
      return undefined;
    }

    let cancelled = false;

    try {
      widgetIdRef.current = window.turnstile.render(containerRef.current, {
        sitekey: resolvedSiteKey,
        theme,
        size,
        appearance,
        language,
        action: action || undefined,
        retry: "auto",
        "refresh-expired": "auto",
        "refresh-timeout": "auto",
        callback: (token: string) => {
          tokenRef.current = token;
          clearVerifyTimer();
          setStatus("verified");
          callbacksRef.current.onSuccess?.(token);
        },
        "error-callback": (errorCode?: string) => {
          tokenRef.current = null;
          clearVerifyTimer();
          setStatus("error");
          callbacksRef.current.onError?.(errorCode);
        },
        "expired-callback": () => {
          tokenRef.current = null;
          clearVerifyTimer();
          setStatus("expired");
          callbacksRef.current.onExpired?.();
        },
        "timeout-callback": () => {
          tokenRef.current = null;
          clearVerifyTimer();
          setStatus("expired");
          callbacksRef.current.onExpired?.();
        },
        "before-interactive-callback": () => {
          setStatus("verifying");
          clearVerifyTimer();
          timeoutRef.current = window.setTimeout(() => {
            tokenRef.current = null;
            setStatus("error");
            callbacksRef.current.onTimeout?.();
          }, verifyTimeoutMs);
        },
        "after-interactive-callback": () => {
          setStatus("verifying");
        },
        "unsupported-callback": () => {
          setStatus("error");
          callbacksRef.current.onError?.("unsupported-browser");
        },
      });
    } catch {
      setStatus("error");
      callbacksRef.current.onError?.("render-failed");
    }

    return () => {
      cancelled = true;
      clearVerifyTimer();

      if (widgetIdRef.current !== null && window.turnstile?.remove) {
        try {
          window.turnstile.remove(widgetIdRef.current);
        } catch {
          // abaikan
        }
      }

      widgetIdRef.current = null;
      tokenRef.current = null;

      if (!cancelled) {
        return;
      }
    };
  }, [
    ready,
    resolvedSiteKey,
    action,
    theme,
    size,
    appearance,
    language,
    verifyTimeoutMs,
    clearVerifyTimer,
    setStatus,
  ]);

  useEffect(() => clearVerifyTimer, [clearVerifyTimer]);

  if (!resolvedSiteKey) {
    return null;
  }

  return (
    <div
      ref={containerRef}
      className={className}
      data-turnstile-state={loadFailed ? "error" : ready ? "ready" : "loading"}
      data-turnstile-disabled={disabled ? "true" : "false"}
      aria-busy={!ready}
    />
  );
});

declare global {
  interface Window {
    turnstile?: {
      render: (
        container: HTMLElement,
        options: Record<string, unknown>,
      ) => string | number;
      remove: (widgetId: string | number) => void;
      reset: (widgetId: string | number) => void;
      execute: (widgetId: string | number) => void;
      getResponse: (widgetId: string | number) => string;
    };
  }
}
