import { useCallback, useEffect, useRef, useState } from "react";
import {
  envCaptchaSiteKey,
  fetchCaptchaConfig,
} from "@/features/auth/services/captchaConfig";

/**
 * Mengelola status CAPTCHA untuk satu aksi (mis. permintaan OTP).
 *
 * Pemakaian:
 *   const captcha = useCaptchaGate({ action: "otp_request" });
 *   <Captcha ref={captcha.ref} action="otp_request" {...captcha.bind} />
 *   <Button disabled={captcha.required && !captcha.verified}>Kirim</Button>
 *
 * Token hanya membuka akses untuk melanjutkan; OTP tetap dikirim oleh handler
 * terpisah dan diverifikasi ulang di backend.
 */
export function useCaptchaGate({ action = "otp_request" } = {}) {
  const initialSiteKey = envCaptchaSiteKey();
  const [siteKey, setSiteKey] = useState(initialSiteKey);
  const [required, setRequired] = useState(Boolean(initialSiteKey));
  const [configReady, setConfigReady] = useState(false);
  const [token, setToken] = useState(null);
  const [status, setStatus] = useState("idle");
  const [testMode, setTestMode] = useState(false);
  const [skipForAdmin, setSkipForAdmin] = useState(true);
  const [error, setError] = useState("");
  const ref = useRef(null);

  useEffect(() => {
    let active = true;

    fetchCaptchaConfig()
      .then((config) => {
        if (!active) {
          return;
        }

        // Backend adalah sumber kebenaran (bisa beda antara mode uji lokal dan
        // produksi), env frontend hanya cadangan bila endpoint tak tersedia.
        const resolvedKey = config.siteKey || initialSiteKey;
        setSiteKey(resolvedKey);
        setRequired(Boolean(resolvedKey));
        setTestMode(Boolean(config.testMode));
        setSkipForAdmin(config.skipForAdmin !== false);
        setConfigReady(true);
      })
      .catch(() => {
        if (active) {
          setRequired(Boolean(initialSiteKey));
          setConfigReady(true);
        }
      });

    return () => {
      active = false;
    };
  }, [initialSiteKey]);

  const handleTokenChange = useCallback((nextToken) => {
    setToken(nextToken || null);

    if (nextToken) {
      setError("");
    }
  }, []);

  const handleStatusChange = useCallback((nextStatus) => {
    setStatus(nextStatus);
  }, []);

  const reset = useCallback(() => {
    setToken(null);
    setStatus("idle");
    setError("");
    ref.current?.reset?.();
  }, []);

  /**
   * Dipanggil tepat sebelum request OTP. `false` berarti permintaan harus
   * dibatalkan karena verifikasi keamanan belum selesai.
   */
  const guard = useCallback(() => {
    // Konfigurasi backend belum diketahui: jangan kirim OTP dulu agar tidak
    // ditolak 422 ketika CAPTCHA ternyata aktif.
    if (!configReady && !initialSiteKey) {
      setError("Verifikasi keamanan sedang dimuat. Silakan coba lagi sebentar lagi.");

      return false;
    }

    if (!required) {
      return true;
    }

    if (!token) {
      setError("Silakan selesaikan verifikasi keamanan terlebih dahulu.");

      return false;
    }

    return true;
  }, [configReady, initialSiteKey, required, token]);

  return {
    action,
    siteKey,
    required,
    testMode,
    skipForAdmin,
    configReady,
    token,
    status,
    error,
    verified: Boolean(token),
    pending: status === "loading" || status === "verifying",
    ref,
    guard,
    reset,
    setError,
    bind: {
      action,
      siteKey,
      onTokenChange: handleTokenChange,
      onStatusChange: handleStatusChange,
    },
  };
}
